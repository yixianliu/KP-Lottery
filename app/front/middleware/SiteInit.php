<?php
declare(strict_types=1);

namespace app\front\middleware;

use Closure;
use think\Request;
use think\Response;
use think\facade\Db;
use app\front\service\SiteService;

/**
 * 前台站点级中间件
 * - 站点开关校验（后台「站点配置」可一键关闭前台）
 * - 安全响应头
 * - 注入请求上下文（客户端 IP / UA 供访问日志、搜索日志使用）
 */
class SiteInit
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->fdClientIp = $request->ip();
        $request->fdUserAgent = mb_substr((string)$request->header('user-agent', ''), 0, 250);

        if (!$this->siteEnabled()) {
            return response(
                '<!DOCTYPE html><html><head><meta charset="utf-8"><title>站点维护中</title></head>'
                . '<body style="font:16px/1.8 Microsoft YaHei;text-align:center;padding:80px;color:#666">站点维护中，请稍后访问。</body></html>',
                503
            )->contentType('text/html; charset=utf-8');
        }

        /** @var Response $response */
        $response = $next($request);

        // 开奖结果自动采集：零配置懒调度。仅在正常 HTML 页面渲染完成后触发，
        // 内部有总开关、flock 互斥、独立节流、单请求预算与超时；异常只记日志不影响前台响应。
        if ($this->shouldLazyTick($request, $response)) {
            try {
                \app\admin\service\fd\CollectService::lazyTick();
            } catch (\Throwable $e) {
                // 采集是旁路能力，失败必须可观测但绝不中断页面
                \think\facade\Log::warning('[fd.collect] 前台懒调度异常：' . $e->getMessage());
            }
        }

        return $response->header([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => 'SAMEORIGIN',
            'Referrer-Policy'        => 'no-referrer-when-downgrade',
        ]);
    }

    /** 只对前台正常 HTML 页面做懒调度：接口 / 静态资源 / 错误页 / 后台一律不触发 */
    private function shouldLazyTick(Request $request, Response $response): bool
    {
        if ($response->getCode() !== 200) {
            return false;
        }
        $type = $response->getHeader('Content-Type');
        $type = strtolower(is_array($type) ? implode(' ', $type) : (string)$type);
        if ($type !== '' && !str_contains($type, 'text/html')) {
            return false;
        }
        $path = ltrim((string)$request->pathinfo(), '/');
        return !preg_match('#^(api|admin|static|uploads)/#i', $path);
    }

    private function siteEnabled(): bool
    {
        try {
            if (!SiteService::tableExists('fd_setting')) {
                return true;
            }
            $value = Db::name('fd_setting')->where('name', 'site_enabled')->value('value');
            return $value === null || $value === '' || $value === '1';
        } catch (\Throwable) {
            // 未安装时不能因为配置表缺失而让整站 503
            return true;
        }
    }
}
