<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\LegacyChartService;
use app\front\service\LotteryChartCatalogService;
use app\front\service\P3FooterSnapshotService;
use app\front\service\SeoService;
use app\front\service\SiteService;
use app\front\service\ToolCatalogService;
use app\front\service\ToolService;
use app\front\service\TrendChartService;
use app\front\service\TrendFieldContractService;
use app\front\service\UrlService;
use app\front\validate\TrendChart as TrendChartValidate;
use think\exception\ValidateException;
use think\facade\Db;
use think\Response;

class Trend extends Base
{
    /** 走势图交互脚本版本（改动 zchart.* / zchart-ref.* / zchart-legacy.* 必须同步 bump） */
    private const CHART_ASSET_VERSION = '20261212k';

    /**
     * 对标站对外彩种代码 → 站内代码。
     * 目录里 pl3 / pl5 是 3d345.com 的 refCode，站内分别是 p3 / p5；
     * 旧代码只映射了 pl3，导致 /zoushi-chart/pl5/{chart} 被当成未托管彩种，
     * 渲染成「暂无开奖数据」空壳（而 /zoushi-chart/p5/{chart} 正常）。
     */
    private static function normalizeCode(string $code): string
    {
        return match ($code) {
            'pl3' => 'p3',
            'pl5' => 'p5',
            default => $code,
        };
    }

    /**
     * 福彩3D 已下线的两个图表：遗漏图 / 冷热图。
     * 注册表按图表 key 全局共享，其他彩种仍保留同名图表，故只按 code=3d 收口。
     */
    private static function isRetired3dChart(string $code, string $chart): bool
    {
        return $code === '3d' && in_array(strtolower($chart), ['omit-lk', 'hot-lr', 'danxylzzhwzs', 'zsdanxylzzhwzs', 'tu-lmh', 'tu-lmc', 'tu-fgz', 'dx', 'tu-jo', 'yy-t', 'wan6zs', 'tu-max', 'tu-mid', 'tu-min'], true);
    }

    /**
     * 大乐透已下线的 5 个子版块：对标站对应页长期 500，已从目录与 dlt 契约中移除。
     * 注册表按 key 全局共享，其他彩种同名图表不受影响，故只按 code=dlt 收口。
     */
    private static function isRetiredDltChart(string $code, string $chart): bool
    {
        return $code === 'dlt' && in_array(strtolower($chart), ['lgczs', 'fgzzs', 'cxtzs', 'rwlzs', 'c3ysgszs'], true);
    }

    /**
     * 排列三已下线的子版块（与 ToolService::retiredCharts('p3') 同口径）：
     * 目标站该页导航已无此入口，URL 仅为 SPA 回退，本地须同样返回 404。
     */
    private static function isRetiredP3Chart(string $code, string $chart): bool
    {
        return $code === 'p3' && in_array(strtolower($chart), ['p-yy'], true);
    }

    /**
     * 走势图页顶部「彩种」快捷切换条
     *
     * 【2026-11-23 铁律】走势图板块与工具板块彻底解耦：
     * 本彩种条必须指向本站走势图入口 UrlService::trend()（/zoushi/{code}），
     * 不能复用 ToolService::topNav()——后者按解耦铁律统一输出 /tools/{code}，
     * 曾导致在走势图页点彩种被带去工具页。彩种清单沿用 ToolCatalogService 的
     * 8 个数字彩（与工具页同源），仅 URL 出口不同，工具页行为零影响。
     * 高亮 code 归一到对外代码（p3→pl3、p5→pl5）后与目录 key 比较。
     */
    private static function trendTopNav(string $current): array
    {
        $current = UrlService::publicCode($current);
        if ($current === 'p5') {
            $current = 'pl5';
        }
        $rows = [];
        foreach (ToolCatalogService::LOTTERIES as $code => $cfg) {
            $rows[] = [
                'name' => $cfg['name'],
                'url'  => UrlService::trend($code),
                'on'   => $current === $code,
            ];
        }
        return [
            ['links' => array_slice($rows, 0, 4)],
            ['links' => array_slice($rows, 4)],
        ];
    }

