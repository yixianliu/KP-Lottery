<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_expert 验证器
 */
class Expert extends Validate
{
    protected $failException = true;

    protected $rule = [
        'member_id' => 'integer|egt:0',
        'realname' => 'require|max:60',
        'mobile' => 'require|mobile',
        'email' => 'email|max:100',
        'qq' => 'max:30|number',
        'intro' => 'max:1000',
        'category_id' => 'integer|egt:0',
        'audit_status' => 'in:0,1,2',
        'remark' => 'max:500',
        'status' => 'in:0,1',
    ];

    protected $message = [];

    protected $field = [
        'realname' => '真实姓名',
        'mobile' => '手机号',
        'audit_status' => '审核状态',
    ];

    protected $scene = [
        'add'  => ['member_id', 'realname', 'mobile', 'email', 'qq', 'intro', 'category_id', 'audit_status', 'remark', 'status'],
        'edit' => ['member_id', 'realname', 'mobile', 'email', 'qq', 'intro', 'category_id', 'audit_status', 'remark', 'status'],
    ];
}
