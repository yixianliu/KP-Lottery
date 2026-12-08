<?php
declare(strict_types=1);

namespace app\front\controller;

use app\front\service\ContentService;
use app\front\service\SiteService;
use app\front\service\UrlService;
use think\Response;

class Page extends Base
{
    public function about(): Response
    {
        $settings = SiteService::settings();
        return $this->render('page/about', array_merge($this->seo('关于我们'), [
            'headerMode' => 'plain',
            'breadcrumb' => [
                ['name' => '首页', 'url' => UrlService::home()],
                ['name' => '关于我们', 'url' => '/about.html'],
            ],
            'aboutText'  => $settings['site_description'],
            'siteName'   => $settings['site_name'],
        ]));
    }

    public function tag(string $code = ''): Response
    {
        $result = ContentService::tag($code, $this->pageNo());
        return $this->render('category/list', array_merge(
            $this->seo($result['tag']['name'] . '标签聚合'),
            [
                'headerMode'  => 'channel',
                // 站内没有独立的标签索引页，取消指向 /tag.html 的无效中间层级，
                // 直接「首页 > 当前标签」，两级均指向真实可访问地址。
                'breadcrumb'  => [
                    ['name' => '首页', 'url' => UrlService::home()],
                    ['name' => (string)$result['tag']['name'], 'url' => UrlService::tag($code)],
                ],
                'lottery'     => SiteService::lottery('3d'),
                // 标签聚合页复用栏目列表模板，但没有 boardTags；关闭门户抬头避免未定义变量。
                'showPortalHeading' => false,
                'category'    => $result['tag'],
                'list'        => $result['list'],
                'hotFocus'    => ContentService::hotFocusLinks(),
                'page'        => $result['page'],
                'pages'       => $result['pages'],
                'total'       => $result['total'],
                'baseUrl'     => UrlService::tag($code),
                'listTitle'   => $result['tag']['name'],
            ]
        ));
    }
}
