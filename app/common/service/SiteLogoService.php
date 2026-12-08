<?php
declare (strict_types = 1);

namespace app\common\service;

use think\facade\Cache;
use think\facade\Db;

/**
 * 站点 Logo 统一服务（前后台共用的唯一读写出口）
 *
 * 配置落在系统配置表 ba_config：
 *  - site_logo        图片地址（前后台共用，保证两端联动）
 *  - site_logo_mode   前台展示模式 image / text（fd_setting.base，由「站点配置」页管理）
 *  - admin_logo_mode 后台顶部展示模式 image / text
 *
 * 缓存：get_sys_config 走 sys_config 缓存 tag；配置模型写操作后自动清该 tag，
 * 因此后台保存后前台下一次请求即刻拿到新值，不存在缓存延迟。
 */
class SiteLogoService
{
    public const MODE_IMAGE = 'image';
    public const MODE_TEXT  = 'text';

    /** fd_setting.group_code=base 中的前台模式键；后台「站点配置」页唯一写入口 */
    public const FRONT_MODE_KEY = 'site_logo_mode';

    /** @var string|null 请求内模式缓存，配置保存后由 flush() 清空 */
    private static ?string $frontModeCache = null;

    /** 全局 Logo 图片地址，未配置返回空串 */
    public static function image(): string
    {
        return trim((string)get_sys_config('site_logo'));
    }

    /** 后台展示模式，非法值回退 image */
    public static function adminMode(): string
    {
        $mode = strtolower(trim((string)get_sys_config('admin_logo_mode')));
        return in_array($mode, [self::MODE_IMAGE, self::MODE_TEXT], true) ? $mode : self::MODE_IMAGE;
    }

    /**
     * 前台配置的展示模式（image / text）。
     * 读 fd_setting(group_code=base)，与后台「站点与统计 → 站点配置」双向联动；
     * 未配置或非法值统一回落 image，保持升级前「有图用图」的既有行为。
     */
    public static function configuredFrontMode(): string
    {
        if (self::$frontModeCache !== null) {
            return self::$frontModeCache;
        }
        $mode = self::MODE_IMAGE;
        try {
            $row = Db::name('fd_setting')->where('name', self::FRONT_MODE_KEY)
                ->where('group_code', 'base')->value('value');
            if ($row !== null && $row !== '') {
                $candidate = strtolower(trim((string)$row));
                if (in_array($candidate, [self::MODE_IMAGE, self::MODE_TEXT], true)) {
                    $mode = $candidate;
                }
            }
        } catch (\Throwable) {
            // 配置表未安装时按历史行为回落
        }
        return self::$frontModeCache = $mode;
    }

    /**
     * 前台最终展示模式：显式选择 text 恒用文字；image 且确实上传了图片才用图片。
     * 图片为空时即使配置为 image 也回退文字，杜绝 <img src=""> 空白 Logo。
     */
    public static function frontMode(): string
    {
        return self::configuredFrontMode() === self::MODE_IMAGE && self::image() !== ''
            ? self::MODE_IMAGE
            : self::MODE_TEXT;
    }

    /**
     * 统一解析结果
     *
     * @param string $side front|admin
     * @return array{logo:string,mode:string,showImage:bool}
     */
    public static function resolve(string $side = 'front'): array
    {
        $image = self::image();
        $mode  = $side === 'admin' ? self::adminMode() : self::frontMode();

        return [
            'logo'      => $image,
            'mode'      => $mode,
            'showImage' => $mode === self::MODE_IMAGE && $image !== '',
        ];
    }

    /** 显式刷新配置缓存（正常写操作已由模型事件自动清理，此方法供迁移/诊断调用） */
    public static function flush(): void
    {
        self::$frontModeCache = null;
        Cache::tag('sys_config')->clear();
    }
}
