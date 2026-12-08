<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_setting 验证器
 */
class Setting extends Validate
{
    protected $failException = true;

    protected $rule = [
        'name' => 'require|alphaDash|max:60|unique:fd_setting',
        'title' => 'require|max:120',
        'value' => 'max:2000',
        'group_code' => 'alphaDash|max:40',
        'weigh' => 'number|between:0,9999',
        'status' => 'in:0,1',
        'site_logo' => 'max:500',
        'site_logo_mode' => 'require|in:image,text',
    ];

    protected $message = [
        'value.max' => '配置值不能超过 2000 字符',
        'weigh.number' => '权重必须是数字',
        'weigh.between' => '权重范围为 0 ~ 9999',
        'site_logo.max' => 'Logo 图片地址不能超过 500 字符',
        'site_logo_mode.require' => '请选择 Logo 展示模式',
        'site_logo_mode.in' => 'Logo 展示模式只能是 image 或 text',
    ];

    protected $field = [
        'name' => '配置键',
        'title' => '配置名称',
        'value' => '配置值',
        'weigh' => '权重',
        'group_code' => '分组',
    ];

    protected $scene = [
        'add'  => ['name', 'title', 'group_code', 'status'],
        'edit' => ['name', 'title', 'group_code', 'status'],
        'saveLogo' => ['site_logo', 'site_logo_mode'],
    ];
}