    /**
     * 走势图总览 /zoushi（全彩种独立页面）
     *
     * 与 /zoushi/{code} 单彩种页分开：本页只做全彩种目录聚合，
     * 每个彩种卡片展示分组标签与直达入口，数据由 ToolService::overviewGroups 统一产出。
     */
    public function overview(): Response
    {
        return $this->render('trend/overview', array_merge(
            $this->seo(
                '走势图大全',
                '走势图大全,彩种走势图,号码分布,遗漏走势',
                '聚合双色球、大乐透、福彩3D、排列三等全部彩种走势图入口，按彩种与图表类型快速直达。',
                '/zoushi'
            ),
            [
                'headerMode' => 'tool',
                'activeNav'  => '',
                'breadcrumb' => [['name' => '首页', 'url' => UrlService::home()], ['name' => '走势图大全', 'url' => '']],
                'topNav'     => self::trendTopNav(''),
                'lotteries'  => ToolService::overviewGroups('trend'),
            ]
        ));
    }

    /** 走势图入口 /zoushi/{code} */
    public function index(string $code = '3d'): Response
    {
        $ocode   = (string)$code;
        $code    = self::normalizeCode($ocode);
        $lottery = SiteService::lottery($code);
        return $this->render('trend/index', array_merge(
            $this->seo(
                $lottery['name'] . '走势图',
                $lottery['name'] . '走势图带连线,' . $lottery['name'] . '开奖走势图',
                $lottery['name'] . '走势图频道，提供号码分布、和值、跨度、遗漏等多维走势图表。',
                UrlService::trend($ocode)
            ),
            [
                'headerMode' => 'tool',
                // 顶部导航只渲染 8 个彩种频道，activeNav 必须用站内彩种 code；
                // 旧值 zoushi_xxx 在 navTree(withGroups=false) 里无任何匹配项，
                // 导致走势图页顶部永远没有选中态（面包屑却正常）。
                'activeNav'  => $code,
                // 上一级必须指向真实的彩种频道页；此前二级指向 UrlService::trend($ocode)，
                // 与当前 /zoushi/{code} 完全同址，点击只会原地刷新，无法回到上一级。
                'breadcrumb' => [
                    ['name' => '首页', 'url' => UrlService::home()],
                    ['name' => (string)$lottery['name'], 'url' => UrlService::channel($code)],
                    ['name' => '走势图', 'url' => ''],
                ],
                'lottery'    => $lottery,
                'ocode'      => $ocode,
                'topNav'     => self::trendTopNav($code),
                'sections'   => ToolService::trendSections($code),
                'featured'   => LotteryChartCatalogService::featured($code),
            ]
        ));
    }

