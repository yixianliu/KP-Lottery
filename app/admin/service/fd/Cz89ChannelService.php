<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;
use app\front\service\SiteService;

/**
 * 牛彩网频道栏目采集适配器（2026-11-21）
 *
 * 站点 http://www.cz89.com/{3d,ssq,p3} 是服务端渲染的频道页：
 *   - 频道首页由多个 <div class="commenListBox"> 区块组成，每个区块头
 *     <h4><a class="title" href="/3d/item_3.htm">3D图谜</a></h4> 即一个「栏目」，
 *     区块内 <ul class="commenlist"><li><a href="/read_xxx.htm">标题</a></li> 为该栏目的文章。
 *   - 栏目独立列表页 /3d/item_3.htm?p=N 用 <ul class="listpage list clearfix"> 承载文章，支持分页。
 *   - 文章详情 /read_xxx.htm：标题 <h5>、日期 <p class="text-grey">发表于：…</p>、
 *     正文 <div class="detail">…</div>。
 *
 * 一个频道源 = 一个彩票频道；每篇文章按「所属源站栏目名」映射到本站 fd_category：
 *   命中 COLUMN_ALIAS 精确别名 → 既有栏目 code；未命中 → 以 cz89-{频道}-{itemId} 为 code
 *   幂等创建栏目（栏目不存在则创建，如产品要求）。lottery_id 恒取频道对应彩种。
 *
 * 与 NiucaiNewsService 同构：collectBatch 产出归一化列表项，交由 ArticleCollectService
 * 既有的去重 / 任务幂等 / 正文净化 / 入库 / 日志流程，零改动调度框架。
 */
class Cz89ChannelService
{
    public const DRIVER = 'cz89';
    public const SITE_URL = 'http://www.cz89.com';

    /** URL 频道段 → 本站彩种 code（fd_lottery.code） */
    public const CHANNEL_LOTTERY = [
        '3d'  => '3d',
        'ssq' => 'ssq',
        'p3'  => 'p3',
    ];

    /**
     * 频道 → 源站栏目名（归一化：小写、去空白/斜杠）→ [本站栏目 code, 展示名]。
     * 按频道分层避免跨频道同名栏目（如「热门文章」「胆码条件」）互相覆盖。
     * 命中则复用既有栏目；未命中则按 item 页 ID 幂等创建新栏目。
     */
    public const COLUMN_ALIAS = [
        // ---- 福彩3D ----
        '3d' => [
            '3d预测'      => ['3dyc',  '3d预测'],
            '福彩3d预测'  => ['3dyc',  '3d预测'],
            '3d图谜'      => ['3dtm',  '3D图谜'],
            '福彩3d图谜'  => ['3dtm',  '3D图谜'],
            '3d字谜'      => ['3dzm',  '3d字谜'],
            '福彩3d字谜'  => ['3dzm',  '3d字谜'],
            '解太湖'      => ['3djth', '解太湖'],
            '太湖字谜'    => ['3djth', '解太湖'],
            '3d技巧'      => ['3djq',  '3d技巧'],
            '3d条件'      => ['3dtj',  '3d条件'],
            '胆码条件'    => ['3ddm',  '胆码'],
            '杀码条件'    => ['3dsm',  '3d杀码'],
            '胆码'        => ['3ddm',  '胆码'],
            '杀码'        => ['3dsm',  '3d杀码'],
        ],
        // ---- 双色球 ----
        'ssq' => [
            '双色球预测'  => ['ssqyc', '双色球预测'],
            '热门文章'    => ['ssqyc', '双色球预测'],
            '字图谜'      => ['ssqzm', '双色球字图谜'],
            '双色球字图谜'=> ['ssqzm', '双色球字图谜'],
            '双色球条件'  => ['ssqtj', '双色球条件'],
            '双色球技巧'  => ['ssqjq', '双色球技巧'],
            '杀红'        => ['ssqsh', '双色球杀红'],
            '杀蓝'        => ['ssqsl', '双色球杀蓝'],
        ],
        // ---- 排列三 ----
        'p3' => [
            'p3预测'      => ['p3yc',  'p3预测'],
            '热门文章'    => ['p3yc',  'p3预测'],
            'p3图谜'      => ['p3tm',  'P3图谜'],
            'p3字谜'      => ['p3zm',  'p3字谜'],
            'p3技巧'      => ['p3jq',  'P3技巧'],
            'p3条件'      => ['p3tj',  'P3条件'],
            '和尾条件'    => ['p3hw',  'P3和尾条件'],
        ],
    ];

