<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\facade\Db;
use think\Validate;

/**
 * fd_category 验证器
 * 前后端校验规则保持一致；错误文案面向运营人员给出可执行的修正建议。
 */
class Category extends Validate
{
    protected $failException = true;

    protected $rule = [
        'lottery_id' => 'require|integer|gt:0',
        'pid' => 'integer|egt:0|checkPid',
        // DB 唯一键是 (lottery_id, code)，跨彩种允许同码；自定义规则与索引保持一致
        'code' => 'require|alphaDash|max:60|checkCodeUnique',
        'name' => 'require|max:100',
        'seo_title' => 'max:255',
        'keywords' => 'max:255',
        'description' => 'max:500',
        'icon' => 'max:60',
        'is_nav' => 'in:0,1',
        'weigh' => 'integer',
        'status' => 'in:0,1',
    ];

    protected $message = [
        'lottery_id.require' => '请选择所属彩种',
        'lottery_id.integer' => '所属彩种参数不正确',
        'lottery_id.gt'      => '请选择所属彩种',
        'pid.integer'        => '上级栏目 ID 必须为整数',
        'pid.egt'            => '上级栏目 ID 不能为负数',
        'pid.checkPid'       => '上级栏目必须属于同一彩种，且不能选择自身',
        'code.require'       => '请填写栏目代码',
        'code.alphaDash'     => '栏目代码仅支持字母、数字、下划线和短横线',
        'code.max'           => '栏目代码不能超过 60 个字符',
        'code.unique'        => '该栏目代码已被占用，请更换后重试',
        'name.require'       => '请填写栏目名称',
        'name.max'           => '栏目名称不能超过 100 个字符',
        'seo_title.max'      => 'SEO 标题不能超过 255 个字符',
        'keywords.max'       => 'SEO 关键词不能超过 255 个字符',
        'description.max'    => 'SEO 描述不能超过 500 个字符',
        'icon.max'           => '图标类不能超过 60 个字符',
        'is_nav.in'          => '导航显示只能是「是」或「否」',
        'weigh.integer'      => '权重必须为整数',
        'status.in'          => '状态只能是「启用」或「禁用」',
    ];

    protected $field = [
        'lottery_id'  => '所属彩种',
        'pid'         => '上级栏目',
        'code'        => '栏目代码',
        'name'        => '栏目名称',
        'seo_title'   => 'SEO 标题',
        'keywords'    => 'SEO 关键词',
        'description' => 'SEO 描述',
        'icon'        => '图标类',
        'is_nav'      => '导航显示',
        'weigh'       => '权重',
        'status'      => '状态',
    ];

    protected $scene = [
        'add'  => ['lottery_id', 'pid', 'code', 'name', 'seo_title', 'keywords', 'description', 'icon', 'is_nav', 'weigh', 'status'],
        'edit' => ['lottery_id', 'pid', 'code', 'name', 'seo_title', 'keywords', 'description', 'icon', 'is_nav', 'weigh', 'status'],
    ];

    /** 复合唯一校验：等价于数据库 uk_fd_category_code(lottery_id, code) */
    protected function checkCodeUnique($value, $rule, array $data): bool
    {
        $query = Db::name('fd_category')->where('code', $value)->where('lottery_id', (int)($data['lottery_id'] ?? 0));
        if (!empty($data['id'])) {
            $query->where('id', '<>', (int)$data['id']);
        }
        return $query->count() === 0;
    }

    /** 防止跨彩种挂错父级、防止把栏目挂到自己身上形成环 */
    protected function checkPid($value, $rule, array $data): bool
    {
        $pid = (int)$value;
        if ($pid <= 0) {
            return true;
        }
        if (!empty($data['id']) && $pid === (int)$data['id']) {
            return false;
        }
        $parent = Db::name('fd_category')->where('id', $pid)->field('lottery_id')->find();
        return $parent !== null && (int)$parent['lottery_id'] === (int)($data['lottery_id'] ?? 0);
    }
}
