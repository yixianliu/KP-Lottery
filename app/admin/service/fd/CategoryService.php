<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use app\front\service\UrlService;
use think\facade\Db;

/**
 * 栏目业务服务（2026-11-19）
 *
 * 列表装饰、栏目树、表单下拉与数据概览统一在此封装；
 * 控制器只做鉴权与响应，不直接拼装 SQL 或业务结构。
 */
class CategoryService
{
    /**
     * 一次聚合查询给列表行注入 article_count（避免逐行查库）。
     * @param array|\think\model\Collection $items
     */
    public static function injectArticleCounts(&$items): void
    {
        $ids = [];
        foreach ($items as $item) {
            $ids[] = (int)$item['id'];
        }
        if (!$ids) {
            return;
        }
        $rows = Db::name('fd_article')->whereIn('category_id', $ids)
            ->field('category_id,COUNT(*) AS cnt')->group('category_id')->select()->toArray();
        $map = [];
        foreach ($rows as $row) {
            $map[(int)$row['category_id']] = (int)$row['cnt'];
        }
        foreach ($items as &$item) {
            $item['article_count'] = $map[(int)$item['id']] ?? 0;
        }
        unset($item);
    }

    /** 彩种 → 一级栏目 → 二级栏目（供 FdActionBar 的栏目树预览） */
    public static function tree(): array
    {
        $lotteries = Db::name('fd_lottery')->where('status', 1)
            ->field('id,code,name')->order('weigh', 'asc')->select()->toArray();
        $categories = Db::name('fd_category')->where('status', 1)
            ->field('id,pid,lottery_id,code,name')->order('weigh', 'asc')->select()->toArray();

        $grouped = [];
        foreach ($categories as $category) {
            $grouped[(int)$category['lottery_id']][] = $category;
        }

        $tree = [];
        foreach ($lotteries as $lottery) {
            $lotteryId = (int)$lottery['id'];
            $children = [];
            foreach ($grouped[$lotteryId] ?? [] as $category) {
                if ((int)$category['pid'] !== 0) {
                    continue;
                }
                $grand = [];
                foreach ($grouped[$lotteryId] ?? [] as $sub) {
                    if ((int)$sub['pid'] === (int)$category['id']) {
                        $grand[] = ['value' => (int)$sub['id'], 'label' => '　└ ' . $sub['name']];
                    }
                }
                $children[] = [
                    'value'    => (int)$category['id'],
                    'label'    => (string)$category['name'],
                    'children' => $grand,
                ];
            }
            $tree[] = [
                'value'    => 'lottery:' . $lottery['code'],
                'label'    => (string)$lottery['name'],
                'children' => $children,
            ];
        }
        return $tree;
    }

    /**
     * 把扁平列表行按 pid 组装成「一级栏目(children 二级)」树，供后台树形表格使用。
     *
     * 只按 pid 维度归类（彩种作为普通列 + 排序维度，不再虚拟出彩种层节点），
     * 保证每个节点都是 fd_category 的真实行，编辑/删除/批量操作全部照常可用。
     * 当父级不在当前结果集（如按彩种筛选、快捷搜索命中子级）时自动降级为根节点，
     * 避免子节点丢失。
     *
     * @param array|\think\model\Collection $rows
     * @return array 树形节点列表，每节点含 children 数组
     */
    public static function rowsToTree($rows): array
    {
        $list = is_array($rows) ? $rows : $rows->toArray();
        if (!$list) {
            return [];
        }
        foreach ($list as &$row) {
            $row['children'] = [];
        }
        unset($row);

        $byId = [];
        foreach ($list as $row) {
            $byId[(int)$row['id']] = $row;
        }
        $tree = [];
        foreach ($list as $row) {
            $pid = (int)($row['pid'] ?? 0);
            if ($pid > 0 && isset($byId[$pid])) {
                $treeIndex = null;
                foreach ($tree as $ti => $top) {
                    if ((int)$top['id'] === $pid) {
                        $treeIndex = $ti;
                        break;
                    }
                }
                if ($treeIndex !== null) {
                    $tree[$treeIndex]['children'][] = $row;
                    continue;
                }
            }
            $tree[] = $row;
        }
        return $tree;
    }

