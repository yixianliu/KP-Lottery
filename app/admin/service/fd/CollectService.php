<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Cache;
use think\facade\Db;
use app\front\service\SiteService;

/**
 * 自动采集编排服务（唯一权威出口）
 *
 * 触发入口：
 *  1) 懒调度：前台 SiteInit 中间件 -> lazyTick()（零配置，开奖后自动触发，节流 + 单请求预算）
 *  2) 计划任务：php think fd:collect（生产推荐，每分钟一次）
 *  3) 后台按钮：Collect::run() / retry()（人工兜底，非必需）
 *
 * 全链路：总开关实时判定 -> 开奖时刻判到期 -> 多源级联抓取 -> 新期号检测
 *       -> 建任务（幂等） -> 归一化入库 fd_draw（uk lottery_id+issue 幂等 upsert）
 *       -> task.draw_id 关联映射 -> 清前台缓存 -> 日志留痕
 * 异常：指数退避重试 + 终止态 + 结构化日志，绝不把异常抛给前台请求。
 */
class CollectService
{
    public const PENDING = 0;
    public const RUNNING = 1;
    public const SUCCESS = 2;
    public const RETRY   = 3;
    public const ABORTED = 4;

    public const STATUS_TEXT = [
        0 => '待处理', 1 => '运行中', 2 => '成功', 3 => '失败待重试', 4 => '已终止',
    ];

    /** 上次巡检时间（仅用于后台「下次巡检」展示，不参与节流判定） */
    private const TICK_CACHE_KEY = 'fd_collect_tick';
    /** 懒调度节流键：与手动触发、CLI 巡检互相隔离 */
    private const LAZY_TICK_KEY = 'fd_collect_lazy_tick';
    /** 开奖后的常规巡检窗口（秒）：覆盖 21:15 开奖到次日凌晨的跨天场景 */
    private const DRAW_WINDOW = 6 * 3600;
    /** 本场未成功采集时的最长补采窗口（秒）：避免历史源被无限期反复请求 */
    private const CATCHUP_WINDOW = 24 * 3600;
    /** RUNNING 任务被视为「中断僵尸」的阈值（秒）：进程被 kill / 超时后必须有自动回收路径 */
    private const STALE_RUNNING_TTL = 600;

    /** @var resource|null 进程级互斥锁句柄（flock，跨 Web / CLI 生效） */
    private static $lockHandle = null;

