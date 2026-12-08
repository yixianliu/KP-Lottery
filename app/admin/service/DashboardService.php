<?php
declare(strict_types=1);

namespace app\admin\service;

use app\admin\service\fd\MenuService;
use think\facade\Cache;
use think\facade\Db;

/**
 * 后台首页「福多多内容站 · 运营工作台」数据服务
 *
 * 分层与稳定性约定：
 *  1. 首页只返回当前站点的真实业务数据，不含任何演示数字、随机图表数据、示例组件；
 *  2. 数据查询全部收敛在服务层，控制器只做鉴权与响应，符合 ThinkPHP8 / BuildAdmin 的控制器-服务分层；
 *  3. 内容站表尚未安装时（全新 BuildAdmin 站点）逐项降级为 0 / 空数组，首页不会 500；
 *  4. 快捷入口依据当前管理员已有的菜单权限裁剪，不新增、不绕过任何权限节点与路由；
 *  5. 首屏只查 core()（核心指标 + 待办 + 常用操作 + 站点基础），
 *     趋势 / 热搜 / 最近发布 / 全量统计由前端按需请求 extras()，二者共用同一缓存标签。
 *
 * 唯一统计源：B 套「内容站数据概览」的 StatsService 委托本服务，不再重复查库。
 */
class DashboardService
{
    /** 缓存标签：内容写操作由 SiteCacheService::flush() 统一清理 */
    public const CACHE_TAG = 'fd_dashboard';

    private const CORE_TTL   = 60;
    private const EXTRAS_TTL = 120;

    /** 首屏必需的表计数 */
    private const CORE_TABLES = [
        'article' => 'fd_article', 'category' => 'fd_category', 'tag' => 'fd_tag',
        'draw'    => 'fd_draw', 'member' => 'fd_member',
    ];

    /** 仅非核心区域 / 全量概览需要的表计数 */
    private const EXTRA_TABLES = [
        'lottery' => 'fd_lottery', 'tool' => 'fd_tool', 'trend' => 'fd_trend',
        'block' => 'fd_block', 'link' => 'fd_link', 'expert' => 'fd_expert',
        'search_log' => 'fd_search_log', 'template' => 'fd_template', 'seo' => 'fd_seo',
    ];

    /** 常用入口：path 与 MenuService::rules() 生成的菜单 path 严格一致 */
    private const QUICK_LINKS = [
        ['path' => 'fd/article', 'title' => '发布文章', 'desc' => '选归属、填内容、一步保存', 'icon' => 'fa fa-file-text'],
        ['path' => 'fd/category', 'title' => '栏目管理', 'desc' => '维护导航与文章 URL', 'icon' => 'fa fa-sitemap'],
        ['path' => 'fd/tag', 'title' => '标签管理', 'desc' => '管理文章聚合标签', 'icon' => 'fa fa-tags'],
        ['path' => 'fd/draw', 'title' => '开奖记录', 'desc' => '核对彩种开奖数据', 'icon' => 'fa fa-trophy'],
        ['path' => 'fd/template', 'title' => '模板管理', 'desc' => '切换前台视觉方案', 'icon' => 'fa fa-magic'],
        ['path' => 'fd/seo', 'title' => 'SEO 管理', 'desc' => '配置标题与描述', 'icon' => 'fa fa-search'],
        ['path' => 'fd/expert', 'title' => '达人审核', 'desc' => '处理入驻申请', 'icon' => 'fa fa-user-plus'],
        ['path' => 'fd/collect', 'title' => '自动采集', 'desc' => '查看采集任务与日志', 'icon' => 'fa fa-cloud-download'],
    ];

    /* ------------------------------------------------------------------ *
     * 对外分段数据（首屏 / 懒加载）
     * ------------------------------------------------------------------ */

