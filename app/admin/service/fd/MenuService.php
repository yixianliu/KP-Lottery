<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use app\common\library\Menu;
use think\facade\Db;

/**
 * 后台菜单 + 权限节点安装服务
 * 节点命名与 Backend::initialize() 的 controllerPath/action 保持一致： fd/<controller>/<action>
 *
 * 权限节点是所有后台动作的强制门禁：新增控制器或 action 必须同步登记到 CONTROLLERS，
 * 然后执行 `php think fd:install --menu-only`（或后台重新发布）使节点写入 ba_admin_rule。
 */
class MenuService
{
    public const ROOT_NAME = 'fd';

    /** 控制器清单：name => [标题, 分组, 额外动作 => 按钮标题] */
    public const CONTROLLERS = [
        'article'   => ['文章管理', 'content', [
            'publish'   => '批量发布/下线',
            'sync'      => '同步URL与首页标记',
        ]],
        'category'  => ['栏目管理', 'content', ['tree' => '栏目树', 'stats' => '栏目数据概览', 'structure' => '栏目结构总览']],
        'tag'       => ['标签管理', 'content', ['stats' => '标签使用概览']],
        'block'     => ['首页板块', 'content', []],
        'lottery'   => ['彩种管理', 'data', []],
        'draw'      => ['开奖记录', 'data', ['stats' => '开奖数据概览', 'derive' => '派生字段预览']],
        'tool'      => ['工具入口', 'data', []],
        'trend'     => ['走势图入口', 'data', []],
        'member'    => ['前台会员', 'ops', ['resetpassword' => '重置密码']],
        'searchlog' => ['搜索日志', 'ops', []],
        'ad'        => ['广告位', 'ops', []],
        'link'      => ['链接管理', 'ops', []],
        'setting'   => ['站点配置', 'config', [
            'batchsave' => '批量保存配置',
            'logo'      => '读取Logo配置',
            'savelogo'  => '保存Logo展示模式与图片',
            'quickset'  => '列表内一键改值',
        ]],
        'template'  => ['模板管理', 'config', [
            'stats'         => '模板数据概览',
            'schemes'       => '查看模板库',
            'schemesave'    => '新建/编辑独立模板',
            'schemedelete'  => '删除独立模板',
            'schemetoggle'  => '启停独立模板',
            'cloneviewset'  => '创建独立前台视图副本',
            'catalog'       => '查看模板方案',
            'apply'         => '切换模板',
            'applyglobal'   => '设为全站默认',
            'preview'       => '预览模板',
            'initdefaults'  => '初始化模板配置',
        ]],
        'seo'       => ['SEO 管理', 'config', [
            'pages'         => '查看可配置页面',
            'scan'          => '检测前台全部页面',
            'syncpages'     => '一键同步缺失SEO规则',
            'preview'       => '预览生效SEO',
            'saveglobal'    => '保存全局SEO',
            'initdefaults'  => '初始化SEO配置',
            // 无备案域名适配动作
            'site'          => '读取无备案域名配置',
            'savesite'      => '保存无备案域名配置',
            'saveengines'   => '保存搜索引擎验证',
            'robots'        => '预览robots',
            'sitemap'       => '预览sitemap',
            'submiturls'    => '生成待提交清单',
            'submit'        => '记录SEO提交',
            'marksubmitted' => '标记提交状态',
            'submissions'   => '查看提交记录',
            'health'        => '上线前检查',
            'seeddemo'      => '填充演示数据',
        ]],
        'seoengine' => ['搜索引擎接入', 'config', []],
        'seosubmit' => ['SEO提交记录', 'config', []],
        'dashboard' => ['数据概览', 'config', []],
    ];

