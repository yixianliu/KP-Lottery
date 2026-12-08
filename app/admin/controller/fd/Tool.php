<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Tool as FdModel;

/**
 * fd_tool 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/tool/*
 */
class Tool extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'name,code,group_name';

    protected string|array $defaultSortField = 'weigh,asc';

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }
}
