<?php
declare(strict_types=1);

namespace app\admin\model\fd;

/**
 * fd_article 模型
 */
class Article extends BaseModel
{
    protected $name = 'fd_article';

    /** 所属栏目 */
    public function category(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }

    /** 所属彩种 */
    public function lottery(): \think\model\relation\BelongsTo
    {
        return $this->belongsTo(Lottery::class, 'lottery_id', 'id');
    }
}
