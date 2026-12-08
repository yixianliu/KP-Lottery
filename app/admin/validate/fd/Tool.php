<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_tool 验证器
 */
class Tool extends Validate
{
    protected $failException = true;

    protected $rule = [
        'lottery_id' => 'integer|egt:0',
        'code' => 'require|alphaDash|max:60',
        'name' => 'require|max:100',
        'group_name' => 'max:100',
        'url' => 'require|max:255',
        'icon' => 'max:60',
        'description' => 'max:500',
        'weigh' => 'integer',
        'status' => 'in:0,1',
    ];

    protected $message = [];

    protected $field = [
        'lottery_id' => '彩种',
        'name' => '工具名称',
        'url' => '链接地址',
    ];

    protected $scene = [
        'add'  => ['lottery_id', 'code', 'name', 'group_name', 'url', 'icon', 'description', 'weigh', 'status'],
        'edit' => ['lottery_id', 'code', 'name', 'group_name', 'url', 'icon', 'description', 'weigh', 'status'],
    ];
}
