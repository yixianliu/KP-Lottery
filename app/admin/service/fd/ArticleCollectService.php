<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;
use app\common\service\MarkdownService;
use app\front\service\SiteService;

/**
 * 文章自动采集（2026-11-17）
 *
 * 与开奖采集同框架、同日志表、同资源守护、同告警出口，但独立采集源 / 任务表：
 *   fd_collect_article_source（地址 + 规则 + 启停 + 发布模式）
 *   fd_collect_article_task  （按 source_id + article_key 唯一，天然去重 / 可重试）
 * 规则全部是可配置正则（无需外部爬虫依赖），并内置通用默认值；测试可注入抓取桩。
 */
class ArticleCollectService
{
    public const PENDING = 0;
    public const RUNNING = 1;
    public const SUCCESS = 2;
    public const RETRY   = 3;
    public const ABORTED = 4;

    public const STATUS_TEXT = [0 => '待处理', 1 => '运行中', 2 => '已成功', 3 => '待重试', 4 => '已终止'];

    /** 默认采集规则：列表项 / 标题 / 链接 / 日期 / 摘要 / 正文 / 图片 / 原站ID */
    public const DEFAULT_RULE = [
        'list_pattern'   => '/<(?:li|article|div)\b[^>]*class=["\'][^"\']*(?:item|news|list|row)[^"\']*["\'][^>]*>(.*?)<\/(?:li|article|div)>/is',
        'title_pattern'  => '/<h[1-6]\b[^>]*>(.*?)<\/h[1-6]>/is',
        'link_pattern'   => '/<a\b[^>]*href=["\']([^"\']+)["\']/i',
        'date_pattern'   => '/(20\d{2}[-\/]\d{1,2}[-\/]\d{1,2})/',
        'summary_pattern'=> '/<p\b[^>]*class=["\'][^"\']*(?:desc|summary|intro|excerpt)[^"\']*["\'][^>]*>(.*?)<\/p>/is',
        'content_pattern'=> '/<(?:article|div)\b[^>]*class=["\'][^"\']*(?:content|article|detail|post|body)[^"\']*["\'][^>]*>(.*?)<\/(?:article|div)>/is',
        'image_pattern'  => '/<img\b[^>]*src=["\']([^"\']+)["\']/i',
        'origin_pattern' => '/(?:id|article)=(\d+)/i',
    ];

    /**
     * 3d345.com 采集规则（2026-11-18 实测）：
     * 首页 .pubdate 列表的 <li><a href=...>标题</a><span>日期</span></li>；
     * 详情页正文位于 <div class="content" id="article-content">…</div>。
     * 该规则仅用于兼容存量/手工添加的 3d345 源；默认第一优先级源已改为牛彩资讯。
     */
    public const SOURCE_3D345_RULE = [
        'list_pattern'   => '/<li>\s*(<a\b[^>]*href=["\'][^"\']+["\'][^>]*>[^<]{4,}<\/a>\s*<span>\d{4}-\d{2}-\d{2}<\/span>\s*<\/li>)/is',
        'title_pattern'  => '/<a\b[^>]*>(.*?)<\/a>/is',
        'link_pattern'   => '/<a\b[^>]*href=["\']([^"\']+)["\']/i',
        'date_pattern'   => '/(20\d{2}-\d{2}-\d{2})/',
        'summary_pattern'=> '/<p\b[^>]*class=["\'][^"\']*(?:desc|summary|intro|excerpt)[^"\']*["\'][^>]*>(.*?)<\/p>/is',
        'content_pattern'=> '/<div class="content"[^>]*id="article-content"[^>]*>(.*?)<\/div>/is',
        'image_pattern'  => '/<img\b[^>]*src=["\']([^"\']+)["\']/i',
        'origin_pattern' => '/\/(\d+)\.html$/i',
    ];

    /**
     * 牛彩资讯采集规则（2026-11-20）：
     * https://niucai.cz89.com/news 是 Umi SPA，列表/正文走公开 API；
     * driver=niucai 让 run() / parseList() / storeItem() 分流到 NiucaiNewsService。
     */
    public const SOURCE_NIUCAI_RULE = [
        'driver'          => NiucaiNewsService::DRIVER,
        'site_url'        => NiucaiNewsService::SITE_URL,
        'api_base'        => NiucaiNewsService::API_BASE,
        'detail_page'     => NiucaiNewsService::DETAIL_PAGE,
        'list_endpoint'   => '/news',
        'detail_endpoint' => '/news/detail',
        'page'            => 1,
        'size'            => 20,
        'tag_id'          => '',
    ];

    /**
     * 牛彩网频道栏目采集规则（2026-11-21）：
     * http://www.cz89.com/{3d,ssq,p3} 为服务端渲染频道页，按源站栏目分组采集，
     * 每篇文章按栏目别名映射（不存在则幂等创建）写入对应本站栏目。
     * driver=cz89 让 run()/parseList()/storeItem() 分流到 Cz89ChannelService。
     */
    public const SOURCE_CZ89_RULE = [
        'driver'     => Cz89ChannelService::DRIVER,
        'site_url'   => Cz89ChannelService::SITE_URL,
        'pages'      => 2,
        'per_column' => 20,
    ];

    /**
     * 源站 URL 首段 → 本站栏目代码补充映射（2026-11-18）。
     * 精确同名 code 优先；这里只兜源站与本站命名不同的栏目，如 /3d/ → 3dyc。
     */
    private const URL_CODE_ALIAS = [
        'pl3' => 'p3zm', 'p3' => 'p3zm', 'pls' => 'p3zm',
        '3d' => '3dyc', 'fc3d' => '3dyc', 'sd' => '3dyc',
        'ssq' => 'ssqyc', 'shuangseqiu' => 'ssqyc',
        'dlt' => 'dltyc', 'daletou' => 'dltyc',
        'qxc' => 'qxcyc', 'qlc' => 'qlcyc',
        'pl5' => 'ydn-p5', 'p5' => 'ydn-p5',
    ];

    /** 标题关键词 → 候选栏目代码（URL 无法识别时按顺序取第一个存在的栏目） */
    private const TITLE_CODE_HINTS = [
        ['/(排列三|体彩p3|福彩p3|p3)/i', ['p3zm', 'p3yc', 'p3tm']],
        ['/(福彩3d|福彩三维|3d)/i', ['3dyc', '3dzm', '3dtm']],
        ['/双色球/i', ['ssqyc', 'ssqzm', 'ssqtj']],
        ['/大乐透/i', ['dltyc', 'dltjq']],
        ['/七星彩/i', ['qxcyc', 'qxcjq']],
        ['/七乐彩/i', ['qlcyc', 'qlcdm']],
        ['/(排列五|p5)/i', ['ydn-p5', 'p5zm', 'p5jq']],
        ['/(快乐8|快乐 8|kl8)/i', ['kl8yc', 'kl8']],
    ];

