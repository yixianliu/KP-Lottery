<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_lottery 验证器
 */
class Lottery extends Validate
{
    protected $failException = true;

    protected $rule = [
        'code' => 'require|alphaDash|max:32|unique:fd_lottery',
        'name' => 'require|max:50',
        'short_name' => 'max:50',
        'icon' => 'max:60',
        'color' => 'max:20',
        'draw_rule' => 'max:100',
        'official_url' => 'url|max:255',
        'seo_title' => 'max:255',
        'keywords' => 'max:255',
        'description' => 'max:500',
        'weigh' => 'integer',
        'status' => 'in:0,1',
    ];

    protected $message = [];

    protected $field = [
        'code' => '彩种代码',
        'name' => '彩种名称',
        'short_name' => '简称',
        'status' => '状态',
    ];

    protected $scene = [
        'add'  => ['code', 'name', 'short_name', 'icon', 'color', 'draw_rule', 'official_url', 'seo_title', 'keywords', 'description', 'weigh', 'status'],
        'edit' => ['code', 'name', 'short_name', 'icon', 'color', 'draw_rule', 'official_url', 'seo_title', 'keywords', 'description', 'weigh', 'status'],
    ];
}