    /**
     * 面板型控制器：没有独立 CRUD 模型 / 验证器 / entities 配置，动作清单单独声明。
     * 之所以不并入 CONTROLLERS，是为了不与 FdTest A3/A9 的「控制器-模型-验证器-实体配置」契约冲突。
     * 面板节点仍由 rules() / missingNodes() 统一生成并写入 ba_admin_rule。
     */
    public const PANEL_CONTROLLERS = [
        'collect' => [
            'title'  => '自动采集',
            'group'  => 'data',
            'actions' => [
                'index'       => '查看采集工作台',
                'status'      => '查看实时状态',
                'config'      => '读取采集配置',
                'saveconfig'  => '保存采集配置',
                'toggle'      => '自动采集总开关',
                'sources'     => '查看彩种采集源',
                'savesources' => '保存彩种采集源',
                'tasks'       => '查看采集任务',
                'logs'        => '查看采集日志',
                'run'         => '立即采集',
                'retry'       => '重试失败任务',
                'clean'       => '清理采集日志',
                // 2026-11-17 完整性补采 / 宝塔守护 / 文章采集
                'gapanalyze'        => '比对数据完整性',
                'gapstart'          => '创建遗漏补采批次',
                'gappause'          => '暂停补采批次',
                'gapresume'         => '续传补采批次',
                'gapstatus'         => '查看补采进度',
                'gaprun'            => '手动推进补采',
                'health'            => '查看服务器状态',
                'articlesources'    => '查看文章采集源',
                'savearticlesources'=> '保存文章采集源',
                'articletoggle'     => '文章采集启停',
                'articlerun'        => '立即采集文章',
                'articletasks'      => '查看文章采集任务',
                'articletest'       => '文章规则联调',
                'articlerepair'     => '修复文章栏目与彩种',
                // 2026-11-23 开机号 / 试机号五个站点采集
                'machinerun'        => '一键补采开机号/试机号',
                'machinesites'      => '查看开机号采集站点',
            ],
        ],
    ];

    private const GROUPS = [
        'content' => ['内容管理', 'fa fa-file-text'],
        'data'    => ['开奖与工具', 'fa fa-bar-chart'],
        'ops'     => ['运营与审核', 'fa fa-users'],
        'config'  => ['站点与统计', 'fa fa-cog'],
    ];

    private const BUTTON_TITLES = [
        'index' => '查看', 'add' => '添加', 'edit' => '编辑', 'del' => '删除',
        'sortable' => '排序', 'batch' => '批量修改',
    ];

    /**
     * 已下线的历史功能（2026-11-11 移除）对应的权限节点。
     * 历史库中残留的按钮节点需精确回收（不波及其它 fd 节点）。
     */
    private const RETIRED_NODES = [
        'fd/article/hub', 'fd/article/checkform', 'fd/article/quicksave',
        'fd/article/batchtag', 'fd/article/relations', 'fd/article/repair',
    ];

    /** 统一的动作清单（rules / missingNodes / FdTest 共用，杜绝三处逻辑漂移） */
    public static function actionsFor(string $name, array $extra = []): array
    {
        if (isset(self::PANEL_CONTROLLERS[$name])) {
            return array_keys(self::PANEL_CONTROLLERS[$name]['actions']);
        }
        if ($name === 'dashboard') {
            return ['index'];
        }
        if ($name === 'searchlog') {
            return ['index', 'del'];
        }
        return array_values(array_unique(array_merge(
            array_keys(self::BUTTON_TITLES),
            array_keys($extra)
        )));
    }

    public static function rules(): array
    {
        $groupMenus = [];
        foreach (self::GROUPS as $group => [$title, $icon]) {
            $children = [];
            foreach (self::CONTROLLERS as $name => [$ctrlTitle, $ctrlGroup, $extra]) {
                if ($ctrlGroup !== $group) {
                    continue;
                }
                $children[] = self::menuNode($name, $ctrlTitle, $extra);
            }
            foreach (self::PANEL_CONTROLLERS as $panelName => $panel) {
                if ($panel['group'] !== $group) {
                    continue;
                }
                $children[] = self::menuNode($panelName, $panel['title'], $panel['actions']);
            }
            $groupMenus[] = [
                'type' => 'menu_dir', 'title' => $title, 'name' => self::ROOT_NAME . '/' . $group,
                'path' => self::ROOT_NAME . '/' . $group, 'icon' => $icon,
                'menu_type' => null, 'url' => '', 'component' => '', 'keepalive' => '0',
                'extend' => 'none', 'remark' => '', 'weigh' => 0, 'children' => $children,
            ];
        }

        return [[
            'type' => 'menu_dir', 'title' => '福多多内容站', 'name' => self::ROOT_NAME,
            'path' => self::ROOT_NAME, 'icon' => 'fa fa-database',
            'menu_type' => null, 'url' => '', 'component' => '', 'keepalive' => '0',
            'extend' => 'none', 'remark' => '前台 app\\front + 后台 app\\admin\\fd', 'weigh' => 90,
            'children' => $groupMenus,
        ]];
    }

