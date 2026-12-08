<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_ad 验证器
 */
class Ad extends Validate
{
    protected $failException = true;

    protected $rule = [
        'position' => 'require|alphaDash|max:40',
        'title' => 'require|max:120',
        'image' => 'max:255',
        'url' => 'max:255',
        'weigh' => 'integer',
        'status' => 'in:0,1',
    ];

    protected $message = [];

    protected $field = [
        'position' => '广告位',
        'title' => '标题',
        'url' => '跳转地址',
    ];

    protected $scene = [
        'add'  => ['position', 'title', 'image', 'url', 'weigh', 'status'],
        'edit' => ['position', 'title', 'image', 'url', 'weigh', 'status'],
    ];
}