    /** @var null|\Closure(array,string,string):mixed 测试桩：(source, url, kind) => HTML | 行数组 */
    private static ?\Closure $fetcher = null;

    public static function setFetcher(?callable $fn): void
    {
        self::$fetcher = $fn ? \Closure::fromCallable($fn) : null;
    }

    public static function tablesReady(): bool
    {
        foreach (['fd_collect_article_source', 'fd_collect_article_task'] as $table) {
            if (!SiteService::tableExists($table)) {
                return false;
            }
        }
        return true;
    }

    /**
     * 幂等安装默认文章采集源（2026-11-20 起为牛彩资讯 https://niucai.cz89.com/news）。
     * 配置地址为唯一判重键；weigh=0 保证它在 sources()/run() 的 weigh ASC 排序中恒为第一优先级。
     * 已存在的源（管理员改过规则/地址）一律不覆盖。
     * category_id / lottery_id = 0 表示「按每篇文章标签/标题/URL 自动识别归属」（首页为混合彩种）。
     */
    public static function ensureDefaultSources(): int
    {
        $url = CollectConfig::articleSource();
        if ($url === '' || !self::tablesReady()) {
            return 0;
        }
        if (Db::name('fd_collect_article_source')->where('list_url', $url)->value('id')) {
            return 0;
        }
        $niucai = NiucaiNewsService::isNiucai([], $url);
        $rule   = array_merge(self::DEFAULT_RULE, $niucai ? self::SOURCE_NIUCAI_RULE : self::SOURCE_3D345_RULE);
        $now = time();
        Db::name('fd_collect_article_source')->insert([
            'name'          => $niucai ? '牛彩资讯文章' : '3d345 彩讯文章',
            'list_url'      => $url,
            'rule'          => json_encode($rule, JSON_UNESCAPED_UNICODE),
            'publish_mode'  => 'draft',
            'category_id'   => $niucai ? 0 : (int)Db::name('fd_category')->where('code', '3d')->value('id'),
            'lottery_id'    => 0,
            'enabled'       => 1,
            'last_fetch_time' => 0, 'last_article_key' => '', 'last_error' => '',
            'consecutive_failures' => 0, 'weigh' => 0, 'status' => 1,
            'create_time'   => $now, 'update_time' => $now,
        ]);
        CollectService::log('info', 'article', '默认文章采集源已安装', ['list_url' => $url], 'article');
        return 1;
    }

    /**
     * 文章归属推断（栏目 + 彩种）唯一权威出口。
     *
     * 优先级：采集源显式指定 > 原站 URL 首段 code 精确匹配 > URL 别名 > 标题关键词 > 采集源彩种 > 首个启用栏目。
     * 彩种始终以 fd_category.lottery_id 为准，杜绝栏目与彩种错配；返回 lottery_id 恒 > 0（有栏目时）。
     *
     * @return array{category_id:int,lottery_id:int,category_code:string,via:string}
     */
    public static function resolveAttribution(array $source, array $item): array
    {
        $sourceCategoryId = max(0, (int)($source['category_id'] ?? 0));
        $sourceLotteryId  = max(0, (int)($source['lottery_id'] ?? 0));
        $url   = (string)($item['url'] ?? '');
        $title = (string)($item['title'] ?? '');
        $fields = 'id,code,lottery_id';

        if ($sourceCategoryId > 0) {
            $row = Db::name('fd_category')->where('id', $sourceCategoryId)->field($fields)->find();
            if ($row) {
                return self::attributionResult($row, 'source');
            }
        }

        // cz89 频道采集：驱动已按「源站栏目别名 → 本站栏目（不存在则创建）」确定归属，直接采信
        $itemCategoryId = max(0, (int)($item['category_id'] ?? 0));
        if ($itemCategoryId > 0) {
            $row = Db::name('fd_category')->where('id', $itemCategoryId)->field($fields)->find();
            if ($row) {
                return self::attributionResult($row, 'cz89_column');
            }
        }

        // 牛彩批量采集已按标签确定彩种：优先落该彩种的默认栏目，避免误落到其它彩种
        $itemLotteryId = max(0, (int)($item['lottery_id'] ?? 0));
        if ($itemLotteryId > 0) {
            $row = Db::name('fd_category')->where('lottery_id', $itemLotteryId)->where('status', 1)
                ->field($fields)->order('weigh', 'asc')->order('id', 'asc')->find();
            if ($row) {
                return self::attributionResult($row, 'item_lottery');
            }
        }

        $pathCode = self::urlCode($url);
        if ($pathCode !== '') {
            $row = Db::name('fd_category')->where('code', $pathCode)->where('status', 1)->field($fields)->find();
            if (!$row) {
                $alias = self::URL_CODE_ALIAS[strtolower($pathCode)] ?? '';
                if ($alias !== '') {
                    $row = Db::name('fd_category')->where('code', $alias)->where('status', 1)->field($fields)->find();
                }
            }
            if ($row) {
                return self::attributionResult($row, 'url');
            }
        }

        // 牛彩资讯详情带标签（如「双色球」「福彩3D」），比标题关键词更权威
        foreach ((array)($item['tags'] ?? []) as $tag) {
            $tag = trim((string)$tag);
            if ($tag === '') {
                continue;
            }
            foreach (self::TITLE_CODE_HINTS as [$pattern, $codes]) {
                if (!preg_match($pattern, $tag)) {
                    continue;
                }
                foreach ($codes as $code) {
                    $row = Db::name('fd_category')->where('code', $code)->where('status', 1)->field($fields)->find();
                    if ($row) {
                        return self::attributionResult($row, 'tag');
                    }
                }
            }
        }

        foreach (self::TITLE_CODE_HINTS as [$pattern, $codes]) {
            if (!preg_match($pattern, $title)) {
                continue;
            }
            foreach ($codes as $code) {
                $row = Db::name('fd_category')->where('code', $code)->where('status', 1)->field($fields)->find();
                if ($row) {
                    return self::attributionResult($row, 'title');
                }
            }
        }

        if ($sourceLotteryId > 0) {
            $row = Db::name('fd_category')->where('lottery_id', $sourceLotteryId)->where('status', 1)
                ->field($fields)->order('weigh', 'asc')->order('id', 'asc')->find();
            if ($row) {
                return self::attributionResult($row, 'lottery');
            }
        }

        $row = Db::name('fd_category')->where('status', 1)->where('lottery_id', '>', 0)
            ->field($fields)->order('weigh', 'asc')->order('id', 'asc')->find();
        if ($row) {
            return self::attributionResult($row, 'default');
        }
        return ['category_id' => 0, 'lottery_id' => $sourceLotteryId, 'category_code' => '', 'via' => 'none'];
    }

