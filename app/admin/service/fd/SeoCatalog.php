<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;
use app\front\service\SeoService;
use app\front\service\SiteService;
use app\front\service\UrlService;

/**
 * SEO 页面目录 + 初始化服务（后台侧）
 *
 * 页面标识（page_key）契约与 app\front\service\SeoService::pageKeys() 完全一致：
 *   global / scene:<场景>（含 scene:trend:chart 走势图详情） / home / about / search / lottery[:code][:detail]
 *   channel:<code> / category:<code> / article:<id> / trend:<code>[:chart] / tool:<code>
 *   tag:<code> / member / url:<相对地址>
 * 后台「从现有页面选择」下拉即由 pages() 生成，管理人员无需记忆标识格式。
 */
class SeoCatalog
{
    public const TYPES = [
        'global' => '全局配置（最低优先级，作用于所有页面）',
        'scene'  => '场景配置（作用于一类页面，如全部文章页）',
        'page'   => '单页配置（最高优先级，只作用于指定页面）',
    ];

    /** 场景通配键与说明 */
    public const SCENES = [
        'scene:home'     => '所有首页', 'scene:channel'  => '所有彩种频道页',
        'scene:category' => '所有栏目列表页', 'scene:article'  => '所有文章详情页',
        'scene:lottery'  => '所有开奖公告页', 'scene:trend'    => '所有走势图页',
        'scene:trend:chart' => '所有走势图详情页',
        'scene:tool'     => '所有工具页', 'scene:search'   => '所有搜索结果页',
        'scene:tag'      => '所有标签聚合页', 'scene:about'   => '所有静态页',
        'scene:member'   => '所有会员页',
    ];

    /**
     * 可配置页面清单（供后台下拉选择，避免手输格式出错）
     * @return array{pages:array,scenes:array,types:array}
     */
    public static function pages(int $articleLimit = 20): array
    {
        $pages = [
            ['page_key' => 'global', 'page_name' => '全站默认（全局配置）', 'page_type' => 'global', 'url' => ''],
            ['page_key' => 'home', 'page_name' => '网站首页', 'page_type' => 'page', 'url' => '/index.html'],
            ['page_key' => 'about', 'page_name' => '关于我们', 'page_type' => 'page', 'url' => '/about.html'],
            ['page_key' => 'search', 'page_name' => '站内搜索', 'page_type' => 'page', 'url' => '/search.html'],
            ['page_key' => 'lottery', 'page_name' => '开奖公告首页', 'page_type' => 'page', 'url' => '/lotteries'],
            ['page_key' => 'member', 'page_name' => '会员 / 达人入驻', 'page_type' => 'page', 'url' => '/app/news/expert/apply'],
        ];

        if (SiteService::tableExists('fd_lottery')) {
            foreach (SiteService::lotteries() as $lottery) {
                $code = (string)$lottery['code'];
                $name = (string)$lottery['name'];
                $pages[] = ['page_key' => 'channel:' . $code, 'page_name' => $name . ' · 频道页', 'page_type' => 'page', 'url' => UrlService::channel($code)];
                $pages[] = ['page_key' => 'lottery:' . $code, 'page_name' => $name . ' · 开奖历史', 'page_type' => 'page', 'url' => UrlService::lotteryList($code)];
                $pages[] = ['page_key' => 'trend:' . $code, 'page_name' => $name . '走势图', 'page_type' => 'page', 'url' => UrlService::trend($code)];
                $pages[] = [
                    'page_key' => 'trend:' . $code . ':chart',
                    'page_name' => $name . ' · 走势图详情',
                    'page_type' => 'page',
                    'url' => UrlService::trendChart($code, 'hmfb'),
                ];
                $pages[] = ['page_key' => 'tool:' . $code, 'page_name' => $name . ' · 工具', 'page_type' => 'page', 'url' => '/tools/' . $code];
            }
        }

        if (SiteService::tableExists('fd_category')) {
            foreach (array_slice(SiteService::categories(), 0, 24) as $category) {
                $lottery = SiteService::lotteryById((int)$category['lottery_id']);
                $pages[] = [
                    'page_key' => 'category:' . (string)$category['code'],
                    'page_name' => (string)$category['name'] . ' · 栏目页',
                    'page_type' => 'page',
                    'url' => UrlService::category((string)($lottery['code'] ?? '3d'), (string)$category['code']),
                ];
            }
        }

        if (SiteService::tableExists('fd_article')) {
            $rows = Db::name('fd_article')->where('status', 1)->field('id,title,url')
                ->order('publish_time', 'desc')->limit(max(1, min(100, $articleLimit)))->select()->toArray();
            foreach ($rows as $row) {
                $pages[] = [
                    'page_key' => 'article:' . (int)$row['id'],
                    'page_name' => '文章 · ' . mb_substr((string)$row['title'], 0, 30),
                    'page_type' => 'page', 'url' => (string)$row['url'],
                ];
            }
        }

        $scenes = [];
        foreach (self::SCENES as $key => $name) {
            $scenes[] = ['page_key' => $key, 'page_name' => $name, 'page_type' => 'scene', 'url' => ''];
        }
        $globalRow = ['seo_title' => '', 'keywords' => '', 'description' => '', 'canonical' => '', 'robots' => 'index,follow'];
        if (SiteService::tableExists('fd_seo')) {
            $row = Db::name('fd_seo')->where('page_key', 'global')->find();
            if ($row) {
                $globalRow = array_intersect_key($row, array_flip(array_keys($globalRow))) + $globalRow;
            }
        }
        return ['pages' => $pages, 'scenes' => $scenes, 'types' => self::TYPES, 'global_row' => $globalRow];
    }

