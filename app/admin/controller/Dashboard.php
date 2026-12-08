<?php
declare(strict_types=1);

namespace app\admin\controller;

use app\admin\service\DashboardService;
use app\common\controller\Backend;

/**
 * 后台首页（控制台）
 *
 * 保持原有路由与 dashboard/index 权限节点不变，仅把 BuildAdmin 官方演示数据
 * 替换为「福多多内容站」的真实运营数据；可见入口按当前管理员菜单权限裁剪。
 *
 * 首屏性能优化：同一个 index 动作按 scope 分段返回，不新增任何权限节点：
 *  - scope=core  （默认）核心指标 / 待办 / 常用操作 / 站点基础，前端 onMounted 立即请求；
 *  - scope=extras 趋势 / 热搜 / 最近发布 / 全量统计，前端在区块进入视口时懒加载。
 * 两段数据各带独立缓存，内容写操作后由 SiteCacheService::flush() 统一失效。
 */
class Dashboard extends Backend
{
    public function index(): void
    {
        $scope = (string)$this->request->param('scope/s', 'core');
        $fresh = (bool)$this->request->param('fresh/d', 0);
        $days  = (int)$this->request->param('days/d', 7);

        if ($scope === 'extras') {
            $this->success('', DashboardService::extras($fresh, $days));
            return;
        }

        $paths = $this->flattenMenuPaths($this->auth->getMenus());
        $this->success('', DashboardService::core($paths, $this->auth->isSuperAdmin(), $fresh));
    }

    /**
     * 展开后台菜单树，收集当前管理员实际可见的菜单 path
     * （Auth::getMenus() 已按权限过滤，超管由 isSuperAdmin() 单独放行）
     */
    private function flattenMenuPaths(array $menus): array
    {
        $paths = [];
        foreach ($menus as $menu) {
            if (!empty($menu['path'])) {
                $paths[] = (string)$menu['path'];
            }
            if (!empty($menu['children']) && is_array($menu['children'])) {
                $paths = array_merge($paths, $this->flattenMenuPaths($menu['children']));
            }
        }
        return $paths;
    }
}