    /** 写入 rule 的驱动配置片段（非正则，验证器豁免） */
    public const RULE = [
        'driver'      => self::DRIVER,
        'site_url'    => self::SITE_URL,
        'pages'       => 2,   // 每个栏目最多抓取的列表页数
        'per_column'  => 20,  // 每个栏目每轮最多候选文章数
    ];

    /** @var array<string,int> 栏目 code → category_id，单次运行内缓存 */
    private static array $categoryCache = [];

    /** 是否 cz89 频道驱动：rule 显式声明优先，其次按 www.cz89.com 域名识别 */
    public static function isCz89(array $rule = [], string $baseUrl = ''): bool
    {
        if (strtolower(trim((string)($rule['driver'] ?? ''))) === self::DRIVER) {
            return true;
        }
        return self::channelOf($baseUrl) !== '';
    }

    /** 从 URL 解析频道段（3d/ssq/p3），非本站频道返回空串 */
    public static function channelOf(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
        if ($host !== '' && !str_ends_with($host, 'cz89.com')) {
            return '';
        }
        $path = trim((string)(parse_url($url, PHP_URL_PATH) ?? ''), '/');
        $first = strtolower(explode('/', $path)[0] ?? '');
        return isset(self::CHANNEL_LOTTERY[$first]) ? $first : '';
    }

    /** 频道 → 本站彩种 ID（fd_lottery），站点未配置时回落内置 ID */
    public static function lotteryId(string $channel): int
    {
        $code = self::CHANNEL_LOTTERY[$channel] ?? '';
        if ($code === '') {
            return 0;
        }
        try {
            $id = (int)Db::name('fd_lottery')->where('code', $code)->value('id');
            if ($id > 0) {
                return $id;
            }
        } catch (\Throwable) {
        }
        return ['3d' => 1, 'ssq' => 2, 'p3' => 3][$channel] ?? 0;
    }

    /** 驱动规则（按频道生成 site_url），供种子/后台自动注入 */
    public static function rule(string $channel): array
    {
        return array_merge(self::RULE, [
            'site_url' => self::SITE_URL . '/' . $channel,
            'channel'  => $channel,
        ]);
    }

    /**
     * 幂等安装三个频道采集源（迁移 / 自检共用）。
     * 以 list_url 判重；已存在的源只补齐 driver 规则与彩种，不覆盖管理员改过的名称/启停。
     *
     * @return array{created:int,updated:int}
     */
    public static function installSources(): array
    {
        $result = ['created' => 0, 'updated' => 0];
        if (!self::tablesReady()) {
            return $result;
        }
        $now = time();
        $names = ['3d' => '牛彩网福彩3D文章', 'ssq' => '牛彩网双色球文章', 'p3' => '牛彩网排列三文章'];
        foreach (self::CHANNEL_LOTTERY as $channel => $_) {
            $url = self::SITE_URL . '/' . $channel;
            $row = Db::name('fd_collect_article_source')->where('list_url', $url)->find();
            $rule = array_merge(ArticleCollectService::DEFAULT_RULE, self::rule($channel));
            if ($row) {
                $existing = json_decode((string)$row['rule'], true);
                $merged = array_merge(is_array($existing) ? $existing : [], $rule);
                Db::name('fd_collect_article_source')->where('id', (int)$row['id'])->update([
                    'rule' => json_encode($merged, JSON_UNESCAPED_UNICODE),
                    'lottery_id' => self::lotteryId($channel),
                    'update_time' => $now,
                ]);
                $result['updated']++;
                continue;
            }
            Db::name('fd_collect_article_source')->insert([
                'name' => $names[$channel] ?? ('牛彩网' . $channel . '文章'),
                'list_url' => $url,
                'rule' => json_encode($rule, JSON_UNESCAPED_UNICODE),
                'publish_mode' => 'draft',
                'category_id' => 0,
                'lottery_id' => self::lotteryId($channel),
                'enabled' => 1,
                'weigh' => 10,
                'status' => 1,
                'last_fetch_time' => 0, 'last_article_key' => '', 'last_error' => '',
                'consecutive_failures' => 0,
                'create_time' => $now, 'update_time' => $now,
            ]);
            $result['created']++;
        }
        return $result;
    }

