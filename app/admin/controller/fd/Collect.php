<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\service\fd\ArticleCollectService;
use app\admin\service\fd\CollectConfig;
use app\admin\service\fd\CollectGapService;
use app\admin\service\fd\CollectService;
use app\admin\service\fd\MachineNoService;
use app\admin\service\fd\ServerHealth;
use app\admin\validate\fd\Collect as CollectValidate;
use app\common\controller\Backend;
use think\facade\Cache;

/**
 * 自动采集工作台（唯一后台入口）
 *
 * 面板型控制器：无标准 CRUD，权限节点由 MenuService::PANEL_CONTROLLERS 统一声明。
 * 全部动作经 FdGuard 模块守卫 + Backend 鉴权；写操作必须 POST。
 * 总开关走 CollectConfig::toggle()，直读 DB、无缓存，配置变更即时生效。
 */
class Collect extends Backend
{
    /** 只读面板，显式封死任何批量写入面 */
    protected array $batchFields = [];

    /** 场景化校验：验证器抛出的 ValidateException 统一转成 BuildAdmin 中文提示 */
    private function check(string $scene, array $data): void
    {
        try {
            (new CollectValidate())->scene($scene)->check($data);
        } catch (\think\exception\ValidateException $e) {
            $this->error($e->getMessage());
        }
    }

