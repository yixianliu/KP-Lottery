<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/** fd_seo_submit 验证器：提交记录只允许受控字段被修改 */
class SeoSubmit extends Validate
{
    protected $failException = true;

    protected $rule = [
        'engine'      => 'require|max:40',
        'engine_name' => 'max:80',
        'submit_type' => 'require|in:sitemap,url',
        'url_count'   => 'integer',
        'result'      => 'max:500',
        'status'      => 'in:0,1,2',
        'operator'    => 'max:60',
        'remark'      => 'max:255',
    ];

    protected $scene = [
        'add'  => ['engine', 'engine_name', 'submit_type', 'url_count', 'result', 'status', 'operator'],
        'edit' => ['engine_name', 'submit_type', 'url_count', 'result', 'status', 'operator'],
    ];
}
