<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;

/**
 * 前后台联动同步服务
 * 后台改栏目代码 / 彩种代码后，一键重建文章伪静态地址与首页标记
 */
class SyncService
{
    public static function rebuildArticleUrls(): int
    {
        $categories = Db::name('fd_category')->column('code', 'id');
        $n = 0;
        Db::name('fd_article')->field('id,url,category_id')->chunk(200, function ($rows) use ($categories, &$n) {
            foreach ($rows as $row) {
                $origin = '';
                if (preg_match('#/(\d+)\.html$#', (string)$row['url'], $m)) {
                    $origin = $m[1];
                }
                if ($origin === '') {
                    $origin = (string)$row['id'];
                }
                $catCode = (string)($categories[(int)$row['category_id']] ?? '3d');
                $newUrl  = '/' . $catCode . '/' . $origin . '.html';
                if ($newUrl !== (string)$row['url']) {
                    Db::name('fd_article')->where('id', (int)$row['id'])->update([
                        'url' => $newUrl, 'origin_id' => $origin, 'update_time' => time(),
                    ]);
                    $n++;
                }
            }
        });
        SiteCacheService::flush();
        return $n;
    }

    /**
     * 重建指定文章的伪静态地址（依据当前栏目代码）。
     * 批量改「彩种 / 栏目」后调用：栏目代码参与 URL 组成，不重建会让前台链接指向旧栏目。
     */
    public static function rebuildArticleUrlsByIds(array $ids): int
    {
        $ids = array_values(array_filter(array_unique(array_map('intval', $ids)), fn($id) => $id > 0));
        if (!$ids) {
            return 0;
        }
        $categories = Db::name('fd_category')->column('code', 'id');
        $rows = Db::name('fd_article')->whereIn('id', $ids)->field('id,url,category_id,origin_id')->select();
        $n = 0;
        foreach ($rows as $row) {
            $origin = '';
            if (preg_match('#/(\d+)\.html$#', (string)$row['url'], $m)) {
                $origin = $m[1];
            }
            if ($origin === '' && (string)$row['origin_id'] !== '') {
                $origin = (string)$row['origin_id'];
            }
            if ($origin === '') {
                $origin = (string)$row['id'];
            }
            $catCode = (string)($categories[(int)$row['category_id']] ?? '3d');
            $newUrl = '/' . $catCode . '/' . $origin . '.html';
            if ($newUrl !== (string)$row['url']) {
                Db::name('fd_article')->where('id', (int)$row['id'])->update([
                    'url'        => $newUrl,
                    'origin_id'  => $origin,
                    'update_time' => time(),
                ]);
                $n++;
            }
        }
        return $n;
    }

    /**
     * 重建单篇文章的伪静态地址（依据当前栏目代码）
     * 用于文章新增/编辑/栏目变更后，保证前台链接永不失效。
     */
    public static function rebuildArticleUrl(int $id): void
    {
        $row = Db::name('fd_article')->where('id', $id)->field('id,url,category_id,origin_id')->find();
        if (!$row) {
            return;
        }
        $origin = '';
        if (preg_match('#/(\d+)\.html$#', (string)$row['url'], $m)) {
            $origin = $m[1];
        }
        if ($origin === '' && (string)$row['origin_id'] !== '') {
            $origin = (string)$row['origin_id'];
        }
        if ($origin === '') {
            $origin = (string)$row['id'];
        }
        $catCode = (string)Db::name('fd_category')->where('id', (int)$row['category_id'])->value('code');
        if ($catCode === '') {
            $catCode = '3d';
        }
        $newUrl = '/' . $catCode . '/' . $origin . '.html';
        if ($newUrl !== (string)$row['url']) {
            Db::name('fd_article')->where('id', $id)->update([
                'url'        => $newUrl,
                'origin_id'  => $origin,
                'update_time' => time(),
            ]);
        }
    }

    /** 按首页板块配置回填文章的首页标记，保证后台配置立刻反映到前台 */
    public static function syncHomeFlags(): int
    {
        Db::name('fd_article')->where('id', '>', 0)->update([
            'home_today' => 0, 'home_recommend' => 0, 'home_hot' => 0, 'home_lottery' => 0,
        ]);
        $blocks = Db::name('fd_block')->where('status', 1)->order('weigh', 'asc')->select()->toArray();
        $n = 0;
        foreach ($blocks as $block) {
            $field = match ((string)$block['data_source']) {
                'today' => 'home_today', 'recommend' => 'home_recommend',
                'hot' => 'home_hot', 'lottery' => 'home_lottery', default => '',
            };
            if ($field === '') {
                continue;
            }
            $q = Db::name('fd_article')->where('status', 1);
            if ((string)$block['data_source'] === 'lottery' && $block['lottery_code'] !== '') {
                $lotteryId = (int)Db::name('fd_lottery')->where('code', $block['lottery_code'])->value('id');
                $q->where('lottery_id', $lotteryId);
            } elseif ($block['category_code'] !== '') {
                $categoryId = (int)Db::name('fd_category')->where('code', $block['category_code'])->value('id');
                $q->where('category_id', $categoryId);
            }
            $ids = $q->order('publish_time', 'desc')->order('id', 'desc')
                ->limit((int)$block['limit_num'])->column('id');
            if ($ids) {
                if ((string)$block['data_source'] === 'hot') {
                    foreach ($ids as $i => $id) {
                        Db::name('fd_article')->where('id', $id)->update(['home_hot' => 1, 'hot_rank' => $i + 1]);
                    }
                } else {
                    Db::name('fd_article')->whereIn('id', $ids)->update([$field => 1]);
                }
                $n += count($ids);
            }
        }
        SiteCacheService::flush();
        return $n;
    }
}