    /** 具体走势图 /zoushi-chart/{code}/{chart} */
    public function chart(string $code = '3d', string $chart = 'hmfb'): Response
    {
        $ocode   = (string)$code;
        $code    = self::normalizeCode($ocode);
        if (self::isRetired3dChart($code, (string)$chart) || self::isRetiredDltChart($code, (string)$chart) || self::isRetiredP3Chart($code, (string)$chart)) {
            return $this->notFound('该走势图已下线');
        }
        $lottery = SiteService::lottery($code);
        // 【2026-12-06 号码分布对标修正】/zoushi-chart/pl3/tu-lu012 恢复自身
        // 012 路专题契约（2 固定列 + 9 数据列：百/十/个各 0/1/2），与对标站
        // 3d345.com/zoushi-chart/pl3/tu-lu012 同为独立页面；此前临时别名到 hmfb
        // 会多出 50 个数据列与 5 行统计，底栏完全不同。
        $isPl3Hmfb   = false;
        // tu-zh 回归自身对标页（6 列质合分布）：旧版曾按需求临时别名到 /zh，
        // 本轮基本走势图全字段对齐要求按对应子版块比较，因此恢复独立契约。
        $isTuZhAlias = false;
        $renderChart = $isPl3Hmfb ? 'hmfb' : ($isTuZhAlias ? 'zh' : $chart);
        // 默认 30 期口径：福彩3D 全部子版块，以及排列三/大乐透/七星彩/七乐彩/
        // 排列五/快乐8/双色球全部子版块（对标站默认档位）。显式 ?limit= 仍优先。
        $defaultPeriod = ($ocode === '3d'
            || $renderChart === 'zh'
            || in_array($ocode, ['pl3', 'dlt', 'qxc', 'qlc', 'p5', 'kl8', 'ssq'], true))
            ? 30
            : TrendChartService::DEFAULT_PERIOD;
        $limit   = TrendChartService::normalizeLimit((int)$this->request->param('limit/d', $defaultPeriod));

        // 【2026-11-14 六彩种字段对齐】ssq / kl8 / qlc / p5 / dlt / qxc 的所有
        // 走势图子模块一律走「对标站字段契约」：表格分区 / 列标签来自逐页采集的
        // lottery_chart_fields.json，命中按各彩种号码语义判定，图表由同一矩阵派生。
        // 这样即使 chart key 不在 3D 口径的 registry 里（如 ssq/fb、dlt/front）
        // 也能正常打开，且不会错误显示百十个位 0-9 的福彩3D 字段。
        $catalog = LotteryChartCatalogService::isManaged($code);

        // 双色球 + 快乐8 + 七星彩 + 七乐彩：所有子板块表格图表 1:1 复刻对标站 StatTable / NumGrid
        // （逐页字段契约 + 同构 DOM 类名 + 对标站内联样式 + svg.trend-lines 连线）。
        // 三者共用 chart_ref.html + zchart-ref.css；kl8 的号码分布类子模块另走
        // chart_ref_grid.html 的 8×10 数字盘（对标站 kl8/hmfb.vue scoped 样式）。
        // 字段 / 皮肤一律从 *_full.json 逐页读取（kl8 251/251、qxc 全量子板块）；
        // qlc 无专属皮肤 JSON，buildRefPageModel() 走合成表头 + 回落 class，仍可
        // 还原对标站 thead 两行（固定列+指标列+分区 / 列标签）与 svg 连线。
        // 奖号形状 / 号码语义 / 连线口径按彩种自适应，其余彩种行为零改动。
        // 七星彩对标站路径为 /zoushi/7xc（/zoushi/qxc 为 404），catalog 的
        // refCode 映射已处理；其对标页 StatTable 结构与内联 CSS 和 kl8 逐字节一致，
        // 故直接复用同一套复刻皮肤，不再走自研 zchart.css / ECharts 契约表。
        // 2026-11-15 排列三 / 排列五 1:1 复刻：pl3（库内 p3）与 p5 全部子板块
        // 一律改走同一套对标站 StatTable 同构 DOM + 内联样式本地化层；字段来自
        // lottery_chart_fields_{p3,p5}.json 的逐页 thead，命中 / 遗漏 / 连线 /
        // 表尾柱状统计由同一矩阵派生。p3 的目录与字段契约由
        // tools/build_pl3_replica_contract.mjs 幂等生成。
        // 【2026-11-22】大乐透「基本走势图」15 个子模块改走同一套对标站 StatTable
        // 1:1 复刻链路：字段 / thead 行数 / 命中球 class / 表尾统计行均来自逐页采集契约。
        // 其余大乐透子板块（折线、余数、定位等）维持原字段契约页面，行为零改动。
        $dltBasicRef = $catalog && $code === 'dlt'
            && in_array($chart, LotteryChartCatalogService::basicRefKeys(), true);
        $refSkin = $catalog && (in_array($code, ['ssq', 'kl8', 'qxc', 'p5', 'p3', 'qlc'], true) || $dltBasicRef);
        // pl3 / p5 额外保留本站 ECharts 增强面板（对标站无此面板，置于表格下方，
        // 不参与 1:1 表格契约），避免删掉既有的自动同步 / 图表交互能力。
        $replica = $refSkin && in_array($code, ['p5', 'p3'], true);

        // fd_trend 里的 3d345.com 旧版走势图（registry 未注册）走兼容表格层，
        // 否则只会得到「暂不支持该图表类型」空态，用户点击入口依然等于打不开。
        // 【2026-11-30】福彩3D 和值和尾 / 复隔中在目标站是 StatTable 旧版表格：
        // 4 固定列（期号日期 / 试机号 / 奖号 / 和值·复隔中）+ 30 期 + 对标站统计行，
        // 与自研 value/line 网格完全不同，因此显式走 legacyChart() 的 1:1 复刻链路。
        $is3dLineReplica = $code === '3d' && in_array($chart, ['line-hzhw', 'line-fgz', 'line-hzkj'], true);
        // 达芬奇密码是旧版公式表格（加法/减法/乘法/除法 + 密码集萃），
        // 通用 value/line 引擎无法表达；p3 目录虽由新契约层管理，也须走 legacyChart。
        $isDfqReplica = in_array($code, ['3d', 'p3'], true) && $chart === 'dfq';
        if ($is3dLineReplica || $isDfqReplica || (!$catalog && !$isTuZhAlias && LegacyChartService::isLegacy($chart))) {
            return $this->legacyChart($code, $chart, $limit, $lottery, $ocode);
        }

        $model = $isPl3Hmfb
            ? TrendFieldContractService::apply(
                TrendChartService::resolve($code, 'hmfb', $limit),
                'hmfb',
                $limit
            )
            : ($catalog
                ? ($refSkin
                    ? LotteryChartCatalogService::buildRefModel($code, $chart, $limit)
                    : LotteryChartCatalogService::buildPageModel($code, $chart, $limit))
                : TrendFieldContractService::apply(
                    TrendChartService::resolve($code, $renderChart, $limit),
                    $renderChart,
                    $limit
                ));
        // 【前后台标题联动】详情页的网站标题（SEO）与网站内容标题（h1）以后台
        // fd_trend 入口的 `name` 为准：后台「走势图入口」改名后，前台
        // /zoushi-chart/{ocode}/{chart} 详情页标题即时随之变动；命中失败时
        // 回落到走势图服务计算的标题，保证页面永远有标题可显示。
        // 后区组合走势是对标站独立的组合统计表，不走逐期走势契约页面
        if ($code === 'dlt' && $chart === 'hqzhzs') {
            $model = LotteryChartCatalogService::buildHqzhzsModel($code, $chart, $limit);
        }
        $chartTitle = $this->trendEntryTitle($ocode, $chart, $lottery, $model['title']);
        // 快乐8 号码分布图（NumGrid）复用 zchart-ref.css 的 .num-grid 样式层，
        // 与 ssq 的 StatTable（chart_ref.html）共用同一套对标站内联样式复刻。
        $refKind  = $refSkin ? (string)($model['refKind'] ?? 'stat') : 'stat';
        $refTpl   = $refKind === 'grid' ? 'trend/chart_ref_grid' : 'trend/chart_ref';
        // pl3 / p5 用带 ECharts 增强面板的复刻模板；ssq / kl8 / qxc 维持原模板不变
        if ($replica && $refKind !== 'grid') {
            $refTpl = 'trend/chart_replica';
        }
        // 号码分布复刻页用标准 chart.html（hmfb 基线分支），与 3d/hmfb 同构；
        // pl3/p5 的 ECharts 增强面板与复刻层样式在专用 CSS 中排除。
        $view = $isPl3Hmfb ? 'trend/chart' : ($refSkin ? $refTpl : 'trend/chart');
        if ($code === 'dlt' && $chart === 'hqzhzs') {
            $view = 'trend/hqzhzs';
        }

        // 增强面板第二张图：复用同一份命中矩阵，仅把 kind 切成 bars（分布统计），
        // 与旧 chart.html 的「主图 + 分析柱图」双容器契约保持一致。
        $barsAttr = '';
        if ($replica && !$isPl3Hmfb) {
            $payload = json_decode(
                htmlspecialchars_decode((string)($model['chartAttr'] ?? ''), ENT_QUOTES),
                true
            );
            if (is_array($payload)) {
                $payload['kind']  = 'bars';
                $payload['title'] = (string)($payload['title'] ?? '') . ' · 分布统计';
                $barsAttr = htmlspecialchars(
                    (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ENT_QUOTES | ENT_SUBSTITUTE,
                    'UTF-8'
                );
            }
        }

        return $this->render($view, array_merge(
            $this->seo($this->chartSeoTitle($lottery, $code, $chartTitle)),
            [
                'headerMode'  => 'tool',
                'activeNav'   => $code,
                // 父级按「彩种频道 > 走势图列表 > 当前图表」逐级展开，避免两级指向同一地址。
                'breadcrumb'  => [
                    ['name' => '首页', 'url' => UrlService::home()],
                    ['name' => (string)$lottery['name'], 'url' => UrlService::channel($code)],
                    ['name' => '走势图', 'url' => UrlService::trend($ocode)],
                    ['name' => $chartTitle, 'url' => ''],
                ],
                'lottery'     => $lottery,
                'chartName'   => $renderChart,
                'chartTitle'  => $chartTitle,
                'topNav'      => self::trendTopNav($code),
                // 详情页标题栏「返回走势图」旁的同彩种走势图列表（当前图表高亮）
                'chartSections' => ToolService::siblingCharts($code, $chart),
                'chartModel'  => $model,
                'barsAttr'    => $barsAttr,
                'rows'        => $model['rows'] ?? [],
                'limit'       => $limit,
                'ocode'       => $ocode,
                // 号码分布（hmfb）删除「衍生指标」10 列后，表尾说明列跨列数同步收敛
                'distTailSpan' => $renderChart === 'hmfb' ? 10 : 20,
                // 号码分布复刻入口只加载专用视觉层 + 辅助线；其余彩种沿用既有复刻层
                'extraCss'    => $isPl3Hmfb
                    ? [
                        $this->chartAsset('css/zchart-pl3-hmfb-ref.css'),
                        $this->chartAsset('css/zchart-chartlinks.css'),
                        $this->chartAsset('css/zchart-guide-lines.css'),
                    ]
                    : array_merge(
                        $refSkin
                        ? array_merge(
                            [
                                $this->chartAsset('css/zchart-ref.css'),
                                $this->chartAsset('css/zchart-ref-adapter.css'),
                            ],
                            $replica ? [$this->chartAsset('css/zchart-replica.css')] : [],
                            // 快乐8 开奖走势专用收口层：奖号列普通化 + mark-bg 命中方块 + 6 行统计
                            $ocode === 'kl8' && $chart === 'kjfb'
                                ? [$this->chartAsset('css/zchart-kl8-kjfb-ref.css')]
                                : []
                        )
                        // 福彩3D 号码分布 / 分布图 / 开奖走势 / 遗漏折线图开奖数据 1:1 复刻对标站
                        // 3d345.com StatTable 视觉层，仅在 3d/{hmfb,tu-fb,kjfb,line-hmfb} 注入，
                        // 作用域独立（[data-code="3d"][data-chart="..."]），不影响其它彩种 / 子图表。
                        // 福彩3D 质合走势（zh / tu-zh 别名）：2 固定列 + 28 数据列的对标站同款皮肤。
                        : (($ocode === '3d' && $renderChart === 'zh')
                            ? [$this->chartAsset('css/zchart-3d-zh-ref.css')]
                            // 2026-11-24：福彩3D 和值走势图（hzfx）1:1 复刻层，4 固定列 + 48 数据列。
                            : (($ocode === '3d' && $chart === 'hzfx')
                                ? [$this->chartAsset('css/zchart-3d-hzfx-ref.css')]
                                : (($ocode === '3d' && in_array($chart, ['hmfb', 'tu-fb', 'kjfb', 'line-hmfb'], true))
                                ? [$this->chartAsset('css/zchart-3d-' . ($chart === 'hmfb' ? 'hmfb' : ($chart === 'tu-fb' ? 'tufb' : ($chart === 'line-hmfb' ? 'line-hmfb' : 'kjfb'))) . '-ref.css')]
                                // 2026-11-24：常用分布图 4 个子版块（tu-zx/tu-hz/tu-kj/tu-lh）复用同款
                                // StatTable 1:1 视觉层（对标站这 4 页内联 CSS 与 tu-fb 逐字节一致）。
                                : (($ocode === '3d' && $chart === 'tu-kj')
                                    ? [$this->chartAsset('css/zchart-3d-dist-ref.css')]
                                    // 大乐透号码分布：与 3D 分布图同款 StatTable / StatRow 1:1 视觉层
                                    : (($ocode === 'dlt' && $chart === 'hmfb')
                                        ? [$this->chartAsset('css/zchart-dlt-hmfb-ref.css')]
                                        : []))))),
                        // 标题栏内同彩种图表切换条 + 表格浅色辅助线，放在最后加载以覆盖各复刻层
                        [
                            $this->chartAsset('css/zchart-chartlinks.css'),
                            $this->chartAsset('css/zchart-guide-lines.css'),
                            // 2026-12-02：3D 六页完整 StatTable 1:1 复刻层 + 网格节奏收口，必须放在统一皮肤之后加载
                            ...($ocode === '3d' && in_array($chart, ['tu-fb2', 'dwzs1', 'tu-zx', 'kd', 'tu-hz', 'hz', 'tu-lh'], true)
                                ? [
                                    $this->chartAsset('css/zchart-3d-six-ref.css'),
                                    $this->chartAsset('css/zchart-3d-statgrid-ref.css'),
                                ]
                                : []),
                            // 2026-12-09：属性走势图全部子版块 StatTable 1:1 收口层（最后加载覆盖公共皮肤）
                            ...($ocode === '3d' && in_array($renderChart, ['jo', 'zh', 'p-yy', 'wx', 'tu-cd', 'dzx', 'dzx2', 'ys3', 'dx', 'yy-t', 'tu-jo', 'tu-dx'], true)
                                ? [$this->chartAsset('css/zchart-3d-attribute-ref.css')]
                                : []),
                        ]
                    ),
                // 标准 chart.html 表格使用 zchart.js 主链路，不加载复刻页 legacy 脚本
                'extraJs'     => $isPl3Hmfb
                    ? [
                        $this->chartAsset('js/echarts.min.js'),
                        $this->chartAsset('js/zchart-echarts.js'),
                        $this->chartAsset('js/zchart.js'),
                        $this->chartAsset('js/zchart-chartlinks.js'),
                    ]
                    : array_merge(
                        $refSkin
                        ? array_merge(
                            $refKind === 'grid' ? [] : [$this->chartAsset('js/zchart-legacy.js')],
                            $replica ? [
                                $this->chartAsset('js/echarts.min.js'),
                                $this->chartAsset('js/zchart-echarts.js'),
                                $this->chartAsset('js/zchart.js'),
                            ] : []
                        )
                        : [
                            $this->chartAsset('js/echarts.min.js'),
                            $this->chartAsset('js/zchart-echarts.js'),
                            $this->chartAsset('js/zchart.js'),
                        ],
                    // 同级导航：当前项滚动到可视区 + 网格模板全屏兜底
                    [$this->chartAsset('js/zchart-chartlinks.js')]
                ),
            ]
        ));
    }

    /**
     * 遗留走势图（fd_trend 中 3d345.com 旧版入口）
     *
     * 表格结构与样式 1:1 照抄对标站 StatTable（trend/legacy.html + zchart-legacy.css），
     * 页面外壳沿用本站 /zoushi-chart/{code}/hmfb 的 zc-* 风格。
     */
    private function legacyChart(string $code, string $chart, int $limit, array $lottery, string $ocode): Response
    {
        $model = LegacyChartService::resolve($code, $chart, $limit);
        $model['infoBoxHtml'] = $code === 'p3' ? LotteryChartCatalogService::p3InfoBox($chart) : '';
        // 达芬奇密码目标站无表尾统计行；按 3d345 30 期真值精确清空，避免 legacy 模板硬编码 6 行。
        if ($code === 'p3' && $chart === 'dfq' && $limit === 30) {
            $lastFooterRow = end($model['rows']);
            $footerIssue = is_array($lastFooterRow) ? (string)($lastFooterRow['issue'] ?? '') : '';
            $footerSnap = P3FooterSnapshotService::resolve('p3', $chart, $footerIssue, $limit);
            if ($footerSnap !== null) {
                $model['stats'] = $footerSnap['stats'];
            }
        }
        // 前后台标题联动：同 chart()
        $chartTitle = $this->trendEntryTitle($ocode, $chart, $lottery, $model['title']);

        return $this->render('trend/legacy', array_merge(
            $this->seo($this->chartSeoTitle($lottery, $code, $chartTitle)),
            [
                'headerMode' => 'tool',
                'activeNav'  => $code,
                'breadcrumb' => [
                    ['name' => '首页', 'url' => UrlService::home()],
                    ['name' => (string)$lottery['name'], 'url' => UrlService::channel($code)],
                    ['name' => '走势图', 'url' => UrlService::trend($ocode)],
                    ['name' => $chartTitle, 'url' => ''],
                ],
                'lottery'    => $lottery,
                'chartName'  => $chart,
                'chartTitle' => $chartTitle,
                'topNav'        => self::trendTopNav($code),
                // 彩种条下方的同级走势图单行列表与 chart() 保持同源
                'chartSections' => ToolService::siblingCharts($code, $chart),
                'chartModel' => $model,
                'rows'       => $model['rows'] ?? [],
                'limit'      => $limit,
                'ocode'      => $ocode,
                'extraCss'   => array_merge(
                    [$this->chartAsset('css/zchart-legacy.css')],
                    $chart === 'dfq' ? [$this->chartAsset('css/zchart-3d-dfq-ref.css')] : [],
                    [$this->chartAsset('css/zchart-guide-lines.css')],
                    // 福彩3D 两码和 / 两码合：StatTable 1:1 口径收口层（表头/行高/折线层级）
                    $ocode === '3d' && in_array($chart, ['lmh', 'lmhw'], true)
                        ? [$this->chartAsset('css/zchart-3d-lmh-ref.css')] : [],
                    // 福彩3D 余数 / 分区分析四页：StatTable 1:1 收口层
                    $ocode === '3d' && in_array($chart, ['ys6fx', 'ys7fx', 'fq4fx', 'fq5fx', 'fwkdzs'], true)
                        ? [$this->chartAsset('css/zchart-3d-remainder-ref.css')] : [],
                    // 福彩3D 中间数定位遗漏走势：表头边框灰 + 奖号列宽收口层（最后加载覆盖公共皮肤）
                    $ocode === '3d' && $chart === 'zjsdxylwszs'
                        ? [$this->chartAsset('css/zchart-3d-zjsdxylwszs-ref.css')] : []
                ),
                'extraJs'    => [$this->chartAsset('js/zchart-legacy.js')],
            ]
        ));
    }

    /**
     * 走势图图表数据接口
     * GET /api/trend/chart?code=p3&chart=hmfb&limit=100
     * GET /api/trend/chart?code=p3&chart=hmfb&scope=delta&since=2026297
     *
     * 与页面 SSR 共用 TrendChartService 的同一份模型，保证接口与页面口径一致。
     */
    public function chartData(): Response
    {
        $params = [
            'code'   => (string)$this->request->param('code', '3d'),
            'chart'  => (string)$this->request->param('chart', 'hmfb'),
            'limit'  => (int)$this->request->param('limit/d', in_array((string)$this->request->param('code', '3d'), ['3d', 'pl3', 'dlt', 'qxc', 'qlc', 'p5', 'kl8', 'ssq'], true) ? 30 : TrendChartService::DEFAULT_PERIOD),
            'scope'  => (string)$this->request->param('scope', 'full'),
            'since'  => (string)$this->request->param('since', ''),
        ];

        $validate = new TrendChartValidate();
        try {
            $validate->scene('chart')->check($params);
        } catch (ValidateException $e) {
            return $this->json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null], 422);
        }