    /**
     * 长耗时采集动作的统一执行时限放开。
     * 文章采集 / 归属修复要跨多站点多页抓取，默认 max_execution_time=30s 会在
     * PHP 层提前 kill 请求，前端只看到 timeout，后端也可能留下半截任务。
     * 仅在明确的管理员手动动作中放开，且 nginx/apache 的 fastcgi 超时仍由运维配置兜底。
     */
    private function relaxExecutionLimit(): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }
        // 管理员关闭页面不应中断入库；任务表幂等保证不会重复采集
        if (function_exists('ignore_user_abort')) {
            @ignore_user_abort(true);
        }
    }

    /** 采集源优先级是行内字段，逐行交给验证器校验（0 最小 = 最高优先级） */
    private function checkWeights(array $rows): void
    {
        foreach ($rows as $row) {
            if (is_array($row) && array_key_exists('weigh', $row)) {
                $this->check('weigh', ['weigh' => $row['weigh']]);
            }
        }
    }

    public function index(): void
    {
        $this->success('', CollectService::overview());
    }

    /** 轻量实时状态（前端 5s 轮询，不拉全量配置） */
    public function status(): void
    {
        $this->success('', CollectService::status());
    }

    public function config(): void
    {
        $this->success('', [
            'items'    => CollectConfig::all(),
            'defaults' => CollectConfig::DEFAULTS,
            'titles'   => CollectConfig::TITLES,
        ]);
    }

    public function saveConfig(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $items = $this->request->post('items/a', []);
        $this->check('saveConfig', ['items' => $items]);
        if (count($items) > 60) {
            $this->error('一次最多保存 60 个配置项');
        }
        $count = 0;
        try {
            $count = CollectConfig::save($items);
            CollectService::log('info', 'config', '采集配置已保存', [
                'keys' => array_keys($items), 'count' => $count,
            ]);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('配置已保存并即时生效', [
            'count' => $count, 'enabled' => CollectConfig::enabled(), 'items' => CollectConfig::all(),
        ]);
    }

    /** 一键总开关：开启/关闭自动采集，下一次调度立即生效 */
    public function toggle(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $enabled = $this->request->post('enabled/d', -1);
        $this->check('toggle', ['enabled' => (string)$enabled]);
        $state = false;
        try {
            $state = CollectConfig::toggle($enabled === 1);
            CollectService::log('info', 'toggle', $enabled === 1 ? '自动采集已开启' : '自动采集已关闭', [
                'enabled' => $enabled,
            ]);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success($enabled === 1 ? '自动采集已开启' : '自动采集已关闭', [
            'enabled' => $state, 'status' => CollectService::status(),
        ]);
    }

    public function sources(): void
    {
        $this->success('', [
            'list'     => CollectService::sources(),
            'template' => CollectConfig::get('collect_source_default'),
        ]);
    }

    public function saveSources(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $rows = $this->request->post('rows/a', []);
        $this->check('saveSources', ['rows' => $rows]);
        $this->checkWeights($rows);
        if (count($rows) > 30) {
            $this->error('一次最多保存 30 个采集源');
        }
        $count = 0;
        try {
            $count = CollectService::saveSources($rows);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('采集源已保存，下一次巡检即生效', ['count' => $count]);
    }

    public function tasks(): void
    {
        $this->success('', CollectService::tasks($this->listFilter(), $this->listLimit()));
    }

    public function logs(): void
    {
        $this->success('', CollectService::logs($this->listFilter(), $this->listLimit()));
    }

    /** 管理员手动触发（非必需，仅作补采/联调兜底） */
    public function run(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $this->relaxExecutionLimit();
        $code  = (string)$this->request->post('lottery/s', '');
        $force = (bool)$this->request->post('force/d', 1);
        $this->check('run', ['lottery' => $code, 'force' => $force ? '1' : '0']);
        // 防连点：10 秒内只允许一次手动巡检，避免连续点击打爆外部数据源
        try {
            $last = (int)Cache::get('fd_collect_manual_run', 0);
            if ($last > time() - 10) {
                $this->error('操作过于频繁，请 10 秒后再试');
            }
            Cache::set('fd_collect_manual_run', time(), 30);
        } catch (\Throwable) {
            // 缓存不可用时仍允许手动触发，tickSafely 的 flock 已保证不会并发执行
        }
        // 统一走带锁入口：与宝塔计划任务 / 前台懒调度互斥
        // manual=true：手动「立即采集」不受自动总开关约束，但仍受锁/预算/去重保护。
        $result = CollectService::tickSafely([
            'force'   => $force,
            'lottery' => $code,
            'budget'  => 20,
            'manual'  => true,
        ]);
        [$tip, $level] = self::runTip($result);
        $this->success($tip, [
            'result' => $result, 'status' => CollectService::status(),
            'tip_level' => $level,
        ]);
    }

    /**
     * 把 tickSafely 的汇总翻译成中文提示 + 语义级别。
     * 修复前控制器恒定 success('采集任务已执行')，前端只显示 4 个 0 计数器，
     * skipped_disabled / skipped_no_url / errors 等真实原因被隐藏，表现为"没报错也没数据"。
     * @return array{0:string,1:string} [提示, success|warning|info]
     */
    private static function runTip(array $r): array
    {
        if (!empty($r['skipped_locked'])) {
            return ['已有采集任务正在运行，本轮已自动跳过', 'warning'];
        }
        if (!empty($r['skipped_tables'])) {
            return ['采集数据表未就绪，请先执行 php think migrate:run 与 php think fd:install', 'warning'];
        }
        if (!empty($r['skipped_disabled'])) {
            return ['自动采集总开关已关闭，本轮未执行', 'warning'];
        }
        if (!empty($r['skipped_health'])) {
            $reason = (string)($r['health']['reason'] ?? '任务预算被压缩为 0');
            return ['服务器资源守护触发，本轮未采集：' . mb_substr($reason, 0, 100), 'warning'];
        }
        if ((int)($r['scanned'] ?? 0) === 0) {
            return ['没有启用的采集源，请先在「采集源」中启用或新建', 'warning'];
        }
        $failed       = (int)($r['failed'] ?? 0);
        $created      = (int)($r['created'] ?? 0);
        $success      = (int)($r['success'] ?? 0);
        $gapCreated   = (int)($r['gap_created'] ?? 0);
        $gapProcessed = (int)($r['gap_processed'] ?? 0);
        $gapDone      = (int)($r['gap_done'] ?? 0);
        $gapFailed    = (int)($r['gap_failed'] ?? 0);
        if ($failed > 0 && $success === 0 && $gapDone === 0) {
            $err = (string)($r['errors'][0] ?? '未知错误');
            if (mb_strlen($err) > 100) {
                $err = mb_substr($err, 0, 100) . '…';
            }
            return ['采集失败：' . $err, 'warning'];
        }
        if ($gapDone > 0) {
            return ["采集完成：新开奖 {$success} 期 / 补齐缺失期号 {$gapDone} 期" .
                ($gapFailed > 0 ? " / 补采失败 {$gapFailed} 期" : ''),
                $gapFailed > 0 && $success === 0 ? 'warning' : 'success'];
        }
        if ($gapCreated > 0 || $gapProcessed > 0) {
            return ['已检测到本地缺失期号，补采批次已创建并推进；请稍后刷新查看入库结果', 'info'];
        }
        if ($created === 0 && !empty($r['skipped_no_new'])) {
            return ['扫描完成，各彩种均已是最新期号，暂无新开奖数据', 'info'];
        }
        return ["采集完成：扫描 {$r['scanned']} / 新建任务 {$created} / 成功 {$success} / 失败 {$failed}",
            $failed > 0 ? 'warning' : 'success'];
    }

    public function retry(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $ids = $this->request->post('ids/a', []);
        $this->check('retry', ['ids' => $ids]);
        if (count($ids) > 100) {
            $this->error('一次最多重试 100 个任务');
        }
        $this->success('重试完成', [
            'result' => CollectService::retry($ids), 'status' => CollectService::status(),
        ]);
    }

    public function clean(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $days = (int)$this->request->post('days/d', 0);
        $this->check('clean', ['days' => $days]);
        $this->success('清理完成', ['result' => CollectService::clean($days)]);
    }

    /* ---------------- 2026-11-17 完整性补采 / 宝塔守护 ---------------- */

    /** 只读比对：本地与数据源的时间范围 + 遗漏期号预览，不写库不发任务 */
    public function gapAnalyze(): void
    {
        $lotteryId = (int)$this->request->param('lottery_id/d', 0);
        $rows = CollectGapService::analyze($lotteryId);
        foreach ($rows as &$row) {
            unset($row['_missing']);
        }
        $this->success('', ['list' => $rows, 'batches' => CollectGapService::batches(10)]);
    }

    public function gapStart(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $lotteryId = (int)$this->request->post('lottery_id/d', 0);
        $limit     = (int)$this->request->post('limit/d', 0);
        $this->check('gapStart', ['lottery_id' => (string)$lotteryId, 'limit' => (string)$limit]);
        $result = CollectGapService::start($lotteryId, $limit, true);
        $tip = $result['created'] > 0
            ? "已创建 {$result['created']} 个补采批次，下一轮巡检按序推进"
            : ($result['skipped'] > 0 ? '已有补采批次在进行中，已自动复用' : '各彩种数据完整，暂无遗漏区间');
        $this->success($tip, ['result' => $result, 'status' => CollectGapService::status()]);
    }

    public function gapPause(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $id = (int)$this->request->post('id/d', 0);
        $this->check('gapBatch', ['id' => (string)$id]);
        $this->success(CollectGapService::pause($id) ? '已暂停，进度已保存在游标中' : '批次不存在或已结束', [
            'status' => CollectGapService::status(),
        ]);
    }

    public function gapResume(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $id = (int)$this->request->post('id/d', 0);
        $this->check('gapBatch', ['id' => (string)$id]);
        $this->success(CollectGapService::resume($id) ? '已从断点继续补采' : '批次不存在或不可恢复', [
            'status' => CollectGapService::status(),
        ]);
    }

    public function gapStatus(): void
    {
        $this->success('', CollectGapService::status());
    }

    /** 管理员手动推进一补采批次（受资源守护约束，但不受自动总开关约束） */
    public function gapRun(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $limit = (int)$this->request->post('limit/d', 10);
        $this->check('gapStart', ['lottery_id' => '0', 'limit' => (string)$limit]);
        $result = CollectGapService::process(max(1, min(100, $limit)), 25, '', true);
        $this->success("补采推进：处理 {$result['processed']} / 成功 {$result['done']} / 失败 {$result['failed']}", [
            'result' => $result, 'status' => CollectGapService::status(),
        ]);
    }

    public function health(): void
    {
        $this->success('', ServerHealth::status());
    }

    /* ---------------- 文章采集 ---------------- */

    public function articleSources(): void
    {
        $this->success('', [
            'list' => ArticleCollectService::sources(),
            'options' => ArticleCollectService::attributionOptions(),
            'defaults' => ArticleCollectService::DEFAULT_RULE,
            'enabled' => CollectConfig::articleEnabled(),
        ]);
    }

    public function saveArticleSources(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $rows = $this->request->post('rows/a', []);
        $this->check('saveArticleSources', ['rows' => $rows]);
        $this->checkWeights($rows);
        if (count($rows) > 50) {
            $this->error('一次最多保存 50 个文章采集源');
        }
        try {
            $count = ArticleCollectService::saveSources($rows);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('文章采集源已保存', ['count' => $count]);
    }

    public function articleToggle(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $id = (int)$this->request->post('id/d', 0);
        $enabled = (int)$this->request->post('enabled/d', -1);
        $this->check('articleToggle', ['id' => (string)$id, 'enabled' => (string)$enabled]);
        $this->success($enabled === 1 ? '文章采集源已启用' : '文章采集源已停用', [
            'ok' => ArticleCollectService::toggle($id, $enabled),
        ]);
    }

    public function articleRun(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $this->relaxExecutionLimit();
        $sourceId = (int)$this->request->post('source_id/d', 0);
        $limit = (int)$this->request->post('limit/d', 0);
        $this->check('articleRun', ['source_id' => (string)$sourceId, 'limit' => (string)$limit]);
        // 防连点：10 秒内只允许一次手动文章采集（与开奖采集 run() 同口径）。
        // 此前只写缓存不读取，连续点击会重复打爆资讯源；CLI/自检直调服务层不受影响。
        try {
            $last = (int)Cache::get('fd_article_collect_manual_run', 0);
            if ($last > time() - 10) {
                $this->error('操作过于频繁，请 10 秒后再试');
            }
            Cache::set('fd_article_collect_manual_run', time(), 30);
        } catch (\Throwable) {
            // 缓存不可用时仍允许手动触发，服务层自身的健康守护照常生效
        }
        $result = ArticleCollectService::run($sourceId, $limit, true);
        if (!empty($result['skipped_health'])) {
            $this->error('服务器资源已达阈值，本轮文章采集已跳过：' . ($result['errors'][0] ?? ''));
        }
        $republished = (int)($result['republished'] ?? 0);
        $tip = "文章采集完成：新建 {$result['created']} / 已存在 {$result['updated']} / 失败 {$result['failed']}";
        if ($republished > 0) {
            $tip .= "；其中 {$republished} 篇已按「直接发布」策略启用";
        }
        $this->success($tip, [
            'result' => $result,
        ]);
    }

    public function articleTasks(): void
    {
        $this->success('', ArticleCollectService::tasks($this->listFilter(), $this->listLimit()));
    }

    /**
     * 一键补采开机号 / 试机号（cz89 五个站点）。
     * lottery=3d|ssq|dlt|p3 可筛选彩种；type=kaiji|trial 可筛选类型；留空则全部。
     */
    public function machineRun(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $this->relaxExecutionLimit();
        $lottery = strtolower(trim((string)$this->request->post('lottery/s', '')));
        $type    = strtolower(trim((string)$this->request->post('type/s', '')));
        $limit   = min(200, max(1, (int)$this->request->post('limit/d', 60)));
        if ($lottery !== '' && !isset(MachineNoService::SUPPORTED[$lottery])) {
            $this->error('不支持的彩种：' . $lottery);
        }
        if ($type !== '' && !in_array($type, ['kaiji', 'trial'], true)) {
            $this->error('不支持的补采类型：' . $type);
        }
        $tasks  = MachineNoService::tasks($lottery, $type !== '' ? $type : null);
        $result = [];
        foreach ($tasks as $task) {
            $result[] = MachineNoService::backfill($task['code'], $task['type'], 0, $limit);
        }
        $updated = array_sum(array_column($result, 'updated'));
        $created = array_sum(array_column($result, 'created'));
        $this->success("开机号/试机号补采完成：更新 {$updated} / 新建 {$created}", [
            'tasks' => $result,
            'sites' => MachineNoService::tasks(),
        ]);
    }

    /** 开机号/试机号站点清单（供面板下拉） */
    public function machineSites(): void
    {
        $sites = [];
        foreach (MachineNoService::SITES as $key => $entry) {
            [$code, $type, $label, $default] = $entry;
            $sites[] = [
                'key' => $key, 'code' => $code, 'type' => $type, 'label' => $label,
                'url' => CollectConfig::get($key) ?: $default,
            ];
        }
        $this->success('', ['sites' => $sites]);
    }

    /** 一键修复历史采集文章缺失的栏目/彩种（按原站 URL 与标题推断） */
    public function articleRepair(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $this->relaxExecutionLimit();
        $limit = (int)$this->request->post('limit/d', 200);
        $this->check('articleRepair', ['repair_limit' => (string)$limit]);
        try {
            $missing = ArticleCollectService::repairAttributions($limit);
            $wrong  = ArticleCollectService::repairCollectedLottery($limit);
            $result = [
                'scanned' => $missing['scanned'] + $wrong['scanned'],
                'fixed'   => $missing['fixed'] + $wrong['fixed'],
                'skipped' => $missing['skipped'] + $wrong['skipped'],
                'missing' => $missing,
                'wrong'   => $wrong,
            ];
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success("归属修复完成：扫描 {$result['scanned']} / 已修复 {$result['fixed']} / 跳过 {$result['skipped']}", [
            'result' => $result,
        ]);
    }

    public function articleTest(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $this->relaxExecutionLimit();
        $id = (int)$this->request->post('id/d', 0);
        $this->check('articleTest', ['id' => (string)$id]);
        // 全局 Request filter 会 strip_tags，联调 HTML 必须取原始值（与文章正文同理）
        $html = $this->request->post('html', '', null);
        try {
            $rows = ArticleCollectService::preview($id, $html !== '' ? $html : null);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('规则联调完成（仅预览，未写库）', ['list' => $rows]);
    }

    /** 只读面板：显式封死所有从官方 Trait 继承来的通用写入入口 */
    public function batch(): void
    {
        $this->error('自动采集工作台为只读配置面板，不支持通用批量修改');
    }

    public function add(): void
    {
        $this->error('请通过「采集源配置」维护数据');
    }

    public function edit(): void
    {
        $this->error('请通过「采集源配置」维护数据');
    }

    public function del(): void
    {
        $this->error('请通过「清理日志」维护数据');
    }

    public function sortable(): void
    {
        $this->error('自动采集工作台不支持排序');
    }

    public function select(): void
    {
        $this->error('自动采集工作台不提供远程下拉');
    }

    private function listFilter(): array
    {
        return [
            'page'         => $this->request->param('page/d', 1),
            'status'       => (string)$this->request->param('status/s', ''),
            'level'        => (string)$this->request->param('level/s', ''),
            'action'       => (string)$this->request->param('action/s', ''),
            'lottery_code' => (string)$this->request->param('lottery_code/s', ''),
            'trigger_type' => (string)$this->request->param('trigger_type/s', ''),
            'issue'        => (string)$this->request->param('issue/s', ''),
            'message'      => (string)$this->request->param('message/s', ''),
            'biz_type'     => (string)$this->request->param('biz_type/s', ''),
        ];
    }

    private function listLimit(): int
    {
        return max(1, min(100, (int)$this->request->param('limit/d', 20)));
    }
}
