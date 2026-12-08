<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * 无备案域名 SEO 配置验证器
 * 覆盖站点域名、备案模式、站点地图与搜索引擎验证码批量保存。
 */
class SeoUnfiled extends Validate
{
    protected $failException = true;

    protected $rule = [
        'seo_site_domain'     => 'checkDomain',
        'seo_filing_mode'     => 'in:unfiled,filed',
        'seo_sitemap_enabled' => 'in:0,1',
        'seo_footer_notice'   => 'max:255',
        'engine'              => 'require|max:40|checkEngine',
        'verify_type'         => 'in:meta,file,none',
        'verify_content'      => 'max:500',
        'submit_type'         => 'in:sitemap,url',
        'changefreq'          => 'in:always,hourly,daily,weekly,monthly,yearly,never',
        'sitemap_priority'    => 'checkPriority',
    ];

    protected $message = [
        'seo_site_domain.checkDomain' => '站点域名格式不合法，请填写 https://域名 形式的绝对地址（不要带路径）',
        'seo_filing_mode.in'          => '备案状态只能是未备案或已备案',
        'engine.checkEngine'          => '未知的搜索引擎代码',
    ];

    protected $scene = [
        'site'    => ['seo_site_domain', 'seo_filing_mode', 'seo_sitemap_enabled', 'seo_footer_notice'],
        'engine'  => ['engine', 'verify_type', 'verify_content'],
        'submit'  => ['engine', 'submit_type'],
        'sitemap' => ['changefreq', 'sitemap_priority'],
    ];

    /** 允许留空（沿用回退逻辑），但一旦填写必须是绝对域名 */
    protected function checkDomain($value): bool
    {
        $value = trim((string)$value);
        return $value === '' || (bool)preg_match('#^https?://[a-z0-9][a-z0-9\-\.]*(?::\d{2,5})?/?$#i', $value);
    }

    protected function checkEngine($value): bool
    {
        return isset(\app\common\service\UnfiledSeoService::VERIFY_META_NAMES[(string)$value]);
    }

    protected function checkPriority($value): bool
    {
        if ($value === '' || $value === null) {
            return true;
        }
        return is_numeric($value) && (float)$value >= 0 && (float)$value <= 1;
    }
}
