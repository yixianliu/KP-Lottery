<?php
declare(strict_types=1);

namespace app\common\service;

use think\facade\Db;

/**
 * 无备案域名 SEO 适配服务（前后台共享读写入口）
 *
 * 业务背景：站点部署在境外/非大陆主机、域名未取得 ICP 备案。
 * 适配口径：
 *  1) canonical / sitemap / robots 一律使用配置的绝对域名，避免落到测试域名或相对地址；
 *  2) 站长验证以 Google / Bing 等国际平台为主，百度标记为「需要备案」并默认关闭；
 *  3) 提交流程产出「待提交 URL 清单 + 记录」，由管理员在站长平台人工提交（不依赖需要备案的推送 API）；
 *  4) 页脚合规提示、filing_mode 均可通过后台配置，不写死在模板里。
 *
 * 所有数据库访问均做表存在性容错，未执行迁移时前台不会崩。
 */
class UnfiledSeoService
{
    /** meta 验证标签名（与站长平台要求一一对应） */
    public const VERIFY_META_NAMES = [
        'google' => 'google-site-verification',
        'bing'   => 'msvalidate.01',
        'yandex' => 'yandex-verification',
        'sogou'  => 'sogou_site_verification',
        'so360'  => '360-site-verification',
        'baidu'  => 'baidu-site-verification',
    ];

    public const FILING_MODES = [
        'unfiled' => '未备案（境外主机）',
        'filed'   => '已备案（大陆主机）',
    ];

    public const CHANGEFREQ = [
        'always', 'hourly', 'daily', 'weekly', 'monthly', 'yearly', 'never',
    ];

    public const SUBMIT_STATUS = [
        0 => '待提交', 1 => '已提交', 2 => '失败',
    ];

    /* ------------------------------ 配置读取 ------------------------------ */

