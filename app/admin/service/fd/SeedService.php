<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use app\common\service\MarkdownService;
use think\facade\Db;

/**
 * 内容站初始化数据服务
 * 将 database/fd_seed.json（参考站 1:1 采集结果）导入业务表。
 * 全程按业务唯一键判重，可重复执行；用于安装与演示数据重建。
 */
class SeedService
{
    public static function seedFile(): string
    {
        return dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'fd_seed.json';
    }

    public static function run(bool $reset = false): array
    {
        $file = self::seedFile();
        if (!is_file($file)) {
            throw new \RuntimeException('种子数据文件不存在：' . $file);
        }
        $data = json_decode((string)file_get_contents($file), true);
        if (!is_array($data)) {
            throw new \RuntimeException('种子数据 JSON 解析失败');
        }

        $now    = time();
        $counts = [];
        Db::startTrans();
        try {
            if ($reset) {
                foreach (['fd_article_tag', 'fd_article', 'fd_category', 'fd_lottery', 'fd_draw', 'fd_tool',
                          'fd_trend', 'fd_link', 'fd_block', 'fd_tag', 'fd_setting', 'fd_ad'] as $table) {
                    Db::name($table)->where('id', '>', 0)->delete();
                }
            }

            $counts['setting']   = self::settings($data['site'] ?? [], $now);
            $lotteryIds          = self::lotteries($data['lotteries'] ?? [], $now);
            $counts['lottery']   = count($lotteryIds);
            $categoryIds         = self::categories($data['categories'] ?? [], $lotteryIds, $now);
            $counts['category']  = count($categoryIds);
            $counts['tag']       = self::tags($data['tags'] ?? [], $now);
            $articleIds          = self::articles($data['articles'] ?? [], $lotteryIds, $categoryIds, $now);
            $counts['article']   = count($articleIds);
            $counts['article_tag'] = self::articleTags($articleIds, $categoryIds, $now);
            $counts['link']      = self::links($data['links'] ?? [], $now);
            $counts['draw']      = self::draws($data['draws'] ?? [], $lotteryIds, $now);
            $counts['tool']      = self::entries($data['tools'] ?? [], $data['tabs'] ?? [], 'fd_tool', $lotteryIds, $now);
            $counts['trend']     = self::entries($data['trends'] ?? [], [], 'fd_trend', $lotteryIds, $now);
            $counts['block']     = self::blocks($data['blocks'] ?? [], $now);
            $counts['ad']        = self::ads($now);

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }

        SiteCacheService::flush();
        return $counts;
    }

    private static function insertIfAbsent(string $table, array $where, array $row): int
    {
        $id = Db::name($table)->where($where)->value('id');
        if ($id) {
            return (int)$id;
        }
        return (int)Db::name($table)->insertGetId($row);
    }

    private static function settings(array $site, int $now): int
    {
        $map = [
            'site_name' => $site['name'] ?? '福多多',
            'site_enabled' => '1',
            'module_enabled' => '1',
            'site_title' => $site['title'] ?? '',
            'site_keywords' => $site['keywords'] ?? '',
            'site_description' => $site['description'] ?? '',
            'site_copyright' => $site['copyright'] ?? '',
            'search_placeholder' => $site['search_placeholder'] ?? '在这里搜索您感兴趣的内容',
            'tool_tip' => $site['tip'] ?? '本工具仅供娱乐参考，不构成任何投注建议',
            'expert_banner' => $site['expert_banner'] ?? '达人入驻',
            'site_logo_mode' => 'image', // 前台 Logo 展示模式：image=图片 / text=站点名称文字
            'home_search_hidden' => '0', // 前台首页搜索板块显隐：0=显示，1=隐藏
        ];
        $n = 0;
        $titles = [
            'site_name' => '站点名称', 'site_enabled' => '前台开关',
            'module_enabled' => '后台模块开关', 'site_title' => '站点SEO标题',
            'site_keywords' => '站点SEO关键词', 'site_description' => '站点SEO描述',
            'site_copyright' => '版权声明', 'search_placeholder' => '搜索框占位文案',
            'tool_tip' => '工具免责声明', 'expert_banner' => '达人入驻文案',
            'site_logo_mode' => '前台Logo展示模式',
            'home_search_hidden' => '首页搜索板块',
        ];
        foreach ($map as $name => $value) {
            $exists = Db::name('fd_setting')->where('name', $name)->value('id');
            if ($exists) {
                continue;
            }
            Db::name('fd_setting')->insert([
                'name' => $name, 'value' => (string)$value, 'title' => $titles[$name] ?? $name,
                'group_code' => 'base', 'weigh' => $n * 10, 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ]);
            $n++;
        }
        return $n;
    }

