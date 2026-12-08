<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;

/**
 * 开奖记录数据概览（2026-11-18）。
 *
 * 后台列表页「自定义动作 → 开奖数据概览」的数据源：一次聚合查询给出各彩种期数、
 * 最新期号与最新开奖日，避免运营人员反复切筛选/翻页核对。
 */
class DrawStatsService
{
    /** @return array{total:int,enabled:int,disabled:int,by_lottery:array,latest:array} */
    public static function summary(): array
    {
        $total = (int)Db::name('fd_draw')->count();
        $enabled = (int)Db::name('fd_draw')->where('status', 1)->count();
        $lotteries = Db::name('fd_lottery')->field('id,name')->order('weigh', 'asc')->select()->toArray();
        $names = [];
        foreach ($lotteries as $lottery) {
            $names[(int)$lottery['id']] = (string)$lottery['name'];
        }
        $rows = Db::name('fd_draw')
            ->field('lottery_id,COUNT(*) AS cnt,MAX(issue) AS latest_issue,MAX(draw_date) AS latest_date')
            ->group('lottery_id')->select()->toArray();
        $byLottery = [];
        foreach ($rows as $row) {
            $id = (int)$row['lottery_id'];
            $byLottery[] = [
                'lottery_id'   => $id,
                'lottery_name' => $names[$id] ?? ('彩种 ' . $id),
                'count'        => (int)$row['cnt'],
                'latest_issue' => (string)$row['latest_issue'],
                'latest_date'  => (string)$row['latest_date'],
            ];
        }
        usort($byLottery, static fn(array $a, array $b) => $b['count'] <=> $a['count']);
        return [
            'total'      => $total,
            'enabled'    => $enabled,
            'disabled'   => $total - $enabled,
            'by_lottery' => $byLottery,
            'latest'     => $byLottery[0] ?? [],
        ];
    }
}
