<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Expert as FdModel;
use app\admin\service\fd\AuditService;

/**
 * fd_expert 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/expert/*
 */
class Expert extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'realname,mobile,email';

    protected string|array $defaultSortField = 'id,desc';

    /** 排除 intro 大文本列 */
    protected string|array $indexField = [
        'id', 'member_id', 'realname', 'mobile', 'email', 'qq', 'category_id',
        'audit_status', 'remark', 'admin_id', 'weigh', 'status',
        'create_time', 'update_time',
    ];

    protected array $batchFields = ['status', 'audit_status'];

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /** 审核达人入驻申请：status 0待审 1通过 2拒绝 */
    public function audit(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        try {
            AuditService::auditExpert(
                (int)$this->request->post('id/d', 0),
                (int)$this->request->post('status/d', 0),
                (string)$this->request->post('remark/s', ''),
                (int)($this->auth->id ?? 0)
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('审核完成');
    }
}
