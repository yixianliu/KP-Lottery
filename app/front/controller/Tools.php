<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\LotteryService;
use app\front\service\SiteService;
use app\front\service\ToolService;
use app\front\service\ToolCatalogService;
use app\front\service\ToolAlgorithmService;
use app\front\service\ToolAnalysisService;
use app\front\service\UrlService;
use app\front\validate\Tool as ToolValidate;
use think\Response;

/**
 * 前台工具板块控制器
 *
 * 【2026-11-17 重构】工具板块已与走势图板块彻底解耦：
 *  - 工具首页 /tools/{code} 展示对标站 9 类工具（不再读 fd_tool 的走势图分组）
 *  - 具体工具 /tools/{code}/{tool} 统一渲染工具工作台
 *  - /tools-api/{action} 提供过滤/计算/机选/分析 JSON 接口
 */
class Tools extends Base
{
    /**
     * 工具 URL 用对外 code（pl3/pl5），顶部图标导航与 fd_lottery 用库内 code（p3/p5）。
     * 与 Trend::normalizeCode() / ToolAnalysisService::internalCode() 同口径，
     * 否则 /tools/pl3/* 页永远选不中「排列三」导航项。
     */
    private static function navCode(string $code): string
    {
        return match ($code) {
            'pl3' => 'p3',
            'pl5' => 'p5',
            default => $code,
        };
    }

    /**
     * 工具总览 /tools（全彩种独立页面）
     *
     * 与 /tools/{code} 单彩种工具箱分开：本页只做全彩种工具目录聚合，
     * 复用 ToolCatalogService 的工具清单与 UrlService 的真实路由。
     */
    public function overview(): Response
    {
        return $this->render('tools/overview', array_merge(
            $this->seo(
                '工具大全',
                '彩票工具大全,过滤缩水,奖金计算器,模拟选号,历史同期',
                '聚合全部彩种的过滤缩水、奖金计算、模拟选号、跟随分析等在线工具，按彩种快速直达。',
                '/tools'
            ),
            [
                'headerMode' => 'tool',
                'activeNav'  => '',
                'breadcrumb' => [['name' => '首页', 'url' => UrlService::home()], ['name' => '工具大全', 'url' => '']],
                'topNav'     => ToolService::topNav(''),
                'lotteries'  => ToolService::overviewGroups('tool'),
            ]
        ));
    }

    /** 工具首页 /tools/{code} */
    public function index(string $code = '3d'): Response
    {
        $code = ToolCatalogService::hasLottery($code) ? $code : '3d';
        $cfg  = ToolCatalogService::lottery($code);
        $name = $cfg['name'] ?? SiteService::lottery($code)['name'];

        return $this->render('tools/index', array_merge(
            $this->seo($name . '工具大全', $name . '工具,彩票工具,过滤缩水,奖金计算器,模拟选号', $name . '在线工具集合，提供过滤缩水、奖金计算、模拟选号、跟随分析等完整功能。', UrlService::tools($code)),
            [
                'headerMode' => 'tool',
                // 顶部图标导航用库内 code（排列三= p3 / 排列五= p5），工具 URL 用对外 code（pl3/pl5）
                'activeNav'  => self::navCode($code),
                // 工具首页：父级指向彩种频道，避免「彩种」与「工具」同时指向 /tools/{code}。
                'breadcrumb' => [
                    ['name' => '首页', 'url' => UrlService::home()],
                    ['name' => $name, 'url' => UrlService::channel(self::navCode($code))],
                    ['name' => '工具', 'url' => UrlService::tools($code)],
                ],
                'lottery'    => $cfg,
                'lotteryCode'=> $code,
                'topNav'     => ToolService::topNav($code),
                'sections'   => ToolCatalogService::groups($code, static fn($c, $t) => UrlService::tool($c, $t)),
                'extraCss'   => ['/static/front/css/tool-lab.css?v=20261123f'],
            ]
        ));
    }