    /**
     * 把栏目行整理为「按上下级排列的扁平列表」：父级在前，子级紧跟其后并加 "|- " 前缀。
     *
     * 与 rowsToTree 的区别：本方法返回一维数组（配合 el-table 普通表格，不使用 tree-props），
     * 层级通过 name 列的 "|- " 文本前缀 + level 字段表达，彩种作为普通列展示。
     * 排序由 treeSortCompare 保证：彩种聚合 → 父级 → 子级（按权重）。
     *
     * @param array|\think\model\Collection $rows
     * @return array 一维列表，每行含 level 与 display_name 字段
     */
    public static function flattenWithPrefix($rows): array
    {
        $tree = self::rowsToTree($rows);
        $flat = [];
        foreach ($tree as $node) {
            $node['level'] = 1;
            $node['display_name'] = (string)$node['name'];
            $flat[] = $node;
            foreach ($node['children'] ?? [] as $child) {
                $child['level'] = 2;
                $child['display_name'] = '|- ' . (string)$child['name'];
                // 子级不再保留 children，避免前端误判为可展开树节点
                unset($child['children']);
                $flat[] = $child;
            }
        }
        return $flat;
    }

    /**
     * 树形列表排序键：先按彩种，再按层级（一级在前），同级按权重。
     * 供控制器对扁平行 usort 使用，保证 rowsToTree 结果稳定、彩种聚合。
     */
    public static function treeSortCompare(array $a, array $b): int
    {
        $lot = ((int)($a['lottery_id'] ?? 0)) <=> ((int)($b['lottery_id'] ?? 0));
        if ($lot !== 0) {
            return $lot;
        }
        $pidA = (int)($a['pid'] ?? 0);
        $pidB = (int)($b['pid'] ?? 0);
        $anchorA = $pidA === 0 ? (int)$a['id'] : $pidA;
        $anchorB = $pidB === 0 ? (int)$b['id'] : $pidB;
        if ($anchorA !== $anchorB) {
            return $anchorA <=> $anchorB;
        }
        if ($pidA !== $pidB) {
            return $pidA === 0 ? -1 : 1;
        }
        $weigh = ((int)($a['weigh'] ?? 0)) <=> ((int)($b['weigh'] ?? 0));
        return $weigh !== 0 ? $weigh : ((int)$a['id'] <=> (int)$b['id']);
    }

    /**
     * 栏目前台链接统一出口（列表树与结构总览共用，避免两处口径漂移）。
     *
     * - 一级栏目：/{lottery}/{cat}.html
     * - 二级栏目：/{lottery}/{parentCat}/{childNoC}.html（code 开头的 c 去掉，如 c52 → 52）
     *
     * @param string $lotteryCode 库内彩种代码
     * @param string $code        本栏目代码
     * @param string $parentCode  父栏目代码；非空即视为二级栏目
     */
    private static function categoryFrontUrl(string $lotteryCode, string $code, string $parentCode = ''): string
    {
        if ($code === '') {
            return '';
        }
        if ($parentCode !== '') {
            return UrlService::child($lotteryCode, $parentCode, (string)preg_replace('/^c/i', '', $code));
        }
        return UrlService::category($lotteryCode, $code);
    }

