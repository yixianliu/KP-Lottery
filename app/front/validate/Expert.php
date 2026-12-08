<?php
declare(strict_types=1);

namespace app\front\validate;

use think\Validate;

class Expert extends Validate
{
    protected $failException = true;

    protected $rule = [
        'realname|真实姓名' => 'require|max:30',
        'mobile|手机号'     => 'require|mobile',
        'email|邮箱'        => 'email',
        'qq|QQ号'           => 'max:20|number',
        'intro|个人简介'    => 'require|min:10|max:1000',
        'category_id|擅长栏目' => 'integer',
    ];

    protected $message = [
        'realname.require' => '请填写真实姓名',
        'mobile.require'   => '请填写手机号',
        'mobile.mobile'    => '手机号格式不正确',
        'intro.require'    => '请填写个人简介',
        'intro.min'        => '个人简介至少 10 个字',
    ];
}
