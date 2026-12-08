<?php
declare(strict_types=1);

namespace app\front\controller;

use app\common\service\UnfiledSeoService;
use app\front\service\ContentService;
use app\front\service\UrlService;
use think\Response;

class Index extends Base
{
    /** 首页：logo + 图标导航 + 搜索 + 三栏 Tab + 各彩种 list-box 墙 */
    public function index(): Response
    {
        $home = ContentService::home();
        return $this->render('index/index', array_merge($this->seo(''), [
            'headerMode' => 'index',
            'activeNav'  => '',
            'canonical'  => UrlService::home(),
            'tabs'       => $home['tabs'],
            'latest'     => $home['latest'],
            'recommend'  => $home['recommend'],
            'boxes'      => $home['boxes'],
            'legacyBoxes' => $home['legacyBoxes'],
            'gridBoxes'   => $home['gridBoxes'],
            'latestArticles' => $home['latestArticles'],
        ]));
    }

    /**
     * XML 站点地图（无备案域名适配）
     * 绝对域名、更新频率与优先级由 UnfiledSeoService 统一生成，
     * 后台「SEO 管理 → Sitemap 预览」与此处同源，避免两处口径漂移。
     */
    public function sitemap(): Response
    {
        $result = UnfiledSeoService::sitemapXml();
        return response($result['xml'])->contentType('application/xml; charset=utf-8');
    }

    /** robots.txt（与后台预览同源，含绝对 Sitemap 地址） */
    public function robots(): Response
    {
        return response(UnfiledSeoService::robotsTxt())->contentType('text/plain; charset=utf-8');
    }
}
