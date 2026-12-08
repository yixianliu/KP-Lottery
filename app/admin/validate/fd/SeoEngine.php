<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/** fd_seo_engine 验证器：搜索引擎接入与站点验证信息 */
class SeoEngine extends Validate
{
    protected $failException = true;

    protected $rule = [
        'engine'          => 'require|max:40|checkEngine|unique:fd_seo_engine',
        'name'            => 'require|max:80',
        'site_url'        => 'max:255',
        'verify_type'     => 'require|in:meta,file,none',
        'verify_content'  => 'max:500',
        'verify_file'     => 'max:255',
        'filing_required' => 'in:0,1',
        'enabled'         => 'in:0,1',
        'weigh'           => 'integer',
        'status'          => 'in:0,1',
        'remark'          => 'max:255',
    ];

    protected $message = [
        'engine.require' => '请输入搜索引擎代码',
        'name.require'   => '请输入搜索引擎名称',
        'engine.unique'  => '该搜索引擎已存在',
    ];

    protected $scene = [
        'add'  => ['engine', 'name', 'site_url', 'verify_type', 'verify_content', 'verify_file',
                   'filing_required', 'enabled', 'weigh', 'status', 'remark'],
        'edit' => ['name', 'site_url', 'verify_type', 'verify_content', 'verify_file',
                   'filing_required', 'enabled', 'weigh', 'status', 'remark'],
    ];

    protected function checkEngine($value): bool
    {
        return (bool)preg_match('/^[a-z0-9]{2,20}$/', (string)$value);
    }
}