    /** 菜单指向的后台 Vue 组件路径（与 web/src/views/backend 目录一一对应） */
    public static function component(string $name): string
    {
        return $name === 'dashboard'
            ? '/src/views/backend/fd/dashboard/index.vue'
            : '/src/views/backend/fd/' . $name . '/index.vue';
    }

    private static function menuNode(string $name, string $title, array $extra): array
    {
        $buttons = [];
        $w = 0;
        foreach (self::actionsFor($name, $extra) as $action) {
            $buttons[] = [
                'type' => 'button',
                'title' => self::BUTTON_TITLES[$action] ?? ($extra[$action] ?? $action),
                'name' => self::ROOT_NAME . '/' . $name . '/' . $action,
                'path' => '', 'icon' => '', 'menu_type' => null, 'url' => '', 'component' => '',
                'keepalive' => '0', 'extend' => 'none', 'remark' => '', 'weigh' => $w += 10,
            ];
        }
        // 每个菜单指向独立路由组件（薄壳），避免多个 keepalive 标签页共用同一组件实例
        $component = self::component($name);
        return [
            'type' => 'menu', 'title' => $title, 'name' => self::ROOT_NAME . '/' . $name,
            'path' => self::ROOT_NAME . '/' . $name, 'icon' => 'el-icon-Menu',
            'menu_type' => 'tab', 'url' => '',
            'component' => $component,
            'keepalive' => '1', 'extend' => 'none', 'remark' => '', 'weigh' => 0,
            'children' => $buttons,
        ];
    }

    public static function install(): array
    {
        Menu::create(self::rules(), 0, 'cover');
        $retired = self::purgeRetiredNodes();
        $count = Db::name('admin_rule')->where('name', '=', 'fd')
            ->whereOr('name', 'like', 'fd/%')->count();
        return ['nodes' => $count, 'controllers' => count(self::CONTROLLERS), 'retired_nodes' => $retired];
    }

    /**
     * 清理已下线功能的残留按钮节点：先从角色规则里解绑，再删节点，幂等可重复执行。
     * 只处理白名单内的 6 个节点，不影响任何其它菜单与权限配置。
     */
    public static function purgeRetiredNodes(): int
    {
        $ids = Db::name('admin_rule')->whereIn('name', self::RETIRED_NODES)->column('id');
        if (!$ids) {
            return 0;
        }
        $idSet = array_map('strval', $ids);
        try {
            $groups = Db::name('admin_group')->field('id,rules')->select()->toArray();
            foreach ($groups as $group) {
                $rules = (string)($group['rules'] ?? '');
                if ($rules === '' || $rules === '*') {
                    continue;
                }
                $own = array_values(array_filter(array_map('trim', explode(',', $rules)), fn($v) => $v !== ''));
                $kept = array_values(array_diff($own, $idSet));
                if (count($kept) !== count($own)) {
                    Db::name('admin_group')->where('id', (int)$group['id'])->update(['rules' => implode(',', $kept)]);
                }
            }
        } catch (\Throwable $e) {
            // 角色表结构不同的部署环境：解绑失败也不阻断节点清理
        }
        return Db::name('admin_rule')->whereIn('id', $ids)->delete();
    }

    public static function uninstall(): void
    {
        Menu::delete(self::ROOT_NAME, true);
    }

    /** 权限节点完整性自检：返回缺失节点 */
    public static function missingNodes(): array
    {
        $exists = Db::name('admin_rule')->where('name', 'like', 'fd/%')->column('name');
        $exists = array_flip($exists);
        $expect = [];
        foreach (self::CONTROLLERS as $name => [$title, $group, $extra]) {
            foreach (self::actionsFor($name, $extra) as $action) {
                $expect[] = 'fd/' . $name . '/' . $action;
            }
        }
        foreach (self::PANEL_CONTROLLERS as $name => $panel) {
            foreach (self::actionsFor($name) as $action) {
                $expect[] = 'fd/' . $name . '/' . $action;
            }
        }
        return array_values(array_filter($expect, fn($n) => !isset($exists[$n])));
    }
}
