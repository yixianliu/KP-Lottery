<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Cache;

/**
 * 采集异常告警（Webhook）
 *
 * 未配置 collect_alert_webhook 时仅写采集日志（零外链、零依赖）；
 * 配置了则 POST JSON，并按「业务+级别+摘要」做 5 分钟去重，防止故障期刷屏。
 */
class CollectAlert
{
    private const DEDUPE_TTL = 300;

    public static function fire(string $level, string $subject, string $message, array $context = []): bool
    {
        if (!CollectConfig::alertOn($level)) {
            return false;
        }
        $webhook = CollectConfig::get('collect_alert_webhook');
        $key     = 'fd_collect_alert_' . md5($subject . '|' . $message);
        try {
            if (Cache::has($key)) {
                return false;
            }
            Cache::set($key, 1, self::DEDUPE_TTL);
        } catch (\Throwable) {
            // 缓存不可用时仍尝试发送一次，不因缓存故障丢失告警
        }
        $payload = json_encode([
            'source'  => '福多多内容站·自动采集',
            'level'   => $level,
            'subject' => $subject,
            'message' => mb_substr($message, 0, 1000),
            'context' => $context,
            'time'    => date('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        try {
            if (function_exists('curl_init')) {
                $ch = curl_init($webhook);
                curl_setopt_array($ch, [
                    CURLOPT_POST           => true,
                    CURLOPT_POSTFIELDS     => $payload,
                    CURLOPT_HTTPHEADER     => ['Content-Type: application/json; charset=utf-8'],
                    CURLOPT_RETURNTRANSFER => true,
                    CURLOPT_TIMEOUT        => 5,
                    CURLOPT_CONNECTTIMEOUT => 2,
                    CURLOPT_SSL_VERIFYPEER => true,
                ]);
                curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                $err  = curl_error($ch);
                curl_close($ch);
                if ($err !== '' || $code >= 400) {
                    throw new \RuntimeException($err !== '' ? $err : 'HTTP ' . $code);
                }
            } else {
                $ctx = stream_context_create(['http' => [
                    'method'  => 'POST', 'header' => "Content-Type: application/json\r\n",
                    'content' => $payload, 'timeout' => 5, 'ignore_errors' => true,
                ]]);
                @file_get_contents($webhook, false, $ctx);
            }
            return true;
        } catch (\Throwable $e) {
            \think\facade\Log::warning('[fd.collect] 告警推送失败：' . $e->getMessage());
            return false;
        }
    }
}