    /**
     * 构建「彩种为第一级」的树形列表，供后台树形表格使用。
     *
     * 结构：彩种虚拟节点(id="lottery:{code}", is_lottery=1) → 一级栏目 → 二级栏目。
     * 彩种节点不是 fd_category 真实行，仅作分组容器（前端据此隐藏编辑/删除按钮）；
     * 其下 children 由 rowsToTree 按 pid 组装，保证每个栏目节点仍是真实可编辑行。
     *
     * 每个节点额外注入列表展示元数据（与树形结构解耦，搜索命中子级被提升为根时仍正确）：
     *  - fd_level：1=彩种、2=一级栏目、3=二级栏目
     *  - path：彩种 / 父栏目 的层级路径文本
     *  - front_url：前台对应页面地址（空串表示无可生成链接）
     *
     * @param array|\think\model\Collection $rows 已注入 article_count 的栏目行
     * @return array 彩种节点列表，每节点含 children
     */
    public static function lotteryRootTree($rows): array
    {
        $list = is_array($rows) ? $rows : $rows->toArray();
        $byLottery = [];
        $codeById = [];
        $nameById = [];
        foreach ($list as $row) {
            $id = (int)$row['id'];
            $byLottery[(int)($row['lottery_id'] ?? 0)][] = $row;
            $codeById[$id] = (string)($row['code'] ?? '');
            $nameById[$id] = (string)($row['name'] ?? '');
        }

        $lotteries = Db::name('fd_lottery')
            ->where('status', 1)
            ->field('id,code,name,color')->order('weigh', 'asc')->select()->toArray();
        // 兼容：若某些栏目挂在已停用/缺失的彩种下，按其 lottery_id 补一个兜底彩种节点，避免栏目丢失
        $known = [];
        foreach ($lotteries as $lottery) {
            $known[(int)$lottery['id']] = true;
        }
        foreach ($byLottery as $lotId => $ignored) {
            if ($lotId > 0 && !isset($known[$lotId])) {
                $lotteries[] = ['id' => $lotId, 'code' => 'lot' . $lotId, 'name' => '彩种 ' . $lotId, 'color' => ''];
            }
        }

        $tree = [];
        foreach ($lotteries as $lottery) {
            $lotId = (int)$lottery['id'];
            $lotteryCode = (string)$lottery['code'];
            $lotteryName = (string)$lottery['name'];
            $lotRows = $byLottery[$lotId] ?? [];
            // 该彩种无栏目时仍输出空彩种节点，方便运营看到完整彩种结构
            if ($lotRows) {
                usort($lotRows, [self::class, 'treeSortCompare']);
            }
            // 层级标记与前台链接在扁平行上计算：即便搜索过滤后子级被提升为根节点也不会串层
            foreach ($lotRows as &$lr) {
                $pid = (int)($lr['pid'] ?? 0);
                $parentCode = $pid > 0 ? ($codeById[$pid] ?? '') : '';
                $lr['fd_level'] = $pid > 0 ? 3 : 2;
                $lr['path'] = $lotteryName . ($parentCode !== '' && isset($nameById[$pid]) ? ' / ' . $nameById[$pid] : '');
                $lr['front_url'] = self::categoryFrontUrl($lotteryCode, (string)($lr['code'] ?? ''), $parentCode);
            }
            unset($lr);
            // 彩种节点汇总其下所有栏目的文章数，作为分组总量展示
            $lotArticleCount = 0;
            foreach ($lotRows as $lr) {
                $lotArticleCount += (int)($lr['article_count'] ?? 0);
            }
            $tree[] = [
                'id'            => 'lottery:' . $lotteryCode,
                'lottery_id'    => $lotId,
                'code'          => $lotteryCode,
                'name'          => $lotteryName,
                'is_lottery'    => 1,
                'pid'           => 0,
                'fd_level'      => 1,
                'lottery_color' => (string)($lottery['color'] ?? ''),
                'path'          => $lotteryName,
                'front_url'     => UrlService::channel($lotteryCode),
                'article_count' => $lotArticleCount,
                'children'      => $lotRows ? self::rowsToTree($lotRows) : [],
            ];
        }
        return $tree;
    }

