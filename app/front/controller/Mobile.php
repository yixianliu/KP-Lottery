<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\ContentService;
use app\front\service\LotteryService;
use app\front\service\MobileTrendService;
use app\front\service\SiteService;
use app\front\service\ToolCatalogService;
use app\front\service\ToolService;
use app\front\service\TrendChartService;
use app\front\service\UrlService;
use think\Response;

/**
 * 独立移动端站点控制器（/m/*）
 *
 * 与 PC 站共用同一套数据服务与 SEO 管线，但使用完全独立的：
 *   - 布局骨架：app/front/view/mobile/layout/{header,footer}.html
 *   - 页面模板：app/front/view/mobile/*.html
 *   - 样式体系：/static/front/css/fd-mobile.css（不加载 PC 宽屏层）
 *
 * 设备分流由 DeviceDetect 中间件完成，本控制器只负责移动站渲染。
 */
class Mobile extends Base
{
    protected function layoutHeader(): string
    {
        return 'mobile/layout/header';
    }

    protected function layoutFooter(): string
    {
        return 'mobile/layout/footer';
    }

    /**
     * 移动站统一渲染收口：
     *  1) 顶部栏居中标题（PC 模板不消费该变量，PC 站零影响）；
     *  2) 数据服务返回的是 PC URL，这里统一改写为 /m 前缀，避免移动用户被
     *     DeviceDetect 二次重定向，也让「开奖结果 / 走势图 / 工具」落到真实移动页。
     */
    protected function render(string $template, array $data = [], int $code = 200): Response
    {
        if (empty($data['headerTitle'])) {
            $title = '';
            foreach (['listTitle', 'simpleTitle', 'chartTitle'] as $key) {
                if (!empty($data[$key])) {
                    $title = (string)$data[$key];
                    break;
                }
            }
            if ($title === '') {
                foreach (['article', 'tool', 'lottery'] as $key) {
                    if (!empty($data[$key]['title'])) {
                        $title = (string)$data[$key]['title'];
                        break;
                    }
                    if (!empty($data[$key]['name'])) {
                        $title = (string)$data[$key]['name'];
                        break;
                    }
                }
            }
            if ($title === '') {
                $title = (string)(SiteService::settings()['site_name'] ?? '福多多');
            }
            $data['headerTitle'] = $title;
        }
        foreach (['boardTags', 'topNav', 'chartSections'] as $key) {
            if (!empty($data[$key])) {
                $data[$key] = $this->mobileUrls($data[$key]);
            }
        }
        foreach (['list', 'hotReads', 'simpleRows'] as $key) {
            if (!empty($data[$key])) {
                $data[$key] = $this->mobileUrls($data[$key]);
            }
        }
        // 文章详情：上下篇 / 最新内容 / 其它人还看过均为 PC URL，统一补 /m 前缀
        if (!empty($data['article'])) {
            foreach (['prev', 'next'] as $key) {
                if (!empty($data['article'][$key]) && is_array($data['article'][$key])) {
                    if (!empty($data['article'][$key]['url'])) {
                        $data['article'][$key]['url'] = $this->mobileUrl((string)$data['article'][$key]['url']);
                    }
                }
            }
            foreach (['related', 'sameCategoryLatest', 'alsoViewed'] as $key) {
                if (!empty($data['article'][$key])) {
                    $data['article'][$key] = $this->mobileUrls($data['article'][$key]);
                }
            }
        }
        // 走势 / 工具总览：按彩种分组的链接同样需要移动站前缀
        if (!empty($data['lotteries'])) {
            foreach ($data['lotteries'] as &$group) {
                if (!empty($group['url'])) {
                    $group['url'] = $this->mobileUrl((string)$group['url']);
                }
                if (!empty($group['links'])) {
                    $group['links'] = $this->mobileUrls($group['links']);
                }
            }
            unset($group);
        }
        if (!empty($data['sections'])) {
            foreach ($data['sections'] as &$section) {
                if (!empty($section['links'])) {
                    $section['links'] = $this->mobileUrls($section['links']);
                }
            }
            unset($section);
        }
        if (!empty($data['boxes'])) {
            foreach ($data['boxes'] as &$box) {
                if (!empty($box['url'])) {
                    $box['url'] = $this->mobileUrl((string)$box['url']);
                }
                if (!empty($box['items'])) {
                    $box['items'] = $this->mobileUrls($box['items']);
                }
                if (!empty($box['columns'])) {
                    foreach ($box['columns'] as &$column) {
                        if (!empty($column['items'])) {
                            $column['items'] = $this->mobileUrls($column['items']);
                        }
                    }
                    unset($column);
                }
            }
            unset($box);
        }
        if (!empty($data['tabs'])) {
            foreach ($data['tabs'] as &$tab) {
                if (!empty($tab['items'])) {
                    $tab['items'] = $this->mobileUrls($tab['items']);
                }
            }
            unset($tab);
        }
        foreach (['latest', 'recommend'] as $homeKey) {
            if (!empty($data[$homeKey]['items'])) {
                $data[$homeKey]['items'] = $this->mobileUrls($data[$homeKey]['items']);
            }
        }
        return parent::render($template, $data, $code);
    }