    /** 迁移时预建全部别名栏目（幂等），使后台/前台立即可见 */
    public static function installCategories(): array
    {
        $result = ['created' => 0, 'exists' => 0];
        if (!self::tablesReady()) {
            return $result;
        }
        foreach (self::CHANNEL_LOTTERY as $channel => $_) {
            $lotteryId = self::lotteryId($channel);
            foreach (self::COLUMN_ALIAS[$channel] ?? [] as $spec) {
                $code = self::ensureCategory($channel, $spec[0], $spec[1], $lotteryId);
                if ($code > 0) {
                    $result['exists']++;
                }
            }
        }
        return $result;
    }

    public static function tablesReady(): bool
    {
        return SiteService::tableExists('fd_collect_article_source')
            && SiteService::tableExists('fd_category');
    }

    /**
     * 源站栏目 → 本站栏目 ID（不存在则幂等创建）。
     *
     * @return int category_id，失败返回 0
     */
    public static function ensureCategory(string $channel, string $code, string $name, int $lotteryId = 0): int
    {
        $cacheKey = $channel . ':' . $code;
        if (isset(self::$categoryCache[$cacheKey])) {
            return self::$categoryCache[$cacheKey];
        }
        if ($lotteryId <= 0) {
            $lotteryId = self::lotteryId($channel);
        }
        if ($lotteryId <= 0 || $code === '') {
            return 0;
        }
        try {
            $row = Db::name('fd_category')->where('lottery_id', $lotteryId)->where('code', $code)
                ->field('id')->find();
            if (!$row) {
                $now = time();
                Db::name('fd_category')->insert([
                    'lottery_id' => $lotteryId, 'pid' => 0, 'code' => $code,
                    'name' => mb_substr($name !== '' ? $name : $code, 0, 100),
                    'seo_title' => '', 'keywords' => '', 'description' => '', 'icon' => '',
                    'is_nav' => 1, 'weigh' => 0, 'status' => 1,
                    'create_time' => $now, 'update_time' => $now,
                ]);
                $row = ['id' => Db::name('fd_category')->getLastInsID()];
            }
            self::$categoryCache[$cacheKey] = (int)$row['id'];
            return self::$categoryCache[$cacheKey];
        } catch (\Throwable $e) {
            CollectService::log('error', 'article', 'cz89 栏目创建失败', [
                'channel' => $channel, 'code' => $code, 'error' => $e->getMessage(),
            ], 'article');
            return 0;
        }
    }

    /** 清空栏目缓存（长驻进程 / 测试中后台改栏目后调用） */
    public static function clearCategoryCache(): void
    {
        self::$categoryCache = [];
    }

