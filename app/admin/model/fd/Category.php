<?php
declare(strict_types=1);

namespace app\admin\model\fd;

/**
 * fd_category 模型
 */
class Category extends BaseModel
{
    protected $name = 'fd_category';

    /** 所属彩种 */
    public function lottery(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(Lottery::class, 'lottery_id', 'id');
    }
}