    /**
     * 检测前台全部可配置页面与 SEO 规则的联动状态（2026-11-27）
     *
     * 页面清单复用 pages() 的 page_key 契约并补充标签页 / 移动站，
     * 命中链直接调用前台 SeoService::preview()，保证「后台检测结果」与
     * 「前台实际生效规则」同源；管理人员据此一键同步缺失页面的规则。
     *
     * @return array{list:array,total:int,configured:int,missing:int,scenes:array}
     */
    public static function scanPages(int $articleLimit = 30): array
    {
        $data  = self::pages(max(1, min(100, $articleLimit)));
        $pages = $data['pages'];

        if (SiteService::tableExists('fd_tag')) {
            $tags = Db::name('fd_tag')->field('id,name,code')->limit(50)->select()->toArray();
            foreach ($tags as $tag) {
                $code = (string)($tag['code'] ?: $tag['id']);
                $pages[] = [
                    'page_key' => 'tag:' . $code,
                    'page_name' => '标签 · ' . mb_substr((string)$tag['name'], 0, 30),
                    'page_type' => 'page',
                    'url' => '/tag/' . rawurlencode($code) . '.html',
                ];
            }
        }
        $pages[] = [
            'page_key' => 'url:/m/', 'page_name' => '移动端首页', 'page_type' => 'page', 'url' => '/m/',
        ];

        $seen = [];
        $list = [];
        foreach ($pages as $row) {
            $key = (string)($row['page_key'] ?? '');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $preview = SeoService::preview($key);
            $chain   = $preview['chain'] ?? [];
            $row['configured']     = count($chain) > 0;
            $row['source']         = (string)($chain[0]['type_text'] ?? '内容/站点回退');
            $row['rule_key']       = (string)($chain[0]['key'] ?? '');
            $row['effective_title'] = (string)($preview['seo']['pageTitle'] ?? '');
            $list[] = $row;
        }
        $configured = count(array_filter($list, static fn($row) => !empty($row['configured'])));

        return [
            'list' => $list,
            'total' => count($list),
            'configured' => $configured,
            'missing' => count($list) - $configured,
            'scenes' => $data['scenes'],
        ];
    }

