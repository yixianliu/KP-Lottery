<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\ContentService;
use app\front\service\LotteryService;
use app\front\service\SiteService;
use app\front\service\UrlService;
use think\Response;

class Category extends Base
{
    /** 频道页 /{彩种}.html */
    public function channel(string $lottery = '3d'): Response
    {
        $row = SiteService::lottery($lottery);
        if ((int)$row['id'] <= 0) {
            return $this->notFound('彩种不存在');
        }
        // 2026-11-24 频道页排版分流：五个彩种采用「左侧窄栏 + 右侧跨列预测」，
        // 其余彩种维持原门户三列布局。角色标记只影响模板排布，不改变栏目数据。
        $portalLayout = in_array(strtolower($lottery), ContentService::SPLIT_CHANNEL_CODES, true)
            ? 'split' : 'classic';
        $predictionLimit = $portalLayout === 'split'
            ? ContentService::SPLIT_PREDICTION_PER_COLUMN * 2 : 0;
        $boxes = ContentService::channel((int)$row['id'], $lottery, ContentService::PAGE_SIZE, $predictionLimit);

        // 2026-11-27：左下角技巧板块只认该彩种「技巧」栏目下的文章；栏目缺失或
        // 暂无文章时仍保留卡片骨架，由模板输出「暂无内容」，不再拿预测/最新文章冒充。
        $portalSkill = $portalLayout === 'split' ? $this->skillCard($row, $lottery) : null;
        foreach ($boxes as $index => $box) {
            $title = (string)$box['title'];
            $role  = '';
            if ($portalLayout === 'split') {
                if (str_contains($title, '技巧')) {
                    // 与独立技巧卡片同栏目，避免左栏与右侧网格重复展示
                    $role = 'skill';
                } elseif (str_contains($title, '预测')) {
                    $role = 'predict';
                }
            }
            $boxes[$index]['role'] = $role;
        }

        // 门户版频道页：顶部三卡之一的最新开奖号码；无开奖数据时仍保留卡片骨架
        $latest     = LotteryService::latest((int)$row['id']);
        $portalDraw = [
            'issue' => (string)($latest['issue'] ?? ''),
            'date'  => (string)($latest['draw_date'] ?? ''),
            'kaiji' => (string)($latest['kaiji'] ?? ''),
            'trial' => (string)($latest['trial'] ?? ''),
            // 开机号/试机号球形效果：逐位拆球（保留 3D/P3 前导 0）
            'kaiji_balls' => LotteryService::machineBalls($lottery, (string)($latest['kaiji'] ?? '')),
            'trial_balls' => LotteryService::machineBalls($lottery, (string)($latest['trial'] ?? '')),
            'balls' => $latest ? LotteryService::balls($latest, $lottery) : [],
            'url'   => UrlService::lotteryDetail($lottery),
        ];

        return $this->render('category/channel', array_merge(
            $this->seo($row['seo_title'] ?: $row['name'], $row['keywords'], $row['description'], UrlService::channel($lottery)),
            [
                'headerMode' => 'channel',
                'activeNav'  => $lottery,
                // 面包屑：每一级都是可点击链接，取消无意义的「频道页」占位层级。
                'breadcrumb' => [
                    ['name' => '首页', 'url' => UrlService::home()],
                    ['name' => (string)$row['name'], 'url' => UrlService::channel($lottery)],
                ],
                'lottery'    => $row,
                'boxes'      => $boxes,
                'portalLayout' => $portalLayout,
                'portalSkill'  => $portalSkill,
                // PC 门户版：顶部三卡（开奖 / 热门专栏 / 走势图工具）+ 子栏目三列网格
                'portalDraw'  => $portalDraw,
                'portalTools' => [
                    ['name' => '走势图', 'url' => UrlService::trend($lottery === 'p3' ? 'pl3' : $lottery)],
                    ['name' => '开奖结果', 'url' => UrlService::lotteryList($lottery)],
                    ['name' => '工具', 'url' => UrlService::tools($lottery)],
                ],
                // 频道页标签条改为「本频道的子栏目」：正式栏目 + 走势图 / 开奖结果 / 工具
                'boardTags'    => array_map(static function (array $tag) use ($portalLayout): array {
                    $tag['on'] = $portalLayout === 'split' && str_contains((string)$tag['name'], '预测');
                    return $tag;
                }, ContentService::subnav((int)$row['id'], $lottery)),
                'boardTagLabel' => '栏目',
                // 2026-11-25：频道页热点阅读板块已在模板中整块注释下线；取数逻辑保留，
                // 全彩种统一取 20 条，后期只需删除模板注释即可原样恢复。
                'hotReads'   => ContentService::hotReads((int)$row['id'], 0, ContentService::PAGE_SIZE),
            ]
        ));
    }

    /** 二级栏目列表 /{彩种}/{栏目}.html */
    public function lists(string $lottery = '3d', string $cat = ''): Response
    {
        return $this->renderList($lottery, $cat, '');
    }

    /** 三级栏目列表 /{彩种}/{栏目}/{子栏目}.html */
    public function child(string $lottery = '3d', string $cat = '', string $child = ''): Response
    {
        return $this->renderList($lottery, $cat, $child);
    }