    /** 从原站 URL 取首段作为栏目代码（/p3zm/221397.html → p3zm） */
    private static function urlCode(string $url): string
    {
        $path = trim((string)(parse_url($url)['path'] ?? ''), '/');
        $first = explode('/', $path)[0] ?? '';
        return preg_match('/^[A-Za-z0-9_-]+$/', $first) ? $first : '';
    }

    private static function attributionResult(array $row, string $via): array
    {
        return [
            'category_id'  => (int)$row['id'],
            'lottery_id'   => (int)$row['lottery_id'],
            'category_code'=> (string)$row['code'],
            'via'          => $via,
        ];
    }

    /**
     * 修复已采集文章的彩种归属错误（任务 payload 中按标签写入的 lottery_id 为权威依据）。
     * 早期运行在快乐8栏目/标签映射补齐前入库的文章会被误落到其它彩种，导致对应彩种板块空/错。
     *
     * @return array{scanned:int,fixed:int,skipped:int}
     */
    public static function repairCollectedLottery(int $limit = 500): array
    {
        $result = ['scanned' => 0, 'fixed' => 0, 'skipped' => 0];
        if (!self::tablesReady()) {
            return $result;
        }
        $tasks = Db::name('fd_collect_article_task')->where('status', self::SUCCESS)
            ->where('article_id', '>', 0)->order('id', 'desc')
            ->limit(max(1, min(2000, $limit)))->select()->toArray();
        $seen = [];
        foreach ($tasks as $task) {
            $articleId = (int)$task['article_id'];
            if (isset($seen[$articleId])) {
                continue; // 同一文章只以最新任务为准
            }
            $seen[$articleId] = true;
            $article = Db::name('fd_article')->where('id', $articleId)
                ->field('id,title,lottery_id,category_id')->find();
            if (!$article) {
                continue;
            }
            $result['scanned']++;
            $payload = json_decode((string)$task['payload'], true);
            $want = max(0, (int)(is_array($payload) ? ($payload['lottery_id'] ?? 0) : 0));
            $attr = self::resolveAttribution(['category_id' => 0, 'lottery_id' => 0], [
                'title'      => (string)$article['title'],
                'lottery_id' => $want,
            ]);
            if ($attr['lottery_id'] <= 0 || $attr['lottery_id'] === (int)$article['lottery_id']) {
                $result['skipped']++;
                continue;
            }
            $update = [
                'lottery_id'  => $attr['lottery_id'],
                'category_id' => $attr['category_id'],
                'url'         => '/' . $attr['category_code'] . '/' . $articleId . '.html',
                'update_time' => time(),
            ];
            Db::name('fd_article')->where('id', $articleId)->update($update);
            $result['fixed']++;
        }
        if ($result['fixed'] > 0) {
            SiteCacheService::flush();
            CollectService::log('info', 'article', '采集文章彩种归属已校正', $result, 'article');
        }
        return $result;
    }

    /**
     * 修复历史采集文章缺失的栏目/彩种（服务层封装，供后台按钮与命令行调用）。
     * 原站 URL 从采集任务 payload 中还原（历史本站 URL 曾丢失栏目段）。
     *
     * @return array{scanned:int,fixed:int,skipped:int}
     */
    public static function repairAttributions(int $limit = 200): array
    {
        $result = ['scanned' => 0, 'fixed' => 0, 'skipped' => 0];
        if (!self::tablesReady()) {
            return $result;
        }
        $rows = Db::name('fd_article')->where('category_id', 0)->whereOr('lottery_id', 0)
            ->field('id,title,url,category_id,lottery_id')->order('id', 'asc')
            ->limit(max(1, min(500, $limit)))->select()->toArray();
        foreach ($rows as $article) {
            $result['scanned']++;
            $sourceUrl = '';
            $task = Db::name('fd_collect_article_task')->where('article_id', (int)$article['id'])
                ->order('id', 'desc')->find();
            if ($task) {
                $payload = json_decode((string)$task['payload'], true);
                $sourceUrl = (string)(is_array($payload) ? ($payload['url'] ?? '') : '');
            }
            $attr = self::resolveAttribution(
                ['category_id' => 0, 'lottery_id' => 0],
                ['url' => $sourceUrl !== '' ? $sourceUrl : (string)$article['url'], 'title' => (string)$article['title']]
            );
            if ($attr['category_id'] <= 0 || $attr['lottery_id'] <= 0) {
                $result['skipped']++;
                continue;
            }
            $update = ['category_id' => $attr['category_id'], 'lottery_id' => $attr['lottery_id'], 'update_time' => time()];
            if ($attr['category_code'] !== '') {
                $update['url'] = '/' . $attr['category_code'] . '/' . (int)$article['id'] . '.html';
            }
            Db::name('fd_article')->where('id', (int)$article['id'])->update($update);
            $result['fixed']++;
        }
        if ($result['fixed'] > 0) {
            SiteCacheService::flush();
            CollectService::log('info', 'article', '历史文章栏目/彩种归属已修复', $result, 'article');
        }
        return $result;
    }