    /**
     * 幂等初始化默认 SEO 配置。
     * 除了全局配置，还会为每个启用彩种的频道 / 开奖历史 / 走势图 / 工具页
     * 预置单页 SEO 记录（跳过已有 page_key，不覆盖已手工配置的内容），
     * 使后台 SEO 管理列表能覆盖全部彩种页面，而不仅是福彩3D。
     *
     * 三个元数据字段留空，表示「不覆盖内容自带 SEO 字段与站点配置」，
     * 由前台 SeoService 逐字段向下回退；管理员填写后才真正生效。
     *
     * @return int 本次新增记录条数
     */
    public static function installDefaults(): int
    {
        if (!SiteService::tableExists('fd_seo') || !SiteService::tableExists('fd_lottery')) {
            return 0;
        }
        $now = time();
        $created = 0;

        // 全局默认配置（仅当不存在时创建）
        // seo_title 保持空，表示「不覆盖，回退到页面原标题 + 站点名」，即全局兜底；
        // keywords / description 从站点配置取值，避免列表显示为空。
        $settings = SiteService::settings();
        if (!Db::name('fd_seo')->where('page_key', 'global')->value('id')) {
            Db::name('fd_seo')->insert([
                'page_key' => 'global', 'page_name' => '全站默认 SEO', 'page_type' => 'global',
                'seo_title' => '', 'keywords' => (string)($settings['site_keywords'] ?? ''),
                'description' => (string)($settings['site_description'] ?? ''), 'canonical' => '',
                'robots' => 'index,follow', 'priority' => 0,
                'remark' => 'seo_title 留空表示全局兜底（回退页面原标题+站点名）；keywords/description 来自站点配置，可按需修改',
                'weigh' => 0, 'status' => 1, 'create_time' => $now, 'update_time' => $now,
            ]);
            $created++;
        }

        // 已存在的单页 page_key 集合，用于幂等跳过（不覆盖已手工配置的记录）
        $existing = array_flip(Db::name('fd_seo')->where('page_type', 'page')->column('page_key'));

        // 为每个启用彩种的频道 / 开奖历史 / 走势图 / 工具页预置单页 SEO 配置
        foreach (SiteService::lotteries() as $lottery) {
            $code = (string)$lottery['code'];
            $name = (string)$lottery['name'];
            $rows = [
                ['page_key' => 'channel:' . $code, 'page_name' => $name . '频道页', 'url' => UrlService::channel($code)],
                ['page_key' => 'lottery:' . $code, 'page_name' => $name . '开奖历史', 'url' => UrlService::lotteryList($code)],
                ['page_key' => 'trend:' . $code, 'page_name' => $name . '走势图', 'url' => UrlService::trend($code)],
                ['page_key' => 'tool:' . $code, 'page_name' => $name . '工具', 'url' => UrlService::tools($code)],
            ];
            foreach ($rows as $row) {
                if (isset($existing[$row['page_key']])) {
                    continue;
                }
                // 从彩种表已有的 seo_title/keywords/description 复用文案，
                // 避免新记录 SEO 标题/关键词为空；缺失时再生成默认值。
                $seoTitle  = (string)($lottery['seo_title']  ?: '');
                $keywords  = (string)($lottery['keywords']   ?: '');
                $desc      = (string)($lottery['description'] ?: '');
                if ($seoTitle === '') {
                    $seoTitle = $name . ($row['page_key'] === 'tool:' . $code ? '工具' : ($row['page_key'] === 'trend:' . $code ? '走势图' : ($row['page_key'] === 'lottery:' . $code ? '开奖历史' : '频道'))) . ' - {site_name}';
                }
                if ($keywords === '') {
                    $keywords = $name . ',福彩,开奖结果,走势图';
                }
                if ($desc === '') {
                    $desc = '{site_name}' . $name . '专区，提供开奖结果、走势图与实用工具，数据持续更新。';
                }
                Db::name('fd_seo')->insert([
                    'page_key'   => $row['page_key'],
                    'page_name'  => $row['page_name'],
                    'page_type'  => 'page',
                    'seo_title'  => $seoTitle,
                    'keywords'   => $keywords,
                    'description'=> $desc,
                    'canonical'  => $row['url'],
                    'robots'     => 'index,follow',
                    'priority'   => 0,
                    'remark'     => 'SEO 标题/关键词/描述自动从彩种配置复用，留空由前台逐字段回落到彩种/站点配置；可按需修改',
                    'weigh'      => 0,
                    'status'     => 1,
                    'create_time'=> $now,
                    'update_time'=> $now,
                ]);
                $existing[$row['page_key']] = true;
                $created++;
            }
        }

        // 走势图详情场景：与列表页 scene:trend 分开配置，优先级更高，
        // {title} 由前台详情页按「彩种 + 走势图入口名称」实时替换。
        if (!Db::name('fd_seo')->where('page_key', 'scene:trend:chart')->value('id')) {
            Db::name('fd_seo')->insert([
                'page_key'   => 'scene:trend:chart',
                'page_name'  => '所有走势图详情页',
                'page_type'  => 'scene',
                'seo_title'  => '{title}-{site_name}',
                'keywords'   => '',
                'description'=> '',
                'canonical'  => '',
                'robots'     => 'index,follow',
                'priority'   => 11,
                'remark'     => '专用于 /zoushi-chart/* 详情页；留空的字段逐项回落到列表场景/全局配置，{title} 取自后台走势图入口名称',
                'weigh'      => 0,
                'status'     => 1,
                'create_time'=> $now,
                'update_time'=> $now,
            ]);
            $created++;
        }

        if ($created) {
            SiteCacheService::flush();
        }
        return $created;
    }
}
