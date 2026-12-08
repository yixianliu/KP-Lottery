<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Template as FdModel;
use app\admin\service\fd\TemplateCatalog;
use app\admin\service\fd\TemplateSchemeService;
use app\front\service\TemplateService;

/**
 * 模板管理（fd_template）
 *
 * 标准 CRUD（index/add/edit/del/sortable/batch）由 FdCrud 基类提供，
 * 权限节点为 fd/template/*；以下为「模板画廊 + 一键切换 + 预览」的专用动作。
 * 所有写操作经模型事件或 SiteCacheService 刷新前台缓存，前台下一请求即时生效。
 */
class Template extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'name,code,target,scene';

    protected string|array $defaultSortField = 'weigh,desc';

    protected string|array $indexField = [
        'id', 'name', 'code', 'scene', 'target', 'theme', 'density', 'show_index_nav',
        'show_footer_links', 'extra_class', 'remark', 'weigh', 'status',
        'create_time', 'update_time',
    ];

    protected array $batchFields = ['status', 'weigh', 'show_index_nav', 'show_footer_links'];

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /** 内置模板方案与场景字典（供后台画廊/下拉，无需手输代号） */
    public function catalog(): void
    {
        $this->success('', [
            'themes'     => TemplateCatalog::themes(),
            'files'      => TemplateCatalog::files(),
            'scenes'     => TemplateCatalog::sceneOptions(),
            'scene_map'  => TemplateCatalog::scenes(),
            'densities'  => [
                ['value' => 'comfortable', 'label' => '舒适（默认）'],
                ['value' => 'compact', 'label' => '紧凑（同屏更多信息）'],
            ],
            'defaults'   => TemplateCatalog::defaultBindings(),
        ]);
    }

    /** 工作台概览：模板总数 / 启用数 / 自定义数 / 当前生效方案 */
    public function stats(): void
    {
        $this->success('', TemplateSchemeService::stats());
    }

    /** 独立模板库（含文件状态与绑定引用数） */
    public function schemes(): void
    {
        $rows = TemplateSchemeService::rows();
        $this->success('', ['list' => $rows, 'total' => count($rows)]);
    }

    /** 新建/编辑独立模板：仅接受配色与模式，由服务层生成独立 CSS */
    public function schemeSave(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        try {
            $result = TemplateSchemeService::save($this->request->post(), (int)$this->request->post('id/d', 0));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('模板已保存，前台可立即选用', $result);
    }

    /** 删除自定义模板（被绑定引用时拒绝，防止前台样式断链） */
    public function schemeDelete(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        try {
            TemplateSchemeService::delete((int)$this->request->post('id/d', 0));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('模板已删除');
    }

    /** 为自定义模板创建独立前台视图副本（app/front/view/templates/<code>/） */
    public function cloneViewSet(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        try {
            $result = TemplateSchemeService::ensureViewSet((int)$this->request->post('id/d', 0));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('已创建独立前台视图副本（' . $result['copied'] . ' 个文件）', $result);
    }

    /** 启用/停用模板；兜底方案 classic 不允许停用 */
    public function schemeToggle(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        try {
            $result = TemplateSchemeService::toggle(
                (int)$this->request->post('id/d', 0),
                (int)$this->request->post('status/d', 1)
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success($result['status'] ? '模板已启用' : '模板已停用', $result);
    }

    /** 一键切换某条绑定的模板方案（含可选布局密度） */
    public function apply(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        try {
            $result = TemplateCatalog::apply(
                (int)$this->request->post('id/d', 0),
                (string)$this->request->post('theme/s', ''),
                (string)$this->request->post('density/s', '')
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('模板已切换，前台立即生效', $result);
    }

    /** 一键设为全站默认（自动定位/补全 global_default 绑定，零门槛操作） */
    public function applyGlobal(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        TemplateCatalog::installDefaults();
        try {
            $id = (int)\think\facade\Db::name('fd_template')->where('code', 'global_default')->value('id');
            $result = TemplateCatalog::apply(
                $id,
                (string)$this->request->post('theme/s', ''),
                (string)$this->request->post('density/s', '')
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('已设为全站默认模板，前台立即生效', $result);
    }

    /** 预览某页面实际命中的模板绑定（用于验证场景/页面优先级） */
    public function preview(): void
    {
        $key = (string)$this->request->param('key/s', '/index.html');
        $this->success('', TemplateService::preview($key));
    }

    /** 幂等初始化全站默认绑定（安装/误删后一键恢复） */
    public function initDefaults(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $n = TemplateCatalog::installDefaults();
        $this->success($n ? '已初始化 ' . $n . ' 条默认模板配置' : '默认模板配置已存在，无需重复初始化', ['count' => $n]);
    }
}
