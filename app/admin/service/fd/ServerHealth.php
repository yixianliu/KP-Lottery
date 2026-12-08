<?php
declare(strict_types=1);

namespace app\admin\service\fd;

/**
 * 服务器运行状态守护（宝塔专项适配）
 *
 * 设计原则：
 *  1) 只在「本机确实能取到指标」时才拦截，Windows / 无 /proc 的开发机不误杀；
 *  2) 超阈值返回 ok=false 并给出人话原因，采集主流程据此暂停批次而不是硬失败；
 *  3) 负载接近阈值（>=60%）时主动压缩本轮任务预算，避免压垮共享型宝塔主机。
 */
class ServerHealth
{
    /** @var array|null 单次请求内复用检测结果，避免同轮巡检重复读 /proc */
    private static ?array $cached = null;

    public static function check(bool $fresh = false): array
    {
        if (!$fresh && self::$cached !== null) {
            return self::$cached;
        }
        $metrics = [
            'os'          => PHP_OS_FAMILY,
            'load'        => self::load(),
            'mem_percent' => self::memoryPercent(),
            'disk_free_mb'=> self::diskFreeMb(),
            'php_peak_mb' => round(memory_get_peak_usage(true) / 1048576, 1),
            'guard'       => CollectConfig::get('collect_bt_guard') === '1',
        ];
        $reasons = [];
        if ($metrics['guard']) {
            $cpuMax = CollectConfig::cpuMax();
            if ($metrics['load'] !== null && $metrics['load'] >= $cpuMax) {
                $reasons[] = 'CPU 负载 ' . $metrics['load'] . ' 已达阈值 ' . $cpuMax;
            }
            $memMax = CollectConfig::memMax();
            if ($metrics['mem_percent'] !== null && $metrics['mem_percent'] >= $memMax) {
                $reasons[] = '内存占用 ' . $metrics['mem_percent'] . '% 已达阈值 ' . $memMax . '%';
            }
            $diskMin = CollectConfig::diskMin();
            if ($metrics['disk_free_mb'] !== null && $metrics['disk_free_mb'] < $diskMin) {
                $reasons[] = '剩余磁盘 ' . $metrics['disk_free_mb'] . 'MB 低于阈值 ' . $diskMin . 'MB';
            }
        }
        self::$cached = [
            'ok'      => $reasons === [],
            'reason'  => $reasons ? implode('；', $reasons) : '运行状态正常',
            'metrics' => $metrics,
        ];
        return self::$cached;
    }

    /** 根据负载动态压缩任务预算：负载越高，本轮处理越少 */
    public static function budget(int $max): int
    {
        $max = max(0, $max);
        $load = self::check()['metrics']['load'];
        $cpuMax = CollectConfig::cpuMax();
        if ($load === null || $cpuMax <= 0) {
            return $max;
        }
        $ratio = $load / $cpuMax;
        if ($ratio >= 1) {
            return 0;
        }
        if ($ratio >= 0.8) {
            return max(1, (int)ceil($max * 0.25));
        }
        if ($ratio >= 0.6) {
            return max(1, (int)ceil($max * 0.5));
        }
        return $max;
    }

    /** 供后台面板直接展示：状态 + 阈值 + 指标 */
    public static function status(): array
    {
        $check = self::check(true);
        return $check + ['thresholds' => [
            'cpu'  => CollectConfig::cpuMax(),
            'mem'  => CollectConfig::memMax(),
            'disk' => CollectConfig::diskMin(),
        ]];
    }

    private static function load(): ?float
    {
        if (PHP_OS_FAMILY !== 'Linux' || !function_exists('sys_getloadavg')) {
            return null;
        }
        $avg = sys_getloadavg();
        return isset($avg[0]) ? round((float)$avg[0], 2) : null;
    }

    private static function memoryPercent(): ?int
    {
        if (!is_readable('/proc/meminfo')) {
            return null;
        }
        $info = @file_get_contents('/proc/meminfo');
        if (!is_string($info)) {
            return null;
        }
        if (!preg_match('/MemTotal:\s+(\d+)\s+kB/', $info, $total)
            || !preg_match('/MemAvailable:\s+(\d+)\s+kB/', $info, $avail)) {
            return null;
        }
        $total = (int)$total[1];
        if ($total <= 0) {
            return null;
        }
        return (int)round((1 - (int)$avail[1] / $total) * 100);
    }

    private static function diskFreeMb(): ?int
    {
        $free = @disk_free_space(root_path());
        return $free === false ? null : (int)round($free / 1048576);
    }
}
