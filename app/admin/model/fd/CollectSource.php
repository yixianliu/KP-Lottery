<?php
declare(strict_types=1);

namespace app\admin\model\fd;

use think\Model;

/**
 * 自动采集源（按彩种一条）
 * 刻意不继承 fd\BaseModel：采集源配置变更不需要清前台模板编译缓存。
 */
class CollectSource extends Model
{
    protected $name = 'fd_collect_source';
    protected $autoWriteTimestamp = 'int';
    protected $createTime = 'create_time';
    protected $updateTime = 'update_time';
}
