<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Article as FdModel;
use app\admin\service\fd\AuditService;
use app\admin\service\fd\SiteCacheService;
use app\admin\service\fd\SyncService;
use app\common\service\MarkdownService;
use app\common\service\TagArticleService;
use think\facade\Db;
use Throwable;

/**
 * fd_article 管理
 *
 * index / del / sortable 由 Backend Trait 提供，权限节点为 fd/article/*。
 * add / edit 按 BuildAdmin 官方约定「复制 Trait 方法到自有控制器改写」：
 * 正文 content 必须绕过全局 filter()（strip_tags + htmlspecialchars 会破坏 Markdown 源码），
 * 改用 request->post('content', '', null) 取原始值，再交 MarkdownService 净化与格式标记。
 */
class Article extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'title,short_title,keywords,author';

    protected string|array $defaultSortField = 'publish_time,desc';

    /** 列表只查轻量列，排除 summary/content 两个 TEXT 大字段，降低大数据量下的 IO */
    protected string|array $indexField = [
        'id', 'origin_id', 'lottery_id', 'category_id', 'url', 'title', 'short_title',
        'keywords', 'description', 'author', 'source', 'image', 'views', 'digg', 'content_format',
        'is_recommend', 'is_hot', 'is_top', 'home_today', 'home_recommend', 'home_hot',
        'home_lottery', 'hot_rank', 'badge', 'tags', 'publish_time', 'weigh', 'status',
        'create_time', 'update_time',
    ];

    /** 允许批量修改的字段（前端字段白名单之外一律拒绝） */
    protected array $batchFields = [
        'status', 'weigh', 'lottery_id', 'category_id', 'hot_rank',
        'is_top', 'is_recommend', 'is_hot',
    ];

    protected bool $modelSceneValidate = true;

    /** 本次提交是否由系统接管伪静态地址（保存后按栏目代码重建） */
    private bool $autoUrl = false;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();

        // 迁移未执行（旧库）时自动把格式列从列表字段移除，保证文章管理不会因缺列而 500
        if (!MarkdownService::hasFormatColumn()) {
            $fields = is_array($this->indexField) ? $this->indexField : explode(',', (string)$this->indexField);
            $this->indexField = array_values(array_diff($fields, ['content_format']));
        }
    }

    /**
     * 列表装饰：把「所属彩种 / 所属栏目」的数字 ID 联表解析为对应标题。
     * 直接由后端补齐，前端无需再依赖异步字典，列表稳定显示标题而非裸数字。
     * @param array|\think\model\Collection $items
     */
    protected function decorateIndexItems(&$items): void
    {
        if (empty($items)) {
            return;
        }
        $lotteryIds  = [];
        $categoryIds = [];
        foreach ($items as $item) {
            $lid = is_object($item) ? $item->lottery_id  : ($item['lottery_id']  ?? null);
            $cid = is_object($item) ? $item->category_id : ($item['category_id'] ?? null);
            if ($lid) { $lotteryIds[]  = (int)$lid; }
            if ($cid) { $categoryIds[] = (int)$cid; }
        }
        $lotteryIds  = array_values(array_unique(array_filter($lotteryIds)));
        $categoryIds = array_values(array_unique(array_filter($categoryIds)));
        $lotteryNames  = $lotteryIds  ? Db::name('fd_lottery')->whereIn('id', $lotteryIds)->column('name', 'id') : [];
        $categoryNames = $categoryIds ? Db::name('fd_category')->whereIn('id', $categoryIds)->column('name', 'id') : [];
        foreach ($items as &$item) {
            $lid = (int)(is_object($item) ? $item->lottery_id  : ($item['lottery_id']  ?? 0));
            $cid = (int)(is_object($item) ? $item->category_id : ($item['category_id'] ?? 0));
            $lname = (string)($lotteryNames[$lid]  ?? '');
            $cname = (string)($categoryNames[$cid] ?? '');
            if (is_object($item)) {
                $item->lottery_name  = $lname;
                $item->category_name = $cname;
            } else {
                $item['lottery_name']  = $lname;
                $item['category_name'] = $cname;
            }
        }
        unset($item);
    }

    /**
     * 批量改字段：把「彩种 / 栏目」两个原本独立的入口合成一次原子更新。
     * 虚拟字段 lottery_category 走本控制器校验，其它字段仍由 FdCrud::batch() 的白名单处理，
     * 因此权限节点依然是 fd/article/batch，无需新增路由或菜单按钮。
     */
    public function batch(): void
    {
        if ((string)$this->request->post('field/s', '') === 'lottery_category') {
            $this->batchAttribution();
            return;
        }
        parent::batch();
    }

    /**
     * 批量改「彩种 + 栏目」：一次请求写两列，校验栏目确实属于所选彩种，
     * 并按新栏目代码重建选中文章的伪静态地址，避免批量改完前台链接失效。
     */
    private function batchAttribution(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $ids        = $this->request->post('ids/a', []);
        $lotteryId  = (int)$this->request->post('lottery_id/d', 0);
        $categoryId = (int)$this->request->post('category_id/d', 0);

        if (!is_array($ids) || !$ids) {
            $this->error('请先选择要操作的数据');
        }
        if (count($ids) > $this->maxBatchSize) {
            $this->error('单次最多处理 ' . $this->maxBatchSize . ' 条，请分批操作');
        }
        if ($lotteryId <= 0) {
            $this->error('请选择彩种');
        }
        if ($categoryId <= 0) {
            $this->error('请选择栏目');
        }
        if (!Db::name('fd_lottery')->where('id', $lotteryId)->field('id')->find()) {
            $this->error('所选彩种不存在');
        }
        $categoryLotteryId = (int)Db::name('fd_category')->where('id', $categoryId)->value('lottery_id');
        if ($categoryLotteryId !== $lotteryId) {
            $this->error('所选栏目不属于该彩种，请重新选择');
        }

        $pk  = $this->model->getPk();
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), fn($id) => $id > 0));
        if (!$ids) {
            $this->error('参数错误：未识别到有效 ID');
        }

        $query = Db::table($this->model->getTable())->whereIn($pk, $ids);
        $adminIds = $this->getDataLimitAdminIds();
        if ($adminIds) {
            $query->whereIn($this->dataLimitField, $adminIds);
        }

        // URL 只重建本账号数据权限内的行，避免越权改写他人文章
        $affectedIds = array_map('intval', (clone $query)->column($pk));
        try {
            $count = $query->update([
                'lottery_id'  => $lotteryId,
                'category_id' => $categoryId,
                'update_time' => time(),
            ]);
            $urls = SyncService::rebuildArticleUrlsByIds($affectedIds);
        } catch (Throwable $e) {
            $this->error('批量操作失败：' . $e->getMessage());
        }
        SiteCacheService::flush();
        $this->success('操作成功', [
            'count'      => $count,
            'lottery_id' => $lotteryId,
            'category_id'=> $categoryId,
            'urls'       => $urls,
        ]);
    }

    /**
     * 添加：仅替换「取正文」这一步，其余鉴权 / 排除字段 / 场景验证 / 事务与 Trait 完全一致
     */
    public function add(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $data = $this->request->post();
        if (!$data) {
            $this->error(__('Parameter %s can not be empty', ['']));
        }

        $data = $this->excludeFields($data);
        $data = $this->normalizeFormData($data);
        if ($this->dataLimit && $this->dataLimitFieldAutoFill) {
            $data[$this->dataLimitField] = $this->auth->id;
        }

        $result = false;
        $this->model->startTrans();
        try {
            if ($this->modelValidate) {
                $validate = str_replace('\\model\\', '\\validate\\', get_class($this->model));
                if (class_exists($validate)) {
                    $validate = new $validate();
                    if ($this->modelSceneValidate) {
                        $validate->scene('add');
                    }
                    $validate->check($data);
                }
            }
            $result = $this->model->save($data);
            $this->model->commit();
        } catch (Throwable $e) {
            $this->model->rollback();
            $this->error($e->getMessage());
        }
        if ($result !== false) {
            $this->finalizeUrl((int)$this->model->id);
            // 表单手填标签补写正式关联（只增不删），供标签管理「查看文章」稳定取数
            TagArticleService::syncFromArticleText((int)$this->model->id, (string)($data['tags'] ?? ''));
            $this->success(__('Added successfully'));
        }
        $this->error(__('No rows were added'));
    }

    /**
     * 编辑：GET 仍返回完整 row（含正文，供 Markdown 编辑器回显）；POST 走正文原始值净化
     */
    public function edit(): void
    {
        $pk  = $this->model->getPk();
        $id  = $this->request->param($pk);
        $row = $this->model->find($id);
        if (!$row) {
            $this->error(__('Record not found'));
        }

        $dataLimitAdminIds = $this->getDataLimitAdminIds();
        if ($dataLimitAdminIds && !in_array($row[$this->dataLimitField], $dataLimitAdminIds)) {
            $this->error(__('You have no permission'));
        }

        if ($this->request->isPost()) {
            $data = $this->request->post();
            if (!$data) {
                $this->error(__('Parameter %s can not be empty', ['']));
            }

            $data   = $this->excludeFields($data);
            $data   = $this->normalizeFormData($data, $row->toArray());
            $result = false;
            $this->model->startTrans();
            try {
                if ($this->modelValidate) {
                    $validate = str_replace('\\model\\', '\\validate\\', get_class($this->model));
                    if (class_exists($validate)) {
                        $validate = new $validate();
                        if ($this->modelSceneValidate) {
                            $validate->scene('edit');
                        }
                        $data[$pk] = $row[$pk];
                        $validate->check($data);
                    }
                }
                $result = $row->save($data);
                $this->model->commit();
            } catch (Throwable $e) {
                $this->model->rollback();
                $this->error($e->getMessage());
            }
            if ($result !== false) {
                $this->finalizeUrl((int)$id);
                TagArticleService::syncFromArticleText((int)$id, (string)($data['tags'] ?? ''));
                $this->success(__('Update successful'));
            }
            $this->error(__('No rows updated'));
        }

        $this->success('', ['row' => $row]);
    }

    /**
     * 表单数据归一化：正文净化 + 三个「可自动生成」字段。
     * 全局 Request::$filter='filter' 会 strip_tags/htmlspecialchars，故正文第三参数传 null 取原始值。
     * 运营新增文章只需填彩种 / 栏目 / 标题 / 正文，伪静态地址、发布时间、短标题由系统补齐。
     */
    private function normalizeFormData(array $data, array $existing = []): array
    {
        $raw = $this->request->post('content', '', null);
        $raw = is_string($raw) ? $raw : '';

        $format = (string)$this->request->post('content_format/s', '');
        if ($format === '' && $existing) {
            $format = (string)($existing['content_format'] ?? '');
        }
        $format = MarkdownService::normalizeFormat($format, $raw);

        $data['content'] = MarkdownService::sanitizeSource($raw, $format);
        if (MarkdownService::hasFormatColumn()) {
            $data['content_format'] = $format;
        }

        // 短标题：留空自动取标题前 30 字（与表单 placeholder 契约一致）
        if (trim((string)($data['short_title'] ?? '')) === '') {
            $title = trim((string)($data['title'] ?? ($existing['title'] ?? '')));
            $data['short_title'] = mb_substr($title, 0, 30);
        }

        // 发布时间：留空沿用原值 / 取当前时间，避免 dateFormat 规则拦住空串
        if (trim((string)($data['publish_time'] ?? '')) === '') {
            $data['publish_time'] = (string)($existing['publish_time'] ?? '') ?: date('Y-m-d H:i:s');
        }

        // 伪静态地址：留空先给唯一占位，保存成功后由 finalizeUrl() 按栏目代码 + 主键重建
        $this->autoUrl = false;
        if (trim((string)($data['url'] ?? '')) === '') {
            $this->autoUrl = true;
            $data['url'] = '/draft/fd_' . str_replace('.', '', uniqid('', true)) . '.html';
        }
        return $data;
    }

    /** 保存成功后把系统占位 URL 重建为正式伪静态地址，并刷新前台缓存 */
    private function finalizeUrl(int $id): void
    {
        if (!$this->autoUrl || $id <= 0) {
            return;
        }
        try {
            SyncService::rebuildArticleUrl($id);
            SiteCacheService::flush();
        } catch (Throwable $e) {
            // 重建失败不回滚已保存的文章，可稍后通过「同步URL与首页标记」动作补齐
        }
    }

    /** 批量发布 / 下线 / 首页标记 */
    public function publish(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $ids    = $this->request->post('ids/a', []);
        $action = (string)$this->request->post('action/s', '');
        try {
            $count = AuditService::batchArticles($ids, $action);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('操作成功', ['count' => $count]);
    }

    /** 依据栏目代码重建文章伪静态地址 + 按板块配置回填首页标记 */
    public function sync(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $this->success('同步完成', [
            'urls'  => SyncService::rebuildArticleUrls(),
            'flags' => SyncService::syncHomeFlags(),
        ]);
    }

}
