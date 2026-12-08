<?php
declare(strict_types=1);

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use app\admin\service\fd\ArticleCollectService;
use app\admin\service\fd\CollectConfig;
use app\admin\service\fd\CollectGapService;
use app\admin\service\fd\CollectService;
use app\admin\service\fd\MachineNoService;
use app\admin\service\fd\ServerHealth;

/**
 * 自动采集计划任务入口
 *
 * 生产推荐：宝塔计划任务 / crontab 每分钟执行一次
 *   php think fd:collect
 * 系统会按各彩种开奖时刻自动判到期，只有「开奖结果公布后」且出现新期号才真正入库。
 * 未配置计划任务也没关系：前台 SiteInit 的懒调度会零配置自动触发（受节流与总开关约束）。
 *
 * 常用：
 *   php think fd:collect --init                 初始化配置项与彩种采集源
 *   php think fd:collect --force --lottery=3d   忽略开奖时刻，补采指定彩种
 *   php think fd:collect --dry-run              只探测不写库
 */
class FdCollect extends Command
{
    protected function configure(): void
    {
        $this->setName('fd:collect')
            ->addOption('init', null, Option::VALUE_NONE, '幂等初始化采集配置与彩种源')
            ->addOption('lottery', null, Option::VALUE_OPTIONAL, '只处理指定彩种代码，如 3d')
            ->addOption('force', null, Option::VALUE_NONE, '忽略开奖时刻限制，立即巡检')
            ->addOption('dry-run', null, Option::VALUE_NONE, '只探测新开奖，不建任务不入库')
            ->addOption('limit', null, Option::VALUE_OPTIONAL, '本轮最多处理的任务数', 20)
            ->addOption('health', null, Option::VALUE_NONE, '只检测服务器运行状态并退出')
            ->addOption('gap-scan', null, Option::VALUE_NONE, '只比对本地与数据源时间范围，输出遗漏区间')
            ->addOption('backfill', null, Option::VALUE_NONE, '仅推进遗漏补采批次（断点续传）')
            ->addOption('article', null, Option::VALUE_NONE, '执行文章采集')
            ->addOption('article-source', null, Option::VALUE_OPTIONAL, '只采集指定文章采集源 ID')
            ->addOption('machine', null, Option::VALUE_NONE, '补采开机号/试机号（cz89 五个站点），合并入开奖记录')
            ->addOption('type', null, Option::VALUE_OPTIONAL, '开机号补采类型：kaiji / trial')
            ->setDescription('福多多内容站 · 开奖结果自动采集 / 完整性补采 / 文章采集 / 开机号补采');
    }

