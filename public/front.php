<?php
// +----------------------------------------------------------------------
// | FilmCms 前台独立入口
// +----------------------------------------------------------------------
// | 说明：public/index.php 对「无 server 参数」的请求会 302 到后台 SPA
// |       (/index.html)，导致搜狗蜘蛛完全抓不到前台。前台必须使用本入口。
// +----------------------------------------------------------------------
// | 绑定方式：不依赖 think-multi-app 对 $_SERVER['SCRIPT_FILENAME'] 的文件名
// |       猜测（该值在 php -S router 模式下不可靠，会误绑到 default_app=api）。
// |       此处显式 http->name('front')，保证任何部署形态下都绑定 front 应用。
// +----------------------------------------------------------------------

namespace think;

ini_set('display_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/../vendor/autoload.php';

// 开发服务器（php -S）静态资源兜底：生产由 nginx 直接服务静态文件，
// 但 cli-server 模式下必须在此补位，否则 css/js/图片等全部 404。
// 仅在 cli-server SAPI 下生效，绝不影响生产部署。
if (PHP_SAPI === 'cli-server') {
    $uri  = (string)($_SERVER['REQUEST_URI'] ?? '/');
    $path = parse_url($uri, PHP_URL_PATH) ?: '/';
    // sitemap/robots 由动态路由（Sitemap 控制器）从 DB 实时生成，
    // 必须排除静态兜底，防止陈旧静态文件遮蔽动态输出（A13 回归点）。
    $isDynamic = (bool)preg_match('#^/(sitemap(-[0-9]+)?\.xml|robots\.txt)$#', $path);
    if (!$isDynamic && $path !== '/' && strpos($path, '/') === 0) {
        $file = __DIR__ . $path;
        $real = realpath($file);
        $base = realpath(__DIR__);
        if ($real !== false && is_file($real) && $base !== false && strpos($real, $base) === 0) {
            return false; // 交还给内置服务器直接输出静态文件
        }
    }
}

$http = (new App())->http;

// 显式绑定 front 应用（幂等；domain_bind / 入口文件名机制作为兜底）
$http->name('front');

$response = $http->run();

$response->send();

$http->end($response);