    /** 三张采集表是否就绪（未执行迁移时所有入口安全降级） */
    public static function tablesReady(): bool
    {
        foreach (['fd_collect_source', 'fd_collect_task', 'fd_collect_log'] as $table) {
            if (!SiteService::tableExists($table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * 回收中断的 RUNNING 任务：进程被 kill / 超时 / 发版重启后会永久停在 RUNNING，
     * 而重试队列只捞 PENDING/RETRY、createTask 又把 RUNNING 当 active，导致该期号再也无法采集。
     */
    private static function reapStaleRunning(): int
    {
        $cut = time() - self::STALE_RUNNING_TTL;
        $n   = Db::name('fd_collect_task')->where('status', self::RUNNING)
            ->where('update_time', '<', $cut)
            ->update([
                'status' => self::RETRY, 'next_retry_time' => 0,
                'last_error' => '任务执行中断，已自动回收重试', 'update_time' => time(),
            ]);
        if ($n > 0) {
            self::log('warn', 'retry', '已回收执行中断的运行中任务', ['count' => $n]);
        }
        return $n;
    }

    /**
     * 跨 Web / CLI 的原子互斥锁：基于 flock 文件锁，不依赖缓存驱动，
     * 因此宝塔计划任务、前台懒调度、后台「立即采集」三路并发时只有一路真正采集。
     */
    public static function acquireLock(): bool
    {
        if (self::$lockHandle) {
            return true;
        }
        $dir = rtrim(root_path(), '/\\') . DIRECTORY_SEPARATOR . 'runtime';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return false;
        }
        $fp = @fopen($dir . DIRECTORY_SEPARATOR . 'fd_collect.lock', 'c');
        if (!$fp) {
            return false;
        }
        if (!flock($fp, LOCK_EX | LOCK_NB)) {
            fclose($fp);
            return false;
        }
        self::$lockHandle = $fp;
        return true;
    }

    public static function releaseLock(): void
    {
        if (!self::$lockHandle) {
            return;
        }
        try {
            flock(self::$lockHandle, LOCK_UN);
            fclose(self::$lockHandle);
        } catch (\Throwable) {
        }
        self::$lockHandle = null;
    }

    /** 生产触发入口统一封装：拿锁 -> 巡检 -> 释放锁，异常收敛为结构化结果 */
    public static function tickSafely(array $opts = []): array
    {
        if (!self::acquireLock()) {
            return [
                'skipped_locked' => 1, 'scanned' => 0, 'created' => 0, 'processed' => 0,
                'success' => 0, 'failed' => 0, 'errors' => [], 'dry_run' => false,
                'gap_created' => 0, 'gap_processed' => 0, 'gap_done' => 0, 'gap_failed' => 0,
            ];
        }
        try {
            return self::tick($opts);
        } catch (\Throwable $e) {
            self::log('error', 'tick', '采集巡检异常：' . $e->getMessage(), ['class' => get_class($e)]);
            return [
                'skipped_locked' => 0, 'scanned' => 0, 'created' => 0, 'processed' => 0,
                'success' => 0, 'failed' => 1, 'errors' => [$e->getMessage()], 'dry_run' => false,
                'gap_created' => 0, 'gap_processed' => 0, 'gap_done' => 0, 'gap_failed' => 0,
            ];
        } finally {
            self::releaseLock();
        }
    }

    public static function setFetcher(?callable $fn): void
    {
        SourceFetcher::setFetcher($fn);
    }

    /** 幂等安装：配置项 + 每个彩种一条采集源 */
    public static function installDefaults(): array
    {
        $configCount = CollectConfig::installDefaults();
        $sourceCount = self::ensureSources();
        // 2026-11-18：文章采集源（3d345.com）随开奖源一并幂等安装，weigh=0 最高优先级
        $articleCount = ArticleCollectService::ensureDefaultSources();
        return ['config' => $configCount, 'sources' => $sourceCount, 'article_sources' => $articleCount];
    }

    public static function ensureSources(): int
    {
        if (!self::tablesReady()) {
            return 0;
        }
        $now = time();
        $n   = 0;
        // 预解析默认数据源模板（3d345.com），作为每个彩种采集源的兜底 URL
        $defaultTpl = CollectConfig::get('collect_source_default');
        $resolveUrl = function (string $code) use ($defaultTpl): string {
            if ($defaultTpl === '') {
                return '';
            }
            return str_replace(['{code}', '{lottery}'], [$code, $code], $defaultTpl);
        };
        foreach (Db::name('fd_lottery')->field('id,code,name,draw_rule')->select()->toArray() as $lottery) {
            $lotteryId = (int)$lottery['id'];
            $url       = $resolveUrl((string)$lottery['code']);
            if (Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->value('id')) {
                continue;
            }
            Db::name('fd_collect_source')->insert([
                'lottery_id'          => $lotteryId,
                'lottery_code'        => (string)$lottery['code'],
                'source_name'         => (string)$lottery['name'] . '开奖结果',
                'source_url'          => $url,
                'draw_times'          => self::parseDrawTimes((string)($lottery['draw_rule'] ?? '')),
                'draw_weekdays'       => self::parseDrawWeekdays((string)($lottery['draw_rule'] ?? '')),
                'enabled'             => 1,
                'last_issue'          => '',
                'last_collect_time'   => 0,
                'last_error'          => '',
                'consecutive_failures' => 0,
                'weigh'               => $n * 10,
                'status'              => 1,
                'create_time'         => $now,
                'update_time'         => $now,
            ]);
            $n++;
        }
        // 回填历史空采集源：把既有的 source_url 为空的记录补齐为默认模板，
        // 让自动采集面板立即显示「就绪」而非「待配置数据源」。
        if ($defaultTpl !== '') {
            foreach (Db::name('fd_collect_source')->where('source_url', '')->select()->toArray() as $src) {
                $url = $resolveUrl((string)$src['lottery_code']);
                if ($url === '') {
                    continue;
                }
                Db::name('fd_collect_source')->where('id', (int)$src['id'])->update([
                    'source_url'  => $url,
                    'update_time' => $now,
                ]);
                $n++;
            }
        }
        return $n;
    }

    /** 从「每日 21:15 开奖」这类说明中抽取 HH:MM，失败回落 21:15 */
    private static function parseDrawTimes(string $rule): string
    {
        if ($rule !== '' && preg_match_all('/(\d{1,2}):(\d{2})/', $rule, $m)) {
            $times = [];
            foreach ($m[0] as $i => $raw) {
                $h = (int)$m[1][$i];
                $min = (int)$m[2][$i];
                if ($h <= 23 && $min <= 59) {
                    $times[] = sprintf('%02d:%02d', $h, $min);
                }
            }
            if ($times) {
                return implode(',', array_values(array_unique($times)));
            }
        }
        return '21:15';
    }

    /**
     * 从「每周二四日 21:15 开奖」「每日开奖」等说明中抽取开奖星期（0=周日）。
     * 无法识别时回落全周，避免因规则文案差异导致该彩种永不进入调度。
     */
    private static function parseDrawWeekdays(string $rule): string
    {
        $map  = ['日' => 0, '天' => 0, '一' => 1, '二' => 2, '三' => 3, '四' => 4, '五' => 5, '六' => 6];
        $days = [];
        if ($rule !== '' && preg_match('/每?\s*周\s*([一二三四五六日天\d、,\/和及]+)/u', $rule, $m)) {
            foreach (preg_split('//u', $m[1], -1, PREG_SPLIT_NO_EMPTY) as $char) {
                if (isset($map[$char])) {
                    $days[] = $map[$char];
                } elseif (ctype_digit($char)) {
                    $days[] = (int)$char % 7;
                }
            }
        }
        $days = array_values(array_unique($days));
        sort($days);
        return $days ? implode(',', $days) : '0,1,2,3,4,5,6';
    }

    /** 供后台配置页展示：采集源 + 本地最新期号 + 开奖记录数 */
    public static function sources(): array
    {
        if (!self::tablesReady()) {
            return [];
        }
        $rows  = Db::name('fd_collect_source')->order('weigh', 'asc')->order('id', 'asc')->select()->toArray();
        $names = Db::name('fd_lottery')->column('name', 'id');
        foreach ($rows as &$row) {
            $row['lottery_name'] = (string)($names[(int)$row['lottery_id']] ?? $row['lottery_code']);
            $row['local_issue']  = self::localLatestIssue((int)$row['lottery_id']);
            $row['draw_count']   = (int)Db::name('fd_draw')->where('lottery_id', (int)$row['lottery_id'])->count();
            $row['url_count']    = count(SourceFetcher::urls($row));
            $row['status_text']  = (int)$row['enabled'] === 1 ? '已启用' : '已停用';
            $row['last_collect_text'] = (int)$row['last_collect_time'] > 0
                ? date('Y-m-d H:i:s', (int)$row['last_collect_time']) : '尚未采集';
        }
        return $rows;
    }

    /**
     * 保存彩种采集源（白名单字段 + 合法性校验，避免任意字段写入）
     * @throws \InvalidArgumentException
     */
    public static function saveSources(array $rows): int
    {
        if (!self::tablesReady()) {
            throw new \InvalidArgumentException('采集表未安装，请先执行 php think migrate:run');
        }
        $now = time();
        $n   = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $lotteryId = (int)($row['lottery_id'] ?? 0);
            if ($lotteryId <= 0 || !Db::name('fd_lottery')->where('id', $lotteryId)->value('id')) {
                throw new \InvalidArgumentException('彩种不存在：' . $lotteryId);
            }
            $url = trim((string)($row['source_url'] ?? ''));
            if (mb_strlen($url) > 1000) {
                throw new \InvalidArgumentException('数据源地址不能超过 1000 字符');
            }
            foreach (array_filter(array_map('trim', explode('|', $url))) as $candidate) {
                if (!preg_match('#^https?://#i', $candidate)) {
                    throw new \InvalidArgumentException('数据源必须是 http(s) 地址：' . mb_substr($candidate, 0, 60));
                }
            }
            $times = trim((string)($row['draw_times'] ?? '21:15'));
            foreach (array_filter(array_map('trim', explode(',', $times))) as $t) {
                if (!preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $t)) {
                    throw new \InvalidArgumentException('开奖时刻格式应为 HH:MM：' . $t);
                }
            }
            $weekdays = trim((string)($row['draw_weekdays'] ?? '0,1,2,3,4,5,6'));
            // 不能用 array_filter 默认回调：'0'（周日）会被当成 falsy 丢掉
            $days = array_values(array_filter(array_map('trim', explode(',', $weekdays)), fn($w) => $w !== ''));
            foreach ($days as $w) {
                if (!ctype_digit($w) || (int)$w > 6) {
                    throw new \InvalidArgumentException('开奖星期只能为 0~6');
                }
            }
            $weekdays = $days ? implode(',', $days) : '0,1,2,3,4,5,6';
            $data = [
                'source_url'    => $url,
                'source_name'   => mb_substr(trim((string)($row['source_name'] ?? '')), 0, 100),
                'draw_times'    => $times,
                'draw_weekdays' => $weekdays,
                'enabled'       => (int)($row['enabled'] ?? 1) === 1 ? 1 : 0,
                // 权重越小越先采集；后台表格可编辑
                'weigh'         => max(0, min(100000, (int)($row['weigh'] ?? 0))),
                'update_time'   => $now,
            ];
            $id = Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->value('id');
            if ($id) {
                Db::name('fd_collect_source')->where('id', $id)->update($data);
            } else {
                Db::name('fd_collect_source')->insert($data + [
                    'lottery_id' => $lotteryId,
                    'lottery_code' => (string)Db::name('fd_lottery')->where('id', $lotteryId)->value('code'),
                    'weigh' => 0, 'status' => 1, 'create_time' => $now,
                ]);
            }
            $n++;
        }
        self::log('info', 'config', '采集源配置已更新', ['rows' => $n]);
        return $n;
    }

    /**
     * 主调度：扫描到期的采集源、检测新开奖期号、建任务并执行/重试
     * @param array{force?:bool,lottery?:string,budget?:int,timeout?:int,dry_run?:bool,manual?:bool,gap?:bool} $opts
     *        manual=true 表示后台管理员手动「立即采集」——只绕开"自动采集总开关"这一道闸，
     *        表就绪 / 锁 / 预算 / 去重等所有安全约束照常生效。
     */
    public static function tick(array $opts = []): array
    {
        $summary = [
            'scanned' => 0, 'created' => 0, 'processed' => 0, 'success' => 0, 'failed' => 0,
            'skipped_no_url' => 0, 'skipped_no_new' => 0, 'skipped_schedule' => 0,
            'skipped_disabled' => 0, 'skipped_tables' => 0, 'skipped_locked' => 0,
            'skipped_backoff' => 0, 'errors' => [], 'dry_run' => false,
            'gap_created' => 0, 'gap_processed' => 0, 'gap_done' => 0, 'gap_failed' => 0,
        ];
        if (!self::tablesReady()) {
            $summary['skipped_tables'] = 1;
            return $summary;
        }
        // 进程中断的 RUNNING 任务不能永久占用 (lottery_id, issue)：每轮巡检开头先回收为 RETRY
        $summary['reaped'] = self::reapStaleRunning();
        // 总开关只约束"自动触发入口"（前台懒调度 / 宝塔计划任务）。后台管理员显式点击
        // 「立即采集」是一次性补采动作，不应被自动开关拦住——否则用户看到的是"没报错但
        // 也没数据"（前端只能拿到 skipped_disabled=1，Toast 全是 0）。
        if (!($opts['manual'] ?? false) && !CollectConfig::enabled()) {
            $summary['skipped_disabled'] = 1;
            return $summary;
        }

        $force   = (bool)($opts['force'] ?? false);
        $code    = trim((string)($opts['lottery'] ?? ''));
        $budget  = max(0, (int)($opts['budget'] ?? 20));
        $timeout = (int)($opts['timeout'] ?? CollectConfig::int('collect_timeout'));
        $dryRun  = (bool)($opts['dry_run'] ?? false);
        $summary['dry_run'] = $dryRun;

        // 宝塔资源守护：负载 / 内存 / 磁盘任一超阈值时本轮整体跳过，避免拖垮共享主机。
        // 仅约束自动入口；管理员手动「立即采集」仍可显式执行（但 budget 依然会按负载压缩）。
        $health = ServerHealth::check();
        $summary['health'] = $health;
        if (!$health['ok'] && !($opts['manual'] ?? false)) {
            $summary['skipped_health'] = 1;
            self::log('warn', 'tick', '资源守护触发，本轮采集已跳过：' . $health['reason'], [
                'metrics' => $health['metrics'],
            ]);
            CollectAlert::fire('warn', '采集暂停', $health['reason'], $health['metrics']);
            return $summary;
        }
        $budget = ServerHealth::budget($budget);
        $summary['budget'] = $budget;
        if ($budget === 0) {
            $summary['skipped_health'] = 1;
            $summary['health']['reason'] = '负载接近阈值，本轮任务预算已压缩为 0';
            return $summary;
        }

        $queue   = [];
        $fetched = 0;
        foreach (self::dueSources($force, $code, $summary) as $source) {
            // 预算必须同时限制外网抓取次数：否则 7 个源串行请求会阻塞前台页面
            if ($budget > 0 && $fetched >= max(1, $budget)) {
                break;
            }
            $summary['scanned']++;
            // 未配置数据源时静默跳过（不发外网请求）；注入测试桩时允许无 URL 直接走桩
            if (!SourceFetcher::urls($source) && !SourceFetcher::isStubbed()) {
                $summary['skipped_no_url']++;
                continue;
            }
            $fetched++;
            try {
                $payload = SourceFetcher::fetch($source, $timeout);
            } catch (\Throwable $e) {
                $summary['failed']++;
                $summary['errors'][] = $source['lottery_code'] . ': ' . $e->getMessage();
                // dry-run 只探测：不得写 source 的失败计数与错误日志
                if (!$dryRun) {
                    self::recordSourceFailure($source, $e->getMessage());
                }
                continue;
            }
            $local = self::localLatestIssue((int)$source['lottery_id']);
            if (!self::isNewIssue($payload['issue'], $local)) {
                $summary['skipped_no_new']++;
                if (!$dryRun) {
                    self::log('info', 'tick', '暂无新开奖期号，跳过', [
                        'lottery_code' => $source['lottery_code'], 'issue' => $payload['issue'], 'local_issue' => $local,
                    ]);
                }
                continue;
            }
            if ($dryRun) {
                $summary['created']++;
                continue;
            }
            $taskId = self::createTask($source, $payload, $force ? 'manual' : 'auto', $force);
            if (!$taskId) {
                $summary['skipped_no_new']++;
                continue;
            }
            $summary['created']++;
            $queue[] = [$taskId, $payload];
        }

        // 新任务优先就地执行（复用已抓取的数据，避免二次请求），超出的留待下一轮
        foreach ($queue as [$taskId, $payload]) {
            if ($summary['processed'] >= $budget) {
                break;
            }
            $summary['processed']++;
            if (self::executeTask($taskId, $payload, $timeout)) {
                $summary['success']++;
            } else {
                $summary['failed']++;
            }
        }

        // 处理失败重试与上一轮遗留的待处理任务
        $left = max(0, $budget - $summary['processed']);
        if ($left > 0 && !$dryRun) {
            $pendingQuery = Db::name('fd_collect_task')
                ->whereIn('status', [self::PENDING, self::RETRY])
                ->where('next_retry_time', '<=', time());
            // 本轮刚创建且已在 queue 中执行过的任务，不能再从待处理队列里取一遍
            $queuedIds = array_map(fn($item) => (int)$item[0], $queue);
            if ($queuedIds) {
                $pendingQuery->whereNotIn('id', $queuedIds);
            }
            $pending = $pendingQuery->order('id', 'asc')->limit($left)->select()->toArray();
            foreach ($pending as $task) {
                // 刚创建但尚未轮到的任务已经在上方的 queue 中处理过，避免重复
                $summary['processed']++;
                if (self::executeTask((int)$task['id'], null, $timeout)) {
                    $summary['success']++;
                } else {
                    $summary['failed']++;
                }
            }
        }

        if (!$dryRun) {
            $manual   = (bool)($opts['manual'] ?? false);
            $gapReady = CollectGapService::tablesReady();
            // 手动「立即采集」先补本地缺号：数据库删除记录后源端已有最新期，但 last_issue
            // 快照未回退，普通巡检会因“已是最新”跳过。创建批次只列数据源已有且本地缺失的期号，
            // 不猜测号码；由既有补采服务逐期抓取并幂等入库。
            if (($opts['gap'] ?? $manual) && $gapReady) {
                $gapStart = self::startGapForManualRun($code, $manual);
                $summary['gap_created'] = $gapStart['created'];
                $summary['gap_skipped'] = $gapStart['skipped'];
                if ($gapStart['errors']) {
                    $summary['errors'] = array_merge($summary['errors'], $gapStart['errors']);
                }
            }
            // 完整性补采：复用本轮剩余预算，逐期推进断点，绝不抢占新开奖采集的优先级。
            // 手动入口即使补采总开关关闭也推进本轮刚建的批次；自动入口仍严格受总开关约束。
            if ($gapReady && ($manual ? ($summary['gap_created'] > 0 || !empty($summary['gap_skipped'])) : CollectConfig::gapEnabled())) {
                try {
                    $summary['backfill'] = CollectGapService::process(
                        max(1, min($budget, CollectConfig::int('collect_gap_max'))),
                        25,
                        $code,
                        $manual
                    );
                    $summary['gap_processed'] = (int)($summary['backfill']['processed'] ?? 0);
                    $summary['gap_done'] = (int)($summary['backfill']['done'] ?? 0);
                    $summary['gap_failed'] = (int)($summary['backfill']['failed'] ?? 0);
                } catch (\Throwable $e) {
                    $summary['errors'][] = 'backfill: ' . $e->getMessage();
                    self::log('error', 'backfill', '补采调度异常：' . $e->getMessage());
                }
            }
            try {
                Cache::set(self::TICK_CACHE_KEY, time(), max(30, CollectConfig::int('collect_interval')) + 60);
            } catch (\Throwable) {
            }
        }
        return $summary;
    }

    /**
     * 补采专用入队口：复用开奖任务的幂等建任务逻辑，trigger_type=backfill。
     *
     * force=true 很关键：fd_draw 行被人工删除后，原成功任务仍在，普通入队会把它视为已完成
     * 而直接跳过，导致补采批次“处理成功”却没有任何记录入库。强制复用该任务即可幂等重建。
     */
    public static function enqueueBackfillTask(array $source, array $payload): int
    {
        return self::createTask($source, $payload, 'backfill', true);
    }

    /**
     * 手动采集前补建本地缺号批次。
     *
     * 只补数据源实际返回、fd_draw 中不存在的期号；分析或建批次失败不能影响正常采集。
     * 手动入口绕过 collect_gap_enabled 总开关，但仍受补采批次表就绪与同彩种单活跃批次约束。
     */
    private static function startGapForManualRun(string $code, bool $manual = true): array
    {
        $empty = ['created' => 0, 'skipped' => 0, 'errors' => []];
        if (!CollectGapService::tablesReady()) {
            return $empty;
        }
        $lotteryId = 0;
        if ($code !== '') {
            $lotteryId = (int)Db::name('fd_lottery')->where('code', $code)->value('id');
            if ($lotteryId <= 0) {
                return $empty;
            }
        }
        try {
            $result = CollectGapService::start($lotteryId, 0, $manual);
            return [
                'created' => (int)($result['created'] ?? 0),
                'skipped' => (int)($result['skipped'] ?? 0),
                'errors'  => [],
            ];
        } catch (\Throwable $e) {
            self::log('warn', 'backfill', '手动采集前创建缺号补采批次失败：' . $e->getMessage());
            return ['created' => 0, 'skipped' => 0, 'errors' => [$e->getMessage()]];
        }
    }

    /** 懒调度入口：前台中间件调用，节流 + 有预算 + 绝不抛异常 */
    public static function lazyTick(): void
    {
        if (!CollectConfig::lazyEnabled() || !self::tablesReady()) {
            return;
        }
        $interval = max(30, CollectConfig::int('collect_interval'));
        try {
            // 独立节流键：手动「立即采集」与 CLI 巡检不会重置懒调度节拍
            $last = (int)Cache::get(self::LAZY_TICK_KEY, 0);
            if ($last > time() - $interval) {
                return;
            }
            Cache::set(self::LAZY_TICK_KEY, time(), $interval + 60);
        } catch (\Throwable $e) {
            // 缓存不可用时记一条可观测日志再跳过本轮（计划任务仍可正常工作）
            self::log('warn', 'tick', '懒调度节流缓存不可用，本轮跳过', ['error' => $e->getMessage()]);
            return;
        }
        self::tickSafely([
            'budget'  => CollectConfig::int('collect_lazy_budget'),
            'timeout' => min(3, max(1, CollectConfig::int('collect_timeout'))),
        ]);
    }

    /**
     * 到期判定（2026-11-11 重写，修复四个调度缺陷）：
     *  1) 星期用 strlen 过滤，'0'（周日）不再被 array_filter 当作 falsy 丢掉；
     *  2) 同时检查「今天」与「昨天」的开奖时刻，覆盖 21:15 开奖到次日凌晨的跨天窗口；
     *  3) 补采有 24h 上限且必须在开奖之后，杜绝 last_collect_time 永远小于今天开奖时刻
     *     导致历史源每轮都被抓取；
     *  4) 连续失败源按指数退避跳过，避免故障源被高频打爆。
     */
    private static function dueSources(bool $force, string $code, array &$summary): array
    {
        $query = Db::name('fd_collect_source')->where('status', 1)->where('enabled', 1);
        if ($code !== '') {
            $query->where('lottery_code', $code);
        }
        $rows = $query->order('weigh', 'asc')->order('id', 'asc')->select()->toArray();
        if ($force) {
            return $rows;
        }
        $now     = time();
        $today   = date('Y-m-d', $now);
        $base    = max(5, CollectConfig::int('collect_retry_base'));
        $kept    = [];
        foreach ($rows as $row) {
            $days = array_values(array_filter(
                array_map('trim', explode(',', (string)$row['draw_weekdays'])),
                fn($day) => $day !== '' && ctype_digit($day) && (int)$day <= 6
            ));
            // 星期判定必须针对「候选开奖日」而不是今天：周二 21:15 开奖、周三 00:30
            // 首次访问时今天是周三，若按今天星期过滤会整段漏掉昨天的那场开奖。
            // 连续失败退避：下次尝试时间 = 上次更新 + min(30min, base * 2^(n-1))
            $failures = (int)($row['consecutive_failures'] ?? 0);
            if ($failures > 0) {
                $backoff = min(1800, $base * (2 ** min($failures - 1, 6)));
                if ((int)($row['update_time'] ?? 0) + $backoff > $now) {
                    $summary['skipped_backoff'] = ($summary['skipped_backoff'] ?? 0) + 1;
                    continue;
                }
            }
            $times = array_values(array_filter(
                array_map('trim', explode(',', (string)$row['draw_times'])),
                fn($time) => (bool)preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $time)
            ));
            if (!$times) {
                $kept[] = $row;
                continue;
            }
            $due = false;
            foreach ($times as $time) {
                $todayTs = strtotime($today . ' ' . $time);
                if (!$todayTs) {
                    continue;
                }
                foreach ([0, 1] as $daysAgo) {
                    $drawTs = $todayTs - $daysAgo * 86400;
                    if ($now < $drawTs) {
                        continue;
                    }
                    if ($days && !in_array((string)date('w', $drawTs), $days, true)) {
                        continue;
                    }
                    $elapsed = $now - $drawTs;
                    $missed  = (int)($row['last_collect_time'] ?? 0) < $drawTs;
                    if ($elapsed <= self::DRAW_WINDOW || ($missed && $elapsed <= self::CATCHUP_WINDOW)) {
                        $due = true;
                        break 2;
                    }
                }
            }
            if ($due) {
                $kept[] = $row;
            } else {
                $summary['skipped_schedule']++;
            }
        }
        return $kept;
    }