    /**
     * 文章表单「所属栏目」下拉：只返回真实栏目行（不含彩种虚拟节点），
     * 并按 lottery_id 过滤、带「彩种 / 父栏目 / 栏目」完整路径，避免运营选错层级。
     */
    public static function articleSelectOptions(int $lotteryId, string $keyword = ''): array
    {
        $query = Db::name('fd_category')->alias('c')->where('c.status', 1);
        if ($lotteryId > 0) {
            $query->where('c.lottery_id', $lotteryId);
        }
        $rows = $query->field('c.id,c.lottery_id,c.pid,c.code,c.name,c.weigh')
            ->order('c.pid', 'asc')->order('c.weigh', 'asc')->order('c.id', 'asc')
            ->select()->toArray();
        if (!$rows) {
            return ['options' => [], 'total' => 0];
        }
        $lotteryIds = array_values(array_unique(array_map(static fn($r) => (int)$r['lottery_id'], $rows)));
        $lotteryNames = $lotteryIds
            ? Db::name('fd_lottery')->whereIn('id', $lotteryIds)->column('name', 'id')
            : [];
        $nameById = array_column($rows, 'name', 'id');
        $keyword = trim($keyword);
        $options = [];
        foreach ($rows as $row) {
            $id     = (int)$row['id'];
            $pid    = (int)$row['pid'];
            $label  = (string)($lotteryNames[(int)$row['lottery_id']] ?? '彩种')
                . ' / ' . ($pid > 0 ? ((string)($nameById[$pid] ?? '') . ' / ') : '')
                . (string)$row['name'];
            if ($keyword !== '' && !str_contains($label, $keyword)
                && !str_contains((string)$row['code'], $keyword)) {
                continue;
            }
            $options[] = ['id' => (string)$id, 'name' => $label];
        }
        return ['options' => $options, 'total' => count($options)];
    }

    /**
     * 表单用扁平选项：{ id: "彩种 / 一级 / 二级" }，编辑态剔除自身，杜绝运营手输 ID。
     */
    public static function flatOptions(int $selfId = 0): array
    {
        $options = ['0' => '顶级栏目'];
        foreach (self::tree() as $lottery) {
            foreach ($lottery['children'] ?? [] as $first) {
                $firstId = (int)$first['value'];
                if ($firstId !== $selfId) {
                    $options[(string)$firstId] = $lottery['label'] . ' / ' . $first['label'];
                }
                foreach ($first['children'] ?? [] as $second) {
                    $secondId = (int)$second['value'];
                    if ($secondId === $selfId) {
                        continue;
                    }
                    $label = (string)preg_replace('/^\s*└\s*/u', '', (string)$second['label']);
                    $options[(string)$secondId] = $lottery['label'] . ' / ' . $first['label'] . ' / ' . $label;
                }
            }
        }
        return $options;
    }

    /** 栏目数据概览：总数 / 启用 / 导航 / 有文章 / 空栏目 + 各彩种分布 */
    public static function summary(): array
    {
        $total = (int)Db::name('fd_category')->count();
        $enabled = (int)Db::name('fd_category')->where('status', 1)->count();
        $nav = (int)Db::name('fd_category')->where('is_nav', 1)->count();
        $usedIds = Db::name('fd_article')->where('category_id', '>', 0)->distinct(true)->column('category_id');
        $used = count($usedIds);
        $lotteries = Db::name('fd_lottery')->column('name', 'id');
        $rows = Db::name('fd_category')
            ->field('lottery_id,COUNT(*) AS cnt')->group('lottery_id')->select()->toArray();
        $byLottery = [];
        foreach ($rows as $row) {
            $id = (int)$row['lottery_id'];
            $byLottery[] = [
                'lottery_id'   => $id,
                'lottery_name' => (string)($lotteries[$id] ?? ('彩种 ' . $id)),
                'count'        => (int)$row['cnt'],
            ];
        }
        usort($byLottery, static fn(array $a, array $b) => $b['count'] <=> $a['count']);
        return [
            'total'      => $total,
            'enabled'    => $enabled,
            'disabled'   => $total - $enabled,
            'nav'        => $nav,
            'with_posts' => $used,
            'empty'      => max(0, $total - $used),
            'by_lottery' => array_slice($byLottery, 0, 8),
        ];
    }

