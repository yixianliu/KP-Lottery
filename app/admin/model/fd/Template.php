<?php
declare(strict_types=1);

namespace app\admin\model\fd;

/**
 * fd_template 模型：页面展示模板绑定
 * 继承 BaseModel 后，任意新增/编辑/删除都会通过模型事件刷新前台缓存，
 * 从而保证「后台切换模板 → 前台下一次请求立即生效」。
 */
class Template extends BaseModel
{
    protected $name = 'fd_template';

    /** 场景中文名（后台表格展示用虚拟字段） */
    public function getSceneTextAttr($value, array $data): string
    {
        $map = \app\admin\service\fd\TemplateCatalog::scenes();
        return $map[(string)($data['scene'] ?? '')] ?? (string)($data['scene'] ?? '');
    }

    /** 模板方案中文名（后台表格展示用虚拟字段） */
    public function getThemeTextAttr($value, array $data): string
    {
        $theme = \app\admin\service\fd\TemplateCatalog::theme((string)($data['theme'] ?? ''));
        return (string)($theme['name'] ?? $data['theme'] ?? '');
    }
}
