<?php
declare(strict_types=1);

namespace app\admin\model\fd;

/**
 * fd_member 模型
 */
class Member extends BaseModel
{
    protected $name = 'fd_member';

    /** 密码写入统一哈希，兼容后台新增/编辑与已哈希值 */
    public function setPasswordAttr($value): string
    {
        $value = (string)$value;
        if ($value === '' || str_starts_with($value, '$2y$') || str_starts_with($value, '$argon')) {
            return $value;
        }
        return password_hash($value, PASSWORD_DEFAULT);
    }

}
