<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\SeoEngine as FdModel;

/**
 * 搜索引擎接入管理（fd_seo_engine）
 *
 * 无备案域名场景下的站点验证出口：Google / Bing / Yandex / 搜狗 / 360 默认可用，
 * 百度标记为「需要备案」且默认关闭。标准 CRUD 由 FdCrud 提供。
 */
class SeoEngine extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'engine,name,remark';

    protected string|array $defaultSortField = 'weigh,asc';

    protected string|array $indexField = [
        'id', 'engine', 'name', 'site_url', 'verify_type', 'verify_content', 'verify_file',
        'filing_required', 'enabled', 'weigh', 'status', 'remark', 'create_time', 'update_time',
    ];

    protected array $batchFields = ['status', 'enabled', 'filing_required', 'weigh'];

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }
}
