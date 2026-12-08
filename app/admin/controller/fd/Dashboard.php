<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Article as FdModel;
use app\admin\service\fd\StatsService;

/** 内容站数据概览 */
class Dashboard extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    /** 只读概览页不提供任何写操作，显式封死继承来的批量接口 */
    protected array $batchFields = [];

    public function batch(): void
    {
        $this->error('数据概览为只读页面，不支持批量操作');
    }

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    public function index(): void
    {
        $this->success('', [
            'list'   => [],
            'total'  => 0,
            'remark' => get_route_remark(),
            'stats'  => StatsService::overview(),
        ]);
    }
}
