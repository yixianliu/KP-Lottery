<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_seo 验证器：页面标识、类型、robots 指令与元数据长度
 */
class Seo extends Validate
{
    protected $failException = true;

    protected $rule = [
        'page_key'    => 'require|max:150|checkPageKey|unique:fd_seo',
        'page_name'   => 'require|max:150',
        'page_type'   => 'require|in:global,scene,page',
        'seo_title'   => 'max:255',
        'keywords'    => 'max:500',
        'description' => 'max:1000',
        'canonical'   => 'max:255',
        'robots'      => 'max:60|checkRobots',
        'priority'         => 'integer',
        'remark'           => 'max:255',
        'weigh'            => 'integer',
        'status'           => 'in:0,1',
        'sitemap_enable'   => 'in:0,1',
        'changefreq'       => 'max:20',
        'sitemap_priority' => 'number|between:0,1',
    ];

    protected $message = [
        'page_key.require'  => '请选择或填写页面标识',
        'page_key.unique'   => '该页面已存在 SEO 配置，请直接编辑',
        'page_name.require' => '请填写页面名称',
    ];

    protected $field = [
        'page_key' => '页面标识', 'page_name' => '页面名称', 'page_type' => '配置类型',
        'seo_title' => 'SEO 标题', 'keywords' => 'SEO 关键词', 'description' => 'SEO 描述',
        'canonical' => '规范链接', 'robots' => 'robots 指令', 'priority' => '优先级',
        'sitemap_enable' => '纳入 sitemap', 'changefreq' => '更新频率', 'sitemap_priority' => 'sitemap 权重',
    ];

    protected $scene = [
        'add'  => ['page_key', 'page_name', 'page_type', 'seo_title', 'keywords', 'description',
                   'canonical', 'robots', 'priority', 'remark', 'weigh', 'status',
                   'sitemap_enable', 'changefreq', 'sitemap_priority'],
        'edit' => ['page_key', 'page_name', 'page_type', 'seo_title', 'keywords', 'description',
                   'canonical', 'robots', 'priority', 'remark', 'weigh', 'status',
                   'sitemap_enable', 'changefreq', 'sitemap_priority'],
        // 「全局 SEO」一键保存面板专用：只校验元数据，无需填写 page_key/page_name
        'global' => ['seo_title', 'keywords', 'description', 'canonical', 'robots'],
    ];

    /** 页面标识仅允许字母数字及 : / - _ .，禁止空格与 HTML 元字符 */
    protected function checkPageKey($value): bool
    {
        return (bool)preg_match('/^[a-zA-Z0-9_\-\:\/\.]{1,150}$/', (string)$value);
    }

    /** robots 只允许标准指令组合 */
    protected function checkRobots($value): bool
    {
        return $value === '' || (bool)preg_match('/^(index|noindex),(follow|nofollow)$/', (string)$value);
    }
}