    /** 期号比较：纯数字按数值，其他按版本序；相同期号不重复入库 */
    public static function isNewIssue(string $remote, string $local): bool
    {
        if ($remote === '') {
            return false;
        }
        if ($local === '') {
            return true;
        }
        if ($remote === $local) {
            return false;
        }
        return self::compareIssue($remote, $local) > 0;
    }

    /**
     * 期号排序：纯数字按数值（先去前导 0 再比长度与字典序，避免 PHP int 溢出与
     * version_compare 混合比较把 '25111-2' 判错）；混合期号按数字段逐段比较。
     */
    public static function compareIssue(string $a, string $b): int
    {
        if ($a === $b) {
            return 0;
        }
        if (ctype_digit($a) && ctype_digit($b)) {
            $na = ltrim($a, '0');
            $nb = ltrim($b, '0');
            $na = $na === '' ? '0' : $na;
            $nb = $nb === '' ? '0' : $nb;
            if (strlen($na) !== strlen($nb)) {
                return strlen($na) > strlen($nb) ? 1 : -1;
            }
            return strcmp($na, $nb) <=> 0;
        }
        preg_match_all('/\d+/', $a, $ma);
        preg_match_all('/\d+/', $b, $mb);
        $sa = array_map(fn($v) => (int)ltrim($v, '0') ?: 0, $ma[0]);
        $sb = array_map(fn($v) => (int)ltrim($v, '0') ?: 0, $mb[0]);
        $n  = max(count($sa), count($sb));
        for ($i = 0; $i < $n; $i++) {
            $x = $sa[$i] ?? 0;
            $y = $sb[$i] ?? 0;
            if ($x !== $y) {
                return $x > $y ? 1 : -1;
            }
        }
        return strcmp($a, $b) <=> 0;
    }

