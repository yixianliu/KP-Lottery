<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\ContentService;
use app\front\service\UrlService;
use think\Response;

class Article extends Base
{
    /** 文章详情 /{栏目}/{ID}.html */
    public function index(string $cat = '', string $id = ''): Response
    {
        $article = ContentService::article($cat, $id);
        if (!$article) {
            return $this->notFound('文章不存在或已下线');
        }
        return $this->render('article/index', array_merge(
            $this->seo($article['title'], '', mb_substr($article['summary'], 0, 150), '/' . $cat . '/' . $id . '.html'),
            [
                'headerMode'  => 'channel',
                'activeNav'   => (string)($article['lottery']['code'] ?? ''),
                // 文章页面包屑补齐「当前文章标题」末级，父级指向频道页与栏目列表页，
                // 每级均有独立、可回访的规范地址（此前栏目级错误地指向文章自身）。
                'breadcrumb'  => [
                    ['name' => '首页', 'url' => UrlService::home()],
                    ['name' => (string)($article['lottery']['name'] ?? ''), 'url' => (string)($article['lotteryUrl'] ?? UrlService::home())],
                    ['name' => (string)($article['category']['name'] ?? ''), 'url' => (string)($article['categoryUrl'] ?? UrlService::home())],
                    ['name' => (string)$article['title'], 'url' => '/' . $cat . '/' . $id . '.html'],
                ],
                // 2026-11-18 需求：文章详情标签板块改为所属频道的栏目板块
                'boardTags'     => ContentService::subnav(
                    (int)($article['lottery']['id'] ?? 0),
                    (string)($article['lottery']['code'] ?? '')
                ),
                'boardTagLabel' => '栏目',
                // 2026-11-29：PC「其它人还看过」与「热点关注」同版式，按两列各 5 条分组；
                // 移动站走独立模板与平铺 alsoViewed，不受此分组影响。
                'alsoViewedColumns' => array_chunk($article['alsoViewed'], 5),
                'article'     => $article,
                'originId'    => $id,
            ]
        ));
    }
}