    /** 具体工具 /tools/{code}/{tool} */
    public function detail(string $code = '3d', string $tool = 'filter'): Response
    {
        $code = ToolCatalogService::hasLottery($code) ? $code : '3d';
        $cfg  = ToolCatalogService::lottery($code);
        $name = $cfg['name'] ?? $code;
        $toolCfg = ToolCatalogService::tool($tool);

        // 兼容历史链接（如 /tools/3d/sjh 试机号工具），不属对标站 9 类工具时走旧模板
        if (!$toolCfg || !ToolCatalogService::hasTool($tool, $code)) {
            return $this->legacyDetail($code, $tool, $name);
        }

        // 最新期号：历史同期 / 未出号表单默认值（对标站打开即带入当前期号）
        $latestDraws = ToolAnalysisService::draws($code, 1);
        $latestIssue = (string)($latestDraws[0]['issue'] ?? '');

        $input = [
            'code' => $code,
            'tool' => $tool,
            'lottery' => $cfg,
            'toolCfg' => $toolCfg,
            'tabs' => ToolService::topNav($code),
            'topNav' => ToolService::topNav($code),
            'methods' => ToolCatalogService::methods($code),
            'filters' => ToolCatalogService::filters($code),
            'tools' => ToolCatalogService::tools($code, static fn($c, $t) => UrlService::tool($c, $t)),
            'isDigit' => ToolCatalogService::isDigit($code),
            'prizes' => ToolCatalogService::PRIZES[$code] ?? [],
            'latestIssue' => $latestIssue,
            'tlabConfig' => (string)json_encode([

                'code' => $code, 'tool' => $tool,
                'isDigit' => ToolCatalogService::isDigit($code),
                'lottery' => $cfg,
                'methods' => ToolCatalogService::methods($code),
                'filters' => ToolCatalogService::filters($code),
                'prizes' => ToolCatalogService::PRIZES[$code] ?? [],
                // 对标站奖金计算器：按投注个数/命中个数计算所需的玩法字段与期次列表
                'calcPlays' => ToolCatalogService::calcPlays($code),
                'calcLotteries' => array_values(array_map(
                    static fn($k, $v): array => ['code' => (string)$k, 'name' => (string)($v['name'] ?? '')],
                    array_keys(ToolCatalogService::LOTTERIES), array_values(ToolCatalogService::LOTTERIES)
                )),
                'calcPeriods' => array_map(static fn(array $d): array => [
                    'issue' => (string)($d['issue'] ?? ''), 'nums' => $d['nums'] ?? [],
                ], ToolAnalysisService::draws($code, 12)),
                // 跟随分析：选号控件契约 + 自定义起止期下拉数据（仅 follow 工具读取）
                'followCfg' => ToolCatalogService::followConfig($code),
                'followIssues' => $tool === 'follow'
                    ? array_map(static fn(array $d): string => (string)($d['issue'] ?? ''), ToolAnalysisService::draws($code, 300))
                    : [],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG),
        ];
        return $this->render('tools/workbench', array_merge(
            $this->seo($toolCfg['name'] . '-' . $name . '工具', $name . $toolCfg['name'] . ',彩票工具', $toolCfg['desc']),
            [
                'headerMode' => 'tool',
                'activeNav'  => self::navCode($code),
                'breadcrumb' => ['首页', $name . '工具', $toolCfg['name']],
                'lottery'    => $cfg,
                'lotteryCode'=> $code,
                'tool'       => $toolCfg,
                'toolCode'   => $tool,
                'extraCss'   => ['/static/front/css/tool-lab.css?v=20261123g'],
                'extraJs'    => ['/static/front/js/tool-lab.js?v=20261123g'],
            ] + $input
        ));
    }

    /** 兼容旧工具（试机号等） */
    private function legacyDetail(string $code, string $tool, string $name): Response
    {
        // 2026-11-23：试机号已统一收敛到开奖公告板块（频道页/开奖公告页已有同款内容），
        // 工具板块不再承载该入口。历史链接 /tools/{code}/sjh 永久重定向到对应频道页，
        // 避免老书签/外链 404，同时保证全站试机号只保留一个权威出口。
        if ($tool === 'sjh') {
            $cfg = LotteryService::machineConfig($code);
            $target = !empty($cfg['trial'])
                ? UrlService::machine($code, 'trial')
                : UrlService::lotteryList($code);
            return redirect($target, 301);
        }
        $config  = ToolService::tool($code, $tool);
        return $this->render('tools/detail', array_merge(
            $this->seo($config['name'] . '-' . $name . '工具'),
            [
                'headerMode' => 'tool',
                'activeNav'  => self::navCode($code),
                'breadcrumb' => ['首页', $name, '工具', $config['name']],
                'lottery'    => SiteService::lottery($code),
                'tool'       => $config,
                'tabs'       => ToolService::tabs($code),
                'topNav'     => ToolService::topNav($code),
                'toolCode'   => $code,
                'toolTip'    => $config['description'] ?? '',
            ]
        ));
    }

    /** 统一 JSON 接口：/tools-api/{action} */
    public function api(string $action = ''): Response
    {
        $data = $this->request->param();
        $code = (string)($data['code'] ?? '3d');
        $tool = $this->toolOfAction($action);
        $data['code'] = $code;
        if ($tool !== '') {
            $data['tool'] = $tool;
        }

        // 【数组参数归一化】保证所有数组型字段契约稳定：
        // 空串/空值 => []；标量数字 => [数字]；号码串（01,05 / 01 05）按分隔符拆成数组。
        // 2026-11-23：前端已移除 jQuery traditional=true（它会把 numbers[] 降成标量），
        // 这里仍保留兜底，避免旧缓存脚本或手工请求把「已选多个号码」压成 1 个而误报。
        foreach (['positions', 'conditions', 'numbers', 'open', 'head', 'tail', 'fore', 'back'] as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $v = $data[$field];
            if ($v === null || $v === '') {
                $data[$field] = [];
            } elseif (!is_array($v)) {
                $text = trim((string)$v);
                if (in_array($field, ['numbers', 'open', 'head', 'tail'], true)
                    && preg_match('/[\s,，、]/u', $text)) {
                    $data[$field] = preg_split('/[\s,，、]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
                } else {
                    $data[$field] = [$v];
                }
            }
        }

        $scene = $this->sceneOfAction($action);
        if ($scene !== '') {
            $validate = new ToolValidate();
            if (!$validate->scene($scene)->check($data)) {
                return $this->json(['ok' => false, 'msg' => $validate->getError()], 422);
            }
        }

        try {
            return $this->json($this->dispatch($action, $code, $data));
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'msg' => '计算失败：' . $e->getMessage()], 500);
        }
    }