    /**
     * 开奖 / 走势 / 工具三大板块共用同一份栏目板块（与频道页 subnav 同源）。
     * $activePage 决定「走势图 / 开奖结果 / 工具」哪一项选中，
     * render() 会统一把返回的 PC URL 改写成移动站 /m 前缀。
     */
    private function boardTagsOf(string $code, string $activePage, string $current = ''): array
    {
        $row = SiteService::lottery($code);
        return ContentService::subnav((int)($row['id'] ?? 0), $code, $current, $activePage);
    }

    /** PC URL -> 移动站 URL（已带 /m 前缀的保持不变） */
    private function mobileUrl(string $url): string
    {
        if ($url === '' || str_starts_with($url, '/m/') || $url === '/m' || !str_starts_with($url, '/')) {
            return $url;
        }
        return '/m' . $url;
    }

    /** 批量改写行集中的 url 字段 */
    private function mobileUrls(array $rows): array
    {
        foreach ($rows as &$row) {
            if (is_array($row) && isset($row['url'])) {
                $row['url'] = $this->mobileUrl((string)$row['url']);
            }
        }
        unset($row);
        return $rows;
    }

    /** 移动首页 /m/ */
    public function index(): Response
    {
        $home = ContentService::home();
        return $this->render('mobile/index', array_merge($this->seo('', '', '', '/m/'), [
            'headerMode' => 'index',
            'activeNav'  => '',
            'canonical'  => '/m/',
            'tabs'       => $home['tabs'],
            'latest'     => $home['latest'],
            'recommend'  => $home['recommend'],
            'boxes'      => $home['boxes'],
        ]));
    }

    /** 彩种频道 /m/{彩种}.html */
    public function channel(string $lottery = '3d'): Response
    {
        $row = SiteService::lottery($lottery);
        if ((int)($row['id'] ?? 0) <= 0) {
            return $this->notFound('彩种不存在');
        }
        return $this->render('mobile/channel', array_merge(
            $this->seo($row['seo_title'] ?: $row['name'], $row['keywords'], $row['description'], UrlService::channel($lottery)),
            [
                'headerMode' => 'channel',
                'activeNav'  => $lottery,
                'breadcrumb' => ['首页', $row['name']],
                'lottery'    => $row,
                'boxes'      => ContentService::channel((int)$row['id'], $lottery),
                // 与 PC 频道页一致：标签条改为该彩种子栏目（含走势图 / 开奖结果）
                'boardTags'     => ContentService::subnav((int)$row['id'], $lottery),
                'boardTagLabel' => '栏目',
            ]
        ));
    }

    /** 栏目列表 /m/{彩种}/{栏目}.html */
    public function lists(string $lottery = '3d', string $cat = ''): Response
    {
        $lotteryRow = SiteService::lottery($lottery);
        $category   = SiteService::category($lottery, $cat);
        if ((int)($lotteryRow['id'] ?? 0) <= 0 || (int)($category['id'] ?? 0) <= 0) {
            return $this->notFound('栏目不存在');
        }
        $data  = ContentService::categoryList($lotteryRow, $category, '', $this->pageNo());
        $title = $category['seo_title'] ?: ($category['name'] . '-' . $lotteryRow['name']);
        return $this->render('mobile/list', array_merge(
            $this->seo($title, $category['keywords'], $category['description']),
            [
                'headerMode' => 'channel',
                'activeNav'  => $lottery,
                'breadcrumb' => ['首页', $lotteryRow['name'], $category['name']],
                'listTitle'  => $category['name'],
                // 栏目板块从正文抽出，独立贴在移动导航下方
                'boardTags'     => ContentService::subnav((int)$lotteryRow['id'], $lottery, $cat),
                'boardTagLabel' => '栏目',
                'list'       => $data['list'],
                // 与 PC 栏目列表一致：同步热点阅读板块
                'hotReads'   => $data['hotReads'] ?? [],
                'page'       => $data['page'],
                'pages'      => $data['pages'],
                'total'      => $data['total'],
            ]
        ));
    }

