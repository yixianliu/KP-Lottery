<?php
declare(strict_types=1);

namespace app\admin\model\fd;

/**
 * fd_seo 模型：全局 / 场景 / 单页 SEO 元数据
 * 继承 BaseModel，配置变更后自动清理前台模板编译缓存与站点缓存。
 */
class Seo extends BaseModel
{
    protected $name = 'fd_seo';

    /** 配置类型中文名（后台表格展示用虚拟字段） */
    public function getPageTypeTextAttr($value, array $data): string
    {
        return [
            'global' => '全局配置',
            'scene'  => '场景配置',
            'page'   => '单页配置',
        ][(string)($data['page_type'] ?? '')] ?? (string)($data['page_type'] ?? '');
    }
}