    /**
     * 首屏核心数据。缓存 key 含权限签名，避免不同管理员互相看到对方的快捷入口。
     *
     * @param array $allowedPaths 当前管理员可见的菜单 path 集合（由 Auth::getMenus() 展开）
     * @param bool  $super        是否超级管理员
     * @param bool  $fresh        手动刷新时跳过读缓存并重算
     */
    public static function core(array $allowedPaths = [], bool $super = false, bool $fresh = false): array
    {
        $allowed = array_values(array_unique($allowedPaths));
        sort($allowed);
        $key = 'fd_dashboard_core_' . md5(implode('|', $allowed) . '|' . ($super ? '1' : '0'));

        if (!$fresh) {
            $cached = self::safeValue(static fn() => Cache::get($key), null);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $data = self::buildCore($allowed, $super);
        self::safeValue(static fn() => Cache::tag(self::CACHE_TAG)->set($key, $data, self::CORE_TTL), null);
        return $data;
    }

    /**
     * 非核心数据（趋势 / 会员增长 / 栏目分布 / 内容状态 / 热搜 / 最近发布 / 全量统计 / 站点细节）。
     * 与管理员权限无关，全站共享一份缓存；$days 仅影响趋势类图表的统计窗口。
     */
    public static function extras(bool $fresh = false, int $days = 7): array
    {
        $days = max(7, min(90, $days));
        $key  = 'fd_dashboard_extras_' . $days;

        if (!$fresh) {
            $cached = self::safeValue(static fn() => Cache::get($key), null);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $data = self::buildExtras($days);
        self::safeValue(static fn() => Cache::tag(self::CACHE_TAG)->set($key, $data, self::EXTRAS_TTL), null);
        return $data;
    }

    /** 合批完整数据：供内容站概览等需要一次性拿全量统计的场景使用 */
    public static function overview(array $allowedPaths = [], bool $super = false): array
    {
        $core   = self::core($allowedPaths, $super);
        $extras = self::extras();

        return [
            'remark'         => '福多多内容站 · 内容运营工作台',
            'updated_at'     => date('Y-m-d H:i:s'),
            'stats'          => array_merge($core['stats'], $extras['stats']),
            'trend'          => $extras['trend'],
            'member_growth'  => $extras['member_growth'] ?? [],
            'category_dist'  => $extras['category_dist'] ?? [],
            'status_dist'    => $extras['status_dist'] ?? [],
            'top_viewed'     => $extras['top_viewed'] ?? [],
            'top_search'     => $extras['top_search'],
            'recent'         => $extras['recent'],
            'todos'          => $core['todos'],
            'quick'          => $core['quick'],
            'site'           => array_merge($core['site'], $extras['site']),
        ];
    }

    /** 热门搜索（内容站概览需要 Top 10，首页懒加载区需要 Top 8） */
    public static function topSearch(int $limit = 8): array
    {
        $limit = max(1, min(50, $limit));
        return self::safeArray(static fn() => Db::name('fd_search_log')
            ->field('keyword, count(id) as total')
            ->group('keyword')
            ->order('total', 'desc')
            ->limit($limit)
            ->select()
            ->toArray());
    }

    /** 内容写操作后清空首页缓存，保证「保存 -> 回首页」看到最新统计 */
    public static function flushCache(): void
    {
        try {
            Cache::tag(self::CACHE_TAG)->clear();
        } catch (\Throwable) {
            // 缓存驱动不可用时不影响业务写入
        }
    }

    /* ------------------------------------------------------------------ *
     * 数据构建
     * ------------------------------------------------------------------ */

    private static function buildCore(array $allowed, bool $super): array
    {
        $stats       = self::counts(false);
        $missingNode = self::safeArray(static fn() => MenuService::missingNodes());
        $theme       = self::activeTheme();

        return [
            'remark'     => '福多多内容站 · 内容运营工作台',
            'updated_at' => date('Y-m-d H:i:s'),
            'scope'      => 'core',
            'stats'      => $stats,
            'todos'      => self::todos($stats, $missingNode, $allowed, $super),
            'quick'      => self::quick($allowed, $super),
            'site'       => [
                'name'          => (string)get_sys_config('site_name'),
                'version'       => (string)get_sys_config('version'),
                'theme'         => $theme,
                'theme_name'    => self::themeName($theme),
                'menu_ready'    => (bool)array_filter($allowed, static fn($path) => str_starts_with((string)$path, 'fd/')),
                'allowed_paths' => $super ? array_values(array_unique(array_merge($allowed, self::allFdPaths()))) : $allowed,
            ],
        ];
    }

    private static function buildExtras(int $days): array
    {
        $stats = self::counts(true);
        return [
            'scope'          => 'extras',
            'days'           => $days,
            'stats'          => $stats,
            'trend'          => self::trend($days),
            'member_growth'  => self::memberGrowth($days),
            'category_dist'  => self::categoryDist(8),
            'status_dist'    => self::statusDist(),
            'top_viewed'     => self::topViewed(5),
            'top_search'     => self::topSearch(8),
            'recent'         => self::recent(),
            'site'           => [
                // 复用全量统计结果，避免对同一张表重复 count
                'seo'           => $stats['seo'] ?? 0,
                'menu_nodes'    => self::safeInt(static fn() => (int)Db::name('admin_rule')->where('name', 'like', 'fd/%')->count()),
                'missing_nodes' => self::safeArray(static fn() => MenuService::missingNodes()),
            ],
        ];
    }

    /** 业务表计数：$full=false 时只查首屏 5 张表，避免首屏 14 次全表 count */
    private static function counts(bool $full): array
    {
        $tables = $full ? array_merge(self::CORE_TABLES, self::EXTRA_TABLES) : self::CORE_TABLES;

        $counts = [];
        foreach ($tables as $key => $table) {
            $counts[$key] = self::safeInt(static fn() => (int)Db::name($table)->count());
        }

        $counts['disabled_article'] = self::safeInt(static fn() => (int)Db::name('fd_article')->where('status', 0)->count());
        $counts['pending_expert']   = self::safeInt(static fn() => (int)Db::name('fd_expert')->where('audit_status', 0)->count());
        $counts['article_today']    = self::safeInt(static fn() => (int)Db::name('fd_article')->whereTime('publish_time', 'today')->count());

        // 昨日发布量：用于「今日发布」KPI 的环比展示（发布时间为 datetime，按自然日区间计数）
        $yStart = date('Y-m-d', strtotime('-1 day')) . ' 00:00:00';
        $yEnd   = date('Y-m-d', strtotime('-1 day')) . ' 23:59:59';
        $counts['article_yesterday'] = self::safeInt(static fn() => (int)Db::name('fd_article')
            ->where('publish_time', '>=', $yStart)
            ->where('publish_time', '<=', $yEnd)
            ->count());

        if ($full) {
            $counts['published']     = self::safeInt(static fn() => (int)Db::name('fd_article')->where('status', 1)->count());
            $counts['article_views'] = self::safeInt(static fn() => (int)Db::name('fd_article')->sum('views'));
            // 别名：前端 KPI / 概览统一使用 views_total
            $counts['views_total']   = $counts['article_views'];
        }

        return $counts;
    }

    /** 近 $days 日发布量：按自然日逐日计数，避免依赖具体数据库的日期函数 */
    private static function trend(int $days = 7): array
    {
        $trend = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day     = date('Y-m-d', strtotime('-' . $i . ' days'));
            $trend[] = [
                'day'   => date('m-d', strtotime($day)),
                'label' => $day,
                'total' => self::safeInt(static fn() => (int)Db::name('fd_article')
                    ->where('publish_time', '>=', $day . ' 00:00:00')
                    ->where('publish_time', '<=', $day . ' 23:59:59')
                    ->count()),
            ];
        }
        return $trend;
    }

    /** 近 $days 日新增会员：fd_member.create_time 为 bigint 时间戳，按当日区间计数 */
    private static function memberGrowth(int $days = 7): array
    {
        $rows = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $day   = date('Y-m-d', strtotime('-' . $i . ' days'));
            $start = (int)strtotime($day . ' 00:00:00');
            $end   = (int)strtotime($day . ' 23:59:59');
            $rows[] = [
                'day'   => date('m-d', strtotime($day)),
                'label' => $day,
                'total' => self::safeInt(static fn() => (int)Db::name('fd_member')
                    ->where('create_time', '>=', $start)
                    ->where('create_time', '<=', $end)
                    ->count()),
            ];
        }
        return $rows;
    }

