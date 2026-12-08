<?php
declare(strict_types=1);

namespace app\front\validate;

use think\Validate;

/**
 * 前台彩票工具参数验证器
 *
 * 场景与 Tools 控制器的 JSON 接口一一对应，$failException=true
 * 便于控制器直接调用 validate() 后由全局异常处理器输出统一 JSON。
 */
class Tool extends Validate
{
    protected $rule = [
        'code'       => 'require|checkLottery',
        'tool'       => 'require|checkTool',
        'method'     => 'checkMethod',
        'base'       => 'max:20000',
        'positions'  => 'array',
        'conditions' => 'array',
        'count'      => 'integer|between:1,100',
        'multiple'   => 'integer|between:1,1000',
        'numbers'    => 'array|max:80',
        'fore'       => 'array|max:80',
        'back'       => 'array|max:80',
        'pin'        => 'in:0,1',
        'origin'     => 'integer|between:0,6',
        'range'      => 'max:8',
        'target'     => 'integer|min:0|max:80',
        'zone'       => 'in:fore,back',
        'open'       => 'array|max:80',
        'bet'        => 'array|max:10',
        'hit'        => 'array|max:10',
        'mode'       => 'max:16',
        'period'     => 'max:32',
        'head'       => 'array|max:5|checkBallArray',
        'tail'       => 'array|max:5|checkBallArray',
        'from'       => 'max:16',
        'to'         => 'max:16',
        'digits'     => 'in:1,3',
        'periods'    => 'integer|between:5,1000',
        'month'      => 'integer|between:1,12',
        'day'        => 'integer|between:1,31',
        'years'      => 'integer|between:1,30',
        'page'       => 'integer|min:1',
        'size'       => 'integer|between:10,200',
    ];

    protected $message = [
        'code.require'      => '请选择彩种',
        'code.checkLottery' => '不支持的彩种',
        'tool.require'      => '请选择工具',
        'tool.checkTool'    => '该彩种不支持此工具',
        'method.checkMethod'=> '不支持的玩法',
        'base.max'          => '大底内容过长（最多20000字符）',
        'count.between'     => '注数范围 1-100',
        'multiple.between'  => '倍数范围 1-1000',
        'digits.in'         => '号码位数只能是 1 或 3',
        'periods.between'   => '期数范围 5-1000',
        'head.max'          => '龙头最多选择 5 个号码',
        'tail.max'          => '凤尾最多选择 5 个号码',
        'head.checkBallArray' => '龙头号码必须为 1-33 的数字',
        'tail.checkBallArray' => '凤尾号码必须为 1-33 的数字',
        'month.between'     => '月份范围 1-12',
        'day.between'       => '日期范围 1-31',
    ];

    protected $scene = [
        'filter'        => ['code', 'tool', 'method', 'base', 'positions', 'conditions', 'page', 'size'],
        'calculate'     => ['code', 'tool', 'method', 'numbers', 'open', 'count', 'multiple', 'bet', 'hit', 'mode', 'period'],
        'random'        => ['code', 'tool', 'count'],
        'ac'            => ['code', 'tool', 'numbers'],
        'follow'        => ['code', 'tool', 'fore', 'back', 'pin', 'origin', 'range', 'from', 'to', 'periods'],
        'followDetail'  => ['code', 'tool', 'fore', 'back', 'pin', 'origin', 'range', 'from', 'to', 'periods', 'target', 'zone', 'page', 'size'],
        'headTail'      => ['code', 'tool', 'periods', 'head', 'tail', 'from', 'to'],
        'historySame'   => ['code', 'tool', 'month', 'day', 'years', 'period'],
        'historyAward'  => ['code', 'tool', 'numbers', 'periods'],
        'noYet'         => ['code', 'tool', 'digits', 'periods', 'from', 'to'],
        'omits'         => ['code', 'tool', 'periods'],
    ];

    protected function checkLottery($value): bool
    {
        return \app\front\service\ToolCatalogService::hasLottery((string)$value);
    }

    protected function checkTool($value, $rule, $data): bool
    {
        return \app\front\service\ToolCatalogService::hasTool((string)$value, (string)($data['code'] ?? ''));
    }

    protected function checkMethod($value, $rule, $data): bool
    {
        if ($value === '' || $value === null) {
            return true;
        }
        $methods = \app\front\service\ToolCatalogService::methods((string)($data['code'] ?? ''));
        return isset($methods[(string)$value]);
    }

    /** 龙头/凤尾号码数组：元素必须是 1-33 的整数（前端空格/逗号输入已归一） */
    protected function checkBallArray($value): bool
    {
        if (!is_array($value)) {
            return false;
        }
        foreach ($value as $v) {
            if (!is_numeric($v) || (int)$v < 1 || (int)$v > 33) {
                return false;
            }
        }
        return true;
    }
}