    /**
     * 栏目结构总览：按彩种分组，聚合「文章类栏目树」+「功能项（工具 / 走势图）」。
     *
     * 后台栏目表只存文章类栏目，功能项分散在 fd_tool / fd_trend；这里一次性聚合，
     * 让运营在「彩种 → 文章栏目 / 功能项」同一视图里看清结构，并为每一项生成前台访问链接。
     * 链接规则严格复用前台 UrlService，避免两处口径漂移：
     *  - 彩种频道 /{code}.html（库内 code，p3 不转 pl3）
     *  - 一级栏目 /{lottery}/{cat}.html
     *  - 二级栏目 /{lottery}/{parentCat}/{childNoC}.html（子栏目 code 去掉开头的 c）
     *  - 功能项 url 原样透传（工具 / 走势图入口是完整可访问路径）
     *
     * @return array{groups: array, summary: array}
     */
    public static function structure(): array
    {
        $lotteries = Db::name('fd_lottery')->where('status', 1)
            ->field('id,code,name,short_name')->order('weigh', 'asc')->select()->toArray();
        $categories = Db::name('fd_category')->where('status', 1)
            ->field('id,lottery_id,pid,code,name,is_nav,weigh')->order('weigh', 'asc')->select()->toArray();
        $tools = Db::name('fd_tool')->where('status', 1)
            ->field('id,lottery_id,code,name,group_name,url,weigh')->order('weigh', 'asc')->select()->toArray();
        $trends = Db::name('fd_trend')->where('status', 1)
            ->field('id,lottery_id,code,name,group_name,url,weigh')->order('weigh', 'asc')->select()->toArray();

        $catByLottery = [];
        foreach ($categories as $category) {
            $catByLottery[(int)$category['lottery_id']][] = $category;
        }
        $toolByLottery = [];
        foreach ($tools as $tool) {
            $toolByLottery[(int)$tool['lottery_id']][] = $tool;
        }
        $trendByLottery = [];
        foreach ($trends as $trend) {
            $trendByLottery[(int)$trend['lottery_id']][] = $trend;
        }

        $groups = [];
        $sumArticle = $sumTool = $sumTrend = 0;
        foreach ($lotteries as $lottery) {
            $lotteryId = (int)$lottery['id'];
            $lotteryCode = (string)$lottery['code'];

            $articleChildren = [];
            $childIds = [];
            $topCategories = [];
            foreach ($catByLottery[$lotteryId] ?? [] as $category) {
                if ((int)$category['pid'] === 0) {
                    $topCategories[] = $category;
                } else {
                    $childIds[(int)$category['pid']][] = $category;
                }
            }
            foreach ($topCategories as $category) {
                $catId = (int)$category['id'];
                $catCode = (string)$category['code'];
                $children = [];
                foreach ($childIds[$catId] ?? [] as $child) {
                    $childCode = (string)$child['code'];
                    $children[] = [
                        'id'        => (int)$child['id'],
                        'name'      => (string)$child['name'],
                        'code'      => $childCode,
                        'level'     => 2,
                        'is_nav'    => (int)($child['is_nav'] ?? 0),
                        'url'       => self::categoryFrontUrl($lotteryCode, $childCode, $catCode),
                    ];
                }
                $articleChildren[] = [
                    'id'          => $catId,
                    'name'        => (string)$category['name'],
                    'code'        => $catCode,
                    'level'       => 1,
                    'is_nav'      => (int)$category['is_nav'],
                    'url'         => self::categoryFrontUrl($lotteryCode, $catCode),
                    'children'    => $children,
                ];
            }

            $toolItems = [];
            foreach ($toolByLottery[$lotteryId] ?? [] as $tool) {
                $toolItems[] = [
                    'id'         => (int)$tool['id'],
                    'name'       => (string)$tool['name'],
                    'code'       => (string)$tool['code'],
                    'group_name' => (string)($tool['group_name'] ?? ''),
                    'url'        => (string)($tool['url'] ?? ''),
                ];
            }
            $trendItems = [];
            foreach ($trendByLottery[$lotteryId] ?? [] as $trend) {
                $trendItems[] = [
                    'id'         => (int)$trend['id'],
                    'name'       => (string)$trend['name'],
                    'code'       => (string)$trend['code'],
                    'group_name' => (string)($trend['group_name'] ?? ''),
                    'url'        => (string)($trend['url'] ?? ''),
                ];
            }

            $articleCount = count($articleChildren);
            foreach ($articleChildren as $node) {
                $articleCount += count($node['children']);
            }
            $sumArticle += $articleCount;
            $sumTool += count($toolItems);
            $sumTrend += count($trendItems);
            $groups[] = [
                'lottery_id'   => $lotteryId,
                'code'         => $lotteryCode,
                'name'         => (string)$lottery['name'],
                'short_name'   => (string)($lottery['short_name'] ?? $lottery['name']),
                'url'          => UrlService::channel($lotteryCode),
                'articles'     => $articleChildren,
                'tools'        => $toolItems,
                'trends'       => $trendItems,
                'counts'       => [
                    'article' => $articleCount,
                    'tool'    => count($toolItems),
                    'trend'   => count($trendItems),
                ],
            ];
        }

        return [
            'groups'  => $groups,
            'summary' => [
                'lottery' => count($groups),
                'article' => $sumArticle,
                'tool'    => $sumTool,
                'trend'   => $sumTrend,
            ],
        ];
    }

