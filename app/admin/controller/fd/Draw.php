<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Draw as FdModel;
use app\admin\service\fd\DrawService;
use app\admin\service\fd\DrawStatsService;

/**
 * fd_draw 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/draw/*
 */
class Draw extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'issue,numbers';

    protected string|array $defaultSortField = 'issue,desc';

    /** 排除 detail 大文本列 */
    protected string|array $indexField = [
        'id', 'lottery_id', 'issue', 'numbers', 'kaiji', 'trial', 'prize', 'sum_value', 'span_value',
        'draw_date', 'weekday', 'weigh', 'status', 'create_time', 'update_time',
    ];

    protected array $batchFields = ['status', 'weigh', 'lottery_id'];

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /**
     * 列表装饰：把 lottery_id 解析为彩票名称，让开奖记录列表直接显示名称而非裸 ID。
     * 聚合查询与 ID 校验均由 DrawService / Draw 验证器封装，控制器只做挂载。
     * @param array|\think\model\Collection $items
     */
    protected function decorateIndexItems(&$items): void
    {
        DrawService::injectLotteryNames($items);
    }

    /** 一键数据概览：按彩种汇总期数 / 最新期号 / 最新开奖日 */
    public function stats(): void
    {
        $this->success('', DrawStatsService::summary());
    }

    /**
     * 表单实时派生：由号码 + 开奖日期算出和值 / 跨度 / 星期。
     * 只做计算与响应，不写库；最终保存仍经 Draw 验证器校验。
     */
    public function derive(): void
    {
        $numbers = (string)$this->request->post('numbers/s', '');
        $drawDate = (string)$this->request->post('draw_date/s', '');
        $this->success('', DrawService::derive($numbers, $drawDate));
    }
}