    private static function lotteries(array $rows, int $now): array
    {
        $ids = [];
        foreach ($rows as $i => $row) {
            $code = (string)($row['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $data = [
                'code' => $code, 'name' => (string)($row['name'] ?? $code),
                'short_name' => (string)($row['short_name'] ?? $row['name'] ?? $code),
                'icon' => (string)($row['icon'] ?? 'icon-more'),
                'color' => (string)($row['color'] ?? '#9856d9'),
                'draw_rule' => (string)($row['draw_rule'] ?? ''),
                'official_url' => (string)($row['official_url'] ?? ''),
                'seo_title' => (string)($row['seo_title'] ?? ''),
                'keywords' => (string)($row['keywords'] ?? ''),
                'description' => (string)($row['description'] ?? ''),
                'weigh' => (int)($row['weigh'] ?? ($i + 1) * 10), 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ];
            $ids[$code] = self::insertIfAbsent('fd_lottery', ['code' => $code], $data);
        }
        return $ids;
    }

    private static function categories(array $rows, array $lotteryIds, int $now): array
    {
        // 第一遍：一级栏目
        $ids = [];
        foreach ($rows as $i => $row) {
            $lottery = (string)($row['lottery'] ?? '');
            $code    = (string)($row['code'] ?? '');
            if ($code === '' || !empty($row['parent'])) {
                continue;
            }
            $lotteryId = (int)($lotteryIds[$lottery] ?? 0);
            $data = [
                'lottery_id' => $lotteryId, 'pid' => 0, 'code' => $code,
                'name' => (string)($row['name'] ?? $code),
                'seo_title' => (string)($row['seo_title'] ?? ''),
                'keywords' => (string)($row['keywords'] ?? ''),
                'description' => (string)($row['description'] ?? ''),
                'icon' => (string)($row['icon'] ?? 'icon-more'), 'is_nav' => 1,
                'weigh' => (int)($row['weigh'] ?? ($i + 1) * 10), 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ];
            $ids[$code] = self::insertIfAbsent('fd_category', ['lottery_id' => $lotteryId, 'code' => $code], $data);
        }
        // 第二遍：三级栏目（父级为一级栏目代码）
        foreach ($rows as $i => $row) {
            $parent = (string)($row['parent'] ?? '');
            $code   = (string)($row['code'] ?? '');
            if ($parent === '' || $code === '') {
                continue;
            }
            $pid = (int)($ids[$parent] ?? 0);
            if (!$pid) {
                continue;
            }
            $lottery   = (string)($row['lottery'] ?? '');
            $lotteryId = (int)($lotteryIds[$lottery] ?? 0);
            $data = [
                'lottery_id' => $lotteryId, 'pid' => $pid, 'code' => $code,
                'name' => (string)($row['name'] ?? $code),
                'seo_title' => (string)($row['seo_title'] ?? ''),
                'keywords' => (string)($row['keywords'] ?? ''),
                'description' => (string)($row['description'] ?? ''),
                'icon' => (string)($row['icon'] ?? 'icon-more'), 'is_nav' => 0,
                'weigh' => (int)($row['weigh'] ?? ($i + 1) * 10), 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ];
            $ids[$code] = self::insertIfAbsent('fd_category', ['lottery_id' => $lotteryId, 'code' => $code], $data);
        }
        return $ids;
    }

    private static function tags(array $rows, int $now): int
    {
        $n = 0;
        foreach ($rows as $i => $row) {
            $code = (string)($row['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $exists = Db::name('fd_tag')->where('code', $code)->value('id');
            if ($exists) {
                continue;
            }
            Db::name('fd_tag')->insert([
                'title' => (string)($row['title'] ?? $code), 'code' => $code,
                'weigh' => $i * 10, 'status' => 1, 'create_time' => $now, 'update_time' => $now,
            ]);
            $n++;
        }
        return $n;
    }

    private static function articles(array $rows, array $lotteryIds, array $categoryIds, int $now): array
    {
        $ids = [];
        foreach ($rows as $i => $row) {
            $url   = (string)($row['url'] ?? '');
            $title = trim((string)($row['title'] ?? ''));
            if ($url === '' || $title === '') {
                continue;
            }
            [$catCode, $originId] = self::parseArticleUrl($url);
            $lotteryCode = (string)($row['lottery'] ?? '3d');
            $lotteryId   = (int)($lotteryIds[$lotteryCode] ?? ($lotteryIds['3d'] ?? 0));
            $categoryId  = (int)($categoryIds[$catCode] ?? 0);
            if (!$categoryId) {
                $categoryId = (int)($categoryIds[(string)($row['category'] ?? '')] ?? 0);
            }
            if (!$categoryId) {
                $categoryId = (int)Db::name('fd_category')->where('lottery_id', $lotteryId)
                    ->where('pid', 0)->order('weigh', 'asc')->value('id');
            }

            $publish = (string)($row['publish_time'] ?? ($row['date'] ?? date('Y-m-d')) . ' 09:00:00');
            $summary = (string)($row['summary'] ?? '');
            $content = (string)($row['content'] ?? '');
            $data = [
                'origin_id' => $originId, 'lottery_id' => $lotteryId, 'category_id' => $categoryId,
                'url' => $url, 'title' => $title, 'short_title' => mb_substr($title, 0, 60),
                'keywords' => (string)($row['category'] ?? ''),
                'description' => mb_substr($summary, 0, 150),
                'summary' => $summary, 'content' => $content !== '' ? $content : '<p>' . $summary . '</p>',
                'author' => '福多多', 'source' => '福多多', 'image' => '',
                'views' => 1000 + ($i * 37) % 9000, 'digg' => ($i * 13) % 500,
                'is_recommend' => !empty($row['home_recommend']) ? 1 : 0,
                'is_hot' => !empty($row['home_hot']) ? 1 : 0,
                'is_top' => 0,
                'home_today' => !empty($row['home_today']) ? 1 : 0,
                'home_recommend' => !empty($row['home_recommend']) ? 1 : 0,
                'home_hot' => !empty($row['home_hot']) ? 1 : 0,
                'home_lottery' => !empty($row['home_block']) ? 1 : 0,
                'hot_rank' => (int)($row['hot_rank'] ?? 0),
                'badge' => (string)($row['badge'] ?? ''),
                'tags' => (string)($row['category'] ?? ''),
                'publish_time' => $publish, 'weigh' => 0, 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ];
            // 采集种子是 HTML 正文：显式标记格式，保证前台按历史 HTML 方式渲染而非当作 Markdown 转义
            if (MarkdownService::hasFormatColumn()) {
                $data['content_format'] = MarkdownService::FORMAT_HTML;
            }
            $ids[] = self::insertIfAbsent('fd_article', ['url' => $url], $data);
        }
        return $ids;
    }

    private static function parseArticleUrl(string $url): array
    {
        if (preg_match('#^/([a-z0-9-]+)/(\d+)\.html$#i', $url, $m)) {
            return [$m[1], $m[2]];
        }
        return ['', (string)crc32($url)];
    }

    private static function articleTags(array $articleIds, array $categoryIds, int $now): int
    {
        $n = 0;
        foreach ($articleIds as $articleId) {
            $catId = (int)Db::name('fd_article')->where('id', $articleId)->value('category_id');
            if (!$catId) {
                continue;
            }
            $code = (string)Db::name('fd_category')->where('id', $catId)->value('code');
            $tagId = (int)Db::name('fd_tag')->where('code', $code)->value('id');
            if (!$tagId) {
                continue;
            }
            $exists = Db::name('fd_article_tag')->where('article_id', $articleId)->where('tag_id', $tagId)->value('article_id');
            if ($exists) {
                continue;
            }
            Db::name('fd_article_tag')->insert([
                'article_id' => $articleId, 'tag_id' => $tagId, 'weigh' => 0, 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ]);
            $n++;
        }
        return $n;
    }

    private static function links(array $rows, int $now): int
    {
        $n = 0;
        foreach ($rows as $row) {
            $group = (string)($row['group'] ?? 'friend');
            $title = (string)($row['title'] ?? '');
            $url   = (string)($row['url'] ?? '');
            if ($title === '' || $url === '') {
                continue;
            }
            $exists = Db::name('fd_link')->where(['group_code' => $group, 'title' => $title, 'url' => $url])->value('id');
            if ($exists) {
                continue;
            }
            Db::name('fd_link')->insert([
                'group_code' => $group, 'title' => $title, 'url' => $url,
                'target' => '_blank', 'rel' => 'nofollow',
                'weigh' => (int)($row['weigh'] ?? $n * 10), 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ]);
            $n++;
        }
        return $n;
    }

    /** 每个彩种生成完整历史开奖，最新一期优先采用参考站采集的真实号码 */
    private static function draws(array $seedRows, array $lotteryIds, int $now): int
    {
        $real = [];
        foreach ($seedRows as $row) {
            $code = (string)($row['lottery'] ?? '');
            if ($code === '' || empty($row['numbers'])) {
                continue;
            }
            $real[$code] = [
                'issue' => (string)($row['issue'] ?? ''),
                'numbers' => implode(',', (array)$row['numbers']),
                'date' => (string)($row['date'] ?? '2026-11-07'),
            ];
        }
        $spec = [
            '3d'  => ['main' => 3, 'extra' => 0, 'max' => 9, 'base' => 2026297],
            'p3'  => ['main' => 3, 'extra' => 0, 'max' => 9, 'base' => 2026297],
            'p5'  => ['main' => 5, 'extra' => 0, 'max' => 9, 'base' => 2026297],
            'ssq' => ['main' => 6, 'extra' => 1, 'max' => 33, 'extraMax' => 16, 'base' => 2026127],
            'dlt' => ['main' => 5, 'extra' => 2, 'max' => 35, 'extraMax' => 12, 'base' => 2026127],
            'qxc' => ['main' => 7, 'extra' => 0, 'max' => 9, 'base' => 2026127],
            'qlc' => ['main' => 7, 'extra' => 1, 'max' => 30, 'extraMax' => 30, 'base' => 2026127],
            'kl8' => ['main' => 20, 'extra' => 0, 'max' => 80, 'base' => 2026297],
        ];
        $weekdays = ['日', '一', '二', '三', '四', '五', '六'];
        $n = 0;
        foreach ($lotteryIds as $code => $lotteryId) {
            $cfg   = $spec[$code] ?? $spec['3d'];
            $count = 60;
            mt_srand(crc32('fd-draw-' . $code));
            for ($i = 0; $i < $count; $i++) {
                $issue = (string)($cfg['base'] - $i);
                $date  = date('Y-m-d', strtotime('2026-11-07 -' . $i . ' days'));
                if ($i === 0 && isset($real[$code])) {
                    $numbers = (string)$real[$code]['numbers'];
                    $date    = (string)$real[$code]['date'];
                    if ($real[$code]['issue'] !== '') {
                        $issue = (string)$real[$code]['issue'];
                    }
                } else {
                    // 乐透型彩种（max>9）主区号码互异且升序，附加区独立取号；
                    // 位选型彩种（3D / 排列三 / 排列五 / 七星彩）各位可重复，维持原口径。
                    $min = $cfg['max'] > 9 ? 1 : 0;
                    if ($cfg['max'] > 9) {
                        $pool = range($min, $cfg['max']);
                        shuffle($pool);
                        $mainBalls = array_slice($pool, 0, $cfg['main']);
                        sort($mainBalls, SORT_NUMERIC);
                        $extraPool = range(1, (int)($cfg['extraMax'] ?? 12));
                        shuffle($extraPool);
                        $parts = array_map('strval', array_merge($mainBalls, array_slice($extraPool, 0, $cfg['extra'])));
                    } else {
                        $parts = [];
                        for ($k = 0; $k < $cfg['main']; $k++) {
                            $parts[] = (string)mt_rand($min, $cfg['max']);
                        }
                        for ($k = 0; $k < $cfg['extra']; $k++) {
                            $parts[] = (string)mt_rand(1, 9);
                        }
                    }
                    $numbers = implode(',', $parts);
                }
                $digits = array_map('intval', explode(',', $numbers));
                // 和值 / 极距按主区口径：双色球红球 6 个、大乐透前区 5 个，
                // 不能把蓝球 / 后区算进去（与走势图表尾、对标站口径一致）。
                $mainDigits = $cfg['max'] > 9 ? array_slice($digits, 0, $cfg['main']) : $digits;
                $trial  = '';
                $prize  = '';
                if ($cfg['main'] === 3) {
                    for ($k = 0; $k < 3; $k++) $trial .= (string)mt_rand(0, 9);
                    $prize = implode('', array_slice($digits, 0, 3));
                }
                $exists = Db::name('fd_draw')->where('lottery_id', $lotteryId)->where('issue', $issue)->value('id');
                if ($exists) {
                    continue;
                }
                $row = [
                    'lottery_id' => $lotteryId, 'issue' => $issue, 'numbers' => $numbers,
                    'trial' => $trial, 'prize' => $prize,
                    'sum_value' => array_sum($mainDigits),
                    'span_value' => $mainDigits ? max($mainDigits) - min($mainDigits) : 0,
                    'draw_date' => $date, 'weekday' => $weekdays[(int)date('w', strtotime($date))],
                    'detail' => '', 'weigh' => -$i, 'status' => 1,
                    'create_time' => $now, 'update_time' => $now,
                ];
                Db::name('fd_draw')->insert($row);
                $n++;
            }
        }
        return $n;
    }

    /** 工具 / 走势图入口（含彩种切换 tab） */
    private static function entries(array $rows, array $tabs, string $table, array $lotteryIds, int $now): int
    {
        $n = 0;
        $lotteryId = (int)($lotteryIds['3d'] ?? 0);
        foreach ($rows as $i => $row) {
            $url  = (string)($row['url'] ?? '');
            $name = trim((string)($row['title'] ?? ''));
            if ($url === '' || $name === '') {
                continue;
            }
            $code = 'e' . substr(md5($table . '|' . $url . '|' . $name), 0, 12);
            $exists = Db::name($table)->where('code', $code)->value('id');
            if ($exists) {
                continue;
            }
            $data = [
                'lottery_id' => $lotteryId, 'code' => $code, 'name' => $name,
                'group_name' => (string)($row['group'] ?? '常用工具'),
                'url' => $url, 'weigh' => (int)($row['weigh'] ?? $i * 10),
                'status' => 1, 'create_time' => $now, 'update_time' => $now,
            ];
            if ($table === 'fd_tool') {
                $data['icon'] = 'icon-more';
                $data['description'] = '';
            }
            Db::name($table)->insert($data);
            $n++;
        }
        if ($table === 'fd_tool') {
            foreach ($tabs as $i => $tab) {
                $url = (string)($tab['url'] ?? '');
                if ($url === '') {
                    continue;
                }
                $code = 'tab' . substr(md5($url), 0, 12);
                if (Db::name('fd_tool')->where('code', $code)->value('id')) {
                    continue;
                }
                Db::name('fd_tool')->insert([
                    'lottery_id' => $lotteryId, 'code' => $code, 'name' => (string)($tab['title'] ?? ''),
                    'group_name' => 'tool_tabs', 'url' => $url, 'icon' => 'icon-more',
                    'description' => '', 'weigh' => $i * 10, 'status' => 1,
                    'create_time' => $now, 'update_time' => $now,
                ]);
                $n++;
            }
        }
        return $n;
    }

    private static function blocks(array $rows, int $now): int
    {
        $n = 0;
        foreach ($rows as $row) {
            $code = (string)($row['code'] ?? '');
            if ($code === '') {
                continue;
            }
            $exists = Db::name('fd_block')->where('code', $code)->value('id');
            if ($exists) {
                continue;
            }
            Db::name('fd_block')->insert([
                'code' => $code, 'title' => (string)($row['title'] ?? $code),
                'data_source' => (string)($row['data_source'] ?? 'today'),
                'lottery_code' => (string)($row['lottery'] ?? ''),
                'category_code' => '', 'limit_num' => (int)($row['limit'] ?? 8),
                'weigh' => (int)($row['weigh'] ?? $n * 10), 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ]);
            $n++;
        }
        return $n;
    }

    private static function ads(int $now): int
    {
        $n = 0;
        foreach ([
            ['position' => 'article', 'title' => '福多多每日预测汇总', 'url' => '/3d.html'],
            ['position' => 'article', 'title' => '开奖结果查询', 'url' => '/lotteries'],
        ] as $i => $ad) {
            if (Db::name('fd_ad')->where($ad)->value('id')) {
                continue;
            }
            Db::name('fd_ad')->insert(array_merge($ad, [
                'image' => '', 'weigh' => $i * 10, 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ]));
            $n++;
        }
        return $n;
    }
}
