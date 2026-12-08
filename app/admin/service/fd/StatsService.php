<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use app\admin\service\DashboardService;

/**
 * 内容站「数据概览」统计
 *
 * 本页与主控制台首页展示的是同一批业务数据，统计逻辑统一委托 DashboardService（唯一数据源），
 * 不再重复查库，也不再各自维护表清单；所有查询继承 DashboardService 的缺表降级与缓存策略。
 * 返回值保持本页视图(fd/dashboard/index.vue)原有的扁平 stats 结构，避免影响既有展示与权限。
 */
class StatsService
{
    public static function overview(): array
    {
        $overview = DashboardService::overview([], true);
        $stats    = $overview['stats'] ?? [];
        $site     = $overview['site'] ?? [];

        // 本页热门搜索展示 Top 10（主首页懒加载区为 Top 8）
        $stats['top_search']    = DashboardService::topSearch(10);
        $stats['menu_nodes']    = $site['menu_nodes'] ?? 0;
        $stats['missing_nodes'] = $site['missing_nodes'] ?? [];
        $stats['active_theme']  = $site['theme'] ?? 'classic';
        $stats['template']      = $stats['template'] ?? 0;
        $stats['seo']           = $stats['seo'] ?? 0;

        return $stats;
    }
}