    /** 采集源列表（供后台表格） */
    public static function sources(): array
    {
        if (!self::tablesReady()) {
            return [];
        }
        $rows = Db::name('fd_collect_article_source')->order('weigh', 'asc')->order('id', 'asc')->select()->toArray();
        $cats = Db::name('fd_category')->column('name', 'id');
        $lotties = Db::name('fd_lottery')->column('name', 'id');
        foreach ($rows as &$row) {
            $rule = json_decode((string)$row['rule'], true);
            $row['rule'] = is_array($rule) ? $rule : self::DEFAULT_RULE;
            $row['article_count'] = (int)Db::name('fd_collect_article_task')
                ->where('source_id', (int)$row['id'])->where('status', self::SUCCESS)->count();
            $row['task_count'] = (int)Db::name('fd_collect_article_task')->where('source_id', (int)$row['id'])->count();
            $categoryId = (int)($row['category_id'] ?? 0);
            $lotteryId = (int)($row['lottery_id'] ?? 0);
            $row['category_name'] = $categoryId > 0
                ? (string)($cats[$categoryId] ?? '栏目不存在') : '按文章自动识别';
            $row['lottery_name'] = $lotteryId > 0
                ? (string)($lotties[$lotteryId] ?? '彩种不存在') : '按文章自动识别';
            if (Cz89ChannelService::isCz89(is_array($rule) ? $rule : [], (string)$row['list_url'])) {
                $row['attribution_text'] = '按栏目映射（自动建栏目）';
                $row['category_name'] = '按源站栏目映射';
            } else {
                $row['attribution_text'] = $categoryId > 0 || $lotteryId > 0 ? '固定归属' : '自动识别';
            }
            $row['status_text'] = (int)$row['enabled'] === 1 ? '已启用' : '已停用';
            $row['last_fetch_text'] = (int)$row['last_fetch_time'] > 0
                ? date('Y-m-d H:i:s', (int)$row['last_fetch_time']) : '尚未采集';
        }
        return $rows;
    }

    /** 采集源表单的栏目/彩种下拉数据（随 articleSources 一并返回，无需新增权限节点） */
    public static function attributionOptions(): array
    {
        $lotteries = Db::name('fd_lottery')->where('status', 1)->field('id,name')->order('weigh', 'asc')
            ->select()->toArray();
        $categories = Db::name('fd_category')->where('status', 1)->field('id,lottery_id,name,code')
            ->order('lottery_id', 'asc')->order('weigh', 'asc')->select()->toArray();
        return ['lotteries' => $lotteries, 'categories' => $categories];
    }