    /** 文章详情 /m/{栏目}/{ID}.html */
    public function article(string $cat = '', string $id = ''): Response
    {
        $article = ContentService::article($cat, $id);
        if (!$article) {
            return $this->notFound('文章不存在或已下线');
        }
        return $this->render('mobile/article', array_merge(
            $this->seo($article['title'], '', mb_substr($article['summary'], 0, 150)),
            [
                'headerMode' => 'channel',
                'activeNav'  => (string)($article['lottery']['code'] ?? ''),
                'breadcrumb'    => ['首页', (string)$article['category']['name']],
                'article'       => $article,
                // 与 PC 文章页一致：标签板块改为所属频道栏目板块
                'boardTags'     => ContentService::subnav(
                    (int)($article['lottery']['id'] ?? 0),
                    (string)($article['lottery']['code'] ?? ''),
                    (string)($article['category']['code'] ?? '')
                ),
                'boardTagLabel' => '栏目',
            ]
        ));
    }

    /** 静态页 /m/about.html */
    public function about(): Response
    {
        return $this->render('mobile/simple', array_merge($this->seo('关于我们'), [
            'headerMode'  => 'plain',
            'breadcrumb'  => ['首页', '关于我们'],
            'simpleTitle' => '关于我们',
            'simpleRows'  => [],
        ]));
    }

    /** 开奖大厅 /m/lotteries */
    public function lotteries(): Response
    {
        $cards = [];
        foreach (SiteService::lotteries() as $lottery) {
            $code = (string)($lottery['code'] ?? '');
            $draw = LotteryService::latest((int)($lottery['id'] ?? 0));
            $cards[] = [
                'code'  => $code,
                'name'  => (string)($lottery['name'] ?? ''),
                'url'   => '/m/lotteries/' . $code,
                'issue' => $draw ? (string)$draw['issue'] : '',
                'balls' => $draw ? LotteryService::balls($draw, $code) : [],
            ];
        }
        return $this->render('mobile/lottery_index', array_merge($this->seo('开奖大厅'), [
            'headerMode'    => 'channel',
            'activeNav'     => '3d',
            'breadcrumb'    => ['首页', '开奖大厅'],
            'boardTags'     => $this->boardTagsOf('3d', 'lottery'),
            'boardTagLabel' => '栏目',
            'cards'         => $cards,
        ]));
    }

    /** 某彩种开奖历史 /m/lotteries/{code} */
    public function lotteryLists(string $code = '3d'): Response
    {
        $row = SiteService::lottery($code);
        if ((int)($row['id'] ?? 0) <= 0) {
            return $this->notFound('彩种不存在');
        }
        $data = LotteryService::history((int)$row['id'], $this->pageNo(), $code);
        return $this->render('mobile/lottery_list', array_merge(
            $this->seo($row['name'] . '开奖结果'),
            [
                'headerMode'    => 'channel',
                'activeNav'     => $code,
                'breadcrumb'    => ['首页', '开奖大厅', $row['name']],
                'boardTags'     => $this->boardTagsOf($code, 'lottery'),
                'boardTagLabel' => '栏目',
                'lottery'       => $row,
                'list'        => $data['list'],
                'total'       => $data['total'],
                'page'        => $data['page'],
                'pages'       => $data['pages'],
                'baseUrl'     => '/m/lotteries/' . $code,
            ]
        ));
    }

    /** 某彩种最新开奖详情 /m/lotteries/{code}/detail */
    public function lotteryDetail(string $code = '3d'): Response
    {
        $row = SiteService::lottery($code);
        if ((int)($row['id'] ?? 0) <= 0) {
            return $this->notFound('彩种不存在');
        }
        $data = LotteryService::detail((int)$row['id'], $code);
        return $this->render('mobile/lottery_detail', array_merge(
            $this->seo($row['name'] . '最新开奖结果'),
            [
                'headerMode'    => 'channel',
                'activeNav'     => $code,
                'breadcrumb'    => ['首页', '开奖大厅', $row['name'], '开奖详情'],
                'boardTags'     => $this->boardTagsOf($code, 'lottery'),
                'boardTagLabel' => '栏目',
                'lottery'       => $row,
                'draw'       => $data['draw'],
                'balls'      => $data['balls'],
                'history'    => $data['history']['list'],
            ]
        ));
    }

