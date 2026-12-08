<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Block as FdModel;

/**
 * fd_block 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/block/*
 */
class Block extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'title,code,data_source';

    protected string|array $defaultSortField = 'weigh,asc';

    protected string|array $indexField = [
        'id', 'code', 'title', 'data_source', 'lottery_code', 'category_code',
        'limit_num', 'weigh', 'status', 'create_time', 'update_time',
    ];

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }
}
