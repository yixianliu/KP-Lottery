<?php
declare(strict_types=1);

namespace app\front\validate;

use think\Validate;

/**
 * 走势图图表接口参数校验
 *
 * 用于 /api/trend/chart、/api/trend/latest、/api/trend/compare、/api/trend/history，
 * 保证进入服务层的数据边界合法（彩种代码、图表代码、期数区间、同步模式、期号格式）。
 *
 * 说明：ThinkPHP 验证器对「空字符串」自动跳过非 require 规则，
 * 因此可选参数（since / from / to）留空时不会误报。
 */
class TrendChart extends Validate
{
    protected $failException = true;

    /** 校验场景：按接口拆分必填项，避免 latest 等接口被无关字段卡住 */
    protected $scene = [
        'chart'   => ['code', 'chart', 'limit', 'scope', 'since'],
        'latest'  => ['code'],
        'compare' => ['code', 'chart', 'periods'],
        'history' => ['code', 'chart', 'from', 'to', 'limit'],
    ];

    protected $rule = [
        'code|彩种代码'    => 'require|max:20|alphaDash',
        'chart|图表代码'   => 'require|max:30|alphaDash',
        'limit|期数'       => 'integer|between:1,500',
        'scope|同步模式'   => 'in:full,delta',
        'since|基准期号'   => 'max:32|alphaDash',
        'periods|期数组合' => 'checkPeriods',
        'from|起始期号'    => 'max:32|alphaDash',
        'to|结束期号'      => 'max:32|alphaDash',
    ];

    protected $message = [
        'code.require'    => '缺少彩种代码',
        'code.max'        => '彩种代码长度超出限制',
        'code.alphaDash'  => '彩种代码只能包含字母、数字与短横线',
        'chart.require'   => '缺少图表代码',
        'chart.max'       => '图表代码长度超出限制',
        'chart.alphaDash' => '图表代码只能包含字母、数字与短横线',
        'limit.integer'   => '期数必须是整数',
        'limit.between'   => '期数需在 1 - 500 之间',
        'scope.in'        => '同步模式只能是 full 或 delta',
        'since.max'       => '基准期号长度超出限制',
        'since.alphaDash' => '基准期号只能包含字母、数字与短横线',
        'from.max'        => '起始期号长度超出限制',
        'from.alphaDash'  => '起始期号只能包含字母、数字与短横线',
        'to.max'          => '结束期号长度超出限制',
        'to.alphaDash'    => '结束期号只能包含字母、数字与短横线',
    ];

    /**
     * 期数组合校验：最多 6 档，每档 1-500
     *
     * @param mixed $value
     */
    protected function checkPeriods($value): bool|string
    {
        $value = (string)$value;
        if ($value === '') {
            return true;
        }
        if (preg_match('/^\d{1,3}(,\d{1,3}){0,5}$/', $value) !== 1) {
            return '期数组合格式不正确（示例：30,60,100）';
        }
        foreach (explode(',', $value) as $p) {
            if ((int)$p < 1 || (int)$p > 500) {
                return '期数组合中的每档期数需在 1 - 500 之间';
            }
        }
        return true;
    }
}
