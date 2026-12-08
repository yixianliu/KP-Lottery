<?php
// +----------------------------------------------------------------------
// | 参考站前台 JSON 接口桥接
// | /api/* 会被 think-multi-app 识别为 api 应用，无法命中 app/front/route/front.php。
// | 此处按应用内 pathinfo（已去掉首段 /api）转发到 \app\front\controller\Api，
// | 保持 1:1 的 URL 形态，且不改变 api 应用其余会员中心接口的默认解析。
// +----------------------------------------------------------------------

use think\facade\Route;
use app\front\middleware\SiteInit;
use app\front\middleware\TrendCache;

$F = '\\app\\front\\controller\\Api@';
$T = '\\app\\front\\controller\\Trend@';

Route::group(function () use ($F, $T) {
    // 文章浏览量上报（参考站使用 POST，此处兼容任意方法）
    Route::any('news/article-views/:id', $F . 'views')->pattern(['id' => '\d+']);
    // 搜索联想
    Route::get('news/search-suggest', $F . 'searchSuggest');
    // 试机号工具数据
    Route::get('tools/sjh', $F . 'toolsSjh');
    // 开机号 / 试机号模块数据（频道页两个模块共用）
    Route::get('tools/machine', $F . 'toolsMachine');
    // 彩种最新开奖
    Route::get('lotteries/:code', $F . 'lottery')->pattern(['code' => '[a-z0-9-]+']);
    // 走势图数据接口（响应缓存 + 限流）
    // chart   图表模型（与页面 SSR 同源，支持 scope=delta 增量同步）
    // latest  最新一期摘要（前端自动同步轮询）
    // compare 多窗口对比（不同期数下的冷热 / 遗漏口径）
    // history 历史回溯（按期号区间取历史走势）
    Route::group(function () use ($T) {
        Route::get('trend/chart', $T . 'chartData');
        Route::get('trend/chart/:code/:chart', $T . 'chartData')
            ->pattern(['code' => '[a-z0-9-]+', 'chart' => '[a-z0-9-]+']);
        Route::get('trend/latest', $T . 'latest');
        Route::get('trend/latest/:code', $T . 'latest')->pattern(['code' => '[a-z0-9-]+']);
        Route::get('trend/compare', $T . 'compare');
        Route::get('trend/history', $T . 'history');
    })->middleware(TrendCache::class);
})->middleware(SiteInit::class);