    /**
     * 开机号 / 试机号独立子板块 /m/lotteries/{code}/kaiji|trial
     * 与 PC 站 Lottery::machine 共用数据服务（同源 fd_draw），但使用移动站布局与模板。
     */
    public function machine(string $code = '3d', string $type = 'kaiji'): Response
    {
        $code = strtolower(trim($code));
        $type = $type === 'trial' ? 'trial' : 'kaiji';
        $cfg  = LotteryService::machineConfig($code);
        if (!$cfg || empty($cfg[$type])) {
            return $this->notFound('该彩种暂无' . ($type === 'trial' ? '试机号' : '开机号') . '板块');
        }
        $row    = SiteService::lottery($code);
        $data   = LotteryService::machineData($code, 30, $type);
        $first  = $data['list'][0] ?? [];
        $source = ($type === 'trial' ? ($first['trial'] ?? '') : ($first['kaiji'] ?? ''));
        $first['current_digits'] = $data['is_digit']
            ? str_split((string)$source)
            : (array)($first['kaiji_balls'] ?? []);
        $name   = $type === 'trial' ? '试机号' : '开机号';
        return $this->render('mobile/machine', array_merge(
            $this->seo($row['name'] . $name . '查询-' . $name . '历史列表', $row['name'] . $name, $row['name'] . $name . '独立板块，最近 30 期历史数据。', '/m/lotteries/' . $code . '/' . $type),
            [
                'headerMode'    => 'channel',
                'activeNav'     => $code,
                'breadcrumb'    => ['首页', '开奖大厅', $row['name'], $name],
                'boardTags'     => $this->boardTagsOf($code, $type),
                'boardTagLabel' => '栏目',
                'lottery'       => $row,
                'machineType'   => $type,
                'machineName'   => $name,
                'machine'       => $data,
                'machineFirst'  => $first,
                'machineLink'   => [
                    'list'  => '/m/lotteries/' . $code,
                    'kaiji' => '/m/lotteries/' . $code . '/kaiji',
                    'trial' => '/m/lotteries/' . $code . '/trial',
                ],
                'extraCss'      => [SiteService::staticRoot() . '/css/fd-mobile-machine.css?v=20261124a'],
            ]
        ));
    }

    public function kaiji(string $code = '3d'): Response
    {
        return $this->machine($code, 'kaiji');
    }

    public function trial(string $code = '3d'): Response
    {
        return $this->machine($code, 'trial');
    }

    /** 站内搜索 /m/search?q= */
    public function search(): Response
    {
        $keyword = trim((string)$this->request->get('q', ''));
        $result  = ContentService::search(
            $keyword,
            $this->pageNo(),
            (string)$this->request->ip(),
            (string)$this->request->header('user-agent', '')
        );
        return $this->render('mobile/search', array_merge(
            $this->seo($keyword !== '' ? $keyword . '搜索' : '站内搜索'),
            [
                'headerMode' => 'channel',
                'breadcrumb' => ['首页', '搜索'],
                'searchQ'    => $keyword,
                'keyword'    => $keyword,
                'baseUrl'    => '/m/search?q=' . rawurlencode($keyword),
                'list'       => $result['list'],
                'total'      => $result['total'],
                'page'       => $result['page'],
                'pages'      => $result['pages'],
            ]
        ));
    }

    /** 走势图总览 /m/zoushi（底部导航「走势」独立页） */
    public function trendOverview(): Response
    {
        return $this->render('mobile/hub_trend', array_merge(
            $this->seo('走势图大全', '走势图大全,彩种走势图', '全彩种走势图入口大全，按图表类型快速直达。', '/m/zoushi'),
            [
                'headerMode'   => 'tool',
                'activeNav'    => '',
                'breadcrumb'   => ['首页', '走势图大全'],
                'hubTitle'     => '走势图大全',
                'hubSubtitle'  => '全部彩种 · 号码分布 / 遗漏 / 和值一页直达',
                'hubKind'      => 'trend',
                'lotteries'    => ToolService::overviewGroups('trend'),
                'extraCss'     => ['/static/front/css/fd-hub.css?v=20261126f'],
            ]
        ));
    }

