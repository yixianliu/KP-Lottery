<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;

/** 达人入驻审核 + 文章批量发布，均带事务与前后台缓存清理 */
class AuditService
{
    public static function auditExpert(int $id, int $status, string $remark = '', int $adminId = 0): bool
    {
        if (!in_array($status, [0, 1, 2], true)) {
            throw new \InvalidArgumentException('审核状态不合法');
        }
        $row = Db::name('fd_expert')->where('id', $id)->find();
        if (!$row) {
            throw new \RuntimeException('申请记录不存在');
        }
        Db::startTrans();
        try {
            Db::name('fd_expert')->where('id', $id)->update([
                'audit_status' => $status, 'remark' => $remark, 'admin_id' => $adminId,
                'update_time' => time(),
            ]);
            if ($status === 2) {
                // 拒绝后会员状态不受影响，可重新申请
                Db::name('fd_expert')->where('id', $id)->update(['status' => 1]);
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            throw $e;
        }
        SiteCacheService::flush();
        return true;
    }

    /**
     * 文章批量操作
     * @param array  $ids    文章ID
     * @param string $action publish|unpublish|recommend|unrecommend|top|untop|today|untoday|hot|unhot|lottery|unlottery
     */
    public static function batchArticles(array $ids, string $action): int
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) {
            return 0;
        }
        $map = [
            'publish'      => ['status', 1], 'unpublish'    => ['status', 0],
            'recommend'    => ['home_recommend', 1], 'unrecommend' => ['home_recommend', 0],
            'top'          => ['is_top', 1], 'untop'        => ['is_top', 0],
            'today'        => ['home_today', 1], 'untoday'   => ['home_today', 0],
            'hot'          => ['home_hot', 1], 'unhot'       => ['home_hot', 0],
            'lottery'      => ['home_lottery', 1], 'unlottery' => ['home_lottery', 0],
        ];
        if (!isset($map[$action])) {
            throw new \InvalidArgumentException('未知批量操作：' . $action);
        }
        [$field, $value] = $map[$action];
        $n = Db::name('fd_article')->whereIn('id', $ids)->update([
            $field => $value, 'update_time' => time(),
        ]);
        SiteCacheService::flush();
        return $n;
    }

    public static function resetMemberPassword(int $id, string $password): bool
    {
        if (strlen($password) < 6 || strlen($password) > 32) {
            throw new \InvalidArgumentException('密码长度需为 6~32 位');
        }
        if (!Db::name('fd_member')->where('id', $id)->value('id')) {
            throw new \RuntimeException('会员不存在');
        }
        return (bool)Db::name('fd_member')->where('id', $id)->update([
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'update_time' => time(),
        ]);
    }
}