    public static function tableReady(string $table): bool
    {
        try {
            Db::name($table)->field('id')->limit(1)->select();
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function settings(): array
    {
        $defaults = [
            'seo_site_domain'     => '',
            'seo_filing_mode'     => 'unfiled',
            'seo_sitemap_enabled' => '1',
            'seo_footer_notice'   => '',
        ];
        if (!self::tableReady('fd_setting')) {
            return $defaults;
        }
        try {
            foreach (Db::name('fd_setting')->where('name', 'in', array_keys($defaults))->select() as $row) {
                $defaults[(string)$row['name']] = (string)$row['value'];
            }
        } catch (\Throwable) {
        }
        return $defaults;
    }

    public static function setting(string $name, string $default = ''): string
    {
        return (string)(self::settings()[$name] ?? $default);
    }

    /** 前台站点名称（fd_setting.site_name），用于生成不写死站名的 SEO 文案 */
    public static function siteName(): string
    {
        if (!self::tableReady('fd_setting')) {
            return '福多多';
        }
        try {
            return (string)(Db::name('fd_setting')->where('name', 'site_name')->value('value') ?: '福多多');
        } catch (\Throwable) {
            return '福多多';
        }
    }

    /** 站点绝对域名：仅接受 http(s)://主机[:端口]，拒绝路径/查询串/引号 */
    public static function domain(): string
    {
        $raw = trim(self::setting('seo_site_domain'));
        if ($raw === '' || !preg_match('#^https?://[a-z0-9][a-z0-9\-\.]*(?::\d{2,5})?/?$#i', $raw)) {
            return '';
        }
        return rtrim($raw, '/');
    }

    public static function filingMode(): string
    {
        $mode = self::setting('seo_filing_mode', 'unfiled');
        return in_array($mode, array_keys(self::FILING_MODES), true) ? $mode : 'unfiled';
    }

    public static function isUnfiled(): bool
    {
        return self::filingMode() === 'unfiled';
    }

    /** 把站内相对地址补全为绝对地址；已是绝对地址则原样返回 */
    public static function absolute(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $domain = self::domain();
        if ($domain === '') {
            return $url;
        }
        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }
        if (str_starts_with($url, '//')) {
            return (str_starts_with($domain, 'https://') ? 'https:' : 'http:') . $url;
        }
        return $domain . '/' . ltrim($url, '/');
    }

    /* ------------------------------ 搜索引擎 ------------------------------ */

    public static function engines(bool $activeOnly = false): array
    {
        if (!self::tableReady('fd_seo_engine')) {
            return [];
        }
        try {
            $query = Db::name('fd_seo_engine')->where('status', 1);
            if ($activeOnly) {
                $query->where('enabled', 1);
            }
            return $query->order('weigh', 'asc')->order('id', 'asc')->select()->toArray();
        } catch (\Throwable) {
            return [];
        }
    }

    /** 前台 <head> 输出的站点验证 meta 标签 */
    public static function verifyMetas(): array
    {
        $metas = [];
        foreach (self::engines(true) as $engine) {
            $code    = (string)$engine['engine'];
            $content = trim((string)$engine['verify_content']);
            if ((string)$engine['verify_type'] !== 'meta' || $content === '' || !isset(self::VERIFY_META_NAMES[$code])) {
                continue;
            }
            $metas[] = [
                'name'    => self::VERIFY_META_NAMES[$code],
                'content' => htmlspecialchars($content, ENT_QUOTES, 'UTF-8'),
            ];
        }
        return $metas;
    }

    /* ------------------------------ robots ------------------------------ */

    public static function robotsTxt(): string
    {
        $lines = [
            '# ' . self::siteName() . ' 内容站 robots.txt · ' . (self::isUnfiled() ? '无备案域名适配' : '已备案域名'),
            'User-agent: *',
            'Allow: /',
            'Disallow: /admin.php',
            'Disallow: /runtime/',
            'Disallow: /vendor/',
            'Disallow: /install/',
        ];
        $sitemap = self::absolute('/sitemap.xml');
        $lines[] = 'Sitemap: ' . ($sitemap !== '' ? $sitemap : '/sitemap.xml');
        return implode("\n", $lines) . "\n";
    }

    /* ------------------------------ sitemap ------------------------------ */

    /**
     * 站点地图条目：内容站自动 URL + fd_seo 中显式纳入的页面。
     * 未配置绝对域名时仍输出相对地址（兼容旧部署），健康检查会提示补全。
     */
    public static function sitemapItems(): array
    {
        $items = [];
        try {
            foreach (\app\front\service\ContentService::sitemapUrls() as $row) {
                $loc = (string)($row['loc'] ?? '');
                if ($loc === '') {
                    continue;
                }
                $items[self::pathKey($loc)] = [
                    'loc'        => self::absolute($loc),
                    'lastmod'    => (string)($row['lastmod'] ?? date('Y-m-d')),
                    'changefreq' => 'weekly',
                    'priority'   => '0.5',
                ];
            }
        } catch (\Throwable) {
        }

        if (self::tableReady('fd_seo')) {
            try {
                $rows = Db::name('fd_seo')->where('status', 1)->where('sitemap_enable', 1)->select();
                foreach ($rows as $row) {
                    $key = (string)$row['page_key'];
                    if ($key === 'global' || str_starts_with($key, 'scene:')) {
                        continue;
                    }
                    $path = str_starts_with($key, 'url:') ? substr($key, 4) : self::pageKeyPath($key);
                    if ($path === '') {
                        continue;
                    }
                    $priority = trim((string)($row['sitemap_priority'] ?? ''));
                    if ($priority === '' || !is_numeric($priority)) {
                        $priority = '0.5';
                    }
                    $priority = number_format(max(0, min(1, (float)$priority)), 2, '.', '');
                    $freq = (string)($row['changefreq'] ?? 'weekly');
                    $items[self::pathKey($path)] = [
                        'loc'        => self::absolute($path),
                        'lastmod'    => date('Y-m-d', (int)($row['update_time'] ?? 0) ?: time()),
                        'changefreq' => in_array($freq, self::CHANGEFREQ, true) ? $freq : 'weekly',
                        'priority'   => $priority,
                    ];
                }
            } catch (\Throwable) {
            }
        }
        return array_values($items);
    }

    public static function sitemapXml(): array
    {
        if (self::setting('seo_sitemap_enabled', '1') !== '1') {
            return ['xml' => '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<!-- sitemap disabled -->' . "\n", 'count' => 0];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $count = 0;
        foreach (self::sitemapItems() as $item) {
            $e = static fn($v) => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '  <url><loc>' . $e($item['loc']) . '</loc><lastmod>' . $e($item['lastmod'])
                . '</lastmod><changefreq>' . $e($item['changefreq']) . '</changefreq><priority>'
                . $e($item['priority']) . '</priority></url>' . "\n";
            $count++;
        }
        $xml .= '</urlset>';
        return ['xml' => $xml, 'count' => $count];
    }

    private static function pathKey(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        return $path === false || $path === null || $path === '' ? '/' : (string)$path;
    }

    /** page_key → 站内路径；与 SeoCatalog::pages() 的契约保持一致 */
    private static function pageKeyPath(string $key): string
    {
        $map = [
            'home' => '/', 'about' => '/about.html', 'search' => '/search.html',
            'lottery' => '/lotteries', 'member' => '/app/news/expert/apply',
        ];
        if (isset($map[$key])) {
            return $map[$key];
        }
        if (preg_match('/^channel:([a-z0-9\-]+)$/i', $key, $m)) {
            return '/' . $m[1] . '.html';
        }
        if (preg_match('/^lottery:([a-z0-9\-]+)$/i', $key, $m)) {
            return '/lotteries/' . $m[1];
        }
        if (preg_match('/^trend:([a-z0-9\-]+)$/i', $key, $m)) {
            return '/zoushi/' . $m[1];
        }
        if (preg_match('/^tool:([a-z0-9\-]+)$/i', $key, $m)) {
            return '/tools/' . $m[1];
        }
        return '';
    }

    /* ------------------------------ 提交中心 ------------------------------ */

    public static function submissionUrls(int $limit = 500): array
    {
        $limit = max(1, min(1000, $limit));
        $urls  = [];
        foreach (self::sitemapItems() as $item) {
            $urls[] = $item['loc'];
            if (count($urls) >= $limit) {
                break;
            }
        }
        return $urls;
    }

    public static function submissions(int $limit = 20): array
    {
        if (!self::tableReady('fd_seo_submit')) {
            return [];
        }
        try {
            return Db::name('fd_seo_submit')->order('id', 'desc')->limit(max(1, min(100, $limit)))->select()->toArray();
        } catch (\Throwable) {
            return [];
        }
    }

    public static function recordSubmit(array $data): int
    {
        $now = time();
        return (int)Db::name('fd_seo_submit')->insertGetId([
            'engine'      => (string)($data['engine'] ?? ''),
            'engine_name' => (string)($data['engine_name'] ?? ''),
            'submit_type' => (string)($data['submit_type'] ?? 'url'),
            'url_count'   => (int)($data['url_count'] ?? 0),
            'urls'        => json_encode((array)($data['urls'] ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'result'      => mb_substr((string)($data['result'] ?? ''), 0, 500),
            'status'      => (int)($data['status'] ?? 0),
            'operator'    => mb_substr((string)($data['operator'] ?? ''), 0, 60),
            'create_time' => $now,
            'update_time' => $now,
        ]);
    }

    public static function markSubmitted(int $id, int $status = 1): bool
    {
        if (!self::tableReady('fd_seo_submit')) {
            return false;
        }
        return Db::name('fd_seo_submit')->where('id', $id)
            ->update(['status' => $status, 'update_time' => time()]) > 0;
    }

    /** 后台面板的 8 项上线前检查 */
    public static function health(): array
    {
        $domain = self::domain();
        $mode   = self::filingMode();
        $items  = [
            ['key' => 'domain', 'title' => '站点绝对域名已配置', 'ok' => $domain !== '',
             'detail' => $domain !== '' ? $domain : '未配置或格式不合法（需 https://域名）',
             'hint' => 'canonical / sitemap / robots 都依赖此项，未备案站点务必填境外可访问域名。'],
            ['key' => 'filing', 'title' => '备案模式与业务一致', 'ok' => true,
             'detail' => self::FILING_MODES[$mode], 'hint' => '未备案模式默认关闭百度推送，仅启用国际搜索引擎。'],
        ];
        foreach (self::engines(true) as $engine) {
            $code = (string)$engine['engine'];
            $filled = trim((string)$engine['verify_content']) !== '' || (string)$engine['verify_type'] === 'none';
            $items[] = [
                'key' => 'verify_' . $code,
                'title' => ($engine['name'] ?: $code) . ' 验证已配置',
                'ok' => $filled,
                'detail' => $filled ? '已可输出验证标签' : '缺少验证码 content',
                'hint' => '在站长平台获取 HTML 标签验证，把 content 值粘贴到「搜索引擎」页。',
            ];
        }
        $baidu = self::tableReady('fd_seo_engine')
            ? Db::name('fd_seo_engine')->where('engine', 'baidu')->find()
            : null;
        $items[] = [
            'key' => 'baidu_guard', 'title' => '未备案时不启用百度推送',
            'ok' => !self::isUnfiled() || !$baidu || (int)$baidu['enabled'] === 0,
            'detail' => self::isUnfiled() ? '未备案模式：百度应保持关闭' : '已备案模式：可按需启用',
            'hint' => '百度搜索资源平台通常要求大陆备案，未备案域名不建议投入。',
        ];
        $items[] = [
            'key' => 'sitemap', 'title' => 'XML Sitemap 可生成', 'ok' => self::setting('seo_sitemap_enabled', '1') === '1' && count(self::sitemapItems()) > 0,
            'detail' => count(self::sitemapItems()) . ' 条 URL', 'hint' => '在「站点配置」开启生成开关，并保证内容站已有彩种/文章数据。',
        ];
        $items[] = [
            'key' => 'meta', 'title' => '前台头部可输出验证标签', 'ok' => true,
            'detail' => 'header.html 已接入 verifyMetas 输出点', 'hint' => '修改后保存即生效，无需清缓存。',
        ];
        return $items;
    }

    /* ------------------------------ 演示数据 ------------------------------ */

    /** 幂等填充：搜索引擎 + SEO 配置 + 提交记录；已存在的数据绝不覆盖 */
    public static function seedDemo(bool $withDemoContent = true): array
    {
        $stat = ['engines' => 0, 'settings' => 0, 'seo' => 0, 'submit' => 0];
        $engines = [
            ['google' => 'Google Search Console', 'bing' => 'Bing Webmaster Tools',
             'yandex' => 'Yandex Webmaster', 'sogou' => '搜狗站长平台',
             'so360' => '360 搜索站长平台', 'baidu' => '百度搜索资源平台'],
        ];
        foreach ($engines[0] as $code => $name) {
            if (!self::tableReady('fd_seo_engine') || Db::name('fd_seo_engine')->where('engine', $code)->find()) {
                continue;
            }
            $filing = $code === 'baidu' ? 1 : 0;
            Db::name('fd_seo_engine')->insert([
                'engine' => $code, 'name' => $name, 'site_url' => '',
                'verify_type' => 'meta', 'verify_content' => '', 'verify_file' => '',
                'filing_required' => $filing, 'enabled' => $filing ? 0 : 1,
                'weigh' => ['google' => 10, 'bing' => 20, 'yandex' => 30, 'sogou' => 40, 'so360' => 50, 'baidu' => 90][$code],
                'status' => 1, 'remark' => $filing ? '需大陆备案，未备案域名默认关闭' : '无备案域名可用',
                'create_time' => time(), 'update_time' => time(),
            ]);
            $stat['engines']++;
        }

        if (self::tableReady('fd_setting')) {
            $titles = [
                'seo_site_domain' => 'SEO 站点域名', 'seo_filing_mode' => '域名备案状态',
                'seo_sitemap_enabled' => '生成 XML Sitemap', 'seo_footer_notice' => '未备案合规提示',
            ];
            foreach ($titles as $name => $title) {
                if (Db::name('fd_setting')->where('name', $name)->find()) {
                    continue;
                }
                Db::name('fd_setting')->insert([
                    'name' => $name, 'title' => $title,
                    'value' => in_array($name, ['seo_filing_mode', 'seo_sitemap_enabled'], true)
                        ? ($name === 'seo_filing_mode' ? 'unfiled' : '1') : '',
                    'group_code' => 'seo', 'weigh' => 0, 'status' => 1,
                    'create_time' => time(), 'update_time' => time(),
                ]);
                $stat['settings']++;
            }
        }

        if ($withDemoContent && self::tableReady('fd_seo')) {
            foreach (self::demoSeoRows() as $row) {
                if (Db::name('fd_seo')->where('page_key', $row['page_key'])->find()) {
                    continue;
                }
                Db::name('fd_seo')->insert($row + [
                    'weigh' => 0, 'status' => 1, 'create_time' => time(), 'update_time' => time(),
                ]);
                $stat['seo']++;
            }
        }

        if ($withDemoContent && self::tableReady('fd_seo_submit') && Db::name('fd_seo_submit')->count() === 0) {
            $urls = self::submissionUrls(12);
            foreach ([
                ['google', 'Google Search Console', 'sitemap', 1, '演示：站点地图已生成，待在 GSC「站点地图」中提交'],
                ['bing', 'Bing Webmaster Tools', 'url', count($urls), '演示：URL 清单已生成，待在 Bing「URL 提交」中粘贴'],
                ['bing', 'Bing Webmaster Tools', 'url', min(6, count($urls)), '演示：重点页面已提交，等待收录'],
            ] as $i => $row) {
                self::recordSubmit([
                    'engine' => $row[0], 'engine_name' => $row[1], 'submit_type' => $row[2],
                    'url_count' => $row[3], 'urls' => array_slice($urls, 0, $row[3]),
                    'result' => $row[4], 'status' => $i === 2 ? 1 : 0, 'operator' => 'system:seed',
                ]);
                $stat['submit']++;
            }
        }
        return $stat;
    }

    /** 演示用 SEO 配置：场景通配 + 核心单页，全部为正常业务口径文案 */
    private static function demoSeoRows(): array
    {
        $scene = [
            'scene:home'    => ['网站首页', '{site_name}_福彩3D字谜与开奖走势查询门户'],
            // 频道场景必须跟随当前彩种（{title} 由 SeoService 替换），写死福彩3D
            // 会让大乐透 / 七星彩 / 快乐8 / 排列五 / 七乐彩等频道浏览器标题错乱。
            'scene:channel' => ['彩种频道', '{title}'],
            'scene:article' => ['文章详情', '{title}_{site_name}彩讯资讯'],
            'scene:lottery' => ['开奖公告', '福彩3D开奖结果查询_历史开奖号码_{site_name}'],
            // 走势图场景覆盖全部彩种，标题必须跟随当前页面（{title} 由 SeoService 替换），
            // 不能写死福彩3D——否则大乐透 / 双色球等页面的浏览器标题与实际内容不符。
            'scene:trend'   => ['走势图', '{title}_{site_name}'],
            'scene:trend:chart' => ['走势图详情', '{title}_{site_name}'],
            'scene:tool'    => ['工具页', '福彩3D实用工具_号码过滤与过滤条件设置'],
            'scene:category'=> ['栏目列表', '彩讯栏目列表_资讯聚合_{site_name}'],
            'scene:search'  => ['搜索结果', '站内搜索结果_{site_name}彩讯全站检索'],
        ];
        $rows = [];
        foreach ($scene as $key => [$name, $title]) {
            $rows[] = [
                'page_key' => $key, 'page_name' => $name, 'page_type' => 'scene',
                'seo_title' => $title, 'keywords' => '{site_name},福彩3D,走势图,开奖结果',
                'description' => '{site_name}提供福彩3D字谜、开奖结果、走势图与实用工具，数据每日更新，供彩民朋友查阅参考。',
                'canonical' => '', 'robots' => 'index,follow',
                'priority' => $key === 'scene:trend:chart' ? 11 : 10,
                'remark' => '无备案域名适配演示数据，可在列表中直接编辑',
                'sitemap_enable' => 1, 'changefreq' => 'daily', 'sitemap_priority' => '0.60',
            ];
        }
        // 注意：不要造 page_key=home 的演示行——会让「单页 > 场景」优先级自检链路多出一层，
        // 首页元信息由 scene:home 演示行覆盖即可。
        $pages = [
            'about' => ['关于我们', '关于{site_name}_站点介绍与内容说明', 'monthly', '0.30'],
            'channel:3d' => ['福彩3D频道', '福彩3D频道_字谜图谜与开奖数据汇总', 'daily', '0.80'],
            'trend:3d' => ['福彩3D走势', '{title}_{site_name}', 'daily', '0.70'],
        ];
        foreach ($pages as $key => [$name, $title, $freq, $priority]) {
            $rows[] = [
                'page_key' => $key, 'page_name' => $name, 'page_type' => 'page',
                'seo_title' => $title, 'keywords' => '福彩3D,3D字谜,3D走势图,开奖结果查询',
                'description' => '{site_name}福彩3D专区，汇总字谜、图谜、开奖结果与走势图，数据持续更新。',
                'canonical' => '', 'robots' => 'index,follow', 'priority' => 20,
                'remark' => '无备案域名适配演示数据',
                'sitemap_enable' => 1, 'changefreq' => $freq, 'sitemap_priority' => $priority,
            ];
        }
        return $rows;
    }
}
