<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Trend as FdModel;
use app\admin\service\fd\DrawService;
use think\facade\Db;

/**
 * fd_trend 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/trend/*
 */
class Trend extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'name,code,group_name';

    protected string|array $defaultSortField = 'weigh,asc';

    protected bool $modelSceneValidate = true;

    /** 允许批量修改分组与权重（与前端 fdFeatures 的白名单镜像保持一致） */
    protected array $batchFields = ['status', 'group_name', 'weigh'];

    /** 概览为只读聚合，供非超管账号直接打开列表页使用 */
    protected array $noNeedPermission = ['stats'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /** 列表装饰：一次查询补齐彩种名称，前端首屏即可显示名称而非裸 ID */
    protected function decorateIndexItems(&$items): void
    {
        DrawService::injectLotteryNames($items);
    }

    /** 入口概览：全量统计，不受分页与筛选影响，点击卡片可直接反查列表 */
    public function stats(): void
    {
        $rows = Db::name('fd_trend')->field('lottery_id,group_name,status')->select()->toArray();
        $names = Db::name('fd_lottery')->column('name', 'id');

        $total = count($rows);
        $enabled = 0;
        $byLottery = [];
        $byGroup = [];
        foreach ($rows as $row) {
            $lotteryId = (int)($row['lottery_id'] ?? 0);
            $group = trim((string)($row['group_name'] ?? ''));
            $on = (int)($row['status'] ?? 0) === 1;
            $enabled += $on ? 1 : 0;
            if (!isset($byLottery[$lotteryId])) {
                $byLottery[$lotteryId] = ['lottery_id' => $lotteryId, 'lottery_name' => (string)($names[$lotteryId] ?? ('ID ' . $lotteryId)), 'total' => 0, 'enabled' => 0];
            }
            $byLottery[$lotteryId]['total']++;
            $byLottery[$lotteryId]['enabled'] += $on ? 1 : 0;
            if ($group !== '') {
                if (!isset($byGroup[$group])) {
                    $byGroup[$group] = ['group_name' => $group, 'total' => 0, 'enabled' => 0];
                }
                $byGroup[$group]['total']++;
                $byGroup[$group]['enabled'] += $on ? 1 : 0;
            }
        }
        $lotteries = array_values($byLottery);
        $groups = array_values($byGroup);
        usort($lotteries, static fn($a, $b) => $b['total'] <=> $a['total'] ?: $a['lottery_id'] <=> $b['lottery_id']);
        usort($groups, static fn($a, $b) => $b['total'] <=> $a['total'] ?: strcmp($a['group_name'], $b['group_name']));

        $this->success('', [
            'total' => $total,
            'enabled' => $enabled,
            'disabled' => $total - $enabled,
            'lotteries' => count($lotteries),
            'groups' => count($groups),
            'by_lottery' => $lotteries,
            'by_group' => array_slice($groups, 0, 12),
        ]);
    }
}
