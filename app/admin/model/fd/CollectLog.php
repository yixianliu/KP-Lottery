<?php
declare(strict_types=1);

namespace app\admin\model\fd;

use think\Model;

/**
 * 自动采集日志（高频写入，不走 BaseModel 的模型事件，避免每次写日志都清前台缓存）
 */
class CollectLog extends Model
{
    protected $name = 'fd_collect_log';
    protected $autoWriteTimestamp = 'int';
    protected $createTime = 'create_time';
    protected $updateTime = 'update_time';
}
