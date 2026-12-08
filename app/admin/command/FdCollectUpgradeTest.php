<?php
declare(strict_types=1);

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\facade\Db;
use app\admin\service\fd\ArticleCollectService;
use app\admin\service\fd\CollectConfig;
use app\admin\service\fd\CollectGapService;
use app\admin\service\fd\CollectService;
use app\admin\service\fd\MenuService;
use app\admin\service\fd\ServerHealth;
use app\admin\service\fd\SourceFetcher;

/**
 * 2026-11-17 自动采集升级全流程自检
 *
 * php think fd:collect-upgrade-test
 * 覆盖：历史解析 / 遗漏定位 / 批次断点续传 / 幂等 / 资源守护 / 规则配置 /
 *      文章抓取解析入库与去重 / 业务日志分流 / 权限与宝塔脚本静态契约。
 * 测试数据以 9901xxxx + FDTEST_ 前缀隔离，执行完毕精确还原，不污染线上数据。
 */
class FdCollectUpgradeTest extends Command
{
    private Output $out;
    private int $pass = 0;
    private int $fail = 0;

    private int $lotteryId = 0;
    private array $issues = ['99010001', '99010002', '99010003'];
    private array $cfgBackup = [];
    private array $sourceBackup = [];
    private int $articleSourceId = 0;
    private array $articleIds = [];

    protected function configure(): void
    {
        $this->setName('fd:collect-upgrade-test')
            ->setDescription('福多多内容站 · 自动采集升级全流程自检（补漏 / 宝塔 / 文章采集）');
    }

    protected function execute(Input $input, Output $output): int
    {
        $this->out = $output;
        $output->writeln('-- U 自动采集升级（2026-11-17） --');
        if (!CollectService::tablesReady() || !CollectGapService::tablesReady()
            || !ArticleCollectService::tablesReady()) {
            $output->writeln('<error>采集相关表未就绪，请先执行 php think migrate:run</error>');
            return 1;
        }
        $this->lotteryId = (int)Db::name('fd_lottery')->where('code', '3d')->value('id');
        if ($this->lotteryId <= 0) {
            $output->writeln('<error>缺少 3d 彩种</error>');
            return 1;
        }
        $this->setup();
        try {
            $this->cases();
        } finally {
            $this->teardown();
        }
        $output->writeln(sprintf('==== U PASS=%d FAIL=%d ====', $this->pass, $this->fail));
        return $this->fail > 0 ? 1 : 0;
    }

    private function check(string $id, string $title, callable $fn): void
    {
        try {
            $result = $fn();
            if ($result === true) {
                $this->pass++;
                $this->out->writeln("  PASS U{$id} {$title}");
                return;
            }
            $detail = is_array($result) ? json_encode($result, JSON_UNESCAPED_UNICODE) : (string)$result;
            $this->fail++;
            $this->out->writeln("  FAIL U{$id} {$title} :: {$detail}");
        } catch (\Throwable $e) {
            $this->fail++;
            $this->out->writeln("  FAIL U{$id} {$title} :: EXCEPTION " . $e->getMessage());
        }
    }

    private function setup(): void
    {
        $cfgKeys = ['collect_gap_enabled', 'collect_article_enabled', 'collect_timeout', 'collect_cpu_max'];
        foreach ($cfgKeys as $key) {
            $this->cfgBackup[$key] = (string)Db::name('fd_setting')->where('name', $key)->value('value');
        }
        Db::name('fd_setting')->where('name', 'collect_gap_enabled')->update(['value' => '1']);
        Db::name('fd_setting')->where('name', 'collect_article_enabled')->update(['value' => '1']);
        $this->sourceBackup = Db::name('fd_collect_source')->where('lottery_id', $this->lotteryId)
            ->field('last_issue,last_collect_time,consecutive_failures,enabled,status')->find() ?: [];
        $this->cleanup();
    }

