<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Tag as FdModel;
use app\admin\service\fd\TagService;

/**
 * fd_tag 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/tag/*
 */
class Tag extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'title,code';

    protected string|array $defaultSortField = 'weigh,asc';

    protected string|array $indexField = [
        'id', 'title', 'code', 'weigh', 'status', 'create_time', 'update_time',
    ];

    protected bool $modelSceneValidate = true;

    /** 权重同栏目一样属于高频调整项，纳入批量白名单 */
    protected array $batchFields = ['status', 'weigh'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /** 列表行统一注入 article_count（空标签一眼可辨，聚合逻辑在 TagService） */
    protected function decorateIndexItems(&$items): void
    {
        TagService::injectArticleCounts($items);
    }

    /** 标签使用概览：空标签数量 + 高频标签 Top8 */
    public function stats(): void
    {
        $this->success('', TagService::summary());
    }

    /**
     * 列表操作列「查看文章」：返回该标签下的文章分页列表。
     * 只读取轻量字段，不返回正文，避免弹窗一次性拉回大量 HTML。
     */
    public function articles(): void
    {
        $tagId = (int)$this->request->param('id/d', 0);
        $page = (int)$this->request->param('page/d', 1);
        $limit = (int)$this->request->param('limit/d', 20);
        $this->success('', TagService::articlesOfTag($tagId, $page, $limit));
    }
}
