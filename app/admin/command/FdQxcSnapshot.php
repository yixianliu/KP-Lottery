<?php
declare(strict_types=1);

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\facade\Db;

/**
 * 七星彩走势图新期自动补快照。
 *
 * 数据链路：fd:collect 采集开奖入库 -> 本命令检测 qxc 新期 -> 调用
 * tools/refresh_qxc_snapshot_latest.py 把参考站新期逐格真值写入本地快照。
 * 页面渲染全程只读本地快照，零外网。
 *
 * 计划任务（开奖后每 10 分钟一次即可，脚本自身幂等）：
 *   * * * * * php /path/FC_Patterns/think fd:qxc-snapshot >/dev/null 2>&1
 *
 * 常用：
 *   php think fd:qxc-snapshot                     自动检测并补齐
 *   php think fd:qxc-snapshot --dry-run           只检测不写入
 *   php think fd:qxc-snapshot --issue=2026140     指定期号
 *   php think fd:qxc-snapshot --force             覆盖已存在的新期行
 *   php think fd:qxc-snapshot --workers=6         并发抓取数
 */
class FdQxcSnapshot extends Command
{
    private const SNAPSHOT_DIR = 'app/front/service/qxc_snapshot';

    protected function configure(): void
    {
        $this->setName('fd:qxc-snapshot')
            ->addOption('issue', null, Option::VALUE_OPTIONAL, '指定要补齐的期号，缺省自动取开奖库最新期')
            ->addOption('dry-run', null, Option::VALUE_NONE, '只检测不写入')
            ->addOption('force', null, Option::VALUE_NONE, '覆盖已写入的期行')
            ->addOption('workers', null, Option::VALUE_OPTIONAL, '并发抓取数', 6)
            ->addOption('python', null, Option::VALUE_OPTIONAL, 'python 可执行文件', 'python')
            ->addOption('keys', null, Option::VALUE_OPTIONAL, '只补指定子版块 key（逗号分隔，调试用）')
            ->setDescription('福多多内容站 · 七星彩新期逐格真值自动补快照');
    }

    protected function execute(Input $input, Output $output): int
    {
        $timezone = (string)config('app.default_timezone');
        if ($timezone !== '' && in_array($timezone, \DateTimeZone::listIdentifiers(), true)) {
            date_default_timezone_set($timezone);
        }

        // app/admin/command -> 项目根需要向上三级
        $root = dirname(__DIR__, 3);
        $snapshotDir = $root . '/' . self::SNAPSHOT_DIR;
        if (!is_dir($snapshotDir)) {
            $output->writeln('<error>快照目录不存在：' . $snapshotDir . '</error>');
            return 2;
        }

        $issue = (string)$input->getOption('issue');
        if ($issue === '') {
            $issue = (string)Db::name('fd_draw')->where('lottery_id', 5)->max('issue');
        }
        if (!preg_match('/^20\d{5}$/', $issue)) {
            $output->writeln('<error>非法期号：' . $issue . '</error>');
            return 2;
        }

        // hzkd/kdhz 条件页在参考站本身不列新期，必须以「非条件页全部覆盖」为幂等判据；
        // 只看代表页会在部分写入失败时误判完成。
        $total = 0;
        $conditional = 0;
        $covered = 0;
        $coveredNormal = 0;
        foreach (glob($snapshotDir . '/*.json') ?: [] as $file) {
            $data = json_decode((string)file_get_contents($file), true);
            if (!is_array($data)) { continue; }
            $total++;
            $isConditional = str_contains(basename($file), 'hzkd') || str_contains(basename($file), 'kdhz');
            if ($isConditional) { $conditional++; }
            if (isset($data['rows'][$issue])) {
                $covered++;
                if (!$isConditional) { $coveredNormal++; }
            }
        }
        $expected = $total - $conditional;
        $output->writeln(sprintf(
            '<info>[check]</info> issue=%s covered=%d/%d (normal %d/%d, conditional %d)',
            $issue, $covered, $total, $coveredNormal, $expected, $conditional
        ));
        if (!$input->getOption('force') && $expected > 0 && $coveredNormal >= $expected) {
            $output->writeln('<info>[skip]</info> 全部常规快照已包含该期，无需补期');
            return 0;
        }
        if ($input->getOption('dry-run')) {
            $output->writeln('<info>[dry-run]</info> 只检测，不写入');
            return 0;
        }

        $script = $root . '/tools/refresh_qxc_snapshot_latest.py';
        if (!is_file($script)) {
            $output->writeln('<error>补期脚本不存在：' . $script . '</error>');
            return 2;
        }
        $python = escapeshellarg((string)$input->getOption('python'));
        $workers = max(1, min(16, (int)$input->getOption('workers')));
        $cmd = $python . ' ' . escapeshellarg($script) . ' ' . escapeshellarg($issue)
            . ' --workers=' . $workers;
        $keys = (string)$input->getOption('keys');
        if ($keys !== '') {
            $cmd .= ' --keys=' . escapeshellarg($keys);
        } elseif (!$input->getOption('force')) {
            // 常规补期只处理缺期文件；--force / --keys 用于人工重抓，不做缺期过滤。
            $cmd .= ' --missing-only';
        }
        if ($input->getOption('force')) {
            $cmd .= ' --force';
        }
        $cmd .= ' 2>&1';
        $output->writeln('<info>[run]</info> ' . $cmd);
        $lines = [];
        $code = 0;
        exec($cmd, $lines, $code);
        foreach ($lines as $line) {
            $output->writeln('  ' . $line);
        }

        if ($code !== 0) {
            $output->writeln('<error>[fail]</error> 补期脚本退出码 ' . $code);
            return 1;
        }
        $output->writeln('<info>[done]</info> ' . $issue . ' 新期真值已写入本地快照');
        return 0;
    }
}
