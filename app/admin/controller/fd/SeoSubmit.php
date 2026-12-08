<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\SeoSubmit as FdModel;

/**
 * SEO 提交记录（fd_seo_submit）
 *
 * 无备案域名不依赖需要备案的主动推送 API：系统生成待提交清单，
 * 管理员在站长平台手工提交后回到这里标记状态，形成可追溯闭环。
 */
class SeoSubmit extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'engine,engine_name,result,operator';

    protected string|array $defaultSortField = 'id,desc';

    protected string|array $indexField = [
        'id', 'engine', 'engine_name', 'submit_type', 'url_count', 'result',
        'status', 'operator', 'create_time', 'update_time',
    ];

    protected array $batchFields = ['status'];

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }
}
