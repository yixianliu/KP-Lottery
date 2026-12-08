<?php
declare(strict_types=1);

namespace app\admin\middleware;

use Closure;
use think\Request;
use think\Response;
use think\facade\Db;

/**
 * 福多多内容站后台模块守卫中间件
 * 1) 模块级开关（fd_setting.module_enabled）统一拦截所有 fd/* 请求
 * 2) 写操作必须携带管理员 Token（纵深防御，不依赖控制器自身鉴权）
 * 3) 只允许 fd/* 控制器通过 JSON 写接口，其它请求原样放行
 */
class FdGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        // 应用级中间件执行时路由尚未解析，controllerPath 不可用，改用去掉 /admin 根后的 pathinfo。
        // BuildAdmin 后台 URL 形如 /admin/fd.Article/index（控制器层级用点分隔），
        // 因此除 fd/ 外还必须识别 fd. 前缀，否则守卫对整个 fd 模块都不会生效。
        $path = strtolower(trim((string)$request->pathinfo(), '/'));
        $isFd = $path === 'fd'
            || str_starts_with($path, 'fd/')
            || str_starts_with($path, 'fd.');
        if (!$isFd) {
            return $next($request);
        }

        if (!$this->moduleEnabled()) {
            return json([
                'code' => 0, 'msg' => '福多多内容站模块已停用', 'time' => time(), 'data' => null,
            ]);
        }

        // 纵深防御：所有写操作必须携带管理员身份令牌
        if (!$request->isGet() && !function_exists('get_auth_token')) {
            return json(['code' => 0, 'msg' => '鉴权组件不可用', 'time' => time(), 'data' => null], 401);
        }
        if (!$request->isGet() && !get_auth_token()) {
            return json([
                'code' => 0, 'msg' => '请先登录后台', 'time' => time(), 'data' => ['type' => 'need login'],
            ], 302);
        }

        return $next($request)->header(['X-Fd-Module' => 'fd']);
    }

    private function moduleEnabled(): bool
    {
        try {
            $value = Db::name('fd_setting')->where('name', 'module_enabled')->value('value');
            return $value === null || $value === '' || $value === '1';
        } catch (\Throwable) {
            return true;
        }
    }
}