    protected function execute(Input $input, Output $output): int
    {
        // CLI 不会走后台 Api::set_timezone()：显式对齐站点时区，
        // 否则宝塔 PHP 的 UTC 与前台 Asia/Shanghai 会把「今天开奖」判错一天。
        $timezone = (string)config('app.default_timezone');
        if ($timezone !== '' && in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            date_default_timezone_set($timezone);
        }

        if ($input->getOption('init')) {
            $result = CollectService::installDefaults();
            $output->writeln('<info>[init]</info> ' . json_encode($result, JSON_UNESCAPED_UNICODE));
            $output->writeln('<info>[init]</info> 文章采集表：' . (ArticleCollectService::tablesReady() ? '已就绪' : '未安装'));
        }

        // 宝塔计划任务可在真正采集前先跑一次 --health：超阈值时脚本应主动跳过本轮
        if ($input->getOption('health')) {
            $health = ServerHealth::status();
            $output->writeln('<info>[health]</info> ' . json_encode($health, JSON_UNESCAPED_UNICODE));
            return $health['ok'] ? 0 : 2;
        }

        // 只比对不写库：便于宝塔日志里直接看到本地 / 数据源时间范围与遗漏期号
        if ($input->getOption('gap-scan')) {
            if (!CollectGapService::tablesReady()) {
                $output->writeln('<comment>补采表未就绪，请先执行 php think migrate:run</comment>');
                return 0;
            }
            $code = (string)($input->getOption('lottery') ?? '');
            $lotteryId = $code !== '' ? (int)\think\facade\Db::name('fd_lottery')->where('code', $code)->value('id') : 0;
            $rows = CollectGapService::analyze($lotteryId);
            foreach ($rows as &$row) {
                unset($row['_missing']);
            }
            $output->writeln('<info>[gap]</info> ' . json_encode($rows, JSON_UNESCAPED_UNICODE));
            return 0;
        }

        if ($input->getOption('article')) {
            if (!ArticleCollectService::tablesReady()) {
                $output->writeln('<comment>文章采集表未就绪，请先执行 php think migrate:run</comment>');
                return 0;
            }
            $result = ArticleCollectService::run(
                (int)($input->getOption('article-source') ?? 0),
                max(1, min(5000, (int)$input->getOption('limit'))),
                true
            );
            $output->writeln('<info>[article]</info> ' . json_encode($result, JSON_UNESCAPED_UNICODE));
            return (int)($result['failed'] ?? 0) > 0 ? 1 : 0;
        }

        if ($input->getOption('backfill')) {
            if (!CollectGapService::tablesReady()) {
                $output->writeln('<comment>补采表未就绪，请先执行 php think migrate:run</comment>');
                return 0;
            }
            $result = CollectGapService::process(
                max(1, min(200, (int)$input->getOption('limit'))),
                55,
                (string)($input->getOption('lottery') ?? ''),
                true
            );
            $output->writeln('<info>[backfill]</info> ' . json_encode($result, JSON_UNESCAPED_UNICODE));
            return (int)($result['failed'] ?? 0) > 0 ? 1 : 0;
        }

        // 开机号/试机号补采：缺省全部 5 个 cz89 站点，--lottery=3d / --type=trial 可筛选
        if ($input->getOption('machine')) {
            $tasks = MachineNoService::tasks(
                strtolower(trim((string)($input->getOption('lottery') ?? ''))),
                strtolower(trim((string)($input->getOption('type') ?? ''))) ?: null
            );
            foreach ($tasks as $task) {
                $result = MachineNoService::backfill(
                    $task['code'],
                    $task['type'],
                    0,
                    max(1, min(200, (int)$input->getOption('limit') ?: 60))
                );
                $output->writeln('<info>[machine]</info> ' . json_encode($result, JSON_UNESCAPED_UNICODE));
            }
            return 0;
        }

        if (!CollectService::tablesReady()) {
            $output->writeln('<comment>采集表未就绪，请先执行 php think migrate:run</comment>');
            return 0;
        }
        if (!CollectConfig::enabled()) {
            $output->writeln('<comment>自动采集总开关已关闭（collect_enabled=0），本轮跳过</comment>');
            return 0;
        }

        // tickSafely 内部 flock：每分钟计划任务与前台懒调度 / 手动触发互斥，避免重复采集
        $result = CollectService::tickSafely([
            'force'   => (bool)$input->getOption('force'),
            'lottery' => (string)($input->getOption('lottery') ?? ''),
            'budget'  => max(1, min(100, (int)$input->getOption('limit'))),
            'dry_run' => (bool)$input->getOption('dry-run'),
        ]);
        if (!empty($result['skipped_locked'])) {
            $output->writeln('<comment>[skip]</comment> 已有采集任务正在运行，本轮跳过');
            return 0;
        }
        $output->writeln('<info>[tick]</info> ' . json_encode($result, JSON_UNESCAPED_UNICODE));
        try {
            $status = CollectService::status();
            $output->writeln('<info>[state]</info> 成功=' . $status['counts']['success']
                . ' 待重试=' . $status['counts']['retry']
                . ' 终止=' . $status['counts']['aborted']
                . ' 开奖记录=' . $status['counts']['draws']);
        } catch (\Throwable $e) {
            $output->writeln('<error>[state]</error> 状态读取失败：' . $e->getMessage());
        }
        // 非零退出码便于宝塔计划任务的失败告警；单源瞬时失败由重试队列自行收敛
        return (int)($result['failed'] ?? 0) > 0 ? 1 : 0;
    }
}