    private function teardown(): void
    {
        SourceFetcher::setHistoryFetcher(null);
        SourceFetcher::setFetcher(null);
        ArticleCollectService::setFetcher(null);
        foreach ($this->cfgBackup as $key => $value) {
            Db::name('fd_setting')->where('name', $key)->update(['value' => $value]);
        }
        if ($this->sourceBackup) {
            Db::name('fd_collect_source')->where('lottery_id', $this->lotteryId)->update($this->sourceBackup);
        }
        $this->cleanup();
    }

    private function cleanup(): void
    {
        Db::name('fd_draw')->where('lottery_id', $this->lotteryId)->whereIn('issue', $this->issues)->delete();
        Db::name('fd_collect_task')->where('lottery_id', $this->lotteryId)->whereIn('issue', $this->issues)->delete();
        Db::name('fd_collect_backfill')->where('lottery_id', $this->lotteryId)
            ->whereIn('range_start', $this->issues)->delete();
        Db::name('fd_collect_log')->whereLike('message', 'FDTEST%')->delete();
        if ($this->articleSourceId > 0) {
            Db::name('fd_collect_article_task')->where('source_id', $this->articleSourceId)->delete();
        }
        Db::name('fd_collect_article_source')->where('name', 'FDTEST_SOURCE')->delete();
        if ($this->articleIds) {
            Db::name('fd_article')->whereIn('id', $this->articleIds)->delete();
        }
    }

    /** 历史数据源桩：3 期，号码固定（与 collect 测试无关，纯本地内存） */
    private function historyRows(): array
    {
        return [
            '99010001' => ['issue' => '99010001', 'numbers' => '1,2,3', 'date' => '2026-11-08'],
            '99010002' => ['issue' => '99010002', 'numbers' => '4,5,6', 'date' => '2026-11-09'],
            '99010003' => ['issue' => '99010003', 'numbers' => '7,8,9', 'date' => '2026-11-10'],
        ];
    }

    private function stubHistory(): void
    {
        $rows = $this->historyRows();
        SourceFetcher::setHistoryFetcher(function () use ($rows) {
            return $rows;
        });
    }

