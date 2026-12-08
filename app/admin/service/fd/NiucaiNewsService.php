<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;

/**
 * 牛彩资讯采集适配器（2026-11-20）
 *
 * 站点 https://niucai.cz89.com/news 是 Umi SPA，静态 HTML 中没有列表/正文，
 * 真实数据由其公开 API https://lottery-api.cz89.com/api/v1 提供。本类负责把
 * API 的 JSON 归一化成 ArticleCollectService 既有契约（列表项 / 详情），
 * 使调度、日志、任务幂等、异常重试全部复用文章采集主流程，零改动。
 *
 * 已实测端点：
 *   GET /api/v1/news?page=1&size=20[&tag_id=11]
 *       -> {code:0, data:{list:[{id,title,cover_img,description,published_at,status,...}],total}}
 *   GET /api/v1/news/detail?id={id}
 *       -> {code:0, data:{id,title,content(HTML),cover_img,description,published_at,
 *                          tags:[{id,name}],source,source_url,author:{nickname,...}}}
 *   GET /api/v1/news/tags -> {code:0, data:[{id,name,icon}]}
 */
class NiucaiNewsService
{
    /** 配置入口（与产品给定地址一致） */
    public const SITE_URL = 'https://niucai.cz89.com/news';

    /** 真实数据 API 基址（与开奖采集 SourceFetcher::NIUCAI_API 同源） */
    public const API_BASE = 'https://lottery-api.cz89.com/api/v1';

    /** SPA 详情页路由（列表项 url 落库用，非 API 地址） */
    public const DETAIL_PAGE = 'https://niucai.cz89.com/news-detail/';

    /** 采集驱动标识，写入 rule JSON 后由 ArticleCollectService 分流 */
    public const DRIVER = 'niucai';

    /** 写入采集源 rule 的驱动配置片段（不含正则，校验器已豁免） */
    public const RULE = [
        'driver'         => self::DRIVER,
        'site_url'       => self::SITE_URL,
        'api_base'       => self::API_BASE,
        'detail_page'    => self::DETAIL_PAGE,
        'list_endpoint'  => '/news',
        'detail_endpoint'=> '/news/detail',
        'page'           => 1,
        'size'           => 20,
        'tag_id'         => '',
    ];

    /** 是否牛彩驱动：rule 显式声明优先，其次按域名识别（兼容历史配置） */
    public static function isNiucai(array $rule = [], string $baseUrl = ''): bool
    {
        if (strtolower(trim((string)($rule['driver'] ?? ''))) === self::DRIVER) {
            return true;
        }
        return stripos($baseUrl, 'niucai.cz89.com') !== false;
    }

    /** 取 rule 中有效的 API 基址，空/非法时回落默认 */
    public static function apiBase(array $rule = []): string
    {
        $base = trim((string)($rule['api_base'] ?? ''));
        return preg_match('#^https?://#i', $base) === 1 ? rtrim($base, '/') : self::API_BASE;
    }

    /**
     * 列表请求 URL：把 page / size / tag_id 适配成目标站参数。
     * $page / $tagId 用于多彩种分页批量拉取；留空时沿用 rule 配置（向后兼容）。
     */
    public static function listUrl(array $source, int $limit = 0, int $page = 0, string $tagId = ''): string
    {
        $rule = is_array($source['rule'] ?? null) ? $source['rule'] : self::RULE;
        $size = $limit > 0 ? $limit : (int)($rule['size'] ?? 20);
        $params = [
            'page' => $page > 0 ? $page : max(1, (int)($rule['page'] ?? 1)),
            'size' => max(1, min(100, $size)),
        ];
        $tagId = trim($tagId) !== '' ? trim($tagId) : trim((string)($rule['tag_id'] ?? ''));
        if ($tagId !== '') {
            $params['tag_id'] = $tagId;
        }
        return self::apiBase($rule) . '/news?' . http_build_query($params);
    }

