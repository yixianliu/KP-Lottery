<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use app\admin\service\DashboardService;
use think\facade\Cache;

/**
 * 前后台联动缓存服务
 * 后台内容变更后统一调用，保证前台模板与站点上下文即时生效
 */
class SiteCacheService
{
    public static function flush(): int
    {
        // 进程内静态缓存：站点、模板、SEO、页面标识解析均需一并失效
        foreach ([
            \app\front\service\SiteService::class,
            \app\front\service\TemplateService::class,
            \app\front\service\SeoService::class,
            \app\front\service\PageKeyService::class,
        ] as $service) {
            if (class_exists($service) && method_exists($service, 'flush')) {
                $service::flush();
            }
        }
        // 框架缓存标签
        try {
            Cache::tag('fd_site')->clear();
        } catch (\Throwable) {
        }
        // 后台首页核心指标 / 非核心统计分段缓存：内容变更后立即失效
        DashboardService::flushCache();
        // 模板编译缓存（内容变更后需要重新编译，避免旧变量结构）
        $n = 0;
        $dir = dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR
            . 'front' . DIRECTORY_SEPARATOR . 'temp';
        if (is_dir($dir)) {
            foreach (glob($dir . DIRECTORY_SEPARATOR . '*.php') ?: [] as $file) {
                if (@unlink($file)) {
                    $n++;
                }
            }
        }
        return $n;
    }
}
