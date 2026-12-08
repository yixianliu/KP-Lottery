<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use app\common\service\TagArticleService;
use think\facade\Db;

/**
 * 标签业务服务（2026-11-19）
 *
 * 列表装饰与「标签使用概览」统一封装，让运营无需逐个点开文章即可判断
 * 哪些标签是空标签、哪些是高频标签。文章数统一走 TagArticleService，
 * 与「查看文章」弹窗、前台标签聚合页保持同一口径。
 */
class TagService
{
    /**
     * 一次批量解析给列表行注入 article_count（关联表 + 栏目 + tags 文本三路合并）。
     * @param array|\think\model\Collection $items
     */
    public static function injectArticleCounts(&$items): void
    {
        $tags = [];
        foreach ($items as $item) {
            $tags[] = [
                'id'    => (int)$item['id'],
                'title' => (string)($item['title'] ?? ''),
                'code'  => (string)($item['code'] ?? ''),
            ];
        }
        if (!$tags) {
            return;
        }
        $map = TagArticleService::articleIdsByTags($tags);
        foreach ($items as &$item) {
            $item['article_count'] = count($map[(int)$item['id']] ?? []);
        }
        unset($item);
    }

    /** 标签数据概览：总数 / 启用 / 已使用 / 空标签 + 使用频次 Top8 */
    public static function summary(): array
    {
        $total = (int)Db::name('fd_tag')->count();
        $enabled = (int)Db::name('fd_tag')->where('status', 1)->count();
        $tags = Db::name('fd_tag')->field('id,title,code,status')->select()->toArray();
        $counts = TagArticleService::articleIdsByTags($tags);
        $top = [];
        $used = 0;
        foreach ($tags as $tag) {
            $cnt = count($counts[(int)$tag['id']] ?? []);
            if ($cnt > 0) {
                $used++;
                $top[] = [
                    'id'    => (int)$tag['id'],
                    'title' => (string)$tag['title'],
                    'code'  => (string)$tag['code'],
                    'count' => $cnt,
                ];
            }
        }
        usort($top, fn($a, $b) => $b['count'] <=> $a['count'] ?: $a['id'] <=> $b['id']);
        $top = array_slice($top, 0, 8);
        return [
            'total'   => $total,
            'enabled' => $enabled,
            'disabled'=> $total - $enabled,
            'used'    => min($used, $total),
            'unused'  => max(0, $total - min($used, $total)),
            'top'     => $top,
        ];
    }

    /**
     * 标签下文章分页列表（后台「查看文章」弹窗数据源）。
     *
     * 只读取轻量字段、不返回正文；文章 id 统一由 TagArticleService 解析，
     * total 取「实际存在的文章」条数，避免孤儿关联造成「有分页无数据」。
     *
     * @param int $tagId 标签 id
     * @param int $page  从 1 开始
     * @param int $limit 单页条数，上限 100
     * @return array{name:string,total:int,list:array,page:int,limit:int}
     */
    public static function articlesOfTag(int $tagId, int $page = 1, int $limit = 20): array
    {
        $page = max(1, $page);
        $limit = max(1, min($limit, 100));
        $result = ['name' => '', 'total' => 0, 'list' => [], 'page' => $page, 'limit' => $limit];

        if ($tagId <= 0) {
            return $result;
        }
        $tag = Db::name('fd_tag')->where('id', $tagId)->field('id,title,code')->find();
        if (!$tag) {
            return $result;
        }
        $result['name'] = (string)$tag['title'];

        $articleIds = TagArticleService::articleIds(is_array($tag) ? $tag : $tag->toArray());
        if (!$articleIds) {
            return $result;
        }

        $makeQuery = fn() => Db::name('fd_article')->whereIn('id', $articleIds);
        $result['total'] = (int)$makeQuery()->count();
        $rows = $makeQuery()
            ->field('id,category_id,title,url,status,views,publish_time')
            ->order('publish_time', 'desc')->order('id', 'desc')
            ->page($page, $limit)->select()->toArray();

        $categoryNames = Db::name('fd_category')->whereIn('id', array_column($rows, 'category_id'))->column('name', 'id');
        foreach ($rows as &$row) {
            $row['category_name'] = (string)($categoryNames[(int)$row['category_id']] ?? '');
        }
        unset($row);

        $result['list'] = $rows;
        return $result;
    }
}
