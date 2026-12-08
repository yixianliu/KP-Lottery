<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_search_log 验证器
 */
class SearchLog extends Validate
{
    protected $failException = true;

    protected $rule = [
        'keyword' => 'max:120',
        'result_count' => 'integer|egt:0',
        'ip' => 'max:50',
        'user_agent' => 'max:255',
    ];

    protected $message = [];

    protected $field = [
        'keyword' => '搜索词',
    ];

    protected $scene = [
        'add'  => ['keyword', 'result_count', 'ip', 'user_agent'],
        'edit' => ['keyword', 'result_count', 'ip', 'user_agent'],
    ];
}
