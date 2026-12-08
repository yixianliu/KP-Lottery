<?php
declare(strict_types=1);

namespace app\common\service;

use think\facade\Db;

/**
 * 标签 → 文章解析服务（后台「查看文章」弹窗与前台 /tag/{code} 共用唯一口径）
 *
 * 历史数据里 fd_article_tag 的 article_id 可能整体失效（种子关联指向旧库 id，
 * 文章重新采集后主键漂移）。若只按关联表取 id，就会出现「分页有页数、列表暂无数据」。
 * 本服务把三路来源合并，并在调用侧统一以「实际存在的文章」计数，杜绝 total/list 脱钩：
 *  1. fd_article_tag 正式关联（文章已删除的孤儿行自动被 whereIn 过滤）
 *  2. 同 code / 同 name 栏目的文章（本站标签由栏目种子生成，这是最稳的兜底）
 *  3. fd_article.tags 逗号分隔文本（运营在文章表单里手填的标签）
 */
class TagArticleService
{
    /**
     * 批量解析，单次固定 3~4 条查询，标签数量再多也不会 N+1。
     *
     * @param array $tags 每行至少含 id，建议带 title/code
     * @return array<int,int[]> tagId => 去重后的 articleId 列表
     */
    public static function articleIdsByTags(array $tags): array
    {
        $map = [];
        $tagIds = [];
        $normal = [];
        foreach ($tags as $tag) {
            $tagId = (int)($tag['id'] ?? 0);
            if ($tagId <= 0) {
                continue;
            }
            $tagIds[$tagId] = $tagId;
            $normal[$tagId] = [
                'id'    => $tagId,
                'title' => trim((string)($tag['title'] ?? '')),
                'code'  => strtolower(trim((string)($tag['code'] ?? ''))),
            ];
            $map[$tagId] = [];
        }
        if (!$tagIds) {
            return $map;
        }

        // 1) 正式关联表
        foreach (Db::name('fd_article_tag')->whereIn('tag_id', $tagIds)
            ->field('tag_id,article_id')->select() as $row) {
            $tagId = (int)$row['tag_id'];
            if (isset($map[$tagId])) {
                $map[$tagId][] = (int)$row['article_id'];
            }
        }

        // 2) 栏目兜底：优先按 code 精确匹配，匹配不到再按名称（同名栏目可能多个，全部纳入）
        $categories = Db::name('fd_category')->field('id,code,name')->select()->toArray();
        $catToTags = [];
        $matchedCatIds = [];
        $byCode = [];
        $byName = [];
        foreach ($categories as $cat) {
            $byCode[strtolower(trim((string)$cat['code']))][] = (int)$cat['id'];
            $byName[trim((string)$cat['name'])][] = (int)$cat['id'];
        }
        foreach ($normal as $tagId => $tag) {
            $catIds = ($tag['code'] !== '' && isset($byCode[$tag['code']]))
                ? $byCode[$tag['code']]
                : ($tag['title'] !== '' ? ($byName[$tag['title']] ?? []) : []);
            foreach ($catIds as $catId) {
                $catToTags[$catId][] = $tagId;
                $matchedCatIds[$catId] = $catId;
            }
        }
        if ($matchedCatIds) {
            $articles = Db::name('fd_article')->whereIn('category_id', $matchedCatIds)
                ->field('id,category_id')->select()->toArray();
            foreach ($articles as $article) {
                $articleId = (int)$article['id'];
                foreach ($catToTags[(int)$article['category_id']] ?? [] as $tagId) {
                    $map[$tagId][] = $articleId;
                }
            }
        }

        // 3) 文章 tags 文本兜底（一次性取回，逐标签做词边界匹配）
        $textRows = Db::name('fd_article')->where('tags', '<>', '')
            ->field('id,tags')->select()->toArray();
        foreach ($normal as $tagId => $tag) {
            if ($tag['title'] === '') {
                continue;
            }
            foreach ($textRows as $article) {
                $tokens = preg_split('/[,，、\s]+/u', (string)$article['tags']) ?: [];
                if (in_array($tag['title'], $tokens, true)) {
                    $map[$tagId][] = (int)$article['id'];
                }
            }
        }

        foreach ($map as &$ids) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        }
        unset($ids);
        return $map;
    }

    /** 单个标签解析（带 id/title/code 的标签行） */
    public static function articleIds(array $tag): array
    {
        $map = self::articleIdsByTags([$tag]);
        return $map[(int)($tag['id'] ?? 0)] ?? [];
    }

    /**
     * 文章表单保存后，把手填的 tags 文本补写进正式关联表（只增不删，避免误伤既有种子关联）。
     * @return int 新增关联条数
     */
    public static function syncFromArticleText(int $articleId, string $tags): int
    {
        if ($articleId <= 0) {
            return 0;
        }
        $tokens = preg_split('/[,，、\s]+/u', trim($tags)) ?: [];
        $tokens = array_values(array_filter(array_unique(array_map('trim', $tokens))));
        if (!$tokens) {
            return 0;
        }
        try {
            $ids = [];
            foreach (Db::name('fd_tag')->whereIn('title', $tokens)->column('id') as $id) {
                $ids[(int)$id] = (int)$id;
            }
            foreach (Db::name('fd_tag')->whereIn('code', $tokens)->column('id') as $id) {
                $ids[(int)$id] = (int)$id;
            }
            if (!$ids) {
                return 0;
            }
            $exists = Db::name('fd_article_tag')->where('article_id', $articleId)
                ->whereIn('tag_id', $ids)->column('tag_id');
            $now = time();
            $n = 0;
            foreach ($ids as $tagId) {
                if (in_array($tagId, $exists, true)) {
                    continue;
                }
                Db::name('fd_article_tag')->insert([
                    'article_id' => $articleId,
                    'tag_id'     => $tagId,
                    'weigh'      => 0,
                    'status'     => 1,
                    'create_time'=> $now,
                    'update_time'=> $now,
                ]);
                $n++;
            }
            return $n;
        } catch (\Throwable) {
            // 标签关联是附加索引，写失败不得阻断文章保存
            return 0;
        }
    }
}
