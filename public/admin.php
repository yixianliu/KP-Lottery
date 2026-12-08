<?php
// +----------------------------------------------------------------------
// | FilmCms 后台独立入口
// +----------------------------------------------------------------------
// | 说明：显式 http->name('admin') 绑定 admin 应用，不依赖 think-multi-app
// |       对 $_SERVER['SCRIPT_FILENAME'] 的文件名猜测（php -S router 模式下
// |       该值不可靠，会误绑到 default_app=api）。
// +----------------------------------------------------------------------

namespace think;

ini_set('display_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/../vendor/autoload.php';

$http = (new App())->http;

// 显式绑定 admin 应用
$http->name('admin');

$response = $http->run();

$response->send();

$http->end($response);