        $code  = self::normalizeCode((string)$params['code']);
        if (self::isRetired3dChart($code, (string)$params['chart']) || self::isRetiredDltChart($code, (string)$params['chart']) || self::isRetiredP3Chart($code, (string)$params['chart'])) {
            return $this->json(['code' => 0, 'msg' => '该走势图已下线', 'data' => null], 404);
        }
        $model = TrendChartService::resolve($code, $params['chart'], $params['limit'], $params['scope'], $params['since']);

        if (empty($model['ok'])) {
            return $this->json(['code' => 0, 'msg' => (string)($model['msg'] ?? '暂无数据'), 'data' => null], 404);
        }

        // 图表由前端 ECharts 按当前期数重绘，接口无需回传服务端预渲染的 SVG
        unset($model['svg']);

        return $this->json([
            'code' => 1,
            'msg'  => 'ok',
            'data' => $model,
        ]);
    }

    /**
     * 最新开奖摘要（前端自动同步轮询接口）
     * GET /api/trend/latest?code=p3
     */
    public function latest(): Response
    {
        $params = ['code' => (string)$this->request->param('code', '3d')];

        $validate = new TrendChartValidate();
        try {
            $validate->scene('latest')->check($params);
        } catch (ValidateException $e) {
            return $this->json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null], 422);
        }

        $code    = self::normalizeCode((string)$params['code']);
        $summary = TrendChartService::latestSummary($code);

        return $this->json([
            'code' => 1,
            'msg'  => 'ok',
            'data' => $summary,
        ]);
    }

    /**
     * 多窗口对比接口（同一图表在不同期数窗口下的冷热 / 遗漏口径对比）
     * GET /api/trend/compare?code=p3&chart=hmfb&periods=30,50,100
     */
    public function compare(): Response
    {
        $params = [
            'code'    => (string)$this->request->param('code', '3d'),
            'chart'   => (string)$this->request->param('chart', 'hmfb'),
            'periods' => (string)$this->request->param('periods', '30,60'),
        ];

        $validate = new TrendChartValidate();
        try {
            $validate->scene('compare')->check($params);
        } catch (ValidateException $e) {
            return $this->json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null], 422);
        }

        $periods = array_values(array_filter(array_map('intval', explode(',', $params['periods']))));
        $code    = self::normalizeCode((string)$params['code']);
        if (self::isRetired3dChart($code, (string)$params['chart']) || self::isRetiredDltChart($code, (string)$params['chart']) || self::isRetiredP3Chart($code, (string)$params['chart'])) {
            return $this->json(['code' => 0, 'msg' => '该走势图已下线', 'data' => null], 404);
        }

        return $this->json([
            'code' => 1,
            'msg'  => 'ok',
            'data' => TrendChartService::compare($code, $params['chart'], $periods),
        ]);
    }

    /**
     * 历史回溯接口（按期号区间取历史走势）
     * GET /api/trend/history?code=p3&chart=hmfb&from=2026100&to=2026297
     */
    public function history(): Response
    {
        $params = [
            'code'  => (string)$this->request->param('code', '3d'),
            'chart' => (string)$this->request->param('chart', 'hmfb'),
            'from'  => (string)$this->request->param('from', ''),
            'to'    => (string)$this->request->param('to', ''),
            'limit' => (int)$this->request->param('limit/d', 200),
        ];

        $validate = new TrendChartValidate();
        try {
            $validate->scene('history')->check($params);
        } catch (ValidateException $e) {
            return $this->json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null], 422);
        }

        $code = self::normalizeCode((string)$params['code']);
        if (self::isRetired3dChart($code, (string)$params['chart']) || self::isRetiredDltChart($code, (string)$params['chart']) || self::isRetiredP3Chart($code, (string)$params['chart'])) {
            return $this->json(['code' => 0, 'msg' => '该走势图已下线', 'data' => null], 404);
        }

        return $this->json([
            'code' => 1,
            'msg'  => 'ok',
            'data' => TrendChartService::history($code, $params['chart'], $params['from'], $params['to'], $params['limit']),
        ]);
    }

    /** 旧版图表链接兜底 /kaijiang/chart-m/{file} */
    public function chartLegacy(string $file = ''): Response
    {
        $code  = (string)(preg_match('/^([a-z0-9]+)-/', $file, $m) ? $m[1] : '3d');
        $code  = self::normalizeCode($code);
        return $this->chart($code, 'line-hzhw');
    }

    /** 走势图页面级静态资源地址（带版本号，避免浏览器缓存旧文件） */
    private function chartAsset(string $path): string
    {
        return SiteService::staticRoot() . '/' . $path . '?v=' . self::CHART_ASSET_VERSION;
    }

    /**
     * 前后台标题联动：走势图详情页的内容标题与 SEO 标题。
     *
     * 以后台 fd_trend 入口的 `name` 为准：由 /zoushi-chart/{ocode}/{chart}
     * 命中的入口记录决定详情页标题，后台「走势图入口」改名后即时反映到前台。
     * 命中失败（表未安装/无匹配记录/名称空白）时回落给定的 $fallback，
     * 保证页面永远有标题可显示，不影响既有走势图渲染链路。
     */
    private function trendEntryTitle(string $ocode, string $chart, array $lottery, string $fallback): string
    {
        if (!SiteService::tableExists('fd_trend')) {
            return $fallback;
        }
        $url = '/zoushi-chart/' . ltrim((string)$ocode, '/') . '/' . ltrim((string)$chart, '/');
        $row = Db::name('fd_trend')
            ->where('url', $url)
            ->when((int)($lottery['id'] ?? 0) > 0, fn($q) => $q->where('lottery_id', (int)$lottery['id']))
            ->where('status', 1)
            ->order('weigh', 'asc')
            ->order('id', 'asc')
            ->find();
        $name = (string)($row['name'] ?? '');
        return $name !== '' ? $name : $fallback;
    }

    /**
     * 详情页 SEO 原始标题 = 「彩种级配置前缀」-「图表名称」。
     * 前缀取自 fd_seo 的 trend:{code}.page_name（后台可直接编辑），
     * 末段站点名由 SeoService 的 {site_name} 占位符渲染，不再写死在控制器里。
     */
    private function chartSeoTitle(array $lottery, string $code, string $chartTitle): string
    {
        $prefix = SeoService::trendTitlePrefix($code, (string)($lottery['name'] ?? '') . '走势图');
        return $prefix . '-' . $chartTitle;
    }
}
