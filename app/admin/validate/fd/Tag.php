<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_tag 验证器
 * 规则与前端 entities.ts 中的 pattern / maxLength 保持一致。
 */
class Tag extends Validate
{
    protected $failException = true;

    protected $rule = [
        'title' => 'require|max:100',
        // 代码是标签聚合页 URL 的一段，必须全表唯一（编辑时由 ThinkPHP 自动排除自身 id）
        'code' => 'require|alphaDash|max:100|unique:fd_tag',
        'weigh' => 'integer',
        'status' => 'in:0,1',
    ];

    protected $message = [
        'title.require'  => '请填写标签名称',
        'title.max'      => '标签名称不能超过 100 个字符',
        'code.require'   => '请填写标签代码',
        'code.alphaDash' => '标签代码仅支持字母、数字、下划线和短横线',
        'code.max'       => '标签代码不能超过 100 个字符',
        'code.unique'    => '该标签代码已被占用，请更换后重试',
        'weigh.integer'  => '权重必须为整数',
        'status.in'      => '状态只能是「启用」或「禁用」',
    ];

    protected $field = [
        'title'  => '标签名称',
        'code'   => '标签代码',
        'weigh'  => '权重',
        'status' => '状态',
    ];

    protected $scene = [
        'add'  => ['title', 'code', 'weigh', 'status'],
        'edit' => ['title', 'code', 'weigh', 'status'],
    ];
}
