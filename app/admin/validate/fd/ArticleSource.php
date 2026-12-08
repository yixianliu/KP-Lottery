<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * 文章采集源入参验证器（2026-11-18）。
 *
 * 采集源除地址/规则外还可指定固定栏目与彩种；0 表示按每篇文章 URL 自动识别。
 * 规则正则逐条校验，避免非法正则进入采集主流程导致整批任务失败。
 */
class ArticleSource extends Validate
{
    protected $failException = true;

    /** 驱动配置项（非正则），checkRules 需豁免，否则 API 地址会被当正则校验失败 */
    private const NON_REGEX_KEYS = [
        'driver', 'site_url', 'api_base', 'detail_page', 'list_endpoint',
        'detail_endpoint', 'page', 'size', 'tag_id', 'content_format',
        // cz89 频道驱动配置（非正则）
        'pages', 'per_column', 'channel',
    ];

    protected $rule = [
        'name'         => 'require|max:100',
        'list_url'     => 'require|max:1000|checkHttpUrl',
        'rule'         => 'array|checkRules',
        'publish_mode' => 'require|in:draft,publish',
        'category_id'  => 'integer|between:0,1000000',
        'lottery_id'   => 'integer|between:0,1000000',
        'enabled'      => 'in:0,1',
        'weigh'        => 'integer|between:0,100000',
    ];

    protected $message = [
        'name.require'         => '请填写采集源名称',
        'name.max'             => '采集源名称不能超过 100 个字符',
        'list_url.require'     => '请填写列表页地址',
        'list_url.max'         => '列表页地址不能超过 1000 个字符',
        'list_url.checkHttpUrl'=> '列表页地址必须是 http(s) URL',
        'rule.array'           => '采集规则必须是数组',
        'rule.checkRules'      => '采集规则中存在非法正则表达式',
        'publish_mode.require' => '请选择发布模式',
        'publish_mode.in'      => '发布模式只能是草稿或发布',
        'category_id.integer'  => '栏目 ID 必须是整数',
        'category_id.between'  => '栏目 ID 超出范围（0 表示自动识别）',
        'lottery_id.integer'   => '彩种 ID 必须是整数',
        'lottery_id.between'   => '彩种 ID 超出范围（0 表示自动识别）',
        'enabled.in'           => '启用状态只能是 0 或 1',
        'weigh.integer'        => '优先级必须是整数',
        'weigh.between'        => '优先级需在 0~100000 之间（越小越优先）',
    ];

    protected function checkHttpUrl($value): bool
    {
        return preg_match('#^https?://#i', (string)$value) === 1;
    }

    /** @param mixed $value 规则数组 */
    protected function checkRules($value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        foreach ($value as $key => $pattern) {
            if (in_array((string)$key, self::NON_REGEX_KEYS, true)) {
                continue;
            }
            if (!is_string($pattern) || $pattern === '') {
                continue;
            }
            if (@preg_match($pattern, '') === false) {
                return false;
            }
        }
        return true;
    }
}
