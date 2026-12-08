<?php
// 前台应用级中间件（仅当 URL 明确进入 /front 应用时加载；
// 根级伪静态 URL 的中间件在 app/front/route/front.php 的路由分组中注册）
return [
    \think\middleware\SessionInit::class,
    \app\front\middleware\DeviceDetect::class,
    \app\front\middleware\SiteInit::class,
    \think\middleware\LoadLangPack::class,
];