    /** 本地最新期号：source 快照与 fd_draw 实际入库记录取较新者，避免快照落后造成重复建任务 */
    private static function localLatestIssue(int $lotteryId): string
    {
        $snapshot = (string)Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->value('last_issue');
        $latest   = (string)Db::name('fd_draw')->where('lottery_id', $lotteryId)->order('id', 'desc')->value('issue');
        if ($snapshot === '') {
            return $latest;
        }
        if ($latest === '') {
            return $snapshot;
        }
        return self::compareIssue($latest, $snapshot) > 0 ? $latest : $snapshot;
    }

    /** 幂等建任务：同一彩种+期号存在未完成任务或已成功任务时不重复建 */
    private static function createTask(array $source, array $payload, string $trigger, bool $force): int
    {
        $match = [
            'lottery_id' => (int)$source['lottery_id'],
            'issue'      => $payload['issue'],
        ];
        $active = (int)Db::name('fd_collect_task')->where($match)
            ->whereIn('status', [self::PENDING, self::RUNNING, self::RETRY])
            ->order('id', 'desc')->value('id');
        if ($active) {
            return $active;
        }
        $success = (int)Db::name('fd_collect_task')->where($match)
            ->where('status', self::SUCCESS)->order('id', 'desc')->value('id');
        if ($success) {
            if (!$force) {
                return 0;
            }
            // 强制补采复用既有任务（不新增行，配合 (lottery_id, issue) 唯一索引），
            // 重跑时 upsertDraw 只更新不重复插入开奖记录。
            Db::name('fd_collect_task')->where('id', $success)->update([
                'status' => self::PENDING, 'attempt' => 0, 'next_retry_time' => 0,
                'started_at' => 0, 'finished_at' => 0, 'result' => '', 'last_error' => null,
                'update_time' => time(),
            ]);
            return $success;
        }
        $now = time();
        $data = [
            'lottery_id'      => (int)$source['lottery_id'],
            'lottery_code'    => (string)$source['lottery_code'],
            'issue'           => $payload['issue'],
            'draw_id'         => 0,
            'trigger_type'    => $trigger,
            'status'          => self::PENDING,
            'attempt'         => 0,
            'max_attempt'     => max(1, CollectConfig::int('collect_retry_max')),
            'next_retry_time' => 0,
            'source_url'      => (string)$payload['source_url'],
            'result'          => '',
            'last_error'      => null,
            'started_at'      => 0,
            'finished_at'     => 0,
            'weigh'           => 0,
            'create_time'     => $now,
            'update_time'     => $now,
        ];
        try {
            $id = Db::name('fd_collect_task')->insertGetId($data);
        } catch (\Throwable $e) {
            // 唯一键 uk_fd_collect_task_issue 竞态：并行的 gapRun / CLI 已插入同一期号，复用之，
            // 不能让整轮巡检因一条重复任务而全军覆没。
            $existing = (int)Db::name('fd_collect_task')->where($match)->order('id', 'desc')->value('id');
            if (!$existing) {
                throw $e;
            }
            return $existing;
        }
        self::log('info', 'tick', '检测到新开奖结果，已自动创建采集任务', [
            'task_id' => (int)$id, 'lottery_code' => $source['lottery_code'], 'issue' => $payload['issue'],
            'trigger' => $trigger,
        ]);
        return (int)$id;
    }

