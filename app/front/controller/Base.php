<?php
declare(strict_types=1);

namespace app\front\controller;

use app\BaseController;
use app\front\service\BreadcrumbService;
use app\front\service\PageKeyService;
use app\front\service\SeoService;
use app\front\service\SiteService;
use app\front\service\TemplateService;
use app\front\service\UrlService;
use think\facade\View;
use think\Response;

/**
 * 前台控制器基类
 * - 统一使用 Think 原生模板引擎（config/view.php 的 view_path 固定到 app/front/view）
 * - 统一拼装 头部 layout/header + 页面主体 + 尾部 layout/footer
 * - 统一注入站点上下文、模板方案（TemplateService）与 SEO 元数据（SeoService）
 *
 * 所有前台页面都经由 render() 输出，因此模板管理与 SEO 管理的后台配置
 * 只需在后台保存一次，即可对所有页面类型（首页/频道/栏目/文章/开奖/走势/工具/搜索/标签/静态页）
 * 同时完成「数据联动 + 渲染联动」，无需逐个控制器改动。
 */
abstract class Base extends BaseController
{
    /** 布局骨架路径：移动端独立站点覆写为 mobile/layout/*，PC 站保持默认 */
    protected function layoutHeader(): string
    {
        return 'layout/header';
    }

    protected function layoutFooter(): string
    {
        return 'layout/footer';
    }

