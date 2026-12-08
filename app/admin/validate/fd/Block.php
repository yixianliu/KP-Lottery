<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_block 验证器
 */
class Block extends Validate
{
    protected $failException = true;

    protected $rule = [
        'code' => 'require|alphaDash|max:60|unique:fd_block',
        'title' => 'require|max:100',
        'data_source' => 'require|in:today,recommend,hot,lottery',
        'lottery_code' => 'max:32',
        'category_code' => 'max:60',
        'limit_num' => 'integer|gt:0|elt:100',
        'weigh' => 'integer',
        'status' => 'in:0,1',
    ];

    protected $message = [];

    protected $field = [
        'code' => '板块代码',
        'title' => '板块标题',
        'data_source' => '数据来源',
        'limit_num' => '条数',
    ];

    protected $scene = [
        'add'  => ['code', 'title', 'data_source', 'lottery_code', 'category_code', 'limit_num', 'weigh', 'status'],
        'edit' => ['code', 'title', 'data_source', 'lottery_code', 'category_code', 'limit_num', 'weigh', 'status'],
    ];
}