    /**
     * 多彩种栏目 × 多页批量拉取候选列表。
     *
     * @param callable $fetch fn(string $url): mixed 由主流程注入，测试桩与真实 HTTP 同一出口
     * @return array{items:array,stats:array}
     */
    public static function collectBatch(array $source, callable $fetch, int $limit, int $maxPages = 2): array
    {
        $stats = ['columns' => 0, 'pages' => 0, 'requests' => 0, 'failed' => 0];
        $rule = is_array($source['rule'] ?? null) ? $source['rule'] : self::RULE;
        $channel = self::channelOf((string)($source['list_url'] ?? ''))
            ?: strtolower(trim((string)($rule['channel'] ?? '')));
        if (!isset(self::CHANNEL_LOTTERY[$channel])) {
            throw new \RuntimeException('无法识别 cz89 频道（应为 /3d、/ssq 或 /p3）');
        }
        $lotteryId = self::lotteryId($channel);

        $channelUrl = self::SITE_URL . '/' . $channel;
        $home = $fetch($channelUrl);
        $stats['requests']++;
        $columns = self::parseColumns($home, $channel, $channelUrl);
        $stats['columns'] = count($columns);
        if (!$columns) {
            throw new \RuntimeException('频道页未解析到栏目，源站结构可能已变更');
        }

        $pages = max(1, min(30, (int)($rule['pages'] ?? $maxPages)));
        $perColumn = max(1, min(200, (int)($rule['per_column'] ?? 20)));

        $buckets = [];
        $seen = [];
        foreach ($columns as $column) {
            $categoryId = self::resolveColumnCategory($channel, $column, $lotteryId);
            $bucket = [];
            for ($page = 1; $page <= $pages; $page++) {
                $url = $column['url'] . (str_contains($column['url'], '?') ? '&' : '?') . 'p=' . $page;
                $stats['requests']++;
                try {
                    $raw = $fetch($url);
                    $rows = self::parseColumnList($raw, $column['url']);
                } catch (\Throwable) {
                    $stats['failed']++;
                    continue;
                }
                if (!$rows) {
                    break;
                }
                foreach ($rows as $row) {
                    $key = (string)($row['article_key'] ?? '');
                    if ($key === '' || isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $row['category_id'] = $categoryId;
                    $row['lottery_id'] = $lotteryId;
                    $bucket[] = $row;
                    if (count($bucket) >= $perColumn) {
                        break 2;
                    }
                }
                $stats['pages']++;
            }
            $buckets[] = $bucket;
        }

        if ($stats['requests'] > 0 && $stats['failed'] === $stats['requests']) {
            throw new \RuntimeException('cz89 频道页与栏目页全部抓取失败，请检查数据源连通性');
        }

        // 轮询合并：各栏目均衡入选，避免前一个栏目吃满配额
        $items = [];
        $maxBucket = 0;
        foreach ($buckets as $bucket) {
            $maxBucket = max($maxBucket, count($bucket));
        }
        for ($i = 0; $i < $maxBucket; $i++) {
            foreach ($buckets as $bucket) {
                if (isset($bucket[$i])) {
                    $items[] = $bucket[$i];
                }
            }
        }
        return ['items' => $items, 'stats' => $stats];
    }

    /** 栏目名 → 别名 code；未命中则用 item 页 ID 生成稳定 code 并幂等建栏目 */
    private static function resolveColumnCategory(string $channel, array $column, int $lotteryId): int
    {
        $name = self::normalizeName((string)($column['name'] ?? ''));
        $spec = self::COLUMN_ALIAS[$channel][$name] ?? null;
        if (is_array($spec)) {
            $code = (string)$spec[0];
            $display = (string)($spec[1] ?? $column['name']);
        } else {
            $code = 'cz89-' . $channel . '-item' . (int)($column['item_id'] ?? 0);
            $display = (string)($column['name'] ?? $code);
        }
        return self::ensureCategory($channel, $code, $display, $lotteryId);
    }

    /** 归一化栏目名：小写、去空白与常见分隔符 */
    public static function normalizeName(string $name): string
    {
        $name = preg_replace('/[\s\/\\\-—_·,，。.:：;；"\'()（）\[\]【】]/u', '', $name) ?? $name;
        return mb_strtolower(trim($name));
    }

    /**
     * 频道首页 → 栏目列表：[{name, item_id, url}]。
     * 同时解析 <h4 class=title> 区块头与顶部导航的 item_N.htm 链接，按 item ID 去重。
     */
    public static function parseColumns($body, string $channel, string $baseUrl): array
    {
        $html = is_string($body) ? $body : '';
        if ($html === '') {
            return [];
        }
        $columns = [];
        $seen = [];
        $add = function (string $href, string $name) use (&$columns, &$seen, $channel, $baseUrl): void {
            $itemId = self::itemId((string)(parse_url($href, PHP_URL_PATH) ?? ''));
            if ($itemId <= 0 || self::channelOf($href) !== $channel) {
                return;
            }
            $key = $channel . ':' . $itemId;
            if (isset($seen[$key]) || $name === '') {
                return;
            }
            $seen[$key] = true;
            $columns[] = [
                'name' => mb_substr($name, 0, 100),
                'item_id' => $itemId,
                'url' => self::absolute($href, $baseUrl),
            ];
        };

        // 区块头：<h4><a class="title" href="/3d/item_3.htm">3D图谜</a>
        if (preg_match_all('#<h4\b[^>]*>\s*<a\b[^>]*class=["\'][^"\']*title[^"\']*["\'][^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', $html, $m)) {
            foreach ($m[1] as $i => $href) {
                $add($href, self::plain($m[2][$i]));
            }
        }
        // 顶部导航：<a href="/3d/item_2.htm" ...>3D预测</a>（区块头未覆盖的栏目）
        if (preg_match_all('#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', $html, $m)) {
            foreach ($m[1] as $i => $href) {
                $path = strtolower((string)(parse_url($href, PHP_URL_PATH) ?? ''));
                if (preg_match('#/' . preg_quote($channel, '#') . '/item_\d+\.htm#i', $path) !== 1) {
                    continue;
                }
                $add($href, self::plain($m[2][$i]));
            }
        }
        return $columns;
    }

    /** 栏目列表页 → 归一化文章项 */
    public static function parseColumnList($body, string $baseUrl): array
    {
        $html = is_string($body) ? $body : '';
        if ($html === '') {
            return [];
        }
        // 优先只在 <ul class="listpage..."> 内取 li，避开「其他人还看过」等推荐区
        $scope = $html;
        if (preg_match('#<ul\b[^>]*class=["\'][^"\']*listpage[^"\']*["\'][^>]*>(.*?)</ul>#is', $html, $um)) {
            $scope = $um[1];
        }
        $items = [];
        if (preg_match_all('#<li\b[^>]*>\s*<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', $scope, $m)) {
            foreach ($m[1] as $i => $href) {
                $path = (string)(parse_url($href, PHP_URL_PATH) ?? '');
                if (preg_match('#/read_(\d+)\.htm#i', $path, $idm) !== 1) {
                    continue;
                }
                $title = self::plain($m[2][$i]);
                if (mb_strlen($title) < 4) {
                    continue;
                }
                $url = self::absolute($href, $baseUrl);
                $items[] = [
                    'title' => mb_substr($title, 0, 200),
                    'url' => $url,
                    'origin_id' => $idm[1],
                    'article_key' => $url,
                ];
            }
        }
        return $items;
    }

    /**
     * 详情页解析：返回 title/date/content/image。
     * 正文取 <div class="detail"> 到下一个 <div class="relation|other"> 之间，去掉尾部容器闭合标签。
     */
    public static function parseDetailEx($body): array
    {
        $html = is_string($body) ? $body : '';
        $out = ['title' => '', 'date' => '', 'content' => '', 'image' => ''];
        if ($html === '') {
            return $out;
        }
        if (preg_match('#<h5\b[^>]*>(.*?)</h5>#is', $html, $m)) {
            $out['title'] = self::plain($m[1]);
        }
        if (preg_match('#(20\d{2}[/-]\d{1,2}[/-]\d{1,2}(?:\s+\d{1,2}:\d{2}(?::\d{2})?)?)#', $html, $m)) {
            $out['date'] = $m[1];
        }
        $start = stripos($html, '<div class="detail"');
        if ($start !== false) {
            $openEnd = strpos($html, '>', $start);
            $openEnd = $openEnd === false ? $start : $openEnd + 1;
            $end = stripos($html, '<div class="relation', $openEnd);
            if ($end === false) {
                $end = stripos($html, '<div class="other', $openEnd);
            }
            if ($end === false) {
                $end = strlen($html);
            }
            $inner = substr($html, $openEnd, $end - $openEnd);
            $inner = preg_replace('#\s*</div>\s*$#', '', rtrim($inner)) ?? $inner;
            $inner = preg_replace('#\s*</div>\s*$#', '', rtrim($inner)) ?? $inner;
            $out['content'] = trim($inner);
        }
        if ($out['content'] === '' && preg_match('#<div class="detail"[^>]*>(.*?)</div>#is', $html, $m)) {
            $out['content'] = trim($m[1]);
        }
        $out['content'] = preg_replace('#<(script|style|noscript|iframe)\b[^>]*>.*?</\1>#is', '', $out['content']) ?? $out['content'];
        $out['content'] = preg_replace('#\son\w+\s*=\s*(["\']).*?\1#is', '', $out['content']) ?? $out['content'];
        if (preg_match('#<img\b[^>]*src=["\']([^"\']+)["\']#i', $out['content'], $m)) {
            $out['image'] = self::absolute($m[1], self::SITE_URL . '/');
        }
        return $out;
    }

    /** 供 ArticleCollectService::parseDetail 分流的正文字符串出口 */
    public static function parseDetail($body): string
    {
        return (string)(self::parseDetailEx($body)['content'] ?? '');
    }

    private static function itemId(string $path): int
    {
        return preg_match('#/item_(\d+)\.htm#i', $path, $m) === 1 ? (int)$m[1] : 0;
    }

    private static function plain(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)(preg_replace('/\s+/u', ' ', $text) ?? $text));
    }

    private static function absolute(string $url, string $base): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (str_starts_with($url, '//')) {
            return 'http:' . $url;
        }
        if (preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }
        $parts = parse_url($base);
        $scheme = (string)($parts['scheme'] ?? 'http');
        $host = (string)($parts['host'] ?? '');
        if (str_starts_with($url, '/')) {
            return $scheme . '://' . $host . $url;
        }
        $dir = (string)($parts['path'] ?? '');
        $dir = preg_replace('#/[^/]*$#', '/', $dir) ?? '/';
        return $scheme . '://' . $host . $dir . $url;
    }
}