    /** 执行单个任务：复用已抓取数据或重新抓取 -> 入库 -> 关联映射 -> 清缓存 */
    public static function executeTask(int $taskId, ?array $payload = null, int $timeout = 0, bool $skipCache = false): bool
    {
        $task = Db::name('fd_collect_task')->where('id', $taskId)->find();
        if (!$task || in_array((int)$task['status'], [self::SUCCESS, self::ABORTED, self::RUNNING], true)) {
            return false;
        }
        $attempt = (int)$task['attempt'] + 1;
        $now     = time();
        Db::name('fd_collect_task')->where('id', $taskId)->update([
            'status' => self::RUNNING, 'attempt' => $attempt,
            'started_at' => $now, 'update_time' => $now,
        ]);

        try {
            if ($payload === null) {
                $source = Db::name('fd_collect_source')->where('lottery_id', (int)$task['lottery_id'])->find();
                if (!$source) {
                    throw new \RuntimeException('采集源配置不存在，无法重试');
                }
                $payload = SourceFetcher::fetch($source, $timeout);
                // 重试时源站可能已推进到下一期：绝不能把新一期的号码写进旧期号的任务
                $remoteIssue = (string)($payload['issue'] ?? '');
                if ($remoteIssue !== '' && self::compareIssue($remoteIssue, (string)$task['issue']) !== 0) {
                    throw new \RuntimeException(
                        '源站期号已变化（' . $remoteIssue . '），与任务目标期号 ' . (string)$task['issue']
                        . ' 不一致；本任务不再写入，新期号由下一轮巡检自动建任务'
                    );
                }
                $payload['issue'] = (string)$task['issue'];
            }
            $draw = self::upsertDraw($task, $payload);
            Db::name('fd_collect_task')->where('id', $taskId)->update([
                'status' => self::SUCCESS, 'draw_id' => $draw['draw_id'],
                'result' => $draw['created'] ? '新开奖记录已入库' : '开奖记录已更新',
                'last_error' => null, 'next_retry_time' => 0,
                'finished_at' => time(), 'update_time' => time(),
            ]);
            self::markSourceSuccess((int)$task['lottery_id'], (string)$task['issue']);
            self::log('info', 'store', '采集成功，开奖数据已入库并关联 fd_draw', [
                'task_id' => $taskId, 'draw_id' => $draw['draw_id'],
                'lottery_code' => $task['lottery_code'], 'issue' => $task['issue'],
                'created' => $draw['created'],
            ]);
            // 与既有前台共享表联动：清缓存后下一次前台请求立刻展示最新开奖。
            // 批量补采时由批次结束后统一清一次，避免逐期清空模板编译目录。
            if (!$skipCache) {
                SiteCacheService::flush();
            }
            return true;
        } catch (\Throwable $e) {
            self::failTask($task, $attempt, $e);
            return false;
        }
    }

