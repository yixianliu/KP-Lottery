<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_link 验证器
 */
class Link extends Validate
{
    protected $failException = true;

    protected $rule = [
        'group_code' => 'require|alphaDash|max:40',
        'title' => 'require|max:120',
        'url' => 'require|max:255',
        'target' => 'max:20',
        'rel' => 'max:40',
        'weigh' => 'integer',
        'status' => 'in:0,1',
    ];

    protected $message = [];

    protected $field = [
        'group_code' => '分组',
        'title' => '链接名称',
        'url' => '链接地址',
    ];

    protected $scene = [
        'add'  => ['group_code', 'title', 'url', 'target', 'rel', 'weigh', 'status'],
        'edit' => ['group_code', 'title', 'url', 'target', 'rel', 'weigh', 'status'],
    ];
}
