<?php
declare(strict_types=1);

namespace app\admin\model\fd;

/**
 * fd_draw 模型
 */
class Draw extends BaseModel
{
    protected $name = 'fd_draw';

    /** 所属彩种 */
    public function lottery(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(Lottery::class, 'lottery_id', 'id');
    }
}
