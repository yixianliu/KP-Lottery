<?php
declare(strict_types=1);

namespace app\admin\model\fd;

/** fd_seo_submit 模型：搜索引擎提交记录 */
class SeoSubmit extends BaseModel
{
    protected $name = 'fd_seo_submit';

    public function getStatusTextAttr($value, array $data): string
    {
        return \app\common\service\UnfiledSeoService::SUBMIT_STATUS[(int)($data['status'] ?? 0)] ?? '未知';
    }

    public function getSubmitTypeTextAttr($value, array $data): string
    {
        return (string)($data['submit_type'] ?? '') === 'sitemap' ? '站点地图' : '网址清单';
    }
}
