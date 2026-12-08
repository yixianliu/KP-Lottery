<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\Config as ConfigModel;
use app\admin\model\fd\Setting as FdModel;
use app\admin\service\fd\SiteCacheService;
use app\admin\validate\fd\Setting as SettingValidate;
use app\common\service\SiteLogoService;
use app\front\service\SiteService;

/**
 * fd_setting 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/setting/*
 */
class Setting extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'name,title';

    protected string|array $defaultSortField = 'id,asc';

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /**
     * 列表：在原有 list/total/remark 基础上，追加按 group_code 分组的 groups 数据，
     * 供前端渲染「按分组查看」卡片。不改动存储结构、读取逻辑与前后台联动规则。
     */
    public function index(): void
    {
        if ($this->request->param('select')) {
            $this->select();
        }

        // 确保「首页搜索板块显隐」配置项存在，使表格列表中始终有 home_search_hidden 列表项
        $this->ensureHomeSearchHidden();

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
        $this->decorateIndexItems($items);

        $this->success('', [
            'list'   => $items,
            'total'  => $res->total(),
            'remark' => get_route_remark(),
            'groups' => $this->buildSettingGroups($items),
        ]);
    }

    /**
     * 把列表行按 group_code 分组，保留 name/title/value/status/weigh，供前端分组卡片渲染。
     * @param array $items
     * @return array
     */
    protected function buildSettingGroups(array $items): array
    {
        $groups = [];
        foreach ($items as $row) {
            $code = (string)($row['group_code'] ?? 'base');
            if (!isset($groups[$code])) {
                $groups[$code] = ['code' => $code, 'title' => $this->settingGroupTitle($code), 'items' => []];
            }
            $groups[$code]['items'][] = [
                'id' => $row['id'],
                'name' => $row['name'],
                'title' => $row['title'],
                'value' => $row['value'],
                'status' => $row['status'],
                'weigh' => $row['weigh'],
            ];
        }
        $order = ['base' => 0, 'seo' => 1, 'collect' => 2];
        uasort($groups, fn($a, $b) => (($order[$a['code']] ?? 99) <=> ($order[$b['code']] ?? 99)) ?: strcmp($a['code'], $b['code']));
        return array_values($groups);
    }

    /** 分组标题（用于前端分组卡片展示） */
    protected function settingGroupTitle(string $code): string
    {
        return match ($code) {
            'base'    => '基础配置',
            'seo'     => 'SEO 配置',
            'collect' => '采集配置',
            default   => $code,
        };
    }

    /** 批量保存站点配置并即时刷新前台（含站点开关） */
    public function batchSave(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $items = $this->request->post('items/a', []);
        if (!$items) {
            $this->error('配置数据不能为空');
        }
        $n = 0;
        foreach ($items as $name => $value) {
            $name = (string)$name;
            if (!preg_match('/^[a-z_][a-z0-9_]{0,59}$/', $name)) {
                continue;
            }
            $id = $this->model->where('name', $name)->value('id');
            $data = ['value' => (string)$value, 'update_time' => time()];
            if ($id) {
                $this->model->where('id', $id)->update($data);
            } else {
                $data += ['name' => $name, 'title' => $name, 'group_code' => 'base',
                          'weigh' => 0, 'status' => 1, 'create_time' => time()];
                $this->model->insert($data);
            }
            $n++;
        }
        SiteCacheService::flush();
        $this->success('保存成功', ['count' => $n]);
    }

    /**
     * 列表内一键改值：只开放白名单字段，长文本/图片地址直接落 fd_setting，
     * 写完统一清站点缓存，避免运营改了值但前台仍是旧内容。
     * Logo 图片本身存 ba_config，仍走 saveLogo()，这里只负责 fd_setting 的四个字段。
     */
    public function quickSet(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $id    = (int)$this->request->post('id/d', 0);
        $field = (string)$this->request->post('field/s', '');
        if ($id <= 0 || !in_array($field, ['value', 'status', 'group_code', 'weigh'], true)) {
            $this->error('参数错误：不允许修改该字段');
        }
        $row = $this->model->where('id', $id)->find();
        if (!$row) {
            $this->error(__('Record not found'));
        }

        $data = [];
        switch ($field) {
            case 'value':
                $value = $this->request->post('value', '', null);
                $value = is_scalar($value) ? (string)$value : '';
                if (mb_strlen($value) > 2000) {
                    $this->error('配置值不能超过 2000 字符');
                }
                $data['value'] = $value;
                break;
            case 'status':
                $value = (int)$this->request->post('value/d', -1);
                if (!in_array($value, [0, 1], true)) {
                    $this->error('状态只能是 0 或 1');
                }
                $data['status'] = $value;
                break;
            case 'group_code':
                $value = trim((string)$this->request->post('value/s', ''));
                if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $value)) {
                    $this->error('分组标识只能包含字母、数字、下划线和短横线');
                }
                $data['group_code'] = $value;
                break;
            default:
                $value = (int)$this->request->post('value/d', -1);
                if ($value < 0 || $value > 9999) {
                    $this->error('权重范围为 0 ~ 9999');
                }
                $data['weigh'] = $value;
                break;
        }
        $data['update_time'] = time();
        $this->model->where('id', $id)->update($data);
        SiteCacheService::flush();
        if ((string)($row['name'] ?? '') === SiteLogoService::FRONT_MODE_KEY) {
            SiteLogoService::flush();
        }
        $this->success('已保存并刷新前台', ['id' => $id, 'field' => $field, 'value' => $data[$field]]);
    }

    /**
     * 站点配置 → Logo 管理：读取文字/图片模式与共用图片地址。
     * 图片地址取自 ba_config.site_logo（与后台顶部、系统配置共用一份图片），
     * 展示模式取自 fd_setting.site_logo_mode，两端因此始终联动而非各存一份。
     */
    public function logo(): void
    {
        $this->success('', [
            'site_logo'      => SiteLogoService::image(),
            'site_logo_mode' => SiteLogoService::configuredFrontMode(),
            'site_name'      => (string)(SiteService::settings()['site_name'] ?? ''),
            'admin_logo_mode' => SiteLogoService::adminMode(),
        ]);
    }

    /** 保存 Logo 模式与图片，写后即时清前后台缓存；验证器 + 服务层双重校验 */
    public function saveLogo(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $mode = (string)$this->request->post('site_logo_mode/s', '');
        $logo = trim((string)$this->request->post('site_logo/s', ''));
        try {
            (new SettingValidate())->scene('saveLogo')->check([
                'site_logo' => $logo, 'site_logo_mode' => $mode,
            ]);
        } catch (\think\exception\ValidateException $e) {
            $this->error($e->getMessage());
        }
        if ($logo !== '' && !preg_match('#^(?:https?://|/)#i', $logo)) {
            $this->error('Logo 图片地址需为 http(s) 地址或站内绝对路径');
        }
        $now = time();
        $id  = $this->model->where('name', SiteLogoService::FRONT_MODE_KEY)->value('id');
        $row = ['value' => $mode, 'update_time' => $now];
        if ($id) {
            $this->model->where('id', $id)->update($row);
        } else {
            $this->model->insert($row + [
                'name' => SiteLogoService::FRONT_MODE_KEY, 'title' => '前台Logo展示模式',
                'group_code' => 'base', 'weigh' => 95, 'status' => 1,
                'create_time' => $now,
            ]);
        }
        $configId = ConfigModel::where('name', 'site_logo')->value('id');
        if ($configId) {
            ConfigModel::where('id', $configId)->update(['value' => $logo]);
        }
        SiteLogoService::flush();
        SiteCacheService::flush();
        SiteService::flush();
        $this->success('Logo 配置已保存，前台即时生效', [
            'site_logo' => $logo, 'site_logo_mode' => $mode,
            'front_mode' => SiteLogoService::frontMode(),
        ]);
    }

    /** 确保「首页搜索板块显隐」配置项存在，使表格列表中始终有 home_search_hidden 列表项 */
    private function ensureHomeSearchHidden(): void
    {
        $exists = $this->model->where('name', 'home_search_hidden')->value('id');
        if ($exists) {
            return;
        }
        $this->model->insert([
            'name'        => 'home_search_hidden',
            'title'       => '首页搜索板块',
            'value'       => '0',
            'group_code'  => 'base',
            'weigh'       => 90,
            'status'      => 1,
            'create_time' => time(),
            'update_time' => time(),
        ]);
    }
}
