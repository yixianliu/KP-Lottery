<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\service\fd\SiteCacheService;
use app\common\controller\Backend;
use think\facade\Db;

/**
 * 福多多内容站后台控制器基类
 *
 * 统一承接三项横切能力，各业务控制器只需声明 $quickSearchField / $indexField / $batchFields：
 *  1) 列表性能：分页上限、仅查询 $indexField 指定的轻量字段、排序字段白名单；
 *  2) 批量操作：batch() 提供「选中 N 条 -> 一次性改字段」的能力，字段必须显式白名单；
 *  3) 前后台联动：批量写操作后统一清理前台缓存，保证后台改动即时生效。
 *
 * 说明：不修改 app/admin/library/traits/Backend.php（官方约定），
 * 而是在自有基类内重写 index()，保持与 BuildAdmin 的鉴权、数据权限、通用搜索完全兼容。
 */
abstract class FdCrud extends Backend
{
    /** 单页最大条数，避免大数据量下误传 limit 拖垮数据库 */
    protected int $maxPageSize = 100;

    /** 单次批量操作最大行数 */
    protected int $maxBatchSize = 500;

    /** 允许批量修改的字段白名单（子类可覆盖；绝不允许由前端任意指定字段） */
    protected array $batchFields = ['status'];

    /** 允许批量修改的整型字段 */
    private const INT_FIELDS = [
        'weigh', 'status', 'is_nav', 'audit_status', 'priority', 'hot_rank', 'views', 'digg',
        'enabled', 'filing_required',
        'limit_num', 'lottery_id', 'category_id', 'pid', 'member_id', 'admin_id',
        'result_count', 'sum_value', 'span_value',
        'home_today', 'home_recommend', 'home_hot', 'home_lottery',
        'is_recommend', 'is_hot', 'is_top', 'show_index_nav', 'show_footer_links',
    ];

    /**
     * 列表（重写 trait 版本）：分页限流 + 字段精简 + 排序白名单
     * @throws \Throwable
     */
    public function index(): void
    {
        if ($this->request->param('select')) {
            $this->select();
        }

        [$where, $alias, $limit, $order] = $this->queryBuilder();
        $limit = max(1, min((int)$limit, $this->maxPageSize));
        $order = $this->safeOrder($order);

        $res = $this->model
            ->field($this->indexField)
            ->withJoin($this->withJoinTable, $this->withJoinType)
            ->alias($alias)
            ->where($where)
            ->order($order)
            ->paginate($limit);

        $items = $res->items();
        // 列表行后置装饰：子类可重写，注入关联名称等衍生字段（不影响 $indexField 字段选择）
        $this->decorateIndexItems($items);

        $this->success('', [
            'list'   => $items,
            'total'  => $res->total(),
            'remark' => get_route_remark(),
        ]);
    }

    /**
     * 列表行后置装饰（空实现，子类按需重写）。
     * 典型用途：把外键 ID 列联表解析成可读标题，避免前端再依赖异步字典。
     * @param array|\think\model\Collection $items
     */
    protected function decorateIndexItems(&$items): void
    {
    }

    /**
     * 批量修改字段（批量启用/禁用、批量改分组、批量改权重等）
     * 前端传入：ids[]、field、value；field 必须命中 $batchFields 白名单。
     */
    public function batch(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $ids   = $this->request->post('ids/a', []);
        $field = (string)$this->request->post('field/s', '');
        $value = $this->normalizeBatchValue($field, $this->request->post('value', ''));

        if (!$ids || !is_array($ids)) {
            $this->error('请先选择要操作的数据');
        }
        if (count($ids) > $this->maxBatchSize) {
            $this->error('单次最多处理 ' . $this->maxBatchSize . ' 条，请分批操作');
        }
        if (!in_array($field, $this->batchFields, true)) {
            $this->error('该字段不允许批量修改');
        }

        $pk  = $this->model->getPk();
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), fn($id) => $id > 0));
        if (!$ids) {
            $this->error('参数错误：未识别到有效 ID');
        }

        $query = Db::table($this->model->getTable())->whereIn($pk, $ids);
        // 与 Backend 的数据权限保持一致，禁止越权批量修改
        $adminIds = $this->getDataLimitAdminIds();
        if ($adminIds) {
            $query->whereIn($this->dataLimitField, $adminIds);
        }

        try {
            $count = $query->update([$field => $value, 'update_time' => time()]);
        } catch (\Throwable $e) {
            $this->error('批量操作失败：' . $e->getMessage());
        }
        SiteCacheService::flush();
        $this->success('操作成功', ['count' => $count, 'field' => $field, 'value' => $value]);
    }

    /** 排序参数清洗：仅保留合法字段名与 asc/desc，杜绝通过 order 注入 */
    protected function safeOrder($order): array
    {
        $safe = [];
        foreach ((array)$order as $field => $direction) {
            $field = (string)$field;
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_\.]*$/', $field)) {
                continue;
            }
            $direction = strtolower((string)$direction);
            $safe[$field] = in_array($direction, ['asc', 'desc'], true) ? $direction : 'asc';
        }
        if (!$safe) {
            $safe[(string)$this->model->getPk()] = 'desc';
        }
        return $safe;
    }

    /** 批量值归一化与校验（按字段类型） */
    private function normalizeBatchValue(string $field, $value)
    {
        if (is_array($value) || is_object($value)) {
            $this->error('参数错误：批量值只能是标量');
        }
        if (in_array($field, self::INT_FIELDS, true)) {
            $int = (int)$value;
            if ($field === 'status' && !in_array($int, [0, 1], true)) {
                $this->error('状态只能是 0（禁用）或 1（启用）');
            }
            if ($field === 'audit_status' && !in_array($int, [0, 1, 2], true)) {
                $this->error('审核状态只能是 0/1/2');
            }
            return $int;
        }
        $str = trim(strip_tags((string)$value));
        if (mb_strlen($str) > 255) {
            $this->error('批量值长度不能超过 255 个字符');
        }
        return $str;
    }
}
