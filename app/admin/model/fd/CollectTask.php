<?php
declare(strict_types=1);

namespace app\admin\model\fd;

use think\Model;

/**
 * 自动采集任务（status 复用为任务状态机：0待处理/1运行中/2成功/3失败待重试/4终止）
 * 刻意不继承 fd\BaseModel：任务表写入频繁，不应每次触发前台缓存清理。
 */
class CollectTask extends Model
{
    protected $name = 'fd_collect_task';
    protected $autoWriteTimestamp = 'int';
    protected $createTime = 'create_time';
    protected $updateTime = 'update_time';
}
