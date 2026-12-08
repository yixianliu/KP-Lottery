<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use app\admin\service\fd\DrawService;
use think\exception\ValidateException;
use think\facade\Db;
use think\Validate;

/**
 * fd_draw 验证器
 */
class Draw extends Validate
{
    protected $failException = true;

    protected $rule = [
        'lottery_id' => 'require|integer|gt:0',
        'issue' => 'require|number|max:32|checkIssueUnique',
        'numbers' => 'require|max:100|checkNumbers',
        'kaiji' => 'max:50',
        'trial' => 'max:50',
        'prize' => 'max:50',
        'sum_value' => 'integer|egt:0',
        'span_value' => 'integer|egt:0',
        'draw_date' => 'dateFormat:Y-m-d',
        'weekday' => 'max:10',
        'weigh' => 'integer|egt:0',
        'status' => 'in:0,1',
    ];

    protected $message = [
        'lottery_id.require' => '请选择所属彩种',
        'lottery_id.integer' => '所属彩种参数不正确',
        'lottery_id.gt'      => '请选择所属彩种',
        'issue.require'      => '请填写期号',
        'issue.number'       => '期号只能包含数字',
        'issue.max'          => '期号不能超过 32 个字符',
        'issue.checkIssueUnique' => '该彩种下已存在同期号记录，请勿重复录入',
        'numbers.require'    => '请填写开奖号码',
        'numbers.max'        => '开奖号码不能超过 100 个字符',
        'numbers.checkNumbers' => '开奖号码格式不正确：请用英文逗号分隔 1~30 个 0~999 的数字',
        'kaiji.max'          => '开机号不能超过 50 个字符',
        'trial.max'          => '试机号不能超过 50 个字符',
        'prize.max'          => '奖号不能超过 50 个字符',
        'sum_value.integer'  => '和值必须为整数',
        'sum_value.egt'      => '和值不能为负数',
        'span_value.integer' => '跨度必须为整数',
        'span_value.egt'     => '跨度不能为负数',
        'draw_date.dateFormat' => '开奖日期格式应为 YYYY-MM-DD',
        'weekday.max'        => '星期不能超过 10 个字符',
        'weigh.integer'      => '排序权重必须为整数',
        'weigh.egt'          => '排序权重不能为负数',
        'status.in'          => '状态只能是「启用」或「禁用」',
    ];

    protected $field = [
        'lottery_id' => '彩种',
        'issue' => '期号',
        'numbers' => '开奖号码',
    ];

    protected $scene = [
        'add'  => ['lottery_id', 'issue', 'numbers', 'kaiji', 'trial', 'prize', 'sum_value', 'span_value', 'draw_date', 'weekday', 'weigh', 'status'],
        'edit' => ['lottery_id', 'issue', 'numbers', 'kaiji', 'trial', 'prize', 'sum_value', 'span_value', 'draw_date', 'weekday', 'weigh', 'status'],
    ];

    /** 号码格式与表单一览预览、自动采集共用同一套归一化规则 */
    protected function checkNumbers($value): bool
    {
        return DrawService::validateNumbers((string)$value);
    }

    /**
     * 按表唯一键 (lottery_id, issue) 查重，并排除编辑中的当前记录。
     *
     * 不能直接用 `unique:fd_draw`：内置规则默认只按 issue 单字段全表比对，与表的复合唯一键
     * (lottery_id, issue) 口径不一致；跨彩种同号会被误判，编辑时也需要显式排除当前行。
     */
    protected function checkIssueUnique($value, string $rule, array $data): bool
    {
        $lotteryId = (int)($data['lottery_id'] ?? 0);
        if ($lotteryId <= 0 || (string)$value === '') {
            return false;
        }
        $query = Db::name('fd_draw')->where('lottery_id', $lotteryId)->where('issue', (string)$value);
        $id = (int)($data['id'] ?? 0);
        if ($id > 0) {
            $query->where('id', '<>', $id);
        }
        return !$query->field('id')->find();
    }

    /**
     * 列表名称装饰前的输入净化：仅保留通过 lottery_id 规则的正整数。
     * 复用本验证器的 lottery_id 规则（require|integer|gt:0），避免服务层重复实现校验口径。
     * @param array $ids 列表行中提取的彩种 ID（可能含脏值）
     * @return int[] 合法且去重后的彩种 ID
     */
    public function validLotteryIds(array $ids): array
    {
        $valid = [];
        foreach ($ids as $id) {
            if (!is_scalar($id) || !preg_match('/^\d+$/', (string)$id)) {
                continue;
            }
            try {
                $this->check(['lottery_id' => (int)$id], ['lottery_id' => 'require|integer|gt:0']);
            } catch (ValidateException) {
                continue;
            }
            $valid[] = (int)$id;
        }
        return array_values(array_unique($valid));
    }
}