    /**
     * 站点在册彩种 → 牛彩新闻标签（动态读取 fd_lottery，彩种增减自动生效）。
     * 复用开奖采集 SourceFetcher::niucaiLotteryId() 映射，杜绝两处漂移。
     *
     * @return array<int,array{lottery_id:int,code:string,name:string,tag_id:int}>
     */
    public static function lotteryTags(): array
    {
        try {
            $rows = Db::name('fd_lottery')->where('status', 1)
                ->field('id,code,name')->order('weigh', 'asc')->order('id', 'asc')->select()->toArray();
        } catch (\Throwable) {
            return [];
        }
        $tags = [];
        foreach ($rows as $row) {
            $tagId = SourceFetcher::niucaiLotteryId((string)($row['code'] ?? ''));
            if ($tagId <= 0) {
                continue;
            }
            $tags[] = [
                'lottery_id' => (int)$row['id'],
                'code'       => (string)$row['code'],
                'name'       => (string)$row['name'],
                'tag_id'     => $tagId,
            ];
        }
        return $tags;
    }

    /**
     * 多彩种 × 多页批量拉取候选列表。
     *
     * 每个彩种按 tag_id 独立分页；若源规则显式配置 tag_id，则只拉该标签（管理员覆盖）。
     * $fetch 签名 fn(string $url): mixed，由主流程注入，保证测试桩与真实 HTTP 同一出口。
     *
     * @return array{items:array,stats:array}
     */
    public static function collectBatch(array $source, callable $fetch, int $total, int $perLottery, int $maxPages, int $pageSize = 100): array
    {
        $tags = self::lotteryTags();
        $rule = is_array($source['rule'] ?? null) ? $source['rule'] : self::RULE;
        $fixed = trim((string)($rule['tag_id'] ?? ''));
        if ($fixed !== '') {
            $tags = [['lottery_id' => 0, 'code' => '', 'name' => '指定标签', 'tag_id' => (int)$fixed]];
        }
        if (!$tags) {
            return ['items' => [], 'stats' => ['tags' => 0, 'pages' => 0, 'requests' => 0, 'failed' => 0]];
        }

        // 均分配额：保证每个彩种都被覆盖，而不是前几个彩种吃满总数
        $quota = max(1, min(max(1, $perLottery), intdiv(max(1, $total), count($tags))));
        $buffer = 40; // 多取候选，覆盖已入库项；主流程会按任务表跳过，不占用配额
        $need = $quota + $buffer;
        $size = max(1, min(100, $pageSize));
        $maxPages = max(1, min(30, $maxPages));

        $buckets = [];
        $seen    = [];
        $stats   = ['tags' => count($tags), 'pages' => 0, 'requests' => 0, 'failed' => 0];
        foreach ($tags as $tagIndex => $tag) {
            $buckets[$tagIndex] = [];
            $got = 0;
            for ($page = 1; $page <= $maxPages && $got < $need; $page++) {
                $url = self::listUrl($source, $size, $page, (string)$tag['tag_id']);
                $stats['requests']++;
                try {
                    $raw     = $fetch($url);
                    $decoded = is_array($raw) ? $raw : json_decode((string)$raw, true);
                    if (!is_array($decoded) || (int)($decoded['code'] ?? -1) !== 0) {
                        $stats['failed']++;
                        continue;
                    }
                    $rows = self::parseList($decoded);
                } catch (\Throwable $e) {
                    $stats['failed']++;
                    continue;
                }
                $stats['pages']++;
                if (!$rows) {
                    break;
                }
                foreach ($rows as $row) {
                    $key = (string)($row['article_key'] ?? '');
                    if ($key === '' || isset($seen[$key])) {
                        continue;
                    }
                    // 明确打上彩种，主流程据此落对应彩种栏目，避免只靠标题猜测
                    $row['lottery_id'] = $tag['lottery_id'];
                    $row['tag_id']     = $tag['tag_id'];
                    $seen[$key] = true;
                    $buckets[$tagIndex][] = $row;
                    $got++;
                    if ($got >= $need) {
                        break;
                    }
                }
            }
        }
        if ($stats['requests'] > 0 && $stats['failed'] === $stats['requests']) {
            throw new \RuntimeException('全部彩种新闻列表抓取失败，请检查数据源连通性');
        }
        // 轮询合并：主流程按总数截断时，各彩种仍能均匀分到配额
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

    /** 详情请求 URL：$originId 可能带 ac{sourceId}_ 前缀，先还原成纯数字 ID */
    public static function detailUrl(array $source, string $originId): string
    {
        $rule = is_array($source['rule'] ?? null) ? $source['rule'] : self::RULE;
        $id   = self::rawId($originId);
        return self::apiBase($rule) . '/news/detail?id=' . rawurlencode($id);
    }

    /** 还原原站数字 ID（ac9_593419 → 593419） */
    public static function rawId(string $originId): string
    {
        $originId = trim($originId);
        if (preg_match('/(?:^|_)ac\d+_(\d+)$/', $originId, $m)) {
            return $m[1];
        }
        return preg_match('/(\d+)/', $originId, $m) ? $m[1] : '';
    }

    /**
     * 列表 JSON → ArticleCollectService 列表项。
     * 入参既可为原始 JSON 字符串（线上），也可为已解码数组（测试桩）。
     */
    public static function parseList($body, array $source = [], string $baseUrl = ''): array
    {
        $json = is_array($body) ? $body : json_decode((string)$body, true);
        if (!is_array($json) || (int)($json['code'] ?? -1) !== 0) {
            return [];
        }
        $data = $json['data'] ?? [];
        $rows = [];
        if (is_array($data)) {
            $rows = is_array($data['list'] ?? null) ? $data['list']
                : (array_key_exists(0, $data) && is_array($data[0]) ? $data : []);
        }
        $items = [];
        $seen  = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = trim((string)($row['id'] ?? ''));
            if ($id === '' || $id === '0' || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $title = trim(self::plain((string)($row['title'] ?? '')));
            if ($title === '') {
                continue;
            }
            $publishedAt = (int)($row['published_at'] ?? 0);
            $tags = [];
            foreach ((array)($row['tags'] ?? []) as $tag) {
                $name = is_array($tag) ? (string)($tag['name'] ?? '') : (string)$tag;
                if ($name !== '') {
                    $tags[] = $name;
                }
            }
            $items[] = [
                'title'        => mb_substr($title, 0, 200),
                'url'          => self::detailPage($source) . $id,
                'origin_id'    => $id,
                'article_key'  => self::DRIVER . ':' . $id,
                'date'         => $publishedAt > 0 ? date('Y-m-d H:i:s', $publishedAt) : '',
                'published_at' => $publishedAt,
                'summary'      => mb_substr(self::plain((string)($row['description'] ?? '')), 0, 500),
                'image'        => trim((string)($row['cover_img'] ?? '')),
                'content'      => '',
                'tags'         => $tags,
            ];
        }
        return $items;
    }

    /** 详情 JSON → 归一化详情数组；content 保留源站原始 HTML，交由清洗层处理 */
    public static function parseDetail($body): array
    {
        $json = is_array($body) ? $body : json_decode((string)$body, true);
        if (!is_array($json) || (int)($json['code'] ?? -1) !== 0) {
            return [];
        }
        $data = $json['data'] ?? [];
        if (!is_array($data) || (int)($data['id'] ?? 0) <= 0) {
            return [];
        }
        $tags = [];
        foreach ((array)($data['tags'] ?? []) as $tag) {
            $name = is_array($tag) ? (string)($tag['name'] ?? '') : (string)$tag;
            if ($name !== '') {
                $tags[] = $name;
            }
        }
        $author = $data['author'] ?? [];
        return [
            'id'           => (int)$data['id'],
            'title'        => trim(self::plain((string)($data['title'] ?? ''))),
            'content'      => (string)($data['content'] ?? ''),
            'summary'      => mb_substr(self::plain((string)($data['description'] ?? '')), 0, 500),
            'image'        => trim((string)($data['cover_img'] ?? '')),
            'published_at' => (int)($data['published_at'] ?? 0),
            'tags'         => $tags,
            'author'       => trim((string)(is_array($author) ? ($author['nickname'] ?? '') : $author)),
            'source'       => trim((string)($data['source'] ?? '')),
            'source_url'   => trim((string)($data['source_url'] ?? '')),
        ];
    }

    /** 列表项 url 前缀（允许 rule 覆盖，便于将来 SPA 路由调整） */
    private static function detailPage(array $source): string
    {
        $rule = is_array($source['rule'] ?? null) ? $source['rule'] : self::RULE;
        $page = trim((string)($rule['detail_page'] ?? ''));
        return preg_match('#^https?://#i', $page) === 1 ? rtrim($page, '/') . '/' : self::DETAIL_PAGE;
    }

    private static function plain(string $html): string
    {
        $html = (string)preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html);
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