    /** 工具总览 /m/tools（底部导航「工具」独立页） */
    public function toolsOverview(): Response
    {
        return $this->render('mobile/hub_tools', array_merge(
            $this->seo('工具大全', '彩票工具大全', '全部彩种的过滤缩水、奖金计算、模拟选号等工具一页直达。', '/m/tools'),
            [
                'headerMode'   => 'tool',
                'activeNav'    => '',
                'breadcrumb'   => ['首页', '工具大全'],
                'hubTitle'     => '工具大全',
                'hubSubtitle'  => '全部彩种 · 选号 / 计算 / 分析工具一站直达',
                'hubKind'      => 'tool',
                'lotteries'    => ToolService::overviewGroups('tool'),
                'extraCss'     => ['/static/front/css/fd-hub.css?v=20261126f'],
            ]
        ));
    }

    /** 走势图入口 /m/zoushi/{彩种} */
    public function trend(string $code = '3d'): Response
    {
        $row      = SiteService::lottery($code);
        $sections = ToolService::trendSections($code);
        return $this->render('mobile/trend_index', array_merge($this->seo(($row['name'] ?? '彩种') . '走势'), [
            'headerMode'    => 'channel',
            'activeNav'     => $code,
            'breadcrumb'    => ['首页', '走势图', (string)($row['name'] ?? '')],
            'boardTags'     => $this->boardTagsOf($code, 'trend'),
            'boardTagLabel' => '栏目',
            'lottery'       => $row,
            'sections'      => $sections,
        ]));
    }

