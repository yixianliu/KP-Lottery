<?php
// +----------------------------------------------------------------------
// | FilmCms API 独立入口
// +----------------------------------------------------------------------
// | 背景（本次事故根因）：
// |   public/.htaccess 与 public/nginx.htaccess 原先只有两条重写规则：
// |     /admin/* → admin.php          （后台）
// |     其余全部 → front.php          （前台）
// |   而 /api/*（点选验证码 /api/common/clickCaptcha、/api/common/captcha、
// |   刷新 token、登录注册等）属于 app/api 应用，被一并重写进了 front.php，
// |   front.php 又显式 $http->name('front') 绑定前台应用，于是请求落到
// |   app\front\controller\Error->common()，报「方法不存在」。
// |   / 能正常访问正是因为首页确实属于 front 应用，掩盖了这条路径的错误。
// |
// | 与 front.php / admin.php 同款约定：显式 $http->name('api') 绑定 api 应用，
// | 不依赖 think-multi-app 对 $_SERVER['SCRIPT_FILENAME'] 的文件名猜测
// | （该值在 php -S router 模式下不可靠，会误绑到 default_app=front）。
// +----------------------------------------------------------------------

namespace think;

ini_set('display_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/../vendor/autoload.php';

$http = (new App())->http;

// 显式绑定 api 应用（幂等）
$http->name('api');

$response = $http->run();

$response->send();

$http->end($response);
