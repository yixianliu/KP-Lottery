<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Member as FdModel;
use app\admin\service\fd\AuditService;

/**
 * fd_member 管理
 * index / add / edit / del / sortable 由 Backend Trait 提供，权限节点为 fd/member/*
 * 新增密码经模型 setPasswordAttr 自动哈希，验证器 scene(add) 已强制长度 6~32 位。
 */
class Member extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'username,nickname,mobile';

    protected string|array $defaultSortField = 'id,desc';

    /** 列表永不返回密码哈希与盐值 */
    protected string|array $indexField = [
        'id', 'username', 'nickname', 'mobile', 'email', 'last_login_time',
        'last_login_ip', 'weigh', 'status', 'create_time', 'update_time',
    ];

    protected bool $modelSceneValidate = true;

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /** 重置会员密码（长度校验在 AuditService 内完成） */
    public function resetPassword(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        try {
            AuditService::resetMemberPassword(
                (int)$this->request->post('id/d', 0),
                (string)$this->request->post('password/s', '')
            );
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $this->success('密码重置成功');
    }
}