    private function toolOfAction(string $action): string
    {
        return [
            'filter' => 'filter', 'calculate' => 'calculate', 'random' => 'mock-select',
            'ac' => 'ac-calculate', 'follow' => 'follow', 'followDetail' => 'follow', 'headTail' => 'top-end',
            'historySame' => 'history-same', 'historyAward' => 'history-award',
            'noYet' => 'no-yet-search', 'omits' => 'follow',
        ][$action] ?? '';
    }

    private function sceneOfAction(string $action): string
    {
        return [
            'filter' => 'filter', 'calculate' => 'calculate', 'random' => 'random',
            'ac' => 'ac', 'follow' => 'follow', 'followDetail' => 'followDetail', 'headTail' => 'headTail',
            'historySame' => 'historySame', 'historyAward' => 'historyAward',
            'noYet' => 'noYet', 'omits' => 'omits',
        ][$action] ?? '';
    }

    private function dispatch(string $action, string $code, array $data): array
    {
        $periods = (int)($data['periods'] ?? 100);
        $last = [];
        $draws = ToolAnalysisService::draws($code, 1);
        if ($draws) {
            $last = $draws[0]['nums'] ?? [];
        }
        switch ($action) {
            case 'filter':
                $isDigit = ToolCatalogService::isDigit($code);
                $conditions = (array)($data['conditions'] ?? []);
                $result = $isDigit
                    ? ToolAlgorithmService::filterDigit(array_merge($data, ['last' => $last, 'digits' => 3]))
                    : ToolAlgorithmService::filterBall(array_merge($data, ['last' => $last]));
                return ['ok' => true] + $result;

            case 'calculate':
                // 对标站模式：按投注个数/命中个数做组合兑奖（前端 mode=combo）
                if (($data['mode'] ?? '') === 'combo') {
                    return ToolAlgorithmService::calculateCombo($code, $data);
                }
                // 开奖号码可由前端显式传入；未传时按彩种取最新一期开奖号作为兑奖依据
                if (empty($data['open']) && $last) {
                    $data['open'] = $last;
                }
                if (ToolCatalogService::isDigit($code)) {
                    // 位选：开奖号取前 N 位，保证与投注位数一致
                    $digits = (int)(ToolCatalogService::lottery($code)['digits'] ?? 3);
                    $data['open'] = array_slice(array_map('intval', (array)($data['open'] ?? [])), 0, $digits);
                    return ToolAlgorithmService::calculateDigit($code, $data);
                }
                return ToolAlgorithmService::calculate($code, $data);

            case 'random':
                return ['ok' => true, 'list' => ToolAlgorithmService::random($code, (int)($data['count'] ?? 1))];

            case 'ac':
                // 兼容数组（numbers[]=1&numbers[]=5）与逗号/空格串（numbers=01,05）：
                // 旧版对字符串直接 (array) 转换只会取到第一个整数，导致已选多号仍提示至少 2 个。
                $raw  = $data['numbers'] ?? [];
                if (!is_array($raw)) {
                    $raw = preg_split('/[\s,，、]+/u', trim((string)$raw), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                }
                $nums = array_values(array_unique(array_filter(
                    array_map('intval', $raw),
                    static fn(int $v): bool => $v > 0
                )));
                if (count($nums) < 2) {
                    return ['ok' => false, 'msg' => '请至少选择 2 个号码'];
                }
                return [
                    'ok' => true, 'numbers' => $nums, 'count' => count($nums),
                    'ac' => ToolAlgorithmService::acValue($nums),
                    'diffs' => ToolAlgorithmService::acDiffs($nums),
                ];

            case 'follow':
                return ['ok' => true] + ToolAnalysisService::follow($code, $data);

            case 'followDetail':
                return ToolAnalysisService::followDetail($code, $data);

            case 'headTail':
                return ToolAnalysisService::headTail(
                    $code, $periods,
                    (array)($data['head'] ?? []), (array)($data['tail'] ?? []),
                    (string)($data['from'] ?? ''), (string)($data['to'] ?? '')
                );

            case 'historySame':
                return ToolAnalysisService::historySame(
                    $code, (int)($data['month'] ?? 0), (int)($data['day'] ?? 0),
                    (int)($data['years'] ?? 10), (string)($data['period'] ?? '')
                );

            case 'historyAward':
                return ToolAnalysisService::historyAward($code, (array)($data['numbers'] ?? []), $periods);

            case 'noYet':
                return ['ok' => true] + ToolAnalysisService::noYet(
                    $code, $periods, (string)($data['digits'] ?? '1'),
                    (string)($data['from'] ?? ''), (string)($data['to'] ?? '')
                );

            case 'omits':
                return ['ok' => true] + ToolAnalysisService::omits($code, $periods);

            default:
                return ['ok' => false, 'msg' => '不支持的工具操作'];
        }
    }
}
