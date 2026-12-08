<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * 自动采集面板入参验证器（ThinkPHP8 场景化验证）。
 *
 * 控制器只负责取参/响应，入参结构与范围校验统一在此；服务层专注采集业务，
 * 不再散落大量 is_array / 空值判断。failException=true 由控制器捕获后转成
 * BuildAdmin 的 error() 中文提示，不改变既有接口协议。
 */
class Collect extends Validate
{
    protected $failException = true;

    protected $rule = [
        'items'      => 'require|array',
        'rows'       => 'require|array',
        'ids'        => 'require|array',
        'days'       => 'integer|between:0,365',
        'enabled'    => 'require|in:0,1',
        'lottery'    => 'max:32',
        'force'      => 'in:0,1',
        'lottery_id' => 'integer|between:0,1000000',
        'category_id' => 'integer|between:0,1000000',
        'repair_limit' => 'integer|between:0,500',
        'limit'      => 'integer|between:0,200',
        'id'         => 'integer|gt:0',
        'source_id'  => 'integer|between:0,1000000',
        'weigh'      => 'integer|between:0,100000',
    ];

    protected $message = [
        'items.require'   => '配置数据不能为空',
        'items.array'     => '配置数据格式不正确',
        'rows.require'    => '采集源数据不能为空',
        'rows.array'      => '采集源数据格式不正确',
        'ids.require'     => '请先选择要重试的任务',
        'ids.array'       => '任务 ID 列表格式不正确',
        'days.integer'    => '保留天数必须是整数',
        'days.between'    => '保留天数需在 0~365 之间',
        'enabled.require' => '请提交开关状态',
        'enabled.in'      => '开关值只能是 0 或 1',
        'lottery.max'     => '彩种代码不能超过 32 个字符',
        'force.in'        => '强制采集参数只能是 0 或 1',
        'lottery_id.integer' => '彩种 ID 必须是整数',
        'lottery_id.between' => '彩种 ID 超出范围',
        'category_id.integer' => '栏目 ID 必须是整数',
        'category_id.between' => '栏目 ID 超出范围',
        'repair_limit.integer' => '修复条数必须是整数',
        'repair_limit.between' => '单次最多修复 500 篇文章',
        'limit.integer'   => '数量上限必须是整数',
        'limit.between'   => '数量上限需在 0~200 之间',
        'id.integer'      => '批次 ID 必须是整数',
        'id.gt'           => '请选择有效的批次',
        'source_id.integer' => '采集源 ID 必须是整数',
        'source_id.between' => '采集源 ID 超出范围',
        'weigh.integer'   => '优先级必须是整数',
        'weigh.between'   => '优先级需在 0~100000 之间（越小越优先）',
    ];

    protected $scene = [
        'saveConfig'        => ['items'],
        'saveSources'       => ['rows'],
        'toggle'            => ['enabled'],
        'run'               => ['lottery', 'force'],
        'retry'             => ['ids'],
        'clean'             => ['days'],
        'gapStart'          => ['lottery_id', 'limit'],
        'gapBatch'          => ['id'],
        'saveArticleSources'=> ['rows'],
        'articleToggle'     => ['id', 'enabled'],
        'articleRun'        => ['source_id', 'limit'],
        'articleTest'       => ['id'],
        'articleRepair'     => ['repair_limit'],
        'weigh'             => ['weigh'],
    ];
}