    /**
     * 走势图详情 /m/zoushi/{彩种}/{图表}
     *
     * 移动版不加载 PC 的 zchart 套系（DOM 依赖宽屏布局），改为同一份
     * TrendChartService 模型驱动的「横向滚动表格 + ECharts 折线」轻量视图。
     */
    public function trendChart(string $code = '3d', string $chart = 'hmfb'): Response
    {
        $code    = match ($code) { 'pl3' => 'p3', 'pl5' => 'p5', default => $code };
        // 福彩3D 遗漏图 / 冷热图已下线；注册表为全局共享，其他彩种同名图表不受影响。
        if ($code === '3d' && in_array(strtolower((string)$chart), ['omit-lk', 'hot-lr'], true)) {
            return $this->notFound('该走势图已下线');
        }
        // 大乐透 5 个对标站长期 500 的子版块已下架，PC / 移动端口径一致。
        if ($code === 'dlt' && in_array(strtolower((string)$chart), ['lgczs', 'fgzzs', 'cxtzs', 'rwlzs', 'c3ysgszs'], true)) {
            return $this->notFound('该走势图已下线');
        }
        $row     = SiteService::lottery($code);
        $limit   = TrendChartService::normalizeLimit((int)$this->request->param('limit/d', 60));
        // 与 PC 同一条解析链：legacy / 字段契约 / 自研三族都能出表，
        // 杜绝「有开奖数据却提示暂无开奖数据」。
        $model   = MobileTrendService::resolve($code, $chart, $limit);
        // 只渲染当前图表所在分组的同级列表（移动端专属口径，修正 hash code 匹配）
        $sections = MobileTrendService::siblings($code, $chart, (string)($model['title'] ?? ''));
        // 【2026-11-29】3D 号码分布手机端表格图表复刻 PC /zoushi-chart/3d/hmfb：
        // 复用同一份模型、同一套 zchart 复刻样式与连线脚本，只加一层移动端收口样式；
        // 其余移动图表仍走原来的轻量表格 + ECharts，行为零改动。
        $replicaHmfb = $code === '3d' && $chart === 'hmfb';
        $chartVer   = '20261129j';
        $staticRoot = SiteService::staticRoot();
        $extraCss   = $replicaHmfb ? [
            $staticRoot . '/css/zchart.css?v=' . $chartVer,
            $staticRoot . '/css/zchart-3d-hmfb-ref.css?v=' . $chartVer,
            $staticRoot . '/css/zchart-guide-lines.css?v=' . $chartVer,
            $staticRoot . '/css/zchart-mobile-hmfb-ref.css?v=' . $chartVer,
        ] : [];
        $extraJs    = $replicaHmfb
            ? [$staticRoot . '/js/zchart.js?v=' . $chartVer]
            : ['/static/front/js/echarts.min.js?v=20261119e'];
        return $this->render('mobile/trend', array_merge(
            $this->seo(($row['name'] ?? '彩种') . ($model['title'] ?? '走势图')),
            [
                'headerMode'    => 'channel',
                'activeNav'     => $code,
                'breadcrumb'    => ['首页', '走势图', (string)($row['name'] ?? ''), (string)($model['title'] ?? '')],
                'boardTags'     => $this->boardTagsOf($code, 'trend'),
                'boardTagLabel' => '栏目',
                'lottery'       => $row,
                'chartCode'     => $chart,
                'chartTitle'    => (string)($model['title'] ?? '走势图'),
                'chartModel'    => $model,
                // 折线数据以 <script type="application/json"> 的 raw text 输出：
                // script 元素内容不会解码 HTML 实体，故绝不能 htmlspecialchars，
                // 否则 &quot; 会让 JSON.parse 直接抛错、遗漏走势整块空白。
                // 用 JSON_HEX_* 把 < > & ' 转成 \uXXXX 即可安全内嵌且保持可解析。
                'chartJson'     => (string)json_encode([
                    'title'  => (string)($model['chart']['title'] ?? ''),
                    'xAxis'  => (array)($model['chart']['xAxis'] ?? []),
                    'series' => (array)($model['chart']['series'] ?? []),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                    | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS),
                'sections'      => $sections,
                'limit'         => $limit,
                'replicaHmfb'   => $replicaHmfb,
                'extraCss'      => $extraCss,
                'extraJs'       => $extraJs,
            ]
        ));
    }

    /** 工具入口 /m/tools/{彩种} */
    public function tools(string $code = '3d'): Response
    {
        $code = ToolCatalogService::hasLottery($code) ? $code : '3d';
        $cfg  = ToolCatalogService::lottery($code);
        return $this->render('mobile/tools', array_merge(
            $this->seo(($cfg['name'] ?? '彩种') . '工具大全'),
            [
                'headerMode'    => 'tool',
                'activeNav'     => $code,
                'breadcrumb'    => ['首页', '工具', (string)($cfg['name'] ?? '')],
                'boardTags'     => $this->boardTagsOf($code, 'tool'),
                'boardTagLabel' => '栏目',
                'lottery'       => $cfg,
                'lotteryCode'   => $code,
                'sections'    => ToolCatalogService::groups($code, static fn($c, $t) => '/m/tools/' . $c . '/' . $t),
            ]
        ));
    }

    /** 工具详情 /m/tools/{彩种}/{工具}：复用 PC 工作台 DOM，仅换移动骨架 */
    public function toolDetail(string $code = '3d', string $tool = 'filter'): Response
    {
        $code = ToolCatalogService::hasLottery($code) ? $code : '3d';
        $tool = ToolCatalogService::hasTool($tool, $code) ? $tool : 'filter';
        $cfg  = ToolCatalogService::lottery($code);
        $tcfg = ToolCatalogService::tool($tool);
        $tools = ToolCatalogService::tools($code, static fn($c, $t) => '/m/tools/' . $c . '/' . $t);
        return $this->render('tools/workbench', array_merge(
            $this->seo($tcfg['name'] . '-' . ($cfg['name'] ?? '') . '工具'),
            [
                'headerMode'    => 'tool',
                'activeNav'     => $code,
                'breadcrumb'    => ['首页', '工具', $tcfg['name']],
                'boardTags'     => $this->boardTagsOf($code, 'tool'),
                'boardTagLabel' => '栏目',
                'lottery'       => $cfg,
                'lotteryCode'   => $code,
                'tool'        => $tcfg,
                'toolCode'    => $tool,
                'tools'       => $tools,
                'tabs'        => ToolService::topNav($code),
                'topNav'      => ToolService::topNav($code),
                'methods'     => ToolCatalogService::methods($code),
                'filters'     => ToolCatalogService::filters($code),
                'isDigit'     => ToolCatalogService::isDigit($code),
                'prizes'      => ToolCatalogService::PRIZES[$code] ?? [],
                'tlabConfig'  => (string)json_encode([
                    'code' => $code, 'tool' => $tool,
                    'isDigit' => ToolCatalogService::isDigit($code),
                    'lottery' => $cfg,
                    'methods' => ToolCatalogService::methods($code),
                    'filters' => ToolCatalogService::filters($code),
                    'prizes'  => ToolCatalogService::PRIZES[$code] ?? [],
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),
                'extraCss'    => ['/static/front/css/tool-lab.css?v=20261123b'],
                'extraJs'     => ['/static/front/js/tool-lab.js?v=20261123b'],
            ]
        ));
    }

    public function notFound(string $message = '页面不存在'): Response
    {
        return parent::notFound($message);
    }
}