    private function renderList(string $lottery, string $cat, string $child): Response
    {
        $lotteryRow = SiteService::lottery($lottery);
        $category   = SiteService::category($lottery, $cat);
        if ((int)$lotteryRow['id'] <= 0 || (int)$category['id'] <= 0) {
            return $this->notFound('栏目不存在');
        }
        // 2026-11-26：PC 小栏目列表每页 40 条；移动站 /m 与标签页仍调用默认 20 条口径。
        $data       = ContentService::categoryList($lotteryRow, $category, $child, $this->pageNo(), ContentService::CATEGORY_PAGE_SIZE_PC);
        // 2026-11-27：五个分栏彩种的文章列表页左下角固定展示「技巧」卡片，
        // 与频道页共用同一取数口径（见 skillCard）。
        $skill = in_array(strtolower($lottery), ContentService::SPLIT_CHANNEL_CODES, true)
            ? $this->skillCard($lotteryRow, $lottery)
            : null;
        $title      = $category['seo_title'] ?: ($category['name'] . '-' . $lotteryRow['name']);
        $base       = $child !== ''
            ? UrlService::child($lottery, $cat, $child)
            : UrlService::category($lottery, $cat);
        // 面包屑按「首页 > 彩种频道 > 栏目（> 子栏目）」逐级给出规范地址，
        // 禁止出现指向当前文章/当前页的伪父级链接。
        $crumbs     = [
            ['name' => '首页', 'url' => UrlService::home()],
            ['name' => (string)$lotteryRow['name'], 'url' => UrlService::channel($lottery)],
            ['name' => (string)$category['name'], 'url' => UrlService::category($lottery, $cat)],
        ];
        if ($child !== '') {
            $childRow = SiteService::categoryByCode('c' . $child);
            $crumbs[] = [
                'name' => (string)($childRow['name'] ?? $child),
                'url'  => $base,
            ];
        } else {
            $crumbs[count($crumbs) - 1]['url'] = $base;
        }

        // 大标题与顶部「栏目」条互斥：对齐 ssq/ssqsl.html，五个分栏彩种同样应用门户抬头，
        // 原栏目入口由大标题右侧快捷链接承接（单一开关避免模板/控制器两处白名单漂移）。
        $portalHeading = in_array(strtolower($lottery), ContentService::CATEGORY_PORTAL_CODES, true);

        return $this->render('category/list', array_merge(
            $this->seo($title, $category['keywords'], $category['description'], $base),
            [
                'headerMode'   => 'channel',
                'activeNav'    => $lottery,
                'breadcrumb'   => $crumbs,
                'lottery'      => $lotteryRow,
                'category'     => $category,
                // 列表页同样展示该彩种子栏目（含走势图 / 开奖结果）
                'boardTags'     => array_map(static function (array $tag) use ($lottery, $cat): array {
                    // 子栏目页大标题条只高亮当前栏目入口（3D / 排列三 / 双色球）
                    $tag['on'] = str_contains((string)$tag['url'], '/' . $lottery . '/' . $cat . '.html');
                    return $tag;
                }, ContentService::subnav((int)$lotteryRow['id'], $lottery)),
                'boardTagLabel' => '栏目',
                // 子栏目页统一由大标题右侧承接栏目入口，header 顶部「栏目」条同步下线。
                'showPortalHeading' => $portalHeading,
                'hideBoardTags'     => $portalHeading,
                'list'         => $data['list'],
                // 左下角技巧板块：与频道页 fd-portal-skill 同构，空态由模板兜底
                'skill'        => $skill,
                // 列表页底部板块与文章详情页「热点关注」同源同构（原 hotReads 排行榜已下线）
                'hotFocus'     => ContentService::hotFocusLinks(),
                'page'         => $data['page'],
                'pages'        => $data['pages'],
                'total'        => $data['total'],
                'baseUrl'      => $base,
                'listTitle'    => $category['name'] . ($child !== '' ? ' · ' . $child : ''),
            ]
        ));
    }

    /**
     * 分栏彩种频道页 / 栏目列表页左下角「技巧」卡片（2026-11-27）
     *
     * 只取该彩种名称含「技巧」的一级栏目文章（ContentService::latestByCategory 已
     * 统一 status=1 + 发布时间倒序）。栏目不存在（如快乐8）或栏目暂无文章时，
     * items 返回空数组，由模板显示「暂无内容」；卡片骨架始终保留，避免版面跳动。
     */
    private function skillCard(array $lotteryRow, string $lotteryCode): array
    {
        $channelUrl = UrlService::channel($lotteryCode);
        $fallback   = [
            'title' => (string)($lotteryRow['name'] ?? '') . '技巧',
            'url'   => $channelUrl,
            'more'  => $channelUrl,
            'items' => [],
            'role'  => 'skill',
        ];
        foreach (SiteService::categoriesOf((int)($lotteryRow['id'] ?? 0)) as $category) {
            if (!str_contains((string)($category['name'] ?? ''), '技巧')) {
                continue;
            }
            $url = UrlService::category($lotteryCode, (string)($category['code'] ?? ''));
            return [
                'title' => (string)$category['name'],
                'url'   => $url,
                'more'  => $url,
                'items' => ContentService::latestByCategory((int)$category['id'], 12),
                'role'  => 'skill',
            ];
        }
        return $fallback;
    }
}
