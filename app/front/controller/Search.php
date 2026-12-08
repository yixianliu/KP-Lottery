<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\ContentService;
use app\front\service\SiteService;
use app\front\service\UrlService;
use think\Response;

class Search extends Base
{
    public function index(): Response
    {
        $keyword = trim((string)$this->request->param('q', ''));
        $result  = ContentService::search(
            $keyword,
            $this->pageNo(),
            (string)$this->request->ip(),
            (string)$this->request->header('user-agent', '')
        );
        return $this->render('search/index', array_merge(
            $this->seo('“' . $keyword . '”的搜索结果', $keyword, (string)(SiteService::settings()['site_name'] ?? '福多多') . '站内搜索：' . $keyword),
            [
                'headerMode' => 'plain',
                'breadcrumb' => ['首页', '搜索'],
                'searchQ'    => htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'),
                'keyword'    => htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8'),
                'list'       => $result['list'],
                'total'      => $result['total'],
                'page'       => $result['page'],
                'pages'      => $result['pages'],
                'baseUrl'    => UrlService::search($keyword),
                'homeUrl'    => UrlService::home(),
                'hotReads'   => ContentService::hotReads(0, 0, 10),
            ]
        ));
    }
}
