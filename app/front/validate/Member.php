<?php
declare(strict_types=1);

namespace app\front\validate;

use think\Validate;

class Member extends Validate
{
    protected $failException = true;

    protected $rule = [
        'username|用户名' => 'require|length:3,30|alphaDash',
        'password|密码'   => 'require|length:6,32',
        'nickname|昵称'   => 'max:30',
        'mobile|手机号'   => 'mobile',
        'email|邮箱'      => 'email',
    ];

    protected $message = [
        'username.require'    => '请输入用户名',
        'username.length'     => '用户名长度为 3~30 位',
        'username.alphaDash'  => '用户名只能包含字母、数字、下划线和短横线',
        'password.require'    => '请输入密码',
        'password.length'     => '密码长度为 6~32 位',
        'mobile.mobile'       => '手机号格式不正确',
        'email.email'         => '邮箱格式不正确',
    ];

    protected $scene = [
        'login'    => ['username', 'password'],
        'register' => ['username', 'password', 'nickname', 'mobile', 'email'],
    ];
}
