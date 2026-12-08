<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2019 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------

// [ 应用入口文件 ]
namespace think;

// 七星彩逐页字段 / 快照契约已扩展到全量子版块，单次请求需解码较大的 JSON 契约，
// 默认 128M 会触发 Allowed memory size exhausted（页面 500），此处按前台入口放宽。
\ini_set('memory_limit', '512M');

/*
 * [部署修复 2026-11-10] 前后台入口分流
 *
 * 本项目 config/app.php 的 default_app = front，根路径 `/` 以及 `/3d.html`、
 * `/about.html`、`/lotteries` 等伪静态全部是前台内容站页面，必须交给 ThinkPHP
 * 多应用分发。后台 SPA 已构建为 public/index.html，直接访问 `/index.html#/admin`
 * 即可（Vue Router 为 hash 模式），前端 axios 亦会携带 `server: true` 头，
 * 因此不需要入口文件做自动跳转。
 *
 * 原 BuildAdmin 逻辑在「无 server 参数 + public/index.html 存在」时，会把所有
 * 请求 302 到 /index.html，导致前台全站被劫持到后台 SPA。此处仅保留安装检测，
 * 移除 SPA 重定向；如需回滚见 runtime/deploy_backup_20261110/index.php。
 */
$requestUri = (string)($_SERVER['REQUEST_URI'] ?? '/');
$server = isset($_REQUEST['server']) || isset($_SERVER['HTTP_SERVER'])
    || substr($requestUri, 1, 9) == 'index.php' || $_SERVER['REQUEST_METHOD'] == 'OPTIONS';

if (!$server) {
    // 安装检测：仅在未生成 install.lock 且存在安装向导时跳转，正常站点不命中
    $rootPath = $_SERVER['DOCUMENT_ROOT'] . DIRECTORY_SEPARATOR;
    if (!is_file($rootPath . 'install.lock') && is_file($rootPath . 'install' . DIRECTORY_SEPARATOR . 'index.html')) {
        header("location:" . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR);
        exit();
    }
}

require __DIR__ . '/../vendor/autoload.php';

// 执行HTTP应用并响应
$http = (new App())->http;

$response = $http->run();

$response->send();

$http->end($response);
