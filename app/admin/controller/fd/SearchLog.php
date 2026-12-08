<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\SearchLog as FdModel;

/**
 * fd_search_log 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/searchlog/*
 */
class SearchLog extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'keyword,ip';

    protected string|array $defaultSortField = 'id,desc';

    /** 日志只读：不开放任何批量字段 */
    protected array $batchFields = [];

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }
}