    /** 栏目内容分布：按文章归属栏目聚合 Top N（未归类文章归入「未分类」） */
    private static function categoryDist(int $limit = 8): array
    {
        return self::safeArray(static fn() => Db::name('fd_article')->alias('a')
            ->join(['fd_category' => 'c'], 'c.id = a.category_id', 'LEFT')
            ->field('COALESCE(NULLIF(c.name, ""), "未分类") as name, count(a.id) as value')
            ->group('a.category_id, c.name')
            ->order('value', 'desc')
            ->limit($limit)
            ->select()
            ->toArray());
    }

    /** 内容状态分布：已发布 / 未启用 */
    private static function statusDist(): array
    {
        $published = self::safeInt(static fn() => (int)Db::name('fd_article')->where('status', 1)->count());
        $disabled  = self::safeInt(static fn() => (int)Db::name('fd_article')->where('status', 0)->count());
        return [
            'published' => $published,
            'disabled'  => $disabled,
            'total'     => $published + $disabled,
        ];
    }

    /** 热门内容：按浏览量 Top N，供首页「热门内容」榜单使用 */
    private static function topViewed(int $limit = 5): array
    {
        return self::safeArray(static fn() => Db::name('fd_article')
            ->field('id, title, url, status, views, publish_time')
            ->order('views', 'desc')
            ->limit($limit)
            ->select()
            ->toArray());
    }

