<?php
// +----------------------------------------------------------------------
// | 福多多内容站（app\front）原生 Think Template 前台路由
// | 1:1 复刻 https://www.3d345.com/ 的 URL 形态
// | 本文件同时被：
// |   1) 多应用绑定 front 时由 think-multi-app 从 app/front/route/ 加载
// |   2) 根级伪静态（/3d.html 等）未被识别为应用时由根 route/front.php 引入
// +----------------------------------------------------------------------

use think\facade\Route;
use app\front\middleware\DeviceDetect;
use app\front\middleware\SiteInit;
use think\middleware\SessionInit;

$F = '\\app\\front\\controller\\';

Route::group(function () use ($F) {

    // ---------- 独立移动端站点（/m）----------
    // 必须放在下方 :lottery 通配规则之前，否则 /m 会被频道页路由吞掉。
    // 移动端使用 mobile/ 独立布局与 fd-mobile.css，与 PC 站代码结构分离。
    // 尾斜杠兼容：RuleItem::setRule() 会把 group 内的 Route::get('/') 编译为规则 "m"，
    // 无法命中 /m/（pathinfo "m/"）。必须在 group 之前注册精确的 "m/" 规则，
    // 并强制完全匹配，避免它吞掉 /m/lotteries 等子路由。
    Route::get('m/', $F . 'Mobile@index')->completeMatch();
    Route::group('m', function () use ($F) {
        Route::get('/', $F . 'Mobile@index');
        Route::get('index', $F . 'Mobile@index');
        Route::get('index.html', $F . 'Mobile@index');
        Route::get('about', $F . 'Mobile@about');
        Route::get('about.html', $F . 'Mobile@about');
        Route::get('lotteries', $F . 'Mobile@lotteries');
        Route::get('lotteries/:code/detail', $F . 'Mobile@lotteryDetail')->pattern(['code' => '[a-z0-9-]+']);
        // 开机号 / 试机号独立子板块（与 PC 站同步），必须放在 :code 通配之前
        Route::get('lotteries/:code/kaiji', $F . 'Mobile@kaiji')->pattern(['code' => '[a-z0-9-]+']);
        Route::get('lotteries/:code/trial', $F . 'Mobile@trial')->pattern(['code' => '[a-z0-9-]+']);
        Route::get('lotteries/:code', $F . 'Mobile@lotteryLists')->pattern(['code' => '[a-z0-9-]+']);
        Route::get('search', $F . 'Mobile@search');
        // 2026-11-26 底部导航独立页：全彩种走势 / 工具总览（必须放在 :code 规则之前）
        Route::get('zoushi', $F . 'Mobile@trendOverview');
        Route::get('tools', $F . 'Mobile@toolsOverview');
        // PC 走势图深链在移动设备上由 DeviceDetect 跳转到 /m/zoushi-chart/*，别名回同一视图
        Route::get('zoushi-chart/:code/:chart', $F . 'Mobile@trendChart')->pattern(['code' => '[a-z0-9-]+', 'chart' => '[a-z0-9-]+']);
        Route::get('zoushi/:code/:chart', $F . 'Mobile@trendChart')->pattern(['code' => '[a-z0-9-]+', 'chart' => '[a-z0-9-]+']);
        Route::get('zoushi/:code', $F . 'Mobile@trend')->pattern(['code' => '[a-z0-9-]+']);
        Route::get('tools/:code/:tool', $F . 'Mobile@toolDetail')->pattern(['code' => '[a-z0-9-]+', 'tool' => '[a-z0-9-]+']);
        Route::get('tools/:code', $F . 'Mobile@tools')->pattern(['code' => '[a-z0-9-]+']);
        Route::get(':cat/:id.html', $F . 'Mobile@article')->pattern(['cat' => '[a-z0-9-]+', 'id' => '\d+']);
        Route::get(':lottery/:cat.html', $F . 'Mobile@lists')->pattern(['lottery' => '[a-z0-9-]+', 'cat' => '[a-z0-9-]+']);
        Route::get(':lottery.html', $F . 'Mobile@channel')->pattern(['lottery' => '[a-z0-9-]+']);
        Route::get(':lottery', $F . 'Mobile@channel')->pattern(['lottery' => '[a-z0-9-]*[a-z][a-z0-9-]*']);
        Route::miss($F . 'Mobile@notFound');
    })->option(['complete_match' => true]);

    // ---------- 首页 / 站点级 ----------
    Route::get('/', $F . 'Index@index');
    Route::get('index.html', $F . 'Index@index');
    Route::get('sitemap.xml', $F . 'Index@sitemap');
    Route::get('robots.txt', $F . 'Index@robots');
    Route::get('about.html', $F . 'Page@about');

    // ---------- 搜索 ----------
    Route::get('app/news/search', $F . 'Search@index');
    Route::get('search', $F . 'Search@index');
    Route::get('search.html', $F . 'Search@index');
    Route::get('api/news/search-suggest', $F . 'Api@searchSuggest');

    // ---------- 达人入驻相关路由已下线（2026-11-18）----------
    // 原 /app/news/expert/* 六条路由（登录/注册/申请/退出）已移除，
    // 对应后台审核菜单同时下线；相关数据表保留以避免不可逆删除。

    // ---------- 前台 JSON 接口 ----------
    Route::any('api/news/article-views/:id', $F . 'Api@views')->pattern(['id' => '\d+']);
    Route::get('api/tools/sjh', $F . 'Api@toolsSjh');
    Route::get('api/lotteries/:code', $F . 'Api@lottery')->pattern(['code' => '[a-z0-9-]+']);

    // ---------- 开奖公告 ----------
    Route::get('lotteries', $F . 'Lottery@index');
    Route::get('lotteries/:code/detail', $F . 'Lottery@detail')->pattern(['code' => '[a-z0-9-]+']);
    // 开机号 / 试机号独立子板块（与开奖结果同级），必须放在 :code 通配之前
    Route::get('lotteries/:code/kaiji', $F . 'Lottery@kaiji')->pattern(['code' => '[a-z0-9-]+']);
    Route::get('lotteries/:code/trial', $F . 'Lottery@trial')->pattern(['code' => '[a-z0-9-]+']);
    Route::get('lotteries/:code', $F . 'Lottery@lists')->pattern(['code' => '[a-z0-9-]+']);

    // ---------- 走势图 ----------
    // 2026-11-26：全彩种走势总览独立页（必须放在 zoushi/:code 之前）
    Route::get('zoushi', $F . 'Trend@overview');
    // 注意：/api/* 会被 think-multi-app 识别为 api 应用，
    //       走势图数据接口注册在 app/api/route/front_api.php。
    Route::get('zoushi/:code', $F . 'Trend@index')->pattern(['code' => '[a-z0-9-]+']);
    Route::get('zoushi-chart/:code/:chart', $F . 'Trend@chart')->pattern(['code' => '[a-z0-9-]+', 'chart' => '[a-z0-9-]+']);
    Route::get('kaijiang/chart-m/:file', $F . 'Trend@chartLegacy')->pattern(['file' => '[a-z0-9._-]+']);

    // ---------- 工具 ----------
    // 2026-11-26：全彩种工具总览独立页（必须放在 tools/:code 之前）
    Route::get('tools', $F . 'Tools@overview');
    // 注意：/api/* 会被 think-multi-app 识别为 api 应用，故工具 JSON 接口
    // 统一挂在 /tools-api/* 下，避免被应用分流。
    Route::any('tools-api/:action', $F . 'Tools@api')->pattern(['action' => '[a-zA-Z]+']);
    Route::get('tools/:code', $F . 'Tools@index')->pattern(['code' => '[a-z0-9-]+']);
    Route::get('tools/:code/:tool', $F . 'Tools@detail')->pattern(['code' => '[a-z0-9-]+', 'tool' => '[a-z0-9-]+']);

    // ---------- 标签 / 聚合 ----------
    Route::get('tag/:code.html', $F . 'Page@tag')->pattern(['code' => '[a-z0-9-]+']);

    // ---------- 频道 / 栏目 / 文章（顺序：具体 -> 通配） ----------
    // 文章：/{栏目代码}/{数字ID}.html
    Route::get(':cat/:id.html', $F . 'Article@index')
        ->pattern(['cat' => '[a-z0-9-]+', 'id' => '\d+']);
    // 三级栏目：/{彩种}/{栏目}/{子栏目ID}.html
    Route::get(':lottery/:cat/:child.html', $F . 'Category@child')
        ->pattern(['lottery' => '[a-z0-9-]+', 'cat' => '[a-z0-9-]+', 'child' => '[a-z0-9-]+']);
    // 二级栏目：/{彩种}/{栏目}.html
    Route::get(':lottery/:cat.html', $F . 'Category@lists')
        ->pattern(['lottery' => '[a-z0-9-]+', 'cat' => '[a-z0-9-]+']);
    // 频道页：/{彩种}.html
    Route::get(':lottery.html', $F . 'Category@channel')
        ->pattern(['lottery' => '[a-z0-9-]+']);

    // ---------- 伪静态后缀兼容（关键） ----------
    // config/route.php 的 url_html_suffix=html 会把 /3d.html 解析成 pathinfo=3d，
    // 因此每条 .html 规则都必须再注册一份「无后缀」等价规则，否则频道/栏目/文章页全部 404。
    // 顺序必须保持「具体 -> 通配」，且与上方 .html 规则一致。
    Route::get('index', $F . 'Index@index');
    Route::get('about', $F . 'Page@about');
    Route::get('tag/:code', $F . 'Page@tag')->pattern(['code' => '[a-z0-9-]+']);
    // 文章：/{栏目代码}/{数字ID}
    Route::get(':cat/:id', $F . 'Article@index')
        ->pattern(['cat' => '[a-z0-9-]+', 'id' => '\d+']);
    // 三级栏目：/{彩种}/{栏目}/{子栏目}
    Route::get(':lottery/:cat/:child', $F . 'Category@child')
        ->pattern(['lottery' => '[a-z0-9-]+', 'cat' => '[a-z0-9-]+', 'child' => '[a-z0-9-]+']);
    // 二级栏目：/{彩种}/{栏目}
    Route::get(':lottery/:cat', $F . 'Category@lists')
        ->pattern(['lottery' => '[a-z0-9-]+', 'cat' => '[a-z0-9-]+']);
    // 频道页：/{彩种}（3d 以数字开头，故允许数字；但必须含字母，避免吞掉 /404 等纯数字路径）
    Route::get(':lottery', $F . 'Category@channel')
        ->pattern(['lottery' => '[a-z0-9-]*[a-z][a-z0-9-]*']);

    // ---------- 404 ----------
    Route::miss($F . 'Error@index');

})->middleware([
    SessionInit::class,
    DeviceDetect::class,
    SiteInit::class,
])->option(['complete_match' => true]);