    /**
     * 独立前台模板视图解析：命中模板专属视图副本时优先使用，缺失则回退默认视图。
     * 视图前缀由 TemplateService::resolve() 提供，代号经过后台白名单校验，
     * 这里只做文件存在性判断，不拼接任何外部输入路径。
     */
    protected function templateView(string $name, string $viewSet): string
    {
        if ($viewSet !== '' && preg_match('/^templates\/[a-z0-9_]+$/', $viewSet)) {
            $file = root_path() . 'app' . DIRECTORY_SEPARATOR . 'front' . DIRECTORY_SEPARATOR
                . 'view' . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $viewSet)
                . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $name) . '.html';
            if (is_file($file)) {
                return $viewSet . '/' . $name;
            }
        }
        return $name;
    }

    protected function render(string $template, array $data = [], int $code = 200): Response
    {
        $mode = (string)($data['headerMode'] ?? 'index');
        // 频道页基准升格为「全站内容页基准」：channel / plain / tool 三类板块页
        // 共用同一套骨架样式（front-upgrade.css 的 body.fd-mode-page 作用域），
        // 首页 fd-mode-index 保持独立头部与轮播，不进入该作用域。
        $data['fdPageClass']       = $mode === 'index' ? '' : 'fd-mode-page';
        $data['isIndexHeader']     = $mode === 'index';
        $data['showChannelHeader'] = in_array($mode, ['channel', 'plain', 'tool'], true);
        $data['showMenuNav']       = in_array($mode, ['channel', 'plain', 'tool'], true);
        // 走势图 / 工具页补齐频道页同款图标导航，避免头部层级缺失
        $data['showIndexNav']      = in_array($mode, ['index', 'channel', 'plain', 'tool'], true);
        $data['showToolTopNav']    = $mode === 'tool';
        // 走势图详情页「同级走势图」单行条默认空：仅 Trend@chart / legacyChart 注入实际分组，
        // 其余页面模板的 {notempty name="chartSections"} 稳定跳过，不渲染空板块。
        $data['chartSections']     = (array)($data['chartSections'] ?? []);
        // 2026-11-20：前台搜索条全站下线；变量保留仅为兼容旧模板，不再按首页开启。
        $data['showSearchWrap']    = false;
        // tool 页图标导航已含全部彩种频道，无需再叠一条重复的「频道」快捷菜单
        $data['showChannelMenu']   = !in_array($mode, ['index', 'tool'], true);
        $data['extraCss']          = (array)($data['extraCss'] ?? []);
        // 页面级脚本：统一在 footer 的 jQuery / common.js 之后加载，避免依赖顺序踩坑
        $data['extraJs']           = (array)($data['extraJs'] ?? []);

        $crumbs = [];
        foreach ((array)($data['breadcrumb'] ?? []) as $i => $crumb) {
            $crumbs[] = is_array($crumb)
                ? $crumb
                : ['name' => (string)$crumb, 'url' => $i === 0 ? UrlService::home() : ''];
        }
        // 面包屑最后一级（当前页）也带链接：指向当前请求地址，便于用户复制/回访。
        // 仅当末级尚无 url 时补齐，避免覆盖控制器显式提供的规范地址（如 Trend 各页）。
        // 2026-11-24：面包屑每一层都需要有对应链接（中间层级此前是纯文本 span）。
        // 控制器显式提供的 url 优先，仅对空 url 的层级按当前场景补全。
        $pageInfo = PageKeyService::analyze((string)$this->request->pathinfo());
        $crumbs   = BreadcrumbService::withLinks($crumbs, $pageInfo, (string)$this->request->url(true));
        $data['breadcrumb'] = $crumbs;
        // 面包屑结构化数据（Schema.org BreadcrumbList）：路径明确，可被搜索引擎解析。
        // 首页不渲染面包屑，输出空串由模板 {notempty} 跳过，避免出现无意义的空列表。
        $data['breadcrumbJson'] = $mode === 'index' ? '' : (string)json_encode([
            '@context'        => 'https://schema.org',
            '@type'           => 'BreadcrumbList',
            'itemListElement' => array_values(array_map(static function (array $crumb, int $i): array {
                $item = [
                    '@type'    => 'ListItem',
                    'position' => $i + 1,
                    'name'     => (string)($crumb['name'] ?? ''),
                ];
                if ((string)($crumb['url'] ?? '') !== '') {
                    $item['item'] = (string)$crumb['url'];
                }
                return $item;
            }, $crumbs, array_keys($crumbs))),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

        $page  = (int)($data['page'] ?? 1);
        $pages = max(1, (int)($data['pages'] ?? 1));
        $data['pager'] = [
            'page'      => $page,
            'pages'     => $pages,
            'hasPrev'   => $page > 1,
            'hasNext'   => $page < $pages,
            'prevUrl'   => UrlService::page((string)($data['baseUrl'] ?? ''), max(1, $page - 1)),
            'nextUrl'   => UrlService::page((string)($data['baseUrl'] ?? ''), min($pages, $page + 1)),
            'firstUrl'  => (string)($data['baseUrl'] ?? ''),
            'lastUrl'   => UrlService::page((string)($data['baseUrl'] ?? ''), $pages),
        ];

        // 页面标识（全站唯一的 URL -> page_key 解析出口，已在面包屑阶段解析并缓存）

        // 公共模板变量 -> SEO 解析（覆盖 pageTitle/keywords/description/canonical/robots）
        // 栏目导航抽屉按当前请求路径计算精确选中态（只亮当前栏目/功能，不亮整组）
        $data['drawerCurrentPath'] = (string)$this->request->pathinfo();
        // 底部快捷菜单按当前请求路径计算选中态（首页 / 开奖 / 走势 / 工具 / 预测）
        // 独立移动站使用全彩种总览页作为「走势 / 工具」入口；PC 站入口保持原样。
        $data['bottomNav'] = SiteService::bottomNav(
            (string)$this->request->pathinfo(),
            str_starts_with($this->layoutHeader(), 'mobile/')
        );
        $vars = SeoService::apply(SiteService::context($data), $pageInfo);
        // 2026-11-20：搜索板块全站下线，覆盖后台 home_search_hidden 旧开关；
        // 保留变量与 site 配置读取，后台管理逻辑零改动。
        $vars['showSearchWrap'] = false;

        // 模板解析：注入主题、密度、body class 与渲染开关
        $tpl = TemplateService::resolve($pageInfo);
        $vars = array_merge($vars, [
            'tplCode'          => $tpl['theme'],
            'tplName'          => $tpl['theme_name'],
            'tplDensity'       => $tpl['density'],
            'tplBodyClass'     => $tpl['body_class'],
            'tplBindingName'   => $tpl['binding_name'],
            'tplSource'        => $tpl['source'],
            'tplViewSet'       => (string)($tpl['view_set'] ?? ''),
            'showFooterLinks'  => (int)$tpl['show_footer_links'] === 1,
        ]);
        // 模板方案可关闭首页图标导航与页脚链接区，实现「配置即渲染」联动
        $vars['showIndexNav'] = (bool)($vars['showIndexNav'] ?? false) && (int)$tpl['show_index_nav'] === 1;
        $vars['pageScene']    = $pageInfo['scene'];

        $viewSet = (string)($tpl['view_set'] ?? '');
        $html = View::fetch($this->templateView($this->layoutHeader(), $viewSet), $vars)
            . View::fetch($this->templateView($template, $viewSet), $vars)
            . View::fetch($this->templateView($this->layoutFooter(), $viewSet), $vars);

        return response($html, $code)->contentType('text/html; charset=utf-8');
    }

    protected function json(array $data, int $code = 200): Response
    {
        return json($data, $code);
    }

    protected function notFound(string $message = '页面不存在'): Response
    {
        return $this->render('page/404', [
            'headerMode'  => 'plain',
            'pageTitle'   => $message . '-' . (string)(SiteService::settings()['site_name'] ?? '福多多'),
            'message'     => $message,
            'breadcrumb'  => ['首页', '404'],
            'seoRaw'      => ['title' => $message, 'keywords' => '', 'description' => '', 'robots' => 'noindex,nofollow'],
        ], 404);
    }

    protected function pageNo(): int
    {
        return max(1, (int)$this->request->param('page/d', 1));
    }

    /**
     * 统一 SEO 变量
     * 返回的 seoRaw / siteSeo 是「原始值」，供 SeoService 按优先级逐字段回退；
     * pageTitle / keywords / description 保留为最终兜底，兼容未走新解析链路的场景。
     */
    protected function seo(string $title, string $keywords = '', string $description = '', string $canonical = ''): array
    {
        $settings = SiteService::settings();
        $siteName = (string)($settings['site_name'] ?? '福多多');
        return [
            'pageTitle'   => $title !== '' ? $title . '-' . $siteName : (string)($settings['site_title'] ?? ''),
            'keywords'    => $keywords !== '' ? $keywords : (string)($settings['site_keywords'] ?? ''),
            'description' => $description !== '' ? $description : (string)($settings['site_description'] ?? ''),
            'canonical'   => $canonical !== '' ? $canonical : (string)$this->request->url(true),
            'seoRaw'      => [
                'title'       => $title,
                'keywords'    => $keywords,
                'description' => $description,
                'canonical'   => $canonical,
            ],
            'siteSeo'     => [
                'title'       => (string)($settings['site_title'] ?? ''),
                'keywords'    => (string)($settings['site_keywords'] ?? ''),
                'description' => (string)($settings['site_description'] ?? ''),
            ],
        ];
    }
}
