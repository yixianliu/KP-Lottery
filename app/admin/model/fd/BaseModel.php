<?php
declare(strict_types=1);

namespace app\admin\model\fd;

use app\admin\service\fd\SiteCacheService;
use app\admin\service\fd\SyncService;
use think\Model;

/**
 * 福多多内容站模型基类
 * 统一时间戳（int）、软约束与前后台共享的字段约定；
 * 借助 ThinkPHP 模型事件，在「任意内容写操作（新增/更新/删除）」后统一触发前后台联动：
 *   - 刷新前台模板编译缓存与站点缓存，保证前台即时读到最新数据；
 *   - 文章类重建伪静态地址（栏目变更后旧链接仍有效）并重算首页板块标记（新增/编辑即时上首页）；
 *   - 栏目类代码/名称变更时批量重建该栏目下文章地址。
 * 该契约覆盖全部 fd 子模型，使标准 CRUD 与自定义操作都具备「后台操作 → 前台实时生效」能力。
 */
abstract class BaseModel extends Model
{
    protected $autoWriteTimestamp = 'int';
    protected $createTime = 'create_time';
    protected $updateTime = 'update_time';

    /** 状态文本（供后台表格展示） */
    public function getStatusTextAttr($value, array $data): string
    {
        return (int)($data['status'] ?? 1) === 1 ? '启用' : '禁用';
    }

    /** 写入后（新增 / 更新）统一联动，覆盖所有 fd 子模型 */
    protected static function onAfterWrite($model): void
    {
        static::afterFdChange($model);
    }

    /** 删除后统一联动 */
    protected static function onAfterDelete($model): void
    {
        static::afterFdChange($model);
    }

    /** 前后台联动核心：清缓存 + 文章/栏目类特殊处理 */
    protected static function afterFdChange($model): void
    {
        // 1) 任意写操作：刷新前台模板编译缓存与站点缓存，确保前台即时读到最新数据
        SiteCacheService::flush();

        // 2) 文章类：重建本条伪静态地址（栏目变更后链接不失效）+ 重算首页板块标记（新增/编辑即时上首页）
        if ($model instanceof Article) {
            SyncService::rebuildArticleUrl((int)$model->id);
            SyncService::syncHomeFlags();
        }

        // 3) 栏目类：代码/名称变更时批量重建该栏目下文章的伪静态地址，避免旧链接失效
        if ($model instanceof Category) {
            SyncService::rebuildArticleUrls();
        }
    }
}
