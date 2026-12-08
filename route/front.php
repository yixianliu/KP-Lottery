<?php
// +----------------------------------------------------------------------
// | 根级伪静态路由（未被 think-multi-app 识别为应用的 URL，如 /3d.html、
// | /lotteries、/app/news/search 等）统一交给 front 应用的路由表处理。
// | /admin、/api 等真实应用目录仍由多应用机制原样分发，不受影响。
// +----------------------------------------------------------------------

return require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR
    . 'front' . DIRECTORY_SEPARATOR . 'route' . DIRECTORY_SEPARATOR . 'front.php';
