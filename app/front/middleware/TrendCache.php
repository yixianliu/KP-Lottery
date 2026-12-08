<?php
declare(strict_types=1);

namespace app\front\middleware;

use Closure;
use think\facade\Cache;
use think\facade\Log;
use think\Request;
use think\Response;

/**
 * 走势图数据接口缓存与限流中间件
 *
 * - 响应缓存：GET 走势接口的 JSON 响应按 URL 缓存 30 秒，
 *   开奖数据为「按期号切换缓存键」的设计，故缓存命中与开奖更新互不冲突。
 * - 限流：同一 IP 每分钟最多 RATE_LIMIT 次走势接口请求，超限返回 429。
 * - 命中标记：响应头 X-Trend-Cache = HIT / MISS，便于压测与监控。
 */
class TrendCache
{
    /** 响应缓存秒数 */
    public const TTL = 30;

    /**
     * 单 IP 每分钟最大请求数
     *
     * 与全局节流策略（config/throttle.php 的 120/m）保持一致，
     * 走势接口本身已是轻量 JSON，此处为纵深防御的二次保护。
     */
    public const RATE_LIMIT = 120;

    /** 限流窗口（秒） */
    public const RATE_WINDOW = 60;

    public function handle(Request $request, Closure $next): Response
    {
        if (!$this->shouldHandle($request)) {
            return $next($request);
        }

        if (!$this->passRateLimit($request)) {
            return json(['code' => 0, 'msg' => '请求过于频繁，请稍后再试', 'data' => null], 429)
                ->header(['Retry-After' => (string)self::RATE_WINDOW]);
        }

        $key = $this->cacheKey($request);

        if ($request->isGet()) {
            try {
                $hit = Cache::get($key);
                if (is_string($hit) && $hit !== '') {
                    return response($hit, 200)
                        ->contentType('application/json; charset=utf-8')
                        ->header(['X-Trend-Cache' => 'HIT']);
                }
            } catch (\Throwable $e) {
                Log::warning('[trend] 读取接口缓存失败：' . $e->getMessage());
            }
        }

        /** @var Response $response */
        $response = $next($request);

        if ($request->isGet() && $response->getCode() === 200) {
            try {
                $body = $response->getContent();
                if (is_string($body) && $body !== '') {
                    Cache::set($key, $body, self::TTL);
                }
            } catch (\Throwable $e) {
                Log::warning('[trend] 写入接口缓存失败：' . $e->getMessage());
            }
        }

        return $response->header(['X-Trend-Cache' => 'MISS']);
    }

    /** 仅处理走势图数据接口 */
    private function shouldHandle(Request $request): bool
    {
        $path = ltrim((string)$request->pathinfo(), '/');
        return str_starts_with($path, 'trend/');
    }

    /** 缓存键：方法 + 路径 + 查询串 */
    private function cacheKey(Request $request): string
    {
        return 'fd:trend:api:' . md5($request->method() . '|' . $request->pathinfo() . '|' . $request->url(true));
    }

    /** 简易滑动窗口限流 */
    private function passRateLimit(Request $request): bool
    {
        $ip  = (string)$request->ip();
        $key = 'fd:trend:rl:' . md5($ip) . ':' . (int)floor(time() / self::RATE_WINDOW);
        try {
            $count = (int)Cache::get($key);
            if ($count >= self::RATE_LIMIT) {
                return false;
            }
            Cache::set($key, $count + 1, self::RATE_WINDOW);
        } catch (\Throwable $e) {
            // 缓存异常时不阻断业务，仅放弃限流
            Log::warning('[trend] 限流计数异常：' . $e->getMessage());
        }
        return true;
    }
}
