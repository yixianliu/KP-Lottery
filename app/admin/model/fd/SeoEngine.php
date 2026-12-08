<?php
declare(strict_types=1);

namespace app\admin\model\fd;

/** fd_seo_engine 模型：搜索引擎接入与站点验证信息 */
class SeoEngine extends BaseModel
{
    protected $name = 'fd_seo_engine';

    public function getVerifyTypeTextAttr($value, array $data): string
    {
        return ['meta' => 'Meta 标签', 'file' => '验证文件', 'none' => '无需验证'][(string)($data['verify_type'] ?? '')] ?? '';
    }

    public function getEnabledTextAttr($value, array $data): string
    {
        return (int)($data['enabled'] ?? 0) === 1 ? '已启用' : '未启用';
    }
}