    private function cases(): void
    {
        $root = root_path();

        $this->check('1', '升级表 / 配置 / 权限节点已安装', function () {
            foreach (['collect_gap_enabled', 'collect_bt_guard', 'collect_article_enabled', 'collect_alert_webhook'] as $key) {
                if (!array_key_exists($key, CollectConfig::DEFAULTS)) {
                    return ['missing_config' => $key];
                }
            }
            $need = ['gapanalyze', 'gapstart', 'gappause', 'gapresume', 'gapstatus', 'gaprun', 'health',
                     'articlesources', 'savearticlesources', 'articletoggle', 'articlerun',
                     'articletasks', 'articletest'];
            $actions = MenuService::actionsFor('collect');
            foreach ($need as $action) {
                if (!in_array($action, $actions, true)) {
                    return ['missing_action' => $action];
                }
            }
            $missing = MenuService::missingNodes();
            return $missing === [] ? true : ['missing_nodes' => $missing];
        });

        $this->check('2', '历史列表 HTML 解析出 3 期且球号正确', function () {
            $html = '<table>';
            foreach ($this->historyRows() as $issue => $row) {
                $html .= '<tr data-period="' . $issue . '"><td>第 ' . $issue . ' 期</td><td>'
                    . implode('', array_map(fn($n) => '<span class="ball">' . $n . '</span>', explode(',', $row['numbers'])))
                    . '</td><td>' . $row['date'] . '</td></tr>';
            }
            $html .= '</table>';
            $rows = SourceFetcher::parseHistory($html, '3d', 'https://example.com/history');
            return (count($rows) === 3 && ($rows['99010002']['numbers'] ?? '') === '4,5,6')
                ? true : ['rows' => $rows];
        });

        $this->check('3', '本地与数据源时间范围比对，精确定位遗漏期号', function () {
            Db::name('fd_draw')->insert([
                'lottery_id' => $this->lotteryId, 'issue' => '99010001', 'numbers' => '1,2,3',
                'draw_date' => '2026-11-08', 'status' => 1, 'create_time' => time(), 'update_time' => time(),
            ]);
            $this->stubHistory();
            $analysis = CollectGapService::analyze($this->lotteryId, 10);
            $row = $analysis[0] ?? [];
            return ((int)($row['missing_count'] ?? -1) === 2
                && in_array('99010002', $row['missing_preview'] ?? [], true)
                && in_array('99010003', $row['missing_preview'] ?? [], true)
                && ($row['remote_mode'] ?? '') === 'list')
                ? true : ['analysis' => $row];
        });

        $this->check('4', '补采批次幂等创建，同彩种不重复建批次', function () {
            $first = CollectGapService::start($this->lotteryId, 10, true);
            $again = CollectGapService::start($this->lotteryId, 10, true);
            $batch = Db::name('fd_collect_backfill')->where('lottery_id', $this->lotteryId)
                ->whereIn('range_start', $this->issues)->order('id', 'desc')->find();
            return (($first['created'] ?? 0) === 1 && ($again['created'] ?? 0) === 0
                && ($again['skipped'] ?? 0) >= 1 && (int)($batch['expected_total'] ?? 0) === 2
                && (int)($batch['cursor'] ?? -1) === 0)
                ? true : ['first' => $first, 'again' => $again, 'batch' => $batch];
        });

        $this->check('5', '断点续传：先处理 1 期，再从游标续传到完成', function () {
            $one = CollectGapService::process(1, 20, '', true);
            $mid = Db::name('fd_collect_backfill')->where('lottery_id', $this->lotteryId)
                ->whereIn('range_start', $this->issues)->order('id', 'desc')->find();
            if ((int)($mid['cursor'] ?? -1) !== 1 || (int)($mid['status'] ?? -1) !== CollectGapService::RUNNING) {
                return ['stage1' => $one, 'batch' => $mid];
            }
            $rest = CollectGapService::process(10, 20, '', true);
            $end = Db::name('fd_collect_backfill')->where('id', (int)$mid['id'])->find();
            $draws = (int)Db::name('fd_draw')->where('lottery_id', $this->lotteryId)
                ->whereIn('issue', $this->issues)->count();
            $tasks = (int)Db::name('fd_collect_task')->where('lottery_id', $this->lotteryId)
                ->whereIn('issue', $this->issues)->where('trigger_type', 'backfill')->count();
            return ($draws === 3 && $tasks === 2 && (int)$end['cursor'] === 2
                && (int)$end['status'] === CollectGapService::DONE && ($one['processed'] ?? 0) === 1
                && ($rest['processed'] ?? 0) === 1 && ($rest['done'] ?? 0) === 1)
                ? true : ['rest' => $rest, 'end' => $end, 'draws' => $draws, 'tasks' => $tasks];
        });

        $this->check('6', '补采不重复入库：再跑一轮不新增开奖记录', function () {
            $before = (int)Db::name('fd_draw')->where('lottery_id', $this->lotteryId)
                ->whereIn('issue', $this->issues)->count();
            CollectGapService::start($this->lotteryId, 10, true);
            CollectGapService::process(10, 20, '', true);
            $after = (int)Db::name('fd_draw')->where('lottery_id', $this->lotteryId)
                ->whereIn('issue', $this->issues)->count();
            return ($before === 3 && $after === 3) ? true : ['before' => $before, 'after' => $after];
        });

        $this->check('7', '资源守护结构完整且配置校验拒绝非法阈值', function () {
            $health = ServerHealth::check();
            foreach (['ok', 'reason', 'metrics'] as $key) {
                if (!array_key_exists($key, $health)) {
                    return ['missing' => $key];
                }
            }
            $rejected = false;
            try {
                CollectConfig::save(['collect_cpu_max' => 'not-a-number']);
            } catch (\InvalidArgumentException) {
                $rejected = true;
            }
            return $rejected ? true : ['health' => $health];
        });

        $this->check('8', '文章采集源保存 / 规则 JSON / 启停控制', function () {
            $n = ArticleCollectService::saveSources([[
                'name' => 'FDTEST_SOURCE', 'list_url' => 'https://example.com/news',
                'rule' => ['title_pattern' => '/<h3>(.*?)<\/h3>/is'],
                'publish_mode' => 'draft', 'enabled' => 1,
            ]]);
            $row = Db::name('fd_collect_article_source')->where('name', 'FDTEST_SOURCE')->find();
            $this->articleSourceId = (int)($row['id'] ?? 0);
            if ($n !== 1 || $this->articleSourceId <= 0) {
                return ['saved' => $n, 'row' => $row];
            }
            $rule = json_decode((string)$row['rule'], true);
            if (!is_array($rule) || !isset($rule['title_pattern']) || !isset($rule['list_pattern'])) {
                return ['rule' => $rule];
            }
            ArticleCollectService::toggle($this->articleSourceId, 0);
            $off = (int)Db::name('fd_collect_article_source')->where('id', $this->articleSourceId)->value('enabled');
            ArticleCollectService::toggle($this->articleSourceId, 1);
            $on = (int)Db::name('fd_collect_article_source')->where('id', $this->articleSourceId)->value('enabled');
            return ($off === 0 && $on === 1) ? true : ['off' => $off, 'on' => $on];
        });

        $this->check('9', '文章列表与正文解析（去脚本 / 绝对链接）', function () {
            $html = '<ul><li class="item"><h3>测试文章一</h3><a href="/a/1.html">详情</a>'
                . '<p class="desc">摘要一</p></li><li class="item"><h3>测试文章二</h3>'
                . '<a href="https://example.com/a/2.html">详情</a></li></ul>';
            $rows = ArticleCollectService::parseList($html, ArticleCollectService::DEFAULT_RULE, 'https://example.com/news');
            if (count($rows) !== 2 || $rows[0]['title'] !== '测试文章一'
                || $rows[0]['url'] !== 'https://example.com/a/1.html') {
                return ['rows' => $rows];
            }
            $detail = ArticleCollectService::parseDetail(
                '<div class="content"><p>正文内容测试</p><script>alert(1)</script></div>',
                ArticleCollectService::DEFAULT_RULE
            );
            if (!str_contains($detail, '正文内容测试') || str_contains($detail, 'alert(1)')) {
                return ['detail' => $detail];
            }
            $preview = ArticleCollectService::preview($this->articleSourceId, $html);
            return count($preview) === 2 ? true : ['preview' => $preview];
        });

        $this->check('10', '文章采集入库 + 二次运行幂等去重', function () {
            $listHtml = '<ul><li class="item"><h3>FDTEST_文章甲</h3><a href="https://example.com/fdtest/a.html">详情</a>'
                . '<p class="desc">摘要甲</p></li><li class="item"><h3>FDTEST_文章乙</h3>'
                . '<a href="https://example.com/fdtest/b.html">详情</a></li></ul>';
            $detailHtml = '<div class="content"><p>FDTEST 正文内容足够长以通过校验。</p></div>';
            ArticleCollectService::setFetcher(function ($source, $url, $kind) use ($listHtml, $detailHtml) {
                return $kind === 'list' ? $listHtml : $detailHtml;
            });
            $first = ArticleCollectService::run($this->articleSourceId, 5, true);
            $ids = Db::name('fd_article')->whereLike('title', 'FDTEST_%')->column('id');
            $this->articleIds = array_map('intval', $ids);
            $sample = Db::name('fd_article')->whereIn('id', $this->articleIds ?: [0])->find();
            if (($first['created'] ?? 0) !== 2 || count($this->articleIds) !== 2
                || !str_contains((string)($sample['content'] ?? ''), 'FDTEST 正文内容')) {
                return ['first' => $first, 'ids' => $this->articleIds, 'sample' => $sample];
            }
            $second = ArticleCollectService::run($this->articleSourceId, 5, true);
            $after = (int)Db::name('fd_article')->whereLike('title', 'FDTEST_%')->count();
            return (($second['created'] ?? -1) === 0 && $after === 2)
                ? true : ['second' => $second, 'after' => $after];
        });

        $this->check('11', '文章日志独立分流（biz_type=article）且可筛选', function () {
            CollectService::log('info', 'article', 'FDTEST_LOG_CHECK', [], 'article');
            $row = Db::name('fd_collect_log')->where('message', 'FDTEST_LOG_CHECK')
                ->where('biz_type', 'article')->find();
            $page = CollectService::logs(['biz_type' => 'article'], 5);
            $tasks = ArticleCollectService::tasks(['source_id' => $this->articleSourceId], 5);
            return ($row && ($page['total'] ?? 0) >= 1 && ($tasks['total'] ?? 0) >= 2)
                ? true : ['row' => $row, 'page' => $page, 'tasks' => $tasks];
        });

        $this->check('12', '3d345.com 彩种编码映射：p5→pl5 / qxc→7xc / qlc→7lc 且库内已修正', function () {
            $expect = ['p3' => 'pl3', 'p5' => 'pl5', 'qxc' => '7xc', 'qlc' => '7lc'];
            foreach ($expect as $internal => $public) {
                if (SourceFetcher::collectionCode($internal) !== $public) {
                    return ['map' => $internal];
                }
                // 历史种子写法也必须被运行时纠正（含默认模板同 Code 展开）
                $urls = SourceFetcher::urls([
                    'lottery_code' => $internal,
                    'source_url'   => 'https://www.3d345.com/lotteries/' . $internal . '/detail',
                ]);
                if (!in_array('https://www.3d345.com/lotteries/' . $public . '/detail', $urls, true)) {
                    return ['urls' => $urls, 'code' => $internal];
                }
            }
            $rows = Db::name('fd_collect_source')->whereIn('lottery_code', ['p5', 'qxc', 'qlc'])->select()->toArray();
            if (count($rows) !== 3) {
                return ['rows' => count($rows)];
            }
            foreach ($rows as $row) {
                if (preg_match('#/lotteries/(p5|qxc|qlc)/detail#i', (string)$row['source_url'])
                    || (int)$row['consecutive_failures'] !== 0) {
                    return ['stale' => $row['lottery_code'], 'url' => $row['source_url']];
                }
            }
            return true;
        });

        $this->check('13', '后端动作 / 前端面板 / 宝塔脚本静态契约齐备', function () use ($root) {
            foreach (['gapAnalyze', 'gapStart', 'gapPause', 'gapResume', 'gapStatus', 'gapRun', 'health',
                      'articleSources', 'saveArticleSources', 'articleToggle', 'articleRun',
                      'articleTasks', 'articleTest'] as $method) {
                if (!method_exists(\app\admin\controller\fd\Collect::class, $method)) {
                    return ['missing_method' => $method];
                }
            }
            $vue = (string)file_get_contents($root . '/web/src/views/backend/fd/collect/index.vue');
            foreach (['数据完整性与遗漏补采', '文章采集（采集源', '服务器运行状态与异常告警', 'biz_type'] as $token) {
                if (!str_contains($vue, $token)) {
                    return ['vue_missing' => $token];
                }
            }
            $sh = (string)file_get_contents($root . '/tools/bt_fd_collect.sh');
            foreach (['flock -n', 'nice -n', 'timeout', '--health', 'chmod ug+rwx', 'TZ='] as $token) {
                if (!str_contains($sh, $token)) {
                    return ['shell_missing' => $token];
                }
            }
            return true;
        });
    }
}
