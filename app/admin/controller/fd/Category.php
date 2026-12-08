<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Category as FdModel;
use app\admin\service\fd\CategoryService;
use think\facade\Db;

/**
 * fd_category 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/category/*
 */
class Category extends FdCrud
{
    protected object $model;

    /** 文章表单联动下拉复用本控制器 select，不新增权限节点 */
    protected array $noNeedPermission = ['select'];

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'name,code';

    protected string|array $defaultSortField = 'weigh,asc';

    /** 列表只查轻量列，避免大数据量下扫描 description 等长文本 */
    protected string|array $indexField = [
        'id', 'lottery_id', 'pid', 'code', 'name', 'icon', 'is_nav',
        'seo_title', 'keywords', 'weigh', 'status', 'create_time', 'update_time',
    ];

    protected bool $modelSceneValidate = true;

    /** 运营高频操作：导航显示与排序权重支持勾选后批量修改 */
    protected array $batchFields = ['status', 'is_nav', 'weigh'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /** 列表行统一注入 article_count（单次聚合查询，逻辑由 CategoryService 封装） */
    protected function decorateIndexItems(&$items): void
    {
        CategoryService::injectArticleCounts($items);
    }

    /**
     * 栏目列表：以彩种为第一级的树形列表（彩种节点展开后显示其下栏目，栏目可再展开二级）。
     *
     * 不分页（栏目总量有限），仍复用 queryBuilder 的 where，保证快捷搜索 / 通用搜索照常生效。
     * 搜索命中子级而父级被过滤时，rowsToTree 自动将子级降级为根节点，避免数据丢失。
     */
    public function index(): void
    {
        if ($this->request->param('select')) {
            $this->select();
        }

        [$where, $alias, $limit, $order] = $this->queryBuilder();
        $rows = $this->model
            ->field($this->indexField)
            ->withJoin($this->withJoinTable, $this->withJoinType)
            ->alias($alias)
            ->where($where)
            ->order($order)
            ->select();

        $items = is_array($rows) ? $rows : $rows->toArray();
        $this->decorateIndexItems($items);
        $tree = CategoryService::lotteryRootTree($items);

        $this->success('', [
            'list'   => $tree,
            'total'  => count($items),
            'remark' => get_route_remark(),
        ]);
    }

    /**
     * 文章表单联动下拉：传 lottery_id 只返回该彩种真实栏目（扁平选项，不含彩种虚拟节点）。
     * 供 BuildAdmin remoteSelect 使用，返回 { options, total } 同标准契约。
     */
    public function select(): void
    {
        $lotteryId = (int)$this->request->param('lottery_id/d', 0);
        $keyword   = (string)$this->request->param('quickSearch/s', '');
        $this->success('', CategoryService::articleSelectOptions($lotteryId, $keyword));
    }

    /**
     * 栏目结构总览：按彩种分组，聚合文章栏目树 + 工具 / 走势图功能项及前台链接。
     * 服务层 CategoryService::structure() 已实现，此处仅做鉴权与响应（结构接口权限节点 fd/category/structure）。
     */
    public function structure(): void
    {
        $this->success('', CategoryService::structure());
    }

    /**
     * 删除保护：存在子栏目的父级不允许直接删除，须先删子级或逐个删除，避免产生孤儿栏目。
     */
    public function del(): void
    {
        $ids = $this->request->param('ids/a', []);
        $ids = array_values(array_filter(array_map('intval', (array)$ids), fn($id) => $id > 0));
        if ($ids) {
            $children = Db::name('fd_category')->whereIn('pid', $ids)->field('id,pid,name')->select()->toArray();
            if ($children) {
                $names = array_slice(array_column($children, 'name'), 0, 3);
                $this->error('存在子栏目，请先删除子栏目再删除父级：' . implode('、', $names));
            }
        }
        parent::del();
    }

    /**
     * 供后台表单下拉使用的彩种 -> 栏目树。
     * flat 为扁平的「彩种 / 一级 / 二级」选项，编辑时由 self_id 剔除自身。
     */
    public function tree(): void
    {
        $selfId = (int)$this->request->param('self_id/d', 0);
        $this->success('', [
            'list' => CategoryService::tree(),
            'flat' => CategoryService::flatOptions($selfId),
        ]);
    }

    /** 栏目数据概览：空栏目 / 导航栏目 / 各彩种分布一眼可见 */
    public function stats(): void
    {
        $this->success('', CategoryService::summary());
    }

    /**
     * 列表操作列「查看文章」：返回该栏目（彩种节点则为其下全部栏目）的文章分页列表。
     * 只读取轻量字段，不返回正文，避免弹窗一次性拉回大量 HTML。
     */
    public function articles(): void
    {
        $nodeId = (string)$this->request->param('id/s', '');
        $page = (int)$this->request->param('page/d', 1);
        $limit = (int)$this->request->param('limit/d', 20);
        $this->success('', CategoryService::articlesOfNode($nodeId, $page, $limit));
    }
}
