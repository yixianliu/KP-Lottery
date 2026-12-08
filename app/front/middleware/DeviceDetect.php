<?php
declare(strict_types=1);

namespace app\front\middleware;

use Closure;
use think\Request;
use think\Response;

/**
 * 终端识别与站点分流中间件
 *
 * PC 访问 → 直接进入 PC 站（app/front/view 默认骨架 + fd-desktop.css 宽屏层）
 * 移动访问 → 302 到独立移动站 /m/*（mobile/layout 骨架 + fd-mobile.css）
 *
 * 判定顺序：
 *   1) Cookie fd_device_override=pc|mobile 手动切换（最高优先级，防止 User-Agent 误判）
 *   2) User-Agent 关键字（含 iPad，平板同样进入移动站）
 *   3) Cookie fd_vw（由前端写入的视口宽度，<=768 视为移动，呼应响应式断点）
 *
 * 豁免路径：api / tools-api / static / uploads / admin / sitemap.xml / robots.txt，
 * 避免 JSON 接口、静态资源与 SEO 文件被 302 影响。
 */
class DeviceDetect
{
    private const MOBILE_UA = '/(mobile|android|iphone|ipad|ipod|windows\s?phone|blackberry|opera\s?mini|iemobile|harmonyos)/i';
    private const EXEMPT    = '#^/(api|tools-api|static|uploads|admin)(/|$)#i';

    public function handle(Request $request, Closure $next): Response
    {
        // 应用中间件与路由中间件可能同时注册，同一请求只判定一次
        if (!empty($request->fdDeviceDetected)) {
            return $next($request);
        }
        $request->fdDeviceDetected = true;

        $path = '/' . ltrim((string)$request->pathinfo(), '/');
        if (preg_match(self::EXEMPT, $path) || in_array($path, ['/sitemap.xml', '/robots.txt'], true)) {
            return $next($request);
        }

        $isMobilePath = $path === '/m' || str_starts_with($path, '/m/');
        $isMobile     = $this->isMobile($request);

        if ($isMobile && !$isMobilePath) {
            $target = $path === '/' ? '/m/' : '/m' . $path;
            return redirect($target);
        }
        if (!$isMobile && $isMobilePath) {
            $target = $path === '/m' || $path === '/m/' ? '/' : substr($path, 2);
            return redirect($target === '' ? '/' : $target);
        }

        $request->fdIsMobile = $isMobile;
        return $next($request);
    }

    private function isMobile(Request $request): bool
    {
        $override = strtolower((string)$request->cookie('fd_device_override', ''));
        if ($override === 'pc') return false;
        if ($override === 'mobile') return true;

        $ua = (string)$request->header('user-agent', '');
        if ($ua !== '' && preg_match(self::MOBILE_UA, $ua)) {
            return true;
        }

        $viewport = (int)$request->cookie('fd_vw', 0);
        return $viewport > 0 && $viewport <= 768;
    }
}
