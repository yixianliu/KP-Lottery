<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_member 验证器
 */
class Member extends Validate
{
    protected $failException = true;

    protected $rule = [
        'username' => 'require|alphaDash|length:3,30|unique:fd_member',
        'password' => 'require|length:6,32',
        'nickname' => 'max:60',
        'mobile' => 'mobile|max:20',
        'email' => 'email|max:100',
        'status' => 'in:0,1',
    ];

    protected $message = [];

    protected $field = [
        'username' => '用户名',
        'password' => '初始密码',
        'nickname' => '昵称',
        'mobile' => '手机号',
    ];

    protected $scene = [
        'add'  => ['username', 'password', 'nickname', 'mobile', 'email', 'status'],
        'edit' => ['username', 'nickname', 'mobile', 'email', 'status'],
    ];
}