    /**
     * 兼容现有存储结构：按 uk(lottery_id, issue) 幂等 upsert 进既有 fd_draw，
     * 并把 lottery_code -> fd_lottery.id、task.draw_id -> fd_draw.id 的映射写回任务。
     */
    private static function upsertDraw(array $task, array $payload): array
    {
        $lotteryId = (int)$task['lottery_id'];
        if (!Db::name('fd_lottery')->where('id', $lotteryId)->value('id')) {
            throw new \RuntimeException('彩种映射失败：fd_lottery 不存在 ID ' . $lotteryId);
        }
        $digits   = (array)($payload['digits'] ?? array_map('intval', explode(',', (string)($payload['numbers'] ?? ''))));
        $digits   = array_values(array_filter($digits, 'is_numeric'));
        if (!$digits) {
            throw new \RuntimeException('开奖号码为空，拒绝入库');
        }
        $date     = (string)($payload['date'] ?? date('Y-m-d'));
        // 与后台手工录入共用 DrawService 派生口径，杜绝采集值与手填值算法漂移
        $derived = DrawService::derive(
            implode(',', array_map('intval', $digits)),
            $date,
            (string)($task['lottery_code'] ?? '')
        );
        $data = [
            'lottery_id' => $lotteryId,
            'issue'      => (string)$task['issue'],
            'numbers'    => $derived['numbers'],
            'kaiji'      => (string)($payload['kaiji'] ?? ''),
            'trial'      => (string)($payload['trial'] ?? ''),
            'prize'      => (string)($payload['prize'] ?? ''),
            'sum_value'  => $derived['sum_value'],
            'span_value' => $derived['span_value'],
            'draw_date'  => $date,
            'weekday'    => $derived['weekday'],
            'detail'     => json_encode([
                'source_url' => (string)($payload['source_url'] ?? ''),
                'collected_at' => date('Y-m-d H:i:s'),
                'trigger' => (string)($task['trigger_type'] ?? 'auto'),
            ], JSON_UNESCAPED_UNICODE),
            'status'     => 1,
            'update_time' => time(),
        ];

        Db::startTrans();
        try {
            // 事务内行锁 + 唯一键双保险：Web / 计划任务并发时同一期号只落一条记录
            $exists = Db::name('fd_draw')->where('lottery_id', $lotteryId)
                ->where('issue', (string)$task['issue'])->lock(true)->field('id,numbers')->find();
            if ($exists) {
                Db::name('fd_draw')->where('id', (int)$exists['id'])->update($data);
                $drawId  = (int)$exists['id'];
                $created = false;
            } else {
                $data['weigh']       = 0;
                $data['create_time'] = time();
                try {
                    $drawId  = (int)Db::name('fd_draw')->insertGetId($data);
                    $created = true;
                } catch (\Throwable $e) {
                    // 撞上 uk(lottery_id, issue) 说明并发的另一路已插入：重查后按更新处理
                    $raced = Db::name('fd_draw')->where('lottery_id', $lotteryId)
                        ->where('issue', (string)$task['issue'])->find();
                    if (!$raced) {
                        throw $e;
                    }
                    $patch = $data;
                    unset($patch['weigh'], $patch['create_time']);
                    Db::name('fd_draw')->where('id', (int)$raced['id'])->update($patch);
                    $drawId  = (int)$raced['id'];
                    $created = false;
                }
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
        return ['draw_id' => $drawId, 'created' => $created];
    }

    /** 异常重试：指数退避；达到上限转终止态，全过程留日志 */
    private static function failTask(array $task, int $attempt, \Throwable $e): void
    {
        $message = mb_substr($e->getMessage(), 0, 1000);
        $max     = (int)($task['max_attempt'] ?? 0) ?: max(1, CollectConfig::int('collect_retry_max'));
        $base    = max(5, CollectConfig::int('collect_retry_base'));
        $exhausted = $attempt >= $max;
        $delay   = min(7200, $base * (2 ** max(0, $attempt - 1)));
        $now     = time();
        Db::name('fd_collect_task')->where('id', (int)$task['id'])->update([
            'status'          => $exhausted ? self::ABORTED : self::RETRY,
            // trigger_type 记录任务的原始来源（auto / manual / retry），失败时不覆写
            'next_retry_time' => $exhausted ? 0 : $now + $delay,
            'last_error'      => $message,
            'result'          => $exhausted ? '重试耗尽，任务终止' : '第 ' . $attempt . ' 次失败，等待重试',
            // 仍在等待重试的任务不能标记为已结束，否则前端进度统计会失真
            'finished_at'     => $exhausted ? $now : 0,
            'update_time'     => $now,
        ]);
        $source = Db::name('fd_collect_source')->where('lottery_id', (int)$task['lottery_id'])
            ->field('id,consecutive_failures')->find();
        if ($source) {
            Db::name('fd_collect_source')->where('id', (int)$source['id'])->update([
                'last_error' => $message,
                'consecutive_failures' => (int)$source['consecutive_failures'] + 1,
                'update_time' => $now,
            ]);
        }
        self::log('error', 'retry', $exhausted ? '采集任务重试耗尽已终止' : '采集失败，已排入重试队列', [
            'task_id' => (int)$task['id'], 'attempt' => $attempt, 'max_attempt' => $max,
            'retry_in' => $exhausted ? 0 : $delay, 'error' => $message,
            'lottery_code' => $task['lottery_code'], 'issue' => $task['issue'],
        ]);
        if ($exhausted) {
            CollectAlert::fire('error', '采集任务终止',
                $task['lottery_code'] . ' 第 ' . $task['issue'] . ' 期重试耗尽：' . $message,
                ['task_id' => (int)$task['id']]);
        }
    }

    private static function markSourceSuccess(int $lotteryId, string $issue): void
    {
        // 补采的是历史期号：只能推进快照，绝不能把 last_issue 回退到旧期号
        $current = (string)Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->value('last_issue');
        $data = [
            'last_collect_time' => time(), 'last_error' => '',
            'consecutive_failures' => 0, 'update_time' => time(),
        ];
        if ($current === '' || self::compareIssue($issue, $current) > 0) {
            $data['last_issue'] = $issue;
        }
        Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->update($data);
    }

    private static function recordSourceFailure(array $source, string $message): void
    {
        $now = time();
        Db::name('fd_collect_source')->where('id', (int)$source['id'])->update([
            'last_error' => mb_substr($message, 0, 500),
            'consecutive_failures' => (int)($source['consecutive_failures'] ?? 0) + 1,
            'update_time' => $now,
        ]);
        self::log('error', 'fetch', '数据源抓取失败：' . mb_substr($message, 0, 300), [
            'lottery_code' => $source['lottery_code'],
        ]);
    }

    /** 人工重试：重置计数与退避时间，立即再跑一轮 */
    public static function retry(array $ids): array
    {
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), fn($id) => $id > 0));
        if (!$ids || !self::tablesReady()) {
            return ['reset' => 0, 'success' => 0, 'failed' => 0];
        }
        // 与巡检同口径：先把中断的 RUNNING 任务回收为 RETRY，否则人工重试也捞不到它们
        self::reapStaleRunning();
        $now = time();
        $n   = Db::name('fd_collect_task')->whereIn('id', $ids)
            ->whereIn('status', [self::PENDING, self::RETRY, self::ABORTED])
            ->update([
                'status' => self::PENDING, 'attempt' => 0, 'trigger_type' => 'retry',
                'next_retry_time' => 0, 'last_error' => null, 'result' => '',
                'finished_at' => 0, 'update_time' => $now,
            ]);
        self::log('info', 'retry', '人工重试任务', ['ids' => $ids, 'reset' => $n]);
        $success = 0;
        $failed  = 0;
        $timeout = CollectConfig::int('collect_timeout');
        foreach (Db::name('fd_collect_task')->whereIn('id', $ids)
            ->where('status', self::PENDING)->order('id', 'asc')->select()->toArray() as $task) {
            self::executeTask((int)$task['id'], null, $timeout) ? $success++ : $failed++;
        }
        return ['reset' => $n, 'success' => $success, 'failed' => $failed];
    }

    /** 日志 / 任务清理，避免长期运行后表膨胀 */
    public static function clean(int $days = 0): array
    {
        if (!self::tablesReady()) {
            return ['logs' => 0, 'tasks' => 0];
        }
        $days = $days > 0 ? min(365, max(1, $days)) : max(1, CollectConfig::int('collect_log_keep_days'));
        $cut  = time() - $days * 86400;
        $logs = Db::name('fd_collect_log')->where('create_time', '<', $cut)->delete();
        // 成功与终止任务都属于终态，一并清理，避免失败任务的堆积拖慢分页查询
        $tasks = Db::name('fd_collect_task')->whereIn('status', [self::SUCCESS, self::ABORTED])
            ->where('create_time', '<', $cut)->delete();
        self::log('info', 'clean', '采集日志清理完成', ['days' => $days, 'logs' => $logs, 'tasks' => $tasks]);
        return ['logs' => $logs, 'tasks' => $tasks];
    }

    /** @var bool|null biz_type 列是否存在（迁移未执行时安全降级） */
    private static ?bool $hasBizType = null;

    /** 结构化日志（写入失败不能影响采集主流程） */
    public static function log(string $level, string $action, string $message, array $context = [], string $bizType = 'draw'): void
    {
        if (!self::tablesReady()) {
            return;
        }
        if (self::$hasBizType === null) {
            try {
                Db::name('fd_collect_log')->field('biz_type')->limit(1)->select();
                self::$hasBizType = true;
            } catch (\Throwable) {
                self::$hasBizType = false;
            }
        }
        try {
            $row = [
                'task_id'      => (int)($context['task_id'] ?? 0),
                'lottery_id'   => (int)($context['lottery_id'] ?? 0),
                'lottery_code' => (string)($context['lottery_code'] ?? ''),
                'issue'        => (string)($context['issue'] ?? ''),
                'level'        => in_array($level, ['info', 'warn', 'error'], true) ? $level : 'info',
                'action'       => mb_substr($action, 0, 40),
                'message'      => mb_substr($message, 0, 1000),
                'context'      => json_encode($context, JSON_UNESCAPED_UNICODE),
                'weigh'        => 0,
                'status'       => 1,
                'create_time'  => time(),
                'update_time'  => time(),
            ];
            if (self::$hasBizType) {
                $row['biz_type'] = in_array($bizType, ['draw', 'article'], true) ? $bizType : 'draw';
            }
            Db::name('fd_collect_log')->insert($row);
        } catch (\Throwable $e) {
            // 日志表写入失败必须可观测：落到 runtime 日志，便于宝塔环境排障
            \think\facade\Log::warning('[fd.collect] 采集日志写入失败：' . $e->getMessage());
        }
    }

    /** 后台总览：开关状态、任务统计、彩种状态、最近任务/日志 */
    public static function overview(): array
    {
        $config = CollectConfig::all();
        $data = [
            'config'       => $config,
            'titles'       => CollectConfig::TITLES,
            'defaults'     => CollectConfig::DEFAULTS,
            'enabled'      => CollectConfig::enabled(),
            'mode'         => $config['collect_mode'],
            'tables_ready' => self::tablesReady(),
            'now'          => date('Y-m-d H:i:s'),
            'next_run_at'  => self::nextRunAt(),
            'sources'      => self::sources(),
            'counts'       => self::counts(),
            'recent_tasks' => self::tasks([], 10)['list'],
            'recent_logs'  => self::logs([], 20)['list'],
        ];
        return $data;
    }

    /** 轻量实时状态（后台 5s 轮询，避免每次拉全量数据） */
    public static function status(): array
    {
        $counts = self::counts();
        return [
            'enabled'     => CollectConfig::enabled(),
            'mode'        => CollectConfig::get('collect_mode'),
            'now'         => date('Y-m-d H:i:s'),
            'next_run_at' => self::nextRunAt(),
            'counts'      => $counts,
            'last_task'   => self::tasks([], 1)['list'][0] ?? null,
            'last_logs'   => self::logs([], 8)['list'],
            'sources'     => array_map(fn($s) => [
                'lottery_code' => $s['lottery_code'], 'lottery_name' => $s['lottery_name'],
                'enabled' => (int)$s['enabled'], 'url_count' => $s['url_count'],
                'last_issue' => $s['last_issue'] ?? '', 'local_issue' => $s['local_issue'],
                'last_error' => $s['last_error'], 'last_collect_text' => $s['last_collect_text'],
            ], self::sources()),
        ];
    }

    public static function nextRunAt(): string
    {
        // 总开关关闭时返回空串，后台据此显示「已暂停」而不是一个永远不会执行的时间
        if (!CollectConfig::enabled()) {
            return '';
        }
        // cron 模式无前台懒调度：LAZY_TICK_KEY 长期为 0，显示 now 会误导为「即将巡检」
        if (!CollectConfig::lazyEnabled()) {
            return '';
        }
        try {
            $last = (int)Cache::get(self::LAZY_TICK_KEY, 0);
        } catch (\Throwable) {
            $last = 0;
        }
        $interval = max(30, CollectConfig::int('collect_interval'));
        return date('Y-m-d H:i:s', $last > 0 ? $last + $interval : time());
    }

    private static function counts(): array
    {
        if (!self::tablesReady()) {
            return [
                'sources' => 0, 'sources_on' => 0, 'tasks' => 0, 'success' => 0,
                'retry' => 0, 'aborted' => 0, 'running' => 0, 'today' => 0,
                'logs' => 0, 'errors' => 0, 'draws' => (int)Db::name('fd_draw')->count(),
            ];
        }
        $today = strtotime('today');
        return [
            'sources'    => (int)Db::name('fd_collect_source')->count(),
            'sources_on' => (int)Db::name('fd_collect_source')->where('enabled', 1)->where('status', 1)->count(),
            'tasks'      => (int)Db::name('fd_collect_task')->count(),
            'success'    => (int)Db::name('fd_collect_task')->where('status', self::SUCCESS)->count(),
            'retry'      => (int)Db::name('fd_collect_task')->where('status', self::RETRY)->count(),
            'aborted'    => (int)Db::name('fd_collect_task')->where('status', self::ABORTED)->count(),
            'running'    => (int)Db::name('fd_collect_task')->where('status', self::RUNNING)->count(),
            'today'      => (int)Db::name('fd_collect_task')->where('create_time', '>=', $today)->count(),
            'logs'       => (int)Db::name('fd_collect_log')->count(),
            'errors'     => (int)Db::name('fd_collect_log')->where('level', 'error')->count(),
            'draws'      => (int)Db::name('fd_draw')->count(),
        ];
    }

    /** 任务列表（白名单筛选 + 分页，供后台表格） */
    public static function tasks(array $filter = [], int $limit = 20): array
    {
        return self::page('fd_collect_task', $filter, $limit, ['status', 'lottery_code', 'trigger_type'], ['issue']);
    }

    /** 日志列表（白名单筛选 + 分页） */
    public static function logs(array $filter = [], int $limit = 20): array
    {
        return self::page('fd_collect_log', $filter, $limit,
            ['level', 'lottery_code', 'action', 'task_id', 'biz_type'], ['issue', 'message']);
    }

    private static function page(string $table, array $filter, int $limit, array $exact, array $like): array
    {
        if (!self::tablesReady()) {
            return ['list' => [], 'total' => 0, 'page' => 1, 'limit' => $limit];
        }
        $page  = max(1, (int)($filter['page'] ?? 1));
        $limit = max(1, min(100, $limit));
        $where = [];
        foreach ($exact as $field) {
            $value = trim((string)($filter[$field] ?? ''));
            if ($value !== '') {
                $where[$field] = $value;
            }
        }
        $likes = [];
        foreach ($like as $field) {
            $value = trim((string)($filter[$field] ?? ''));
            if ($value !== '') {
                $likes[$field] = $value;
            }
        }
        $build = function () use ($table, $where, $likes) {
            $query = Db::name($table)->where($where);
            foreach ($likes as $field => $value) {
                $query->whereLike($field, '%' . $value . '%');
            }
            return $query;
        };
        $total = $build()->count();
        $list  = $build()->order('id', 'desc')->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            if ($table === 'fd_collect_task') {
                $row['status_text'] = self::STATUS_TEXT[(int)($row['status'] ?? 0)] ?? '未知';
            }
            $row['time_text'] = !empty($row['create_time']) ? date('Y-m-d H:i:s', (int)$row['create_time']) : '';
        }
        return ['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }
}