    /** 保存采集源：白名单字段 + URL / 规则合法性校验 */
    public static function saveSources(array $rows): int
    {
        if (!self::tablesReady()) {
            throw new \InvalidArgumentException('文章采集表未安装，请先执行 php think migrate:run');
        }
        $now = time();
        $n = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = (int)($row['id'] ?? 0);
            $name = mb_substr(trim((string)($row['name'] ?? '')), 0, 100);
            $url  = trim((string)($row['list_url'] ?? ''));
            $ruleRaw = $row['rule'] ?? '';
            $rule = is_array($ruleRaw) ? $ruleRaw : json_decode(trim((string)$ruleRaw), true);
            if (!is_array($rule)) {
                throw new \InvalidArgumentException('采集规则必须是合法 JSON 对象：' . $name);
            }
            // 3d345.com 源留空规则时使用实测预设（列表 <li> + 正文 content#article-content）
            if (!$rule && stripos($url, '3d345.com') !== false) {
                $rule = self::SOURCE_3D345_RULE;
            }
            // 牛彩资讯：URL 命中即注入 API 驱动配置（请求参数适配由 NiucaiNewsService 负责）
            if (NiucaiNewsService::isNiucai($rule, $url)) {
                $rule = array_merge($rule, self::SOURCE_NIUCAI_RULE);
            }
            // 牛彩网频道：URL 命中 www.cz89.com/{3d,ssq,p3} 即注入按栏目采集驱动配置
            $cz89Channel = Cz89ChannelService::channelOf($url);
            if ($cz89Channel !== '') {
                $rule = array_merge($rule, Cz89ChannelService::rule($cz89Channel));
            }
            $mode = (string)($row['publish_mode'] ?? 'draft');
            $categoryId = max(0, (int)($row['category_id'] ?? 0));
            $lotteryId  = max(0, (int)($row['lottery_id'] ?? 0));
            $enabled    = (int)($row['enabled'] ?? 1) === 1 ? 1 : 0;
            // weigh 越小优先级越高；牛彩资讯默认源为 0，后台可手工调整
            $weigh      = max(0, min(100000, (int)($row['weigh'] ?? 0)));
            // 入参合法性统一交给场景化验证器，服务层只做业务落库
            (new \app\admin\validate\fd\ArticleSource())->check([
                'name' => $name, 'list_url' => $url, 'rule' => $rule,
                'publish_mode' => $mode, 'category_id' => $categoryId,
                'lottery_id' => $lotteryId, 'enabled' => $enabled, 'weigh' => $weigh,
            ]);
            $data = [
                'name'         => $name,
                'list_url'     => $url,
                'rule'         => json_encode(array_merge(self::DEFAULT_RULE, $rule), JSON_UNESCAPED_UNICODE),
                'publish_mode' => $mode,
                'category_id'  => $categoryId,
                'lottery_id'   => $lotteryId,
                'enabled'      => $enabled,
                'weigh'        => $weigh,
                'update_time'  => $now,
            ];
            if ($id > 0 && Db::name('fd_collect_article_source')->where('id', $id)->value('id')) {
                Db::name('fd_collect_article_source')->where('id', $id)->update($data);
            } else {
                Db::name('fd_collect_article_source')->insert($data + [
                    'last_fetch_time' => 0, 'last_article_key' => '', 'last_error' => '',
                    'consecutive_failures' => 0, 'weigh' => 0, 'status' => 1,
                    'create_time' => $now,
                ]);
            }
            $n++;
        }
        CollectService::log('info', 'article', '文章采集源配置已更新', ['rows' => $n], 'article');
        return $n;
    }

    public static function toggle(int $id, int $enabled): bool
    {
        if (!self::tablesReady() || !in_array($enabled, [0, 1], true)) {
            return false;
        }
        $n = Db::name('fd_collect_article_source')->where('id', $id)
            ->update(['enabled' => $enabled, 'update_time' => time()]);
        CollectService::log('info', 'article', $enabled ? '文章采集源已启用' : '文章采集源已停用', [
            'source_id' => $id,
        ], 'article');
        return $n > 0;
    }

    /**
     * 执行文章采集。返回结构化摘要，任何单篇失败都不影响其它文章。
     * @param bool $manual 手动触发可绕过 collect_article_enabled 总开关
     */
    public static function run(int $sourceId = 0, int $limit = 0, bool $manual = false): array
    {
        $summary = [
            'scanned' => 0, 'created' => 0, 'updated' => 0, 'failed' => 0,
            'skipped_disabled' => 0, 'skipped_health' => 0, 'errors' => [],
        ];
        if (!self::tablesReady()) {
            $summary['errors'][] = '文章采集表未安装';
            return $summary;
        }
        if (!$manual && !CollectConfig::articleEnabled()) {
            $summary['skipped_disabled'] = 1;
            return $summary;
        }
        $health = ServerHealth::check();
        if (!$health['ok']) {
            $summary['skipped_health'] = 1;
            $summary['errors'][] = $health['reason'];
            CollectAlert::fire('warn', '文章采集暂停', $health['reason'], $health['metrics']);
            return $summary;
        }
        $limit = $limit > 0 ? min(5000, $limit) : CollectConfig::articleLimit();
        $query = Db::name('fd_collect_article_source')->where('status', 1);
        if ($sourceId > 0) {
            $query->where('id', $sourceId);
        } else {
            $query->where('enabled', 1);
        }
        $sources = $query->order('weigh', 'asc')->order('id', 'asc')->select()->toArray();
        $anyFlush = false;
        foreach ($sources as $source) {
            $summary['scanned']++;
            $source['rule'] = json_decode((string)$source['rule'], true);
            if (!is_array($source['rule'])) {
                $source['rule'] = self::DEFAULT_RULE;
            }
            $list = [];
            try {
                if (NiucaiNewsService::isNiucai((array)$source['rule'], (string)$source['list_url'])) {
                    // 牛彩源：站点全部在册彩种 × 各自标签 × 多页，统一按去重键收口
                    $batch = NiucaiNewsService::collectBatch(
                        $source,
                        static fn(string $url) => self::fetch($source, $url, 'list'),
                        $limit,
                        CollectConfig::articlePerLottery(),
                        CollectConfig::articlePages()
                    );
                    // 已是归一化结构：用空规则/空基址跳过 JSON 解析分支，只做去重与字段收口
                    $list = self::parseList($batch['items'], [], '');
                    $summary['lotteries_scanned'] = ($summary['lotteries_scanned'] ?? 0) + $batch['stats']['tags'];
                    $summary['pages_fetched']     = ($summary['pages_fetched'] ?? 0) + $batch['stats']['pages'];
                } elseif (Cz89ChannelService::isCz89((array)$source['rule'], (string)$source['list_url'])) {
                    // 牛彩网频道源：按源站栏目分组 × 多页抓取，每篇带 category_id（栏目不存在已幂等创建）
                    $batch = Cz89ChannelService::collectBatch(
                        $source,
                        static fn(string $url) => self::fetch($source, $url, 'list'),
                        $limit,
                        max(1, CollectConfig::articlePages())
                    );
                    $list = self::parseList($batch['items'], [], '');
                    $summary['columns_scanned'] = ($summary['columns_scanned'] ?? 0) + $batch['stats']['columns'];
                    $summary['pages_fetched']   = ($summary['pages_fetched'] ?? 0) + $batch['stats']['pages'];
                } else {
                    $listUrl = self::listUrl($source, $limit);
                    $body    = self::fetch($source, $listUrl, 'list');
                    $list    = self::parseList($body, $source['rule'], $listUrl);
                }
            } catch (\Throwable $e) {
                $summary['failed']++;
                $summary['errors'][] = $source['name'] . ': ' . $e->getMessage();
                self::recordFailure($source, $e->getMessage());
                CollectAlert::fire('error', '文章采集失败', $source['name'] . ' 列表抓取失败：' . $e->getMessage(), [
                    'source_id' => (int)$source['id'],
                ]);
                continue;
            }
            // 已成功入库的文章先批量剔除：不让重复项占用本轮配额，否则深层候选项永远轮不到
            $keys = array_values(array_unique(array_filter(array_map(
                static fn(array $item): string => (string)($item['article_key'] ?? ''), $list
            ))));
            $done = [];
            if ($keys) {
                $done = array_flip(Db::name('fd_collect_article_task')
                    ->where('source_id', (int)$source['id'])->whereIn('article_key', $keys)
                    ->where('status', self::SUCCESS)->column('article_key'));
            }
            // 每彩种独立封顶：已入库项被跳过后，不能让其它彩种多吃配额
            $lotteryQuota = max(1, intdiv($limit, max(1, (int)($summary['lotteries_scanned'] ?? 0))));
            $perLottery = [];
            $taken = 0;
            foreach ($list as $item) {
                $key = (string)($item['article_key'] ?? '');
                if ($key === '' || isset($done[$key])) {
                    $summary['skipped_existing'] = ($summary['skipped_existing'] ?? 0) + 1;
                    continue;
                }
                $lid = max(0, (int)($item['lottery_id'] ?? 0));
                if ($lid > 0 && ($perLottery[$lid] ?? 0) >= $lotteryQuota) {
                    continue;
                }
                if ($taken >= $limit) {
                    break;
                }
                $taken++;
                if ($lid > 0) {
                    $perLottery[$lid] = ($perLottery[$lid] ?? 0) + 1;
                }
                try {
                    $result = self::storeItem($source, $item);
                    if ($result === 'created') {
                        $summary['created']++;
                        $anyFlush = true;
                    } elseif ($result === 'republished') {
                        $summary['updated']++;
                        $summary['republished'] = ($summary['republished'] ?? 0) + 1;
                        $anyFlush = true;
                    } else {
                        $summary['updated']++;
                    }
                } catch (\Throwable $e) {
                    $summary['failed']++;
                    $summary['errors'][] = $source['name'] . ' / ' . mb_substr((string)($item['title'] ?? ''), 0, 20) . ': ' . $e->getMessage();
                    CollectService::log('error', 'article', '文章采集失败：' . $e->getMessage(), [
                        'source_id' => (int)$source['id'], 'title' => $item['title'] ?? '',
                    ], 'article');
                    CollectAlert::fire('error', '文章采集失败',
                        mb_substr((string)($item['title'] ?? ''), 0, 60) . '：' . $e->getMessage(),
                        ['source_id' => (int)$source['id']]);
                }
            }
            Db::name('fd_collect_article_source')->where('id', (int)$source['id'])->update([
                'last_fetch_time' => time(), 'consecutive_failures' => 0, 'last_error' => '',
                'update_time' => time(),
            ]);
        }
        if ($anyFlush) {
            SiteCacheService::flush();
        }
        return $summary;
    }

    /** 规则联调：只解析不写库，前端可预览前 5 条结果 */
    public static function preview(int $sourceId, ?string $html = null): array
    {
        if (!self::tablesReady()) {
            return [];
        }
        $source = Db::name('fd_collect_article_source')->where('id', $sourceId)->find();
        if (!$source) {
            throw new \InvalidArgumentException('采集源不存在');
        }
        $rule = json_decode((string)$source['rule'], true);
        $rule = is_array($rule) ? $rule : self::DEFAULT_RULE;
        $listUrl = self::listUrl($source, 20);
        // cz89 频道源：预览按栏目分组抓取前若干条（传 HTML 时仅用于频道首页解析）
        if (Cz89ChannelService::isCz89($rule, (string)$source['list_url'])) {
            $batch = Cz89ChannelService::collectBatch(
                $source,
                static fn(string $url) => $html !== null && $url === rtrim((string)$source['list_url'], '/')
                    ? $html : self::fetch($source, $url, 'list'),
                20,
                1
            );
            return array_slice(self::parseList($batch['items'], [], ''), 0, 5);
        }
        $body = $html !== null ? $html : self::fetch($source, $listUrl, 'list');
        $rows = self::parseList($body, $rule, $listUrl);
        return array_slice($rows, 0, 5);
    }

    /** 抓取：测试桩优先；否则走与开奖采集一致的 HTTP 出口 */
    private static function fetch(array $source, string $url, string $kind)
    {
        if (self::$fetcher) {
            return (self::$fetcher)($source, $url, $kind);
        }
        return SourceFetcher::request($url, 0);
    }

    /** 列表请求地址：牛彩源按 page/size/tag_id 适配成 API；其余源保持原样 */
    private static function listUrl(array $source, int $limit = 0): string
    {
        return NiucaiNewsService::isNiucai((array)($source['rule'] ?? []), (string)($source['list_url'] ?? ''))
            ? NiucaiNewsService::listUrl($source, $limit)
            : (string)($source['list_url'] ?? '');
    }

    /** 详情请求地址：牛彩源用 API + 原站 ID；其余源用列表解析出的 URL */
    private static function detailUrl(array $source, array $item): string
    {
        return NiucaiNewsService::isNiucai((array)($source['rule'] ?? []))
            ? NiucaiNewsService::detailUrl($source, (string)($item['origin_id'] ?? ''))
            : (string)($item['url'] ?? '');
    }

    /** 解析列表：规则正则优先，失败时回退通用 <a href> 抽取 */
    public static function parseList($body, array $rule, string $baseUrl): array
    {
        // 牛彩资讯：JSON API 列表由专属适配器归一化，随后继续走通用去重/字段收口
        if (NiucaiNewsService::isNiucai($rule, $baseUrl)) {
            $items = NiucaiNewsService::parseList($body, [], $baseUrl);
        } elseif (is_array($body)) {
            $items = $body;
        } else {
            $body = (string)$body;
            $items = [];
            $listPattern = (string)($rule['list_pattern'] ?? self::DEFAULT_RULE['list_pattern']);
            if ($listPattern !== '' && preg_match_all($listPattern, $body, $m) && !empty($m[1])) {
                foreach ($m[1] as $fragment) {
                    $items[] = self::parseListItem($fragment, $rule, $baseUrl);
                }
            } else {
                // 通用兜底：列表页里所有带可读标题的链接
                if (preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/is', $body, $m)) {
                    foreach ($m[2] as $i => $text) {
                        $title = self::plain($text);
                        if (mb_strlen($title) < 6) {
                            continue;
                        }
                        $items[] = [
                            'title' => $title,
                            'url'   => self::absolute($m[1][$i], $baseUrl),
                        ];
                    }
                }
            }
        }

        $result = [];
        $seen = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $title = self::plain((string)($item['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $url = self::absolute((string)($item['url'] ?? ''), $baseUrl);
            $origin = (string)($item['origin_id'] ?? '');
            if ($origin === '' && $url !== '' && preg_match((string)($rule['origin_pattern'] ?? self::DEFAULT_RULE['origin_pattern']), $url, $m)) {
                $origin = $m[1];
            }
            $key = (string)($item['article_key'] ?? '');
            if ($key === '') {
                $key = $url !== '' ? $url : ($origin !== '' ? 'origin:' . $origin : 'title:' . md5($title));
            }
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $result[] = [
                'title'        => mb_substr($title, 0, 200),
                'url'          => $url,
                'origin_id'    => $origin,
                'article_key'  => $key,
                'date'         => (string)($item['date'] ?? ''),
                'published_at' => (int)($item['published_at'] ?? 0),
                'category_id'  => max(0, (int)($item['category_id'] ?? 0)),
                'lottery_id'   => max(0, (int)($item['lottery_id'] ?? 0)),
                'tag_id'       => max(0, (int)($item['tag_id'] ?? 0)),
                'tags'         => array_values((array)($item['tags'] ?? [])),
                'summary'      => self::plain((string)($item['summary'] ?? '')),
                'image'        => (string)($item['image'] ?? ''),
                'content'      => (string)($item['content'] ?? ''),
            ];
        }
        return $result;
    }

    private static function parseListItem(string $fragment, array $rule, string $baseUrl): array
    {
        $title = self::pick($fragment, (string)($rule['title_pattern'] ?? self::DEFAULT_RULE['title_pattern']));
        if ($title === '') {
            $title = self::plain($fragment);
        }
        $url = self::pick($fragment, (string)($rule['link_pattern'] ?? self::DEFAULT_RULE['link_pattern']), false);
        $date = self::pick($fragment, (string)($rule['date_pattern'] ?? self::DEFAULT_RULE['date_pattern']), false);
        $summary = self::pick($fragment, (string)($rule['summary_pattern'] ?? self::DEFAULT_RULE['summary_pattern']));
        $image = self::pick($fragment, (string)($rule['image_pattern'] ?? self::DEFAULT_RULE['image_pattern']), false);
        return [
            'title' => $title, 'url' => self::absolute($url, $baseUrl), 'date' => $date,
            'summary' => self::plain($summary), 'image' => self::absolute($image, $baseUrl),
        ];
    }

    /** 解析详情正文：规则命中优先，否则退化为清除脚本后的整个 body */
    public static function parseDetail($body, array $rule): string
    {
        if (NiucaiNewsService::isNiucai($rule)) {
            $detail = NiucaiNewsService::parseDetail($body);
            return (string)($detail['content'] ?? '');
        }
        if (Cz89ChannelService::isCz89($rule)) {
            return Cz89ChannelService::parseDetail($body);
        }
        if (is_array($body)) {
            return (string)($body['content'] ?? '');
        }
        $body = (string)$body;
        $pattern = (string)($rule['content_pattern'] ?? self::DEFAULT_RULE['content_pattern']);
        $content = $pattern !== '' ? self::pick($body, $pattern) : '';
        if ($content === '') {
            $content = $body;
        }
        $content = preg_replace('#<(script|style|noscript|iframe)\b[^>]*>.*?</\1>#is', '', $content) ?? $content;
        $content = preg_replace('#\son\w+\s*=\s*(["\']).*?\1#is', '', $content) ?? $content;
        $content = preg_replace('#href\s*=\s*(["\'])\s*javascript:[^"\']*\1#is', 'href="#"', $content) ?? $content;
        return trim($content);
    }

    /** 单篇文章入库：任务幂等 + 文章 URL 唯一 + 正文净化 */
    private static function storeItem(array $source, array $item): string
    {
        $key = (string)$item['article_key'];
        $task = Db::name('fd_collect_article_task')->where('source_id', (int)$source['id'])
            ->where('article_key', $key)->find();
        // 全局「采集文章直接发布」优先于源级 publish_mode：此前配置有表单无消费方，
        // 勾选后仍按源默认的 draft 入库，表现为「已选择直接发布但内容仍禁用」。
        $publish = CollectConfig::articleAutoPublish()
            ? 1
            : ((string)($source['publish_mode'] ?? 'draft') === 'publish' ? 1 : 0);
        $title = mb_substr((string)($item['title'] ?? ''), 0, 200);
        $sourceLabel = mb_substr((string)($source['name'] ?? '采集'), 0, 100);
        // 已成功任务直接收口；但直接发布模式下仍要把历史草稿翻转为发布
        if ($task && (int)$task['status'] === self::SUCCESS) {
            if ($publish === 1 && (int)($task['article_id'] ?? 0) > 0
                && Db::name('fd_article')->where('id', (int)$task['article_id'])->where('status', 0)
                    ->update(['status' => 1, 'update_time' => time()]) > 0) {
                return 'republished';
            }
            return 'updated';
        }
        $originId = (string)($item['origin_id'] ?? '');
        if ($originId === '') {
            $originId = substr(md5($key), 0, 16);
        }
        // 原站 ID 与本站文章 origin_id（就是本站自增 ID）可能撞号：加上来源前缀隔离
        $originId = 'ac' . (int)$source['id'] . '_' . mb_substr($originId, 0, 40);
        // 双重判重：带来源前缀的原站 ID + 同来源同标题。
        // 历史入库后 origin_id 被改写为本站 ID，单靠前者无法命中，必须补标题判重，
        // 否则任务记录一旦缺失就会重复录入同一篇文章。
        $existing = Db::name('fd_article')->where('origin_id', $originId)->field('id,status')->find();
        if (!$existing && $title !== '') {
            $sourceNames = array_values(array_unique(array_filter([
                $sourceLabel, (string)($item['source'] ?? ''),
            ])));
            if ($sourceNames) {
                $existing = Db::name('fd_article')->where('title', $title)
                    ->whereIn('source', $sourceNames)->field('id,status')->find();
            }
        }
        if ($existing) {
            $articleId = (int)$existing['id'];
            $republished = false;
            if ($publish === 1 && (int)($existing['status'] ?? 0) !== 1) {
                $republished = Db::name('fd_article')->where('id', $articleId)
                    ->update(['status' => 1, 'update_time' => time()]) > 0;
            }
            self::finishTask($task, $source, $item, $articleId,
                $republished ? '已存在文章，已按直接发布策略启用' : '已存在文章，任务完成');
            return $republished ? 'republished' : 'updated';
        }

        $isNiucai = NiucaiNewsService::isNiucai((array)($source['rule'] ?? []));
        $content = (string)($item['content'] ?? '');
        if ($content === '' && ($isNiucai || (string)($item['url'] ?? '') !== '')) {
            $detail = self::fetch($source, self::detailUrl($source, $item), 'detail');
            if ($isNiucai) {
                $detailData = NiucaiNewsService::parseDetail($detail);
                if (!$detailData) {
                    throw new \RuntimeException('牛彩详情接口返回空数据');
                }
                $content = (string)$detailData['content'];
                foreach (['title', 'summary', 'image', 'published_at', 'tags', 'author', 'source'] as $field) {
                    if (!empty($detailData[$field])) {
                        $item[$field] = $detailData[$field];
                    }
                }
            } elseif (Cz89ChannelService::isCz89((array)($source['rule'] ?? []), (string)($source['list_url'] ?? ''))) {
                // cz89 详情：正文 + 标题/发布日期/首图，发布时间据详情页「发表于：…」
                $detailData = Cz89ChannelService::parseDetailEx($detail);
                $content = (string)$detailData['content'];
                foreach (['title', 'date', 'image'] as $field) {
                    if (!empty($detailData[$field]) && empty($item[$field])) {
                        $item[$field] = $detailData[$field];
                    }
                }
            } else {
                $content = self::parseDetail($detail, (array)$source['rule']);
            }
            if (empty($item['summary'])) {
                $item['summary'] = mb_substr(NewsContentNormalizer::plain($content), 0, 200);
            }
            if (empty($item['image']) && !$isNiucai) {
                $img = self::pick($content, (string)($source['rule']['image_pattern'] ?? self::DEFAULT_RULE['image_pattern']), false);
                $item['image'] = self::absolute($img, (string)$item['url']);
            }
        }
        if ($isNiucai) {
            $content = NewsContentNormalizer::normalize($content);
            $item['content'] = $content;
            $item['content_format'] = MarkdownService::FORMAT_MARKDOWN;
            $check = NewsContentNormalizer::validate($item);
            if (!$check['ok']) {
                throw new \RuntimeException('采集内容校验失败：' . implode('；', $check['errors']));
            }
            $item['publish_time'] = $check['publish_time'];
        }
        $content = MarkdownService::sanitizeSource($content, $isNiucai ? MarkdownService::FORMAT_MARKDOWN : 'html');
        if ($content === '') {
            throw new \RuntimeException('正文为空，拒绝入库');
        }

        // 栏目/彩种由服务层统一推断：源配置显式指定优先，否则按原站 URL/标题识别，杜绝 0 值入库
        $attribution = self::resolveAttribution($source, $item);
        $categoryId = $attribution['category_id'];
        $lotteryId  = $attribution['lottery_id'];
        $catCode    = $attribution['category_code'];
        $date = (string)($item['date'] ?? '');
        $ts = $date !== '' ? strtotime($date) : time();
        $now = time();
        $data = [
            'origin_id'     => $originId,
            'lottery_id'    => $lotteryId,
            'category_id'   => $categoryId,
            'url'           => '/' . $catCode . '/tmp-' . bin2hex(random_bytes(6)) . '.html',
            'title'         => mb_substr((string)$item['title'], 0, 200),
            'short_title'   => mb_substr((string)$item['title'], 0, 30),
            'summary'       => mb_substr((string)($item['summary'] ?? ''), 0, 500),
            'description'   => mb_substr((string)($item['summary'] ?? ''), 0, 200),
            'content'       => $content,
            'content_format'=> MarkdownService::hasFormatColumn()
                ? ($isNiucai ? MarkdownService::FORMAT_MARKDOWN : 'html') : null,
            'author'        => $isNiucai && !empty($item['author'])
                ? mb_substr((string)$item['author'], 0, 100) : '福多多采集',
            'source'        => $isNiucai && !empty($item['source'])
                ? mb_substr((string)$item['source'], 0, 100) : mb_substr((string)($source['name'] ?? '采集'), 0, 100),
            'image'         => mb_substr((string)($item['image'] ?? ''), 0, 255),
            'publish_time'  => $isNiucai && !empty($item['publish_time'])
                ? (string)$item['publish_time'] : date('Y-m-d H:i:s', $ts ?: $now),
            'status'        => $publish,
            'weigh'         => 0,
            'create_time'   => $now,
            'update_time'   => $now,
        ];
        if ($data['content_format'] === null) {
            unset($data['content_format']);
        }
        Db::startTrans();
        try {
            $articleId = (int)Db::name('fd_article')->insertGetId($data);
            Db::name('fd_article')->where('id', $articleId)->update([
                'origin_id' => (string)$articleId,
                'url'       => '/' . $catCode . '/' . $articleId . '.html',
            ]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
        self::finishTask($task, $source, $item, $articleId, '文章已入库');
        CollectService::log('info', 'article', '文章采集入库成功', [
            'source_id' => (int)$source['id'], 'article_id' => $articleId,
            'title' => $item['title'], 'category_id' => $categoryId,
            'lottery_id' => $lotteryId, 'via' => $attribution['via'],
        ], 'article');
        return 'created';
    }

    private static function finishTask($task, array $source, array $item, int $articleId, string $result): void
    {
        $now = time();
        $data = [
            'source_id' => (int)$source['id'], 'article_key' => (string)$item['article_key'],
            'origin_id' => (string)($item['origin_id'] ?? ''), 'title' => (string)$item['title'],
            'article_id' => $articleId, 'payload' => json_encode($item, JSON_UNESCAPED_UNICODE),
            'status' => self::SUCCESS, 'result' => $result, 'last_error' => null,
            'finished_at' => $now, 'update_time' => $now,
        ];
        if ($task) {
            Db::name('fd_collect_article_task')->where('id', (int)$task['id'])->update($data);
        } else {
            try {
                Db::name('fd_collect_article_task')->insert($data + [
                    'trigger_type' => 'auto', 'attempt' => 1,
                    'max_attempt' => max(1, CollectConfig::int('collect_retry_max')),
                    'next_retry_time' => 0, 'started_at' => $now,
                    'weigh' => 0, 'create_time' => $now,
                ]);
            } catch (\Throwable $e) {
                // 唯一键 uk_fd_collect_article_task_key 竞态：另一路已写入同一文章，复用之，
                // 避免「文章已入库但任务缺失」导致下次采集重复建文。
                $existing = Db::name('fd_collect_article_task')
                    ->where('source_id', (int)$source['id'])->where('article_key', (string)$item['article_key'])
                    ->value('id');
                if ($existing) {
                    Db::name('fd_collect_article_task')->where('id', (int)$existing)->update($data);
                } else {
                    throw $e;
                }
            }
        }
    }

    private static function recordFailure(array $source, string $message): void
    {
        if (!isset($source['id'])) {
            return;
        }
        Db::name('fd_collect_article_source')->where('id', (int)$source['id'])->update([
            'last_error' => mb_substr($message, 0, 500),
            'consecutive_failures' => (int)($source['consecutive_failures'] ?? 0) + 1,
            'update_time' => time(),
        ]);
        CollectService::log('error', 'article', '文章采集源抓取失败：' . mb_substr($message, 0, 300), [
            'source_id' => (int)$source['id'],
        ], 'article');
    }

    /** 任务列表（供后台表格） */
    public static function tasks(array $filter = [], int $limit = 20): array
    {
        if (!self::tablesReady()) {
            return ['list' => [], 'total' => 0];
        }
        $page  = max(1, (int)($filter['page'] ?? 1));
        $limit = max(1, min(100, $limit));
        $where = [];
        // 不能用 empty()：status=0（待处理）/source_id=0 是合法筛选值，empty('0') 会把筛选吞掉
        if (isset($filter['status']) && $filter['status'] !== '') {
            $where['status'] = (int)$filter['status'];
        }
        if (isset($filter['source_id']) && $filter['source_id'] !== '') {
            $where['source_id'] = (int)$filter['source_id'];
        }
        $query = Db::name('fd_collect_article_task')->where($where);
        if (!empty($filter['keyword'])) {
            $query->whereLike('title', '%' . $filter['keyword'] . '%');
        }
        $total = (int)(clone $query)->count();
        $list = $query->order('id', 'desc')->page($page, $limit)->select()->toArray();
        foreach ($list as &$row) {
            $row['status_text'] = self::STATUS_TEXT[(int)$row['status']] ?? '未知';
            $row['time_text'] = date('Y-m-d H:i:s', (int)$row['create_time']);
        }
        return ['list' => $list, 'total' => $total, 'page' => $page, 'limit' => $limit];
    }

    /** 正则取第一个捕获组；$strip=true 时去标签取纯文本 */
    private static function pick(string $body, string $pattern, bool $strip = true): string
    {
        if ($pattern === '' || @preg_match($pattern, $body, $m) !== 1) {
            return '';
        }
        $value = (string)($m[1] ?? '');
        return $strip ? self::plain($value) : trim($value);
    }

    private static function plain(string $html): string
    {
        $html = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** 相对链接转绝对链接 */
    private static function absolute(string $url, string $base): string
    {
        $url = trim($url);
        if ($url === '' || preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) || str_starts_with($url, '//')) {
            return $url;
        }
        if (str_starts_with($url, '/')) {
            $parts = parse_url($base);
            return ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . $url;
        }
        return rtrim(str_replace('\\', '/', $base), '/') . '/' . ltrim($url, './');
    }
}
