<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\ContentService;
use app\front\service\LotteryService;
use app\front\service\SiteService;
use app\front\service\UrlService;
use think\Response;

class Lottery extends Base
{
    /** 开奖公告首页 /lotteries */
    public function index(): Response
    {
        // 开奖公告首页无单一彩种，栏目板块以默认彩种 3d 为基准生成，
        // 供顶部 fd-tagsbar 渲染「开奖结果 / 开机号 / 试机号 / 走势图 / 工具」切换入口。
        $default = SiteService::lottery('3d');
        return $this->render('lottery/index', array_merge(
            $this->seo('彩票开奖结果,最新开奖号码查询,福彩|体彩开奖公告', '', '', '/lotteries'),
            [
                'headerMode'    => 'plain',
                'activeNav'     => 'lotteries',
                'breadcrumb'    => ['首页', '开奖公告'],
                'boardTags'     => ContentService::subnav((int)($default['id'] ?? 0), '3d', '', 'lottery'),
                'boardTagLabel' => '栏目',
                'cards'         => LotteryService::indexCards(),
            ]
        ));
    }

    /** 某彩种开奖历史 /lotteries/{code} */
    public function lists(string $code = '3d'): Response
    {
        $lottery = SiteService::lottery($code);
        $history = LotteryService::history((int)$lottery['id'], $this->pageNo(), $code);
        $latest  = LotteryService::latest((int)$lottery['id']);
        $latestBalls = $latest ? LotteryService::balls($latest, $code) : [];
        return $this->render('lottery/list', array_merge(
            $this->seo($lottery['name'] . '开奖结果查询-历史开奖号码', '', '', UrlService::lotteryList($code)),
            [
                'headerMode'    => 'plain',
                'activeNav'     => 'lotteries',
                'breadcrumb'    => ['首页', '开奖公告', $lottery['name']],
                'boardTags'     => ContentService::subnav((int)$lottery['id'], $code, '', 'lottery'),
                'boardTagLabel' => '栏目',
                'lottery'       => $lottery,
                'latest'        => $latest,
                'latestBalls'   => $latestBalls,
                'history'    => $history['list'],
                'total'      => $history['total'],
                'page'       => $history['page'],
                'pages'      => $history['pages'],
                'baseUrl'    => UrlService::lotteryList($code),
            ]
        ));
    }

    /**
     * 开机号 / 试机号独立子板块（与开奖结果同级）
     * /lotteries/{code}/kaiji 与 /lotteries/{code}/trial
     */
    public function machine(string $code = '3d', string $type = 'kaiji'): Response
    {
        $code   = strtolower(trim($code));
        $type   = $type === 'trial' ? 'trial' : 'kaiji';
        $cfg    = LotteryService::machineConfig($code);
        if (!$cfg || empty($cfg[$type])) {
            return $this->notFound('该彩种暂无' . ($type === 'trial' ? '试机号' : '开机号') . '板块');
        }
        $lottery = SiteService::lottery($code);
        $data    = LotteryService::machineData($code, 30, $type);
        $first   = $data['list'][0] ?? [];
        $source  = ($type === 'trial' ? ($first['trial'] ?? '') : ($first['kaiji'] ?? ''));
        $first['current_digits'] = $data['is_digit']
            ? str_split((string)$source)
            : (array)($first['kaiji_balls'] ?? []);
        $name    = $type === 'trial' ? '试机号' : '开机号';
        return $this->render('lottery/machine', array_merge(
            $this->seo(
                $lottery['name'] . $name . '查询-' . $name . '历史列表',
                $lottery['name'] . $name . ',' . $name . '走势',
                $lottery['name'] . $name . '栏目：提供最新一期' . $name . '及最近 30 期历史数据，与开奖号对照参考。',
                UrlService::machine($code, $type)
            ),
            [
                'headerMode'  => 'plain',
                'activeNav'   => 'lotteries',
                'breadcrumb'  => ['首页', '开奖公告', $lottery['name'], $name],
                'lottery'     => $lottery,
                'machineType' => $type,
                'machineName' => $name,
                'machine'     => $data,
                'machineFirst' => $first,
                'machineLink' => [
                    'list'  => UrlService::lotteryList($code),
                    'kaiji' => UrlService::machine($code, 'kaiji'),
                    'trial' => UrlService::machine($code, 'trial'),
                ],
                'boardTags'   => ContentService::subnav((int)$lottery['id'], $code, '', $type),
                'extraCss'    => [SiteService::staticRoot() . '/css/fd-machine.css?v=20261124a'],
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

    /** 最近一期开奖详情 /lotteries/{code}/detail */
    public function detail(string $code = '3d'): Response
    {
        $lottery = SiteService::lottery($code);
        $detail  = LotteryService::detail((int)$lottery['id'], $code);
        return $this->render('lottery/detail', array_merge(
            $this->seo($lottery['name'] . '最新开奖详情', '', '', UrlService::lotteryDetail($code)),
            [
                'headerMode'    => 'plain',
                'activeNav'     => 'lotteries',
                'breadcrumb'    => ['首页', '开奖公告', $lottery['name'], '开奖详情'],
                'boardTags'     => ContentService::subnav((int)$lottery['id'], $code, '', 'lottery'),
                'boardTagLabel' => '栏目',
                'lottery'       => $lottery,
                'draw'          => $detail['draw'],
                'balls'         => $detail['balls'],
                'history'       => $detail['history']['list'],
            ]
        ));
    }
}
