<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_template 验证器
 * 场景 add/edit 由 Backend Trait 自动调用；前台只读取已启用且通过校验的配置。
 */
class Template extends Validate
{
    protected $failException = true;

    protected $rule = [
        'name'             => 'require|max:100',
        'code'             => 'require|max:60|alphaDash|unique:fd_template',
        'scene'            => 'require|in:global,home,channel,category,article,lottery,trend,tool,search,tag,about,member,other',
        'target'           => 'max:120',
        'theme'            => 'require|checkTheme',
        'density'          => 'in:comfortable,compact',
        'show_index_nav'   => 'in:0,1',
        'show_footer_links'=> 'in:0,1',
        'extra_class'      => 'max:120|checkClass',
        'remark'           => 'max:255',
        'weigh'            => 'integer',
        'status'           => 'in:0,1',
    ];

    protected $message = [
        'name.require'  => '请填写配置名称',
        'code.require'  => '请填写配置标识',
        'code.unique'   => '配置标识已存在，请换一个',
        'scene.require' => '请选择应用范围',
        'theme.require' => '请选择模板方案',
    ];

    protected $field = [
        'name'  => '配置名称', 'code' => '配置标识', 'scene' => '应用范围',
        'target' => '页面标识', 'theme' => '模板方案', 'density' => '布局密度',
        'extra_class' => '附加样式类', 'status' => '状态',
    ];

    protected $scene = [
        'add'  => ['name', 'code', 'scene', 'target', 'theme', 'density', 'show_index_nav',
                   'show_footer_links', 'extra_class', 'remark', 'weigh', 'status'],
        'edit' => ['name', 'code', 'scene', 'target', 'theme', 'density', 'show_index_nav',
                   'show_footer_links', 'extra_class', 'remark', 'weigh', 'status'],
    ];

    /** 模板方案必须来自系统内置目录，杜绝任意值导致前台样式失效 */
    protected function checkTheme($value): bool
    {
        return \app\admin\service\fd\TemplateCatalog::theme((string)$value) !== [];
    }

    /** 只允许安全的 class 字符，避免注入 style/事件属性 */
    protected function checkClass($value): bool
    {
        return $value === '' || (bool)preg_match('/^[a-zA-Z0-9_\-\s]+$/', (string)$value);
    }
}