    private static function recent(): array
    {
        return self::safeArray(static fn() => Db::name('fd_article')
            ->field('id, title, url, status, publish_time')
            ->order('id', 'desc')
            ->limit(6)
            ->select()
            ->toArray());
    }

    /** 待办项：只在确实存在问题时出现，避免首页被无意义的提示占据 */
    private static function todos(array $stats, array $missingNode, array $allowed, bool $super): array
    {
        $todos = [];
        $add   = static function (string $key, string $label, int $count, string $path, string $level) use (&$todos, $allowed, $super): void {
            if ($count <= 0) {
                return;
            }
            $todos[] = [
                'key'     => $key,
                'label'   => $label,
                'count'   => $count,
                'path'    => $path,
                'level'   => $level,
                // 控制台首页是每位管理员登录后即可访问的页面，无需 fd/* 权限裁剪
                'enabled' => $super || $path === 'dashboard' || in_array($path, $allowed, true),
            ];
        };

        $add('expert', '待审达人申请', (int)($stats['pending_expert'] ?? 0), 'fd/expert', 'warning');
        $add('draft', '未启用文章', (int)($stats['disabled_article'] ?? 0), 'fd/article', 'info');
        // 缺失节点统一指向主首页的安装指引，不再跳到第二套概览页
        $add('menu', '缺失权限节点', count($missingNode), 'dashboard', 'danger');

        return $todos;
    }

    private static function quick(array $allowed, bool $super): array
    {
        $links = [];
        foreach (self::QUICK_LINKS as $link) {
            $link['enabled'] = $super || in_array($link['path'], $allowed, true);
            $links[]         = $link;
        }
        return $links;
    }

    /** 超管拥有全部节点，即使菜单尚未安装也能看到入口（点击前仍会走框架路由鉴权） */
    private static function allFdPaths(): array
    {
        $names = array_merge(
            array_keys(MenuService::CONTROLLERS),
            array_keys(MenuService::PANEL_CONTROLLERS),
            ['dashboard']
        );
        return array_map(static fn(string $name) => 'fd/' . $name, $names);
    }

    private static function activeTheme(): string
    {
        return (string)self::safeValue(static fn() => \app\front\service\TemplateService::resolve(
            \app\front\service\PageKeyService::analyze('/index.html')
        )['theme'], 'classic');
    }

    private static function themeName(string $code): string
    {
        $names = [
            'classic' => '经典紫（默认）', 'fresh' => '清新蓝绿',
            'sunset'  => '暖阳橙', 'night' => '夜间护眼',
        ];
        return $names[$code] ?? ($code ?: '经典紫（默认）');
    }

    private static function safeInt(callable $fn): int
    {
        return (int)self::safeValue($fn, 0);
    }

    private static function safeArray(callable $fn): array
    {
        return (array)self::safeValue($fn, []);
    }

    /** 表不存在 / 字段缺失 / 服务类未部署 / 缓存不可用时统一降级，保证首页始终可用 */
    private static function safeValue(callable $fn, mixed $default): mixed
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            return $default;
        }
    }
}