    /**
     * 递归取某栏目自身及其全部后代栏目 ID（含多级），最多下探 5 层防止脏数据成环。
     */
    private static function descendantCategoryIds(int $rootId): array
    {
        $ids = [$rootId];
        $frontier = [$rootId];
        for ($depth = 0; $depth < 5 && $frontier; $depth++) {
            $children = array_values(array_filter(array_map('intval', Db::name('fd_category')->whereIn('pid', $frontier)->column('id'))));
            if (!$children) {
                break;
            }
            $ids = array_values(array_unique(array_merge($ids, $children)));
            $frontier = $children;
        }
        return $ids;
    }

    /**
     * 栏目 / 彩种节点下的文章列表（后台「查看文章」弹窗数据源）。
     *
     * - 彩种虚拟节点（id=lottery:{code}）：汇总该彩种下所有栏目的文章；
     * - 栏目节点：包含自身与所有后代栏目的文章，避免一级栏目看不到二级栏目内容。
     *
     * @param string $nodeId 树节点 id（数字栏目 id 或 lottery:{code}）
     * @param int $page      从 1 开始
     * @param int $limit     单页条数，上限 100
     * @return array{name:string,total:int,list:array,page:int,limit:int}
     */
    public static function articlesOfNode(string $nodeId, int $page = 1, int $limit = 20): array
    {
        $nodeId = trim($nodeId);
        $page = max(1, $page);
        $limit = max(1, min($limit, 100));
        $result = ['name' => '', 'total' => 0, 'list' => [], 'page' => $page, 'limit' => $limit];

        if (str_starts_with($nodeId, 'lottery:')) {
            $lottery = Db::name('fd_lottery')->where('code', substr($nodeId, 8))->field('id,name')->find();
            if (!$lottery) {
                return $result;
            }
            $result['name'] = (string)$lottery['name'];
            $categoryIds = array_values(array_filter(array_map('intval', Db::name('fd_category')->where('lottery_id', (int)$lottery['id'])->column('id'))));
        } else {
            $id = (int)$nodeId;
            if ($id <= 0) {
                return $result;
            }
            $category = Db::name('fd_category')->where('id', $id)->field('id,name')->find();
            if (!$category) {
                return $result;
            }
            $result['name'] = (string)$category['name'];
            $categoryIds = self::descendantCategoryIds($id);
        }

        if (!$categoryIds) {
            return $result;
        }

        $total = (int)Db::name('fd_article')->whereIn('category_id', $categoryIds)->count();
        $rows = Db::name('fd_article')
            ->whereIn('category_id', $categoryIds)
            ->field('id,category_id,title,url,status,views,publish_time')
            ->order('publish_time', 'desc')->order('id', 'desc')
            ->page($page, $limit)->select()->toArray();

        $categoryNames = Db::name('fd_category')->whereIn('id', array_column($rows, 'category_id'))->column('name', 'id');
        foreach ($rows as &$row) {
            $row['category_name'] = (string)($categoryNames[(int)$row['category_id']] ?? '');
        }
        unset($row);

        $result['total'] = $total;
        $result['list'] = $rows;
        return $result;
    }
}
