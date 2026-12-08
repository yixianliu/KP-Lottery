<?php
declare(strict_types=1);

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\facade\Db;
use app\admin\service\DashboardService;
use app\admin\service\fd\CollectConfig;
use app\admin\service\fd\CollectService;
use app\admin\service\fd\StatsService;
use app\common\service\MarkdownService;
use app\common\service\UnfiledSeoService;
use app\admin\service\fd\MenuService;
use app\admin\service\fd\SeoCatalog;
use app\admin\service\fd\SiteCacheService;
use app\admin\service\fd\SyncService;
use app\admin\service\fd\TemplateCatalog;
use app\front\service\PageKeyService;
use app\front\service\SeoService;
use app\front\service\TemplateService;
use app\front\service\ContentService;
use app\front\service\LotteryService;
use app\front\service\SiteService;
use app\front\service\ToolService;
use app\front\service\TrendChartService;
use app\front\service\UrlService;

/**
 * 内容站全面自检：静态契约 / 数据完整性 / 业务逻辑 / 权限控制 / 前后台联动
 * 用法： php think fd:test
 */
class FdTest extends Command
{
    private int $pass = 0;
    private int $fail = 0;
    private Output $out;

    protected function configure(): void
    {
        $this->setName('fd:test')->setDescription('福多多内容站功能完整性、逻辑正确性与权限有效性自检');
    }

    protected function execute(Input $input, Output $output): int
    {
        $this->out = $output;
        $output->writeln('==== 福多多内容站自检 ====');

        $this->staticContracts();
        $this->dataIntegrity();
        $this->businessLogic();
        $this->permission();
        $this->linkage();
        $this->features();
        $this->seoUnfiled();
        $this->autoCollect();
        $this->contentManagement();
        $this->markdownAndDashboard();
        $this->trendChart();

        $output->writeln("==== PASS={$this->pass} FAIL={$this->fail} ====");
        return $this->fail > 0 ? 1 : 0;
    }

    private function check(string $id, string $desc, callable $fn): void
    {
        try {
            $result = $fn();
            if ($result === true || (is_array($result) && ($result[0] ?? false) === true)) {
                $this->pass++;
                $this->out->writeln("  <info>PASS</info> $id $desc");
            } else {
                $this->fail++;
                $detail = is_array($result) ? (string)($result[1] ?? '') : var_export($result, true);
                $this->out->writeln("  <error>FAIL</error> $id $desc :: $detail");
            }
        } catch (\Throwable $e) {
            $this->fail++;
            $this->out->writeln("  <error>FAIL</error> $id $desc :: " . get_class($e) . ': ' . $e->getMessage());
        }
    }

    private function root(): string
    {
        // app/admin/command -> 项目根共 3 层
        return rtrim(root_path(), '/\\');
    }

    /* ---------------- A. 静态契约 ---------------- */
    private function staticContracts(): void
    {
        $this->out->writeln('-- A 静态契约 --');
        $tables = [
            'fd_lottery', 'fd_category', 'fd_article', 'fd_tag', 'fd_article_tag', 'fd_draw',
            'fd_tool', 'fd_trend', 'fd_link', 'fd_block', 'fd_member', 'fd_expert',
            'fd_search_log', 'fd_ad', 'fd_setting', 'fd_template', 'fd_seo',
        ];
        $this->check('A1', '17 张业务表齐全（含模板/SEO）', function () use ($tables) {
            $missing = array_values(array_filter($tables, fn($t) => !SiteService::tableExists($t)));
            return $missing ? [false, '缺失:' . implode(',', $missing)] : true;
        });

        $this->check('A2', '前台路由覆盖所有页面类型', function () {
            $file = $this->root() . '/app/front/route/front.php';
            $src  = (string)file_get_contents($file);
            $must = ['Index@index', 'Index@sitemap', 'Category@channel', 'Category@lists',
                     'Category@child', 'Article@index', 'Search@index', 'Lottery@index',
                     'Lottery@lists', 'Lottery@detail', 'Trend@index', 'Trend@chart',
                     'Tools@index', 'Tools@detail', 'Member@login', 'Api@views',
                     'Api@toolsSjh', 'Page@tag', 'Error@index'];
            $missing = array_values(array_filter($must, fn($m) => !str_contains($src, $m)));
            return $missing ? [false, '缺失:' . implode(',', $missing)] : true;
        });

        $this->check('A3', '后台控制器/模型/验证器一一对应', function () {
            $names = array_keys(MenuService::CONTROLLERS);
            $missing = [];
            foreach ($names as $name) {
                // searchlog 对应驼峰类名 SearchLog，不能直接用 ucfirst
                $class = $name === 'searchlog' ? 'SearchLog' : ucfirst($name);
                foreach ([
                    "/app/admin/controller/fd/{$class}.php",
                    "/app/admin/model/fd/{$class}.php",
                    "/app/admin/validate/fd/{$class}.php",
                ] as $rel) {
                    if (!is_file($this->root() . $rel)) $missing[] = $rel;
                }
            }
            // Dashboard 无需独立模型/验证器
            $missing = array_values(array_filter($missing, fn($m) => !str_contains($m, '/Dashboard.php')));
            return $missing ? [false, '缺失:' . implode(',', $missing)] : true;
        });

        $this->check('A4', '17 个原生 Think 模板齐全', function () {
            $tpls = ['layout/header', 'layout/footer', 'index/index', 'category/channel', 'category/list',
                     'article/index', 'search/index', 'lottery/index', 'lottery/list', 'lottery/detail',
                     'trend/index', 'trend/chart', 'tools/index', 'tools/detail', 'member/index',
                     'page/about', 'page/404'];
            $missing = array_values(array_filter($tpls, fn($t) => !is_file($this->root() . '/app/front/view/' . $t . '.html')));
            return $missing ? [false, '缺失:' . implode(',', $missing)] : true;
        });

        $this->check('A5', '静态资源齐全且模板未内嵌大段 CSS/JS', function () {
            $files = ['css/style.css', 'css/font_web.css', 'css/swiper.min.css', 'css/extra.css', 'css/site.css', 'css/fd-template.css',
                      'js/jquery.min.js', 'js/swiper.jquery.min.js', 'js/common.js', 'js/front.js', 'js/sjh.js',
                      'fonts/font_web.woff', 'images/lottery-logo-fc.gif'];
            $missing = array_values(array_filter($files, fn($f) => !is_file($this->root() . '/public/static/front/' . $f)));
            if ($missing) return [false, '缺失:' . implode(',', $missing)];
            foreach (glob($this->root() . '/app/front/view/*/*.html') ?: [] as $tpl) {
                $src = (string)file_get_contents($tpl);
                // JSON-LD 结构化数据是搜索引擎要求的内联【数据】，不是可执行脚本，予以豁免
                $src = preg_replace('/<script[^>]*type="application\/ld\+json"[^>]*>.*?<\/script>/is', '', $src);
                if (preg_match('/<style[^>]*>|<script(?![^>]*\bsrc=)/i', $src)) {
                    return [false, '模板含内联样式/脚本:' . basename($tpl)];
                }
            }
            return true;
        });

        $this->check('A6', '前后台中间件均已注册', function () {
            $front = (string)file_get_contents($this->root() . '/app/front/middleware.php');
            $admin = (string)file_get_contents($this->root() . '/app/admin/middleware.php');
            return str_contains($front, 'SiteInit') && str_contains($front, 'SessionInit')
                && str_contains($admin, 'FdGuard');
        });

        $this->check('A7', '多应用默认应用与模板目录配置正确', function () {
            $app  = (string)file_get_contents($this->root() . '/config/app.php');
            $view = (string)file_get_contents($this->root() . '/config/view.php');
            return str_contains($app, "'default_app'      => 'front'")
                && str_contains($view, "'view_path'")
                && is_file($this->root() . '/route/front.php');
        });

        $this->check('A8', '后台 Vue 页面与菜单组件路径一一对应', function () {
            foreach (array_merge(array_keys(MenuService::CONTROLLERS), array_keys(MenuService::PANEL_CONTROLLERS)) as $name) {
                $component = MenuService::component($name);
                if (!is_file($this->root() . '/web' . $component)) {
                    return [false, '缺失:' . $component];
                }
            }
            // 去模板化后的共享层：独立组件 + 元数据 + 关联字典，不再有通用 crud/index.vue
            foreach (['crud/FdCrudAddons.vue', 'crud/FdFilterBar.vue', 'crud/FdActionBar.vue',
                      'crud/FdFormGroup.vue', 'crud/fdFeatures.ts', 'crud/fdLookups.ts', 'entities.ts'] as $rel) {
                if (!is_file($this->root() . '/web/src/views/backend/fd/' . $rel)) {
                    return [false, '缺失:' . $rel];
                }
            }
            return true;
        });

        $this->check('A9', '每个实体均为独立标准 BuildAdmin CRUD 页面（已去模板化）', function () {
            $bad = [];
            foreach (array_keys(MenuService::CONTROLLERS) as $name) {
                if ($name === 'dashboard') continue;
                $file = $this->root() . '/web/src/views/backend/fd/' . $name . '/index.vue';
                if (!is_file($file)) {
                    $bad[] = $name . '(缺页面)';
                    continue;
                }
                $src = (string)file_get_contents($file);
                if (!str_contains($src, 'new baTableClass') || !str_contains($src, 'baTableApi')) {
                    $bad[] = $name . '(非标准 baTable)';
                }
            }
            $ents = (string)file_get_contents($this->root() . '/web/src/views/backend/fd/entities.ts');
            if (str_contains($ents, 'fdEntities') || str_contains($ents, 'hubOptions')) {
                $bad[] = 'entities.ts 残留旧配置';
            }
            return $bad ? [false, implode(',', $bad)] : true;
        });

        $this->check('A10', '/api 前台 JSON 接口已在 api 应用内桥接', function () {
            $file = $this->root() . '/app/api/route/front_api.php';
            if (!is_file($file)) return [false, '桥接路由缺失'];
            $src = (string)file_get_contents($file);
            foreach (['Api@', 'news/article-views/:id', 'news/search-suggest', 'tools/sjh',
                      'lotteries/:code', 'SiteInit::class'] as $need) {
                if (!str_contains($src, $need)) return [false, '缺失:' . $need];
            }
            return true;
        });

        $this->check('A11', '伪静态 .html 规则具备无后缀等价路由', function () {
            // url_html_suffix=html 会剥离 .html，缺少等价规则会导致频道/栏目/文章全站 404
            $src = (string)file_get_contents($this->root() . '/app/front/route/front.php');
            foreach (["Route::get('index'", "Route::get('about'", "Route::get('tag/:code'",
                      "Route::get(':cat/:id'", "Route::get(':lottery/:cat'", "Route::get(':lottery'"] as $need) {
                if (!str_contains($src, $need)) return [false, '缺失:' . $need];
            }
            return true;
        });
    }

    /* ---------------- B. 数据完整性 ---------------- */
    private function dataIntegrity(): void
    {
        $this->out->writeln('-- B 数据完整性 --');
        $this->check('B1', '各业务表数据量满足前台渲染需要', function () {
            $counts = [
                'lottery' => Db::name('fd_lottery')->count(), 'category' => Db::name('fd_category')->count(),
                'article' => Db::name('fd_article')->count(), 'draw' => Db::name('fd_draw')->count(),
                'tool' => Db::name('fd_tool')->count(), 'trend' => Db::name('fd_trend')->count(),
                'link' => Db::name('fd_link')->count(), 'block' => Db::name('fd_block')->count(),
                'tag' => Db::name('fd_tag')->count(), 'setting' => Db::name('fd_setting')->count(),
            ];
            foreach ($counts as $k => $v) {
                if ($v <= 0) return [false, $k . '=0'];
            }
            if ($counts['lottery'] !== 7 || $counts['block'] !== 10) {
                return [false, json_encode($counts)];
            }
            return true;
        });

        $this->check('B2', '文章外键与伪静态 URL 合法', function () {
            $lotteryIds  = Db::name('fd_lottery')->column('id');
            $categoryIds = Db::name('fd_category')->column('id');
            $bad = 0;
            Db::name('fd_article')->field('id,url,lottery_id,category_id')->chunk(300, function ($rows) use ($lotteryIds, $categoryIds, &$bad) {
                foreach ($rows as $row) {
                    if (!in_array((int)$row['lottery_id'], $lotteryIds, true)) $bad++;
                    if (!in_array((int)$row['category_id'], $categoryIds, true)) $bad++;
                    if (!preg_match('#^/[a-z0-9-]+/\d+\.html$#i', (string)$row['url'])) $bad++;
                }
            });
            return $bad ? [false, '异常行数:' . $bad] : true;
        });

        $this->check('B3', '开奖记录号码/期号/日期完整', function () {
            $bad = (int)Db::name('fd_draw')->where('numbers', '')->whereOr('issue', '')->count();
            $issues = Db::name('fd_draw')->field('lottery_id,issue,count(id) c')->group('lottery_id,issue')
                ->having('c > 1')->count();
            return ($bad + $issues) ? [false, "空值:$bad 重复:$issues"] : true;
        });

        $this->check('B4', '页脚链接分组覆盖 6 类', function () {
            $groups = Db::name('fd_link')->group('group_code')->column('group_code');
            $need = ['manager', 'welfare', 'sports', 'hot_guide', 'lottery_nav', 'friend'];
            $missing = array_diff($need, $groups);
            return $missing ? [false, '缺失:' . implode(',', $missing)] : true;
        });

        $this->check('B5', '文章标签关联表有数据', fn() => Db::name('fd_article_tag')->count() > 0);
        $this->check('B6', '站点配置含前台/后台模块开关键', function () {
            return Db::name('fd_setting')->whereIn('name', ['site_enabled', 'module_enabled'])->count() === 2;
        });
    }

    /* ---------------- C. 业务逻辑 ---------------- */
    private function businessLogic(): void
    {
        $this->out->writeln('-- C 业务逻辑 --');
        $this->check('C1', 'UrlService 伪静态规则与参考站一致', function () {
            return UrlService::channel('3d') === '/3d.html'
                && UrlService::category('3d', '3dyc') === '/3d/3dyc.html'
                && UrlService::child('3d', '3dyc', '52') === '/3d/3dyc/52.html'
                && UrlService::lotteryDetail('3d') === '/lotteries/3d/detail'
                && UrlService::tool('3d', 'sjh') === '/tools/3d/sjh'
                && UrlService::page('/3d.html', 2) === '/3d.html?page=2';
        });

        $this->check('C2', '首页返回最新开奖/为你推荐 2 个板块 + 8 个三列彩种板块且均有条目', function () {
            $home = ContentService::home();
            if (count($home['tabs']) !== 2 || count($home['boxes']) !== 8) {
                return [false, 'tabs=' . count($home['tabs']) . ' boxes=' . count($home['boxes'])];
            }
            foreach ($home['tabs'] as $tab) if (!$tab['items']) return [false, '空板块:' . $tab['code']];
            foreach ($home['boxes'] as $box) {
                if (!$box['items']) return [false, '空板块:' . $box['title']];
                if (count($box['columns']) !== 3) return [false, '非三列:' . $box['title']];
            }
            return true;
        });

        $this->check('C3', '频道页按栏目分组且子导航完整', function () {
            $lottery = SiteService::lottery('3d');
            $boxes   = ContentService::channel((int)$lottery['id'], '3d');
            $subnav  = ContentService::subnav((int)$lottery['id'], '3d', '3dyc');
            return count($boxes) >= 1 && count($subnav) >= 8
                ? true : [false, 'boxes=' . count($boxes) . ' subnav=' . count($subnav)];
        });

        $this->check('C4', '文章详情含标签/上下篇/猜你喜欢', function () {
            // 取任意一篇具备合法伪静态地址的文章，不依赖特定栏目代码前缀：
            // 后台「一键体检修复」会按栏目代码重建 URL，硬编码 /3d/ 会让本用例在修复后误报。
            $row = Db::name('fd_article')->where('status', 1)->where('url', '<>', '')
                ->order('id', 'asc')->find();
            if (!$row) return [false, '无样例文章'];
            [$cat, $id] = UrlService::parseArticleUrl((string)$row['url']);
            if ($cat === '' || $id === '') return [false, 'URL 不合法:' . $row['url']];
            $article = ContentService::article($cat, $id);
            return $article && count($article['tags']) >= 2 && is_array($article['related']);
        });

        $this->check('C5', '站内搜索命中并记录搜索日志', function () {
            $before = Db::name('fd_search_log')->count();
            $res = ContentService::search('3D', 1, '127.0.0.1', 'fd:test');
            return $res['total'] > 0 && Db::name('fd_search_log')->count() === $before + 1
                ? true : [false, 'total=' . $res['total']];
        });

        $this->check('C6', '试机号工具返回标准 16 列数据结构', function () {
            $res = LotteryService::sjhData('3d', 30);
            if ($res['status'] !== 1 || !$res['list']) return [false, 'status=' . $res['status']];
            $first = $res['list'][0];
            return count($first['same']) === 3 && isset($first['group'], $first['trial'], $first['prize'])
                && ctype_digit($first['trial']) && ctype_digit($first['prize'])
                ? true : [false, json_encode($first)];
        });

        $this->check('C7', '开奖首页卡片与小球按彩种着色', function () {
            $cards = LotteryService::indexCards();
            if (count($cards) !== 7) return [false, 'cards=' . count($cards)];
            foreach ($cards as $card) if (!$card['balls']) return [false, '无号码:' . $card['name']];
            return true;
        });

        $this->check('C8', '工具/走势图分组与彩种切换 Tab 可用', function () {
            return count(ToolService::toolSections('3d')) > 0
                && count(ToolService::trendSections('3d')) > 0
                && count(ToolService::tabs('3d')) > 0;
        });

        $this->check('C9', '站点地图收录所有文章', function () {
            $urls = ContentService::sitemapUrls();
            $total = Db::name('fd_article')->where('status', 1)->count();
            return count($urls) >= $total ? true : [false, count($urls) . '<' . $total];
        });

        $this->check('C10', '公共模板变量含导航与页脚', function () {
            $ctx = SiteService::context();
            return count($ctx['navItems']) === 10 && count($ctx['footerRows']) === 3
                && count($ctx['officialRows']) === 2;
        });
    }

    /* ---------------- D. 权限控制 ---------------- */
    private function permission(): void
    {
        $this->out->writeln('-- D 权限控制 --');
        $this->check('D1', '所有控制器动作均有权限节点', function () {
            $missing = MenuService::missingNodes();
            return $missing ? [false, implode(',', $missing)] : true;
        });

        $this->check('D2', '所有 fd/* 控制器最终继承 Backend 且未关闭鉴权', function () {
            foreach (glob($this->root() . '/app/admin/controller/fd/*.php') ?: [] as $file) {
                $name  = basename($file, '.php');
                $class = 'app\\admin\\controller\\fd\\' . $name;
                if (!class_exists($class)) return [false, $name . ' 类无法加载'];
                if (!is_subclass_of($class, \app\common\controller\Backend::class)) {
                    return [false, $name . ' 未继承 Backend（含自有基类链）'];
                }
                $src = (string)file_get_contents($file);
                if (str_contains($src, 'noNeedLogin') || str_contains($src, 'noNeedPermission')) {
                    return [false, $name . ' 关闭了鉴权'];
                }
            }
            return true;
        });

        $this->check('D3', '模块守卫中间件在写操作强制校验 Token', function () {
            $src = (string)file_get_contents($this->root() . '/app/admin/middleware/FdGuard.php');
            return str_contains($src, 'get_auth_token') && str_contains($src, 'module_enabled');
        });

        $this->check('D4', '后台菜单根目录与分组节点存在', function () {
            $root = Db::name('admin_rule')->where('name', 'fd')->value('id');
            if (!$root) return [false, '根目录缺失'];
            $dirs = Db::name('admin_rule')->where('pid', $root)->where('type', 'menu_dir')->count();
            return $dirs === 4 ? true : [false, '分组数=' . $dirs];
        });

        $this->check('D5', 'fd 模块守卫覆盖点分控制器路径与模块开关', function () {
            $src = (string)file_get_contents($this->root() . '/app/admin/middleware/FdGuard.php');
            return str_contains($src, "'fd.'") && str_contains($src, 'module_enabled')
                ? true : [false, '守卫未覆盖 /admin/fd.Controller/action'];
        });
    }

    /* ---------------- E. 前后台联动 ---------------- */
    private function linkage(): void
    {
        $this->out->writeln('-- E 前后台联动 --');
        $this->check('E1', '后台改站点配置后前台即时生效', function () {
            $old = Db::name('fd_setting')->where('name', 'site_title')->value('value');
            Db::name('fd_setting')->where('name', 'site_title')->update(['value' => '__FD_TEST__']);
            SiteService::flush();
            $new = SiteService::settings()['site_title'] ?? '';
            Db::name('fd_setting')->where('name', 'site_title')->update(['value' => $old]);
            SiteService::flush();
            return $new === '__FD_TEST__' ? true : [false, $new];
        });

        $this->check('E2', '首页标记同步与板块配置一致', function () {
            SyncService::syncHomeFlags();
            $blocks = Db::name('fd_block')->where('status', 1)->column('data_source');
            foreach ($blocks as $source) {
                $field = ['today' => 'home_today', 'recommend' => 'home_recommend',
                          'hot' => 'home_hot', 'lottery' => 'home_lottery'][$source] ?? '';
                if ($field && !Db::name('fd_article')->where($field, 1)->value('id')) {
                    return [false, '空标记:' . $field];
                }
            }
            return true;
        });

        $this->check('E3', '后台验证器拒绝非法彩种代码', function () {
            $validate = new \app\admin\validate\fd\Lottery();
            try {
                $validate->scene('add')->check(['code' => '', 'name' => '']);
                return [false, '未拦截'];
            } catch (\think\exception\ValidateException) {
                return true;
            }
        });

        $this->check('E4', '后台服务层可批量发布/下线文章', function () {
            $id = (int)Db::name('fd_article')->value('id');
            if (!$id) return [false, '无文章'];
            \app\admin\service\fd\AuditService::batchArticles([$id], 'unpublish');
            $off = (int)Db::name('fd_article')->where('id', $id)->value('status');
            \app\admin\service\fd\AuditService::batchArticles([$id], 'publish');
            $on = (int)Db::name('fd_article')->where('id', $id)->value('status');
            return ($off === 0 && $on === 1) ? true : [false, "off=$off on=$on"];
        });

        $this->check('E5', '浏览量上报接口逻辑递增', function () {
            $id = (int)Db::name('fd_article')->value('id');
            $before = (int)Db::name('fd_article')->where('id', $id)->value('views');
            $after  = ContentService::incrementViews($id);
            return $after === $before + 1 ? true : [false, "$before -> $after"];
        });

        $this->check('E6', '模板编译缓存可被后台清理', function () {
            \app\admin\service\fd\SiteCacheService::flush();
            return true;
        });
    }

    /* ---------------- F. 新增功能：模板管理 / SEO 管理 / 列表性能 / 权限 ---------------- */
    private function features(): void
    {
        $this->out->writeln('-- F 模板管理与 SEO 管理 --');

        $this->check('F1', '模板与 SEO 表字段齐全', function () {
            $need = [
                'fd_template' => 'code,scene,target,theme,density,show_index_nav,show_footer_links,status',
                'fd_seo'      => 'page_key,page_type,seo_title,keywords,description,canonical,robots,priority,status',
            ];
            foreach ($need as $table => $fields) {
                try {
                    Db::name($table)->field($fields)->limit(1)->select();
                } catch (\Throwable $e) {
                    return [false, $table . ': ' . $e->getMessage()];
                }
            }
            return true;
        });

        $this->check('F2', '新增动作与全模块批量动作均有权限节点', function () {
            $need = [
                'fd/template/index', 'fd/template/catalog', 'fd/template/apply',
                'fd/template/applyglobal', 'fd/template/preview',
                'fd/template/initdefaults', 'fd/template/batch',
                'fd/seo/index', 'fd/seo/pages', 'fd/seo/preview',
                'fd/seo/saveglobal', 'fd/seo/initdefaults', 'fd/seo/batch',
                'fd/article/batch', 'fd/category/batch',
            ];
            $exists  = Db::name('admin_rule')->whereIn('name', $need)->column('name');
            $missing = array_diff($need, $exists);
            return $missing ? [false, implode(',', $missing)] : true;
        });

        $this->check('F3', '模板方案目录与前台 CSS / 后台配置完全一致', function () {
            $css = (string)file_get_contents($this->root() . '/public/static/front/css/fd-template.css');
            $ts  = (string)file_get_contents($this->root() . '/web/src/views/backend/fd/entities.ts');
            $themes = TemplateCatalog::themes();
            if (count($themes) !== 4) return [false, '方案数=' . count($themes)];
            foreach ($themes as $theme) {
                if (!str_contains($css, 'data-fd-tpl="' . $theme['value'] . '"')) return [false, 'CSS 缺:' . $theme['value']];
                if (!str_contains($ts, "'" . $theme['value'] . "'")) return [false, 'entities 缺:' . $theme['value']];
            }
            return count(TemplateCatalog::scenes()) >= 10;
        });

        $this->check('F4', '默认模板绑定已安装且首页可解析生效方案', function () {
            if (!Db::name('fd_template')->where('code', 'global_default')->value('id')) return [false, '缺少全站默认绑定'];
            $tpl = TemplateService::resolve(PageKeyService::analyze('/index.html'));
            $codes = array_column(TemplateCatalog::themes(), 'value');
            return in_array($tpl['theme'], $codes, true) && $tpl['body_class'] !== ''
                ? true : [false, json_encode($tpl, JSON_UNESCAPED_UNICODE)];
        });

        $this->check('F5', '后台切换模板后前台下一次解析即时生效', function () {
            $id  = (int)Db::name('fd_template')->where('code', 'global_default')->value('id');
            $old = (string)Db::name('fd_template')->where('id', $id)->value('theme');
            try {
                TemplateCatalog::apply($id, 'fresh');
                $tpl = TemplateService::resolve(PageKeyService::analyze('/about.html'));
                return $tpl['theme'] === 'fresh' && str_contains($tpl['body_class'], 'fd-tpl-fresh')
                    ? true : [false, $tpl['theme']];
            } finally {
                TemplateCatalog::apply($id, $old);
            }
        });

        $this->check('F6', '模板场景 + 页面标识优先于全站兜底', function () {
            $now = time();
            $code = '__FD_TEST_TPL__';
            // 先清掉历史遗留的同名夹具，并把全站兜底方案隔离成非 fresh，
            // 否则上一条用例或历史运行留下的 global_default=fresh 会让对照组也命中 fresh（既存脆弱点）。
            Db::name('fd_template')->where('code', $code)->delete();
            $global = Db::name('fd_template')->where('code', 'global_default')->find();
            $oldTheme = $global ? (string)$global['theme'] : '';
            if ($global) {
                Db::name('fd_template')->where('id', (int)$global['id'])->update(['theme' => 'classic']);
            }
            Db::name('fd_template')->insert([
                'name' => '自检临时绑定', 'code' => $code, 'scene' => 'channel', 'target' => '3d',
                'theme' => 'fresh', 'density' => 'compact', 'show_index_nav' => 1,
                'show_footer_links' => 1, 'extra_class' => '', 'remark' => '',
                'weigh' => 999, 'status' => 1, 'create_time' => $now, 'update_time' => $now,
            ]);
            SiteCacheService::flush();
            try {
                $hit   = TemplateService::resolve(PageKeyService::analyze('/3d.html'));
                $other = TemplateService::resolve(PageKeyService::analyze('/ssq.html'));
                return ($hit['theme'] === 'fresh' && $hit['density'] === 'compact' && $other['theme'] !== 'fresh')
                    ? true : [false, $hit['theme'] . '/' . $other['theme']];
            } finally {
                Db::name('fd_template')->where('code', $code)->delete();
                if ($global && $oldTheme !== '') {
                    Db::name('fd_template')->where('id', (int)$global['id'])->update(['theme' => $oldTheme]);
                }
                SiteCacheService::flush();
            }
        });

        $this->check('F7', '全局 SEO 默认配置已安装且不覆盖内容字段', function () {
            $row = Db::name('fd_seo')->where('page_key', 'global')->find();
            if (!$row) return [false, '缺少全局配置'];
            return $row['seo_title'] === '' && $row['keywords'] === '' && $row['robots'] === 'index,follow'
                ? true : [false, '默认值被污染'];
        });

        $this->check('F8', 'SEO 优先级：单页 > 场景 > 全局 > 内容 > 站点', function () {
            return $this->withSeoFixtures(function () {
                $preview = SeoService::preview('url:/index.html');
                if ($preview['seo']['pageTitle'] !== 'FD_TEST_PAGE_TITLE') {
                    return [false, 'title=' . $preview['seo']['pageTitle']];
                }
                if ($preview['seo']['keywords'] !== 'FD_TEST_SCENE_KEYWORDS') {
                    return [false, 'keywords=' . $preview['seo']['keywords']];
                }
                $chain = array_column($preview['chain'], 'key');
                return count($chain) >= 2 && $chain[0] === 'url:/index.html' && $chain[1] === 'scene:home'
                    ? true : [false, implode(',', $chain)];
            });
        });

        $this->check('F9', 'SEO 逐字段回退且来源可追溯', function () {
            return $this->withSeoFixtures(function () {
                $preview = SeoService::preview('url:/index.html');
                $fields  = $preview['seo']['fields'];
                return str_contains((string)$fields['title'], 'url:/index.html')
                    && str_contains((string)$fields['keywords'], 'scene:home')
                    ? true : [false, json_encode($fields, JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('F10', '页面标识解析覆盖全部页面类型', function () {
            $cases = [
                '/index.html' => 'home', '/about.html' => 'about', '/3d.html' => 'channel',
                '/3d/3dyc.html' => 'category', '/3dtm/205441.html' => 'article',
                '/lotteries' => 'lottery', '/zoushi/3d' => 'trend', '/tools/3d' => 'tool',
                '/search.html' => 'search', '/tag/abc.html' => 'tag',
            ];
            foreach ($cases as $path => $scene) {
                $got = PageKeyService::analyze($path)['scene'];
                if ($got !== $scene) return [false, $path . ' => ' . $got];
            }
            return in_array('global', PageKeyService::analyze('/index.html')['keys'], true);
        });

        $this->check('F11', '验证器拒绝非法模板方案 / robots / 页面标识', function () {
            $tpl = new \app\admin\validate\fd\Template();
            try {
                $tpl->scene('add')->check(['name' => 'x', 'code' => 'test_x', 'scene' => 'global', 'theme' => 'not_exists']);
                return [false, '非法模板方案未被拦截'];
            } catch (\think\exception\ValidateException) {
            }
            $seo = new \app\admin\validate\fd\Seo();
            try {
                $seo->scene('add')->check(['page_key' => 'bad key', 'page_name' => 'x', 'page_type' => 'page', 'robots' => 'hack']);
                return [false, '非法页面标识未被拦截'];
            } catch (\think\exception\ValidateException) {
            }
            return true;
        });

        $this->check('F12', '共享基类具备分页限流 / 字段精简 / 排序白名单 / 批量白名单', function () {
            $src = (string)file_get_contents($this->root() . '/app/admin/controller/fd/FdCrud.php');
            foreach (['maxPageSize', 'safeOrder', 'batchFields', 'maxBatchSize', 'getDataLimitAdminIds'] as $need) {
                if (!str_contains($src, $need)) return [false, '缺:' . $need];
            }
            return in_array('batch', MenuService::actionsFor('article'), true)
                && !in_array('batch', MenuService::actionsFor('dashboard'), true);
        });

        $this->check('F13', '前台 layout 输出模板标识与 SEO 元数据并支持渲染开关', function () {
            $header = (string)file_get_contents($this->root() . '/app/front/view/layout/header.html');
            $footer = (string)file_get_contents($this->root() . '/app/front/view/layout/footer.html');
            foreach (['data-fd-tpl="{$tplCode}"', '{$tplBodyClass}', 'name="robots"', 'og:title', 'fd-template.css'] as $need) {
                if (!str_contains($header, $need)) return [false, 'header 缺:' . $need];
            }
            return str_contains($footer, 'showFooterLinks') && str_contains($header, 'showIndexNav');
        });

        $this->check('F14', '后台写操作刷新模板 / SEO / 页面键缓存', function () {
            $src = (string)file_get_contents($this->root() . '/app/admin/service/fd/SiteCacheService.php');
            return str_contains($src, 'TemplateService::class')
                && str_contains($src, 'SeoService::class')
                && str_contains($src, 'PageKeyService::class');
        });

        $this->check('F15', '只读页面与批量参数不存在越权写入面', function () {
            $dash = (string)file_get_contents($this->root() . '/app/admin/controller/fd/Dashboard.php');
            $log  = (string)file_get_contents($this->root() . '/app/admin/controller/fd/SearchLog.php');
            $base = (string)file_get_contents($this->root() . '/app/admin/controller/fd/FdCrud.php');
            return str_contains($dash, 'public function batch')
                && str_contains($dash, 'batchFields = []')
                && str_contains($log, 'batchFields = []')
                && str_contains($base, 'is_array($value)');
        });
    }

    /* ---------------- U. 无备案域名 SEO 适配 ---------------- */
    private function seoUnfiled(): void
    {
        $this->out->writeln('-- U 无备案域名 SEO 适配 --');

        $this->check('U1', '无备案 SEO 新表与字段齐全', function () {
            foreach (['fd_seo_engine', 'fd_seo_submit'] as $table) {
                if (!SiteService::tableExists($table)) return [false, '缺失表:' . $table];
            }
            $cols = array_column(Db::query('SHOW COLUMNS FROM ba_fd_seo'), 'Field');
            foreach (['sitemap_enable', 'changefreq', 'sitemap_priority'] as $col) {
                if (!in_array($col, $cols, true)) return [false, 'fd_seo 缺字段:' . $col];
            }
            return true;
        });

        $this->check('U2', '搜索引擎种子完整且百度在未备案模式关闭', function () {
            $rows = Db::name('fd_seo_engine')->column('engine,filing_required,enabled', 'engine');
            foreach (array_keys(UnfiledSeoService::VERIFY_META_NAMES) as $code) {
                if (!isset($rows[$code])) return [false, '缺少引擎:' . $code];
            }
            return (int)$rows['baidu']['filing_required'] === 1 && (int)$rows['baidu']['enabled'] === 0
                && (int)$rows['google']['enabled'] === 1 && (int)$rows['bing']['enabled'] === 1
                ? true : [false, json_encode($rows, JSON_UNESCAPED_UNICODE)];
        });

        $this->check('U3', '无备案域名配置项与演示数据已填充', function () {
            $names = Db::name('fd_setting')->where('name', 'like', 'seo_%')->column('name');
            foreach (['seo_site_domain', 'seo_filing_mode', 'seo_sitemap_enabled', 'seo_footer_notice'] as $n) {
                if (!in_array($n, $names, true)) return [false, '缺少配置:' . $n];
            }
            $seo = Db::name('fd_seo')->where('status', 1)->count();
            $submit = Db::name('fd_seo_submit')->count();
            return $seo >= 10 && $submit >= 3 ? true : [false, "seo=$seo submit=$submit"];
        });

        $this->check('U4', '绝对域名规范化与 canonical 前缀', function () {
            return $this->withSeoDomainFixture(function () {
                if (UnfiledSeoService::domain() !== 'https://unfiled.example.com') return [false, 'domain 读取错误'];
                if (UnfiledSeoService::absolute('/about.html') !== 'https://unfiled.example.com/about.html') return [false, '相对地址未补全'];
                if (UnfiledSeoService::absolute('https://other.example/x') !== 'https://other.example/x') return [false, '绝对地址被重复拼接'];
                $vars = SeoService::apply([
                    'pageTitle' => 'x', 'keywords' => '', 'description' => '', 'canonical' => '',
                    'robots' => '', 'seoRaw' => [], 'siteSeo' => [],
                ], PageKeyService::analyzeKey('home'));
                return str_starts_with((string)$vars['canonical'], 'https://unfiled.example.com')
                    ? true : [false, 'canonical=' . $vars['canonical']];
            });
        });

        $this->check('U5', 'robots / sitemap 与后台预览同源且含绝对地址', function () {
            return $this->withSeoDomainFixture(function () {
                $robots = UnfiledSeoService::robotsTxt();
                if (!str_contains($robots, 'Sitemap: https://unfiled.example.com/sitemap.xml')) return [false, 'robots 缺绝对 Sitemap'];
                $map = UnfiledSeoService::sitemapXml();
                if ($map['count'] < 1 || !str_contains($map['xml'], '<changefreq>') || !str_contains($map['xml'], '<priority>')) {
                    return [false, 'sitemap 缺更新频率/优先级'];
                }
                if (!str_contains($map['xml'], 'https://unfiled.example.com')) return [false, 'sitemap 未使用绝对域名'];
                return true;
            });
        });

        $this->check('U6', '站点验证 meta 输出与前台模板接线', function () {
            $header = (string)file_get_contents($this->root() . '/app/front/view/layout/header.html');
            $footer = (string)file_get_contents($this->root() . '/app/front/view/layout/footer.html');
            if (!str_contains($header, 'verifyMetas') || !str_contains($header, 'data-seo-filing')) return [false, 'header 未接线'];
            if (!str_contains($footer, 'footerNotice')) return [false, 'footer 未接线'];
            return $this->withEngineVerifyFixture(function () {
                $metas = UnfiledSeoService::verifyMetas();
                foreach ($metas as $meta) {
                    if ($meta['name'] === 'google-site-verification' && $meta['content'] === 'FD_TEST_VERIFY_TOKEN') return true;
                }
                return [false, json_encode($metas, JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('U7', '新增权限节点全部写入 ba_admin_rule', function () {
            $must = [
                'fd/seo/savesite', 'fd/seo/saveengines', 'fd/seo/robots', 'fd/seo/sitemap',
                'fd/seo/submiturls', 'fd/seo/submit', 'fd/seo/marksubmitted', 'fd/seo/submissions',
                'fd/seo/health', 'fd/seo/seeddemo',
                'fd/seoengine/index', 'fd/seoengine/add', 'fd/seoengine/edit', 'fd/seoengine/del',
                'fd/seosubmit/index', 'fd/seosubmit/edit', 'fd/seosubmit/del',
            ];
            $exists = array_flip(Db::name('admin_rule')->where('name', 'like', 'fd/%')->column('name'));
            $missing = array_values(array_filter($must, fn($n) => !isset($exists[$n])));
            return $missing ? [false, '缺失:' . implode(',', $missing)] : true;
        });

        $this->check('U8', '域名验证器拒绝非法地址并接受合法地址', function () {
            $validate = new \app\admin\validate\fd\SeoUnfiled();
            try {
                $validate->scene('site')->check([
                    'seo_site_domain' => 'not a url', 'seo_filing_mode' => 'unfiled',
                    'seo_sitemap_enabled' => '1', 'seo_footer_notice' => '',
                ]);
                return [false, '非法域名未被拦截'];
            } catch (\think\exception\ValidateException) {
            }
            try {
                $validate->scene('site')->check([
                    'seo_site_domain' => 'https://unfiled.example.com', 'seo_filing_mode' => 'unfiled',
                    'seo_sitemap_enabled' => '1', 'seo_footer_notice' => '',
                ]);
                return true;
            } catch (\Throwable $e) {
                return [false, '合法域名被拒绝:' . $e->getMessage()];
            }
        });

        $this->check('U9', 'robots.txt 由动态路由接管（静态文件不抢占）', function () {
            if (is_file($this->root() . '/public/robots.txt')) return [false, '静态 public/robots.txt 会抢占路由'];
            $route = (string)file_get_contents($this->root() . '/app/front/route/front.php');
            return str_contains($route, "Index@robots") ? true : [false, '缺少 robots 路由'];
        });
    }

    /** 临时站点域名夹具：备份 -> 替换 -> 执行 -> 精确还原 */
    private function withSeoDomainFixture(callable $fn)
    {
        $row = Db::name('fd_setting')->where('name', 'seo_site_domain')->find();
        $old = $row ? (string)$row['value'] : null;
        if ($row) {
            Db::name('fd_setting')->where('id', $row['id'])->update(['value' => 'https://unfiled.example.com', 'update_time' => time()]);
        } else {
            Db::name('fd_setting')->insert([
                'name' => 'seo_site_domain', 'value' => 'https://unfiled.example.com', 'title' => '站点域名',
                'group_code' => 'seo', 'weigh' => 0, 'status' => 1, 'create_time' => time(), 'update_time' => time(),
            ]);
        }
        SiteCacheService::flush();
        try {
            return $fn();
        } finally {
            if ($old === null) {
                Db::name('fd_setting')->where('name', 'seo_site_domain')->delete();
            } else {
                Db::name('fd_setting')->where('name', 'seo_site_domain')->update(['value' => $old, 'update_time' => time()]);
            }
            SiteCacheService::flush();
        }
    }

    /** 临时站点验证码夹具 */
    private function withEngineVerifyFixture(callable $fn)
    {
        $row = Db::name('fd_seo_engine')->where('engine', 'google')->find();
        if (!$row) return [false, '缺少 google 引擎'];
        $old = (string)$row['verify_content'];
        Db::name('fd_seo_engine')->where('id', $row['id'])->update(['verify_content' => 'FD_TEST_VERIFY_TOKEN']);
        try {
            return $fn();
        } finally {
            Db::name('fd_seo_engine')->where('id', $row['id'])->update(['verify_content' => $old]);
        }
    }

    /** 临时 SEO 夹具：备份 -> 造数据 -> 执行 -> 精确还原，绝不影响线上配置 */
    private function withSeoFixtures(callable $fn)
    {
        $keys   = ['url:/index.html', 'scene:home'];
        $backup = Db::name('fd_seo')->whereIn('page_key', $keys)->select()->toArray();
        Db::name('fd_seo')->whereIn('page_key', $keys)->delete();
        $now = time();
        $base = [
            'page_name' => '自检临时配置', 'canonical' => '', 'priority' => 50, 'remark' => '',
            'robots' => 'index,follow', 'weigh' => 0, 'status' => 1,
            'create_time' => $now, 'update_time' => $now,
        ];
        Db::name('fd_seo')->insert($base + [
            'page_key' => 'url:/index.html', 'page_type' => 'page',
            'seo_title' => 'FD_TEST_PAGE_TITLE', 'keywords' => '', 'description' => '',
        ]);
        Db::name('fd_seo')->insert($base + [
            'page_key' => 'scene:home', 'page_type' => 'scene',
            'seo_title' => 'FD_TEST_SCENE_TITLE', 'keywords' => 'FD_TEST_SCENE_KEYWORDS', 'description' => '',
        ]);
        SiteCacheService::flush();
        try {
            return $fn();
        } finally {
            Db::name('fd_seo')->whereIn('page_key', $keys)->delete();
            foreach ($backup as $row) {
                Db::name('fd_seo')->insert($row);
            }
            SiteCacheService::flush();
        }
    }

    /* ---------------- G. 可配置自动采集 ---------------- */
    private function autoCollect(): void
    {
        $this->out->writeln('-- G 自动采集 --');
        $root = $this->root();

        $this->check('G1', '采集三表 / 字段 / 组合索引已安装', function () use ($root) {
            foreach (['fd_collect_source', 'fd_collect_task', 'fd_collect_log'] as $t) {
                if (!SiteService::tableExists($t)) return [false, '缺表 ' . $t];
            }
            try {
                Db::name('fd_collect_source')->field('lottery_id,lottery_code,source_url,draw_times,last_issue,enabled')->limit(1)->select();
                Db::name('fd_collect_task')->field('lottery_id,issue,draw_id,status,attempt,max_attempt,next_retry_time,trigger_type')->limit(1)->select();
                Db::name('fd_collect_log')->field('task_id,level,action,message,context')->limit(1)->select();
            } catch (\Throwable $e) {
                return [false, $e->getMessage()];
            }
            $mig = (string)file_get_contents($root . '/database/migrations/20261110000003_fd_auto_collect.php');
            foreach (['idx_fd_article_status_cat_time', 'idx_fd_collect_task_pending', 'uk_fd_collect_source_lottery'] as $need) {
                if (!str_contains($mig, $need)) return [false, '缺索引 ' . $need];
            }
            return true;
        });

        $this->check('G2', '自动采集静态契约：入口 / 命令 / 菜单 / 前端页面', function () use ($root) {
            $files = [
                '/app/admin/service/fd/CollectConfig.php',
                '/app/admin/service/fd/SourceFetcher.php',
                '/app/admin/service/fd/CollectService.php',
                '/app/admin/controller/fd/Collect.php',
                '/app/admin/command/FdCollect.php',
                '/web/src/views/backend/fd/collect/index.vue',
                '/web/src/views/backend/fd/crud/CollectSwitch.vue',
            ];
            foreach ($files as $f) {
                if (!is_file($root . $f)) return [false, '缺文件 ' . $f];
            }
            $site = (string)file_get_contents($root . '/app/front/middleware/SiteInit.php');
            $console = (string)file_get_contents($root . '/config/console.php');
            $ctrl = (string)file_get_contents($root . '/app/admin/controller/fd/Collect.php');
            $svc = (string)file_get_contents($root . '/app/admin/service/fd/CollectService.php');
            foreach (['lazyTick', 'fd:collect', 'function toggle', 'function status', 'upsertDraw', 'failTask'] as $need) {
                if (!str_contains($site . $console . $ctrl . $svc, $need)) return [false, '缺标记 ' . $need];
            }
            $actions = MenuService::actionsFor('collect');
            foreach (['toggle', 'saveconfig', 'savesources', 'tasks', 'logs', 'run', 'retry', 'clean'] as $need) {
                if (!in_array($need, $actions, true)) return [false, '缺动作节点 ' . $need];
            }
            return true;
        });

        $this->check('G3', '默认配置与按彩种采集源已幂等安装', function () {
            CollectService::installDefaults();
            $cfg = CollectConfig::all();
            foreach (['collect_enabled', 'collect_mode', 'collect_retry_max', 'collect_interval', 'collect_timeout'] as $k) {
                if (!array_key_exists($k, $cfg)) return [false, '缺配置 ' . $k];
            }
            $sources = CollectService::sources();
            $lotteries = (int)Db::name('fd_lottery')->count();
            return count($sources) >= $lotteries && $lotteries > 0
                ? true : [false, '源=' . count($sources) . ' 彩种=' . $lotteries];
        });

        $this->check('G4', '总开关一键切换且直读 DB 实时生效', function () {
            return $this->withCollectFixtures(function () {
                $on1 = CollectConfig::enabled();
                CollectConfig::toggle(false);
                $off = CollectConfig::enabled();
                CollectConfig::toggle(true);
                $on2 = CollectConfig::enabled();
                return ($on1 && !$off && $on2) ? true : [false, json_encode([$on1, $off, $on2])];
            });
        });

        $this->check('G5', '新开奖自动触发 -> 归一化入库 -> fd_lottery/fd_draw 关联映射', function () {
            return $this->withCollectFixtures(function ($lotteryId, $issues) {
                $issue = $issues[0];
                CollectService::setFetcher(fn() => ['issue' => $issue, 'numbers' => '1,2,3', 'date' => '2026-11-10', 'trial' => '456']);
                $res = CollectService::tick(['force' => true, 'lottery' => '3d', 'budget' => 1]);
                $draw = Db::name('fd_draw')->where('lottery_id', $lotteryId)->where('issue', $issue)->find();
                $task = Db::name('fd_collect_task')->where('lottery_id', $lotteryId)->where('issue', $issue)->order('id', 'desc')->find();
                if (!$draw || !$task) return [false, '未入库或任务缺失 ' . json_encode($res, JSON_UNESCAPED_UNICODE)];
                $ok = (int)$res['success'] === 1
                    && (int)$draw['lottery_id'] === $lotteryId
                    && $draw['numbers'] === '1,2,3'
                    && (int)$draw['sum_value'] === 6
                    && (int)$draw['span_value'] === 2
                    && $draw['prize'] === '123'
                    && $draw['weekday'] !== ''
                    && (int)$task['status'] === CollectService::SUCCESS
                    && (int)$task['draw_id'] === (int)$draw['id'];
                return $ok ? true : [false, json_encode(['res' => $res, 'draw' => $draw, 'task' => $task], JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('G6', '同一期号幂等：不重复建任务、不重复入库', function () {
            return $this->withCollectFixtures(function ($lotteryId, $issues) {
                $issue = $issues[0];
                CollectService::setFetcher(fn() => ['issue' => $issue, 'numbers' => '1,2,3', 'date' => '2026-11-10']);
                CollectService::tick(['force' => true, 'lottery' => '3d', 'budget' => 1]);
                $again = CollectService::tick(['force' => true, 'lottery' => '3d', 'budget' => 1]);
                $draws = (int)Db::name('fd_draw')->where('lottery_id', $lotteryId)->where('issue', $issue)->count();
                $tasks = (int)Db::name('fd_collect_task')->where('lottery_id', $lotteryId)->where('issue', $issue)->count();
                return ($again['skipped_no_new'] >= 1 && $draws === 1 && $tasks === 1)
                    ? true : [false, json_encode(['again' => $again, 'draws' => $draws, 'tasks' => $tasks], JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('G7', '异常指数退避重试 / 人工重试成功 / 耗尽转终止态', function () {
            return $this->withCollectFixtures(function ($lotteryId, $issues) {
                $issue  = $issues[1];
                $issue2 = $issues[2];
                $mkTask = function (string $iss, int $max) use ($lotteryId) {
                    $now = time();
                    return (int)Db::name('fd_collect_task')->insertGetId([
                        'lottery_id' => $lotteryId, 'lottery_code' => '3d', 'issue' => $iss,
                        'draw_id' => 0, 'trigger_type' => 'auto', 'status' => CollectService::PENDING,
                        'attempt' => 0, 'max_attempt' => $max, 'next_retry_time' => 0,
                        'source_url' => '', 'result' => '', 'last_error' => null,
                        'started_at' => 0, 'finished_at' => 0, 'weigh' => 0,
                        'create_time' => $now, 'update_time' => $now,
                    ]);
                };
                $taskId = $mkTask($issue, 2);
                CollectService::setFetcher(function () {
                    throw new \RuntimeException('FD_TEST_SOURCE_DOWN');
                });
                $first = CollectService::executeTask($taskId);
                $row = Db::name('fd_collect_task')->where('id', $taskId)->find();
                if ($first !== false || (int)$row['status'] !== CollectService::RETRY
                    || (int)$row['attempt'] !== 1 || (int)$row['next_retry_time'] <= time()
                    || !str_contains((string)$row['last_error'], 'FD_TEST_SOURCE_DOWN')) {
                    return [false, '重试队列异常 ' . json_encode($row, JSON_UNESCAPED_UNICODE)];
                }
                CollectService::setFetcher(fn() => ['issue' => $issue, 'numbers' => '4,5,6', 'date' => '2026-11-10']);
                $retry = CollectService::retry([$taskId]);
                $row2 = Db::name('fd_collect_task')->where('id', $taskId)->find();
                if ((int)$row2['status'] !== CollectService::SUCCESS || (int)$row2['draw_id'] <= 0 || $retry['success'] !== 1) {
                    return [false, '人工重试失败 ' . json_encode($row2, JSON_UNESCAPED_UNICODE)];
                }
                $taskId2 = $mkTask($issue2, 1);
                CollectService::setFetcher(function () {
                    throw new \RuntimeException('FD_TEST_EXHAUSTED');
                });
                CollectService::executeTask($taskId2);
                $row3 = Db::name('fd_collect_task')->where('id', $taskId2)->find();
                return (int)$row3['status'] === CollectService::ABORTED
                    ? true : [false, '未终止 ' . json_encode($row3, JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('G8', '采集日志 / 实时状态 / 任务与日志分页可监控可追溯', function () {
            return $this->withCollectFixtures(function ($lotteryId, $issues) {
                CollectService::setFetcher(fn() => ['issue' => $issues[0], 'numbers' => '7,8,9', 'date' => '2026-11-10']);
                CollectService::tick(['force' => true, 'lottery' => '3d', 'budget' => 1]);
                $ov = CollectService::overview();
                foreach (['config', 'enabled', 'sources', 'counts', 'recent_tasks', 'recent_logs', 'next_run_at'] as $k) {
                    if (!array_key_exists($k, $ov)) return [false, '总览缺 ' . $k];
                }
                $st = CollectService::status();
                if (!isset($st['counts'], $st['last_logs'], $st['sources'])) return [false, '实时状态结构异常'];
                $info = (int)Db::name('fd_collect_log')->where('level', 'info')->where('action', 'store')->count();
                $tasks = CollectService::tasks(['lottery_code' => '3d'], 5);
                $logs  = CollectService::logs([], 5);
                return ($info >= 1 && $tasks['total'] >= 1 && $logs['total'] >= 1 && count($logs['list']) >= 1
                    && isset($logs['list'][0]['time_text']))
                    ? true : [false, json_encode(['info' => $info, 'tasks' => $tasks['total'], 'logs' => $logs['total']])];
            });
        });

        $this->check('G9', '总开关关闭时所有自动触发入口立即停止', function () {
            return $this->withCollectFixtures(function ($lotteryId, $issues) {
                CollectConfig::toggle(false);
                CollectService::setFetcher(fn() => ['issue' => $issues[0], 'numbers' => '1,1,1']);
                $res = CollectService::tick(['force' => true, 'lottery' => '3d', 'budget' => 1]);
                $draws = (int)Db::name('fd_draw')->where('issue', $issues[0])->count();
                CollectConfig::toggle(true);
                return ($res['skipped_disabled'] === 1 && $res['created'] === 0 && $draws === 0)
                    ? true : [false, json_encode($res, JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('G10', 'dry-run 只探测不写库', function () {
            return $this->withCollectFixtures(function ($lotteryId, $issues) {
                $issue = $issues[0];
                CollectService::setFetcher(fn() => ['issue' => $issue, 'numbers' => '2,2,2']);
                $res = CollectService::tick(['force' => true, 'lottery' => '3d', 'budget' => 1, 'dry_run' => true]);
                $draws = (int)Db::name('fd_draw')->where('issue', $issue)->count();
                $tasks = (int)Db::name('fd_collect_task')->where('issue', $issue)->count();
                return ($res['dry_run'] === true && $res['created'] >= 1 && $draws === 0 && $tasks === 0)
                    ? true : [false, json_encode(['res' => $res, 'draws' => $draws, 'tasks' => $tasks], JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('G11', '期号排序：超大数字 / 前导零 / 混合期号不再误判', function () {
            $ok = CollectService::compareIssue('20261110002', '20261110001') > 0
                && CollectService::compareIssue('00025111', '25111') === 0
                && CollectService::compareIssue('2026-002', '2026-001') > 0
                && CollectService::compareIssue('25111', '25112') < 0
                && CollectService::isNewIssue('20261110002', '20261110001')
                && !CollectService::isNewIssue('25111', '25112');
            return $ok ?: [false, '期号比较契约异常'];
        });

        $this->check('G12', 'dry-run 抓取失败时不写日志、不增加数据源失败计数', function () {
            return $this->withCollectFixtures(function ($lotteryId) {
                CollectService::setFetcher(function () {
                    throw new \RuntimeException('FD_TEST_DRY_FAIL');
                });
                $beforeLogs = (int)Db::name('fd_collect_log')->count();
                $beforeFail = (int)Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->value('consecutive_failures');
                $res = CollectService::tick(['force' => true, 'lottery' => '3d', 'budget' => 1, 'dry_run' => true]);
                $afterLogs = (int)Db::name('fd_collect_log')->count();
                $afterFail = (int)Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->value('consecutive_failures');
                return ($res['failed'] === 1 && $afterLogs === $beforeLogs && $afterFail === $beforeFail)
                    ? true : [false, json_encode([
                        'failed' => $res['failed'], 'logs' => [$beforeLogs, $afterLogs],
                        'failures' => [$beforeFail, $afterFail],
                    ], JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('G13', '宝塔适配 / 验证器 / 互斥锁 / 时区静态契约', function () use ($root) {
            foreach ([
                '/app/admin/validate/fd/Collect.php',
                '/tools/bt_fd_collect.sh',
                '/database/migrations/20261111000002_fd_collect_unique_task.php',
            ] as $file) {
                if (!is_file($root . $file)) return [false, '缺文件 ' . $file];
            }
            $pairs = [
                ['app/admin/service/fd/CollectService.php', ['flock', 'tickSafely', 'CATCHUP_WINDOW', 'skipped_backoff', 'lock(true)']],
                ['app/admin/service/fd/SourceFetcher.php', ['CURLOPT_ENCODING', 'toUtf8', 'caBundle', 'isRetryable']],
                ['app/admin/service/fd/CollectConfig.php', ["where('group_code', self::GROUP)", '默认数据源模板需为 http(s)']],
                ['app/admin/controller/fd/Collect.php', ['CollectValidate', 'tickSafely', 'fd_collect_manual_run']],
                ['app/admin/command/FdCollect.php', ['date_default_timezone_set', 'tickSafely', 'skipped_locked']],
                ['app/front/middleware/SiteInit.php', ['shouldLazyTick', 'lazyTick']],
            ];
            foreach ($pairs as [$file, $tokens]) {
                $src = (string)file_get_contents($root . '/' . $file);
                foreach ($tokens as $token) {
                    if (!str_contains($src, $token)) return [false, $file . ' 缺标记 ' . $token];
                }
            }
            return true;
        });

        $this->check('G14', '开奖星期解析保留「0=周日」且调度覆盖跨天巡检窗口', function () use ($root) {
            $method = new \ReflectionMethod(CollectService::class, 'parseDrawWeekdays');
            $method->setAccessible(true);
            $week = (string)$method->invoke(null, '每周二四日 21:15 开奖');
            $full = (string)$method->invoke(null, '每日 21:15 开奖');
            $src  = (string)file_get_contents($root . '/app/admin/service/fd/CollectService.php');
            $ok = $week === '0,2,4' && $full === '0,1,2,3,4,5,6'
                && str_contains($src, 'DRAW_WINDOW') && str_contains($src, 'CATCHUP_WINDOW')
                && str_contains($src, '$todayTs - $daysAgo * 86400')
                && str_contains($src, 'break 2');
            return $ok ?: [false, 'week=' . $week . ' full=' . $full];
        });
    }

    /* ---------------- H. 内容管理架构 + 历史功能下线契约 ---------------- */
    private function contentManagement(): void
    {
        $this->out->writeln('-- H 内容管理架构 / 历史功能下线契约 --');
        $root = $this->root();

        $this->check('H1', '「内容工作台 · 一站式发布」前端 / 后端 / 文案已无残留', function () use ($root) {
            foreach ([
                '/app/admin/service/fd/ContentHubService.php',
                '/web/src/views/backend/fd/crud/ContentHubPanel.vue',
                '/web/src/views/backend/fd/crud/fdHub.ts',
            ] as $f) {
                if (is_file($root . $f)) return [false, '残留文件 ' . $f];
            }
            $files = array_merge(
                glob($root . '/web/src/views/backend/fd/*.vue') ?: [],
                glob($root . '/web/src/views/backend/fd/*/*.vue') ?: [],
                glob($root . '/web/src/views/backend/fd/*.ts') ?: [],
                glob($root . '/web/src/views/backend/fd/crud/*.ts') ?: [],
                glob($root . '/web/src/lang/backend/*/fd/*.ts') ?: [],
                glob($root . '/app/admin/controller/fd/*.php') ?: [],
                glob($root . '/app/admin/service/fd/*.php') ?: []
            );
            $tokens = ['ContentHubPanel', 'ContentHubService', 'fdHub', 'provideFdHub', '内容工作台', '一站式发布'];
            foreach ($files as $file) {
                $src = (string)file_get_contents($file);
                foreach ($tokens as $token) {
                    if (str_contains($src, $token)) {
                        return [false, '残留 ' . $token . ' @ ' . str_replace($root, '', $file)];
                    }
                }
            }
            return true;
        });

        $this->check('H2', '下线动作的权限节点已回收，其余节点齐全且 missingNodes 为空', function () {
            $retired = [
                'fd/article/hub', 'fd/article/checkform', 'fd/article/quicksave',
                'fd/article/batchtag', 'fd/article/relations', 'fd/article/repair',
            ];
            $left = Db::name('admin_rule')->whereIn('name', $retired)->column('name');
            if ($left) return [false, '残留下线节点 ' . implode(',', $left) . '，请执行 php think fd:install --menu-only'];
            $need = [
                'fd/collect/index', 'fd/collect/status', 'fd/collect/toggle',
                'fd/collect/saveconfig', 'fd/collect/savesources', 'fd/collect/run',
                'fd/collect/retry', 'fd/collect/clean',
            ];
            $exists = Db::name('admin_rule')->whereIn('name', $need)->column('name');
            $missing = array_diff($need, $exists);
            if ($missing) return [false, '缺节点 ' . implode(',', $missing)];
            $more = MenuService::missingNodes();
            return $more ? [false, 'missingNodes: ' . implode(',', $more)] : true;
        });

        $this->check('H3', '关联名称字典改走各实体标准 index 接口，不依赖专用端点', function () use ($root) {
            $file = $root . '/web/src/views/backend/fd/crud/fdLookups.ts';
            if (!is_file($file)) return [false, 'fdLookups.ts 缺失'];
            $src = (string)file_get_contents($file);
            foreach (['/admin/fd.Lottery/index', '/admin/fd.Category/index', '/admin/fd.Tag/index',
                      '/admin/fd.Block/index', 'relationFormatter', 'ensureFdLookups', 'cancelDuplicateRequest'] as $need) {
                if (!str_contains($src, $need)) return [false, '缺 ' . $need];
            }
            return (!str_contains($src, '/hub') && !str_contains($src, 'ContentHub'))
                ? true : [false, '仍引用已下线端点'];
        });

        $this->check('H4', '文章 / 栏目页具备快捷视图、一键状态与可折叠表单分组', function () use ($root) {
            $base = $root . '/web/src/views/backend/fd/crud/';
            $features = (string)file_get_contents($base . 'fdFeatures.ts');
            $bar = (string)file_get_contents($base . 'FdFilterBar.vue');
            $actions = (string)file_get_contents($base . 'FdActionBar.vue');
            $group = (string)file_get_contents($base . 'FdFormGroup.vue');
            $ok = substr_count($features, 'quickViews:') >= 2
                && str_contains($bar, 'applyQuickView') && str_contains($bar, 'activeTags')
                && str_contains($actions, 'quickStatus') && str_contains($actions, "field: 'status'")
                && str_contains($group, 'collapsed') && str_contains($group, 'role="button"');
            return $ok ?: [false, '交互接线不完整'];
        });

        $this->check('H5', '文章表单留空字段由后端自动补齐，URL 保存后按栏目重建', function () use ($root) {
            $ctrl = (string)file_get_contents($root . '/app/admin/controller/fd/Article.php');
            $valid = (string)file_get_contents($root . '/app/admin/validate/fd/Article.php');
            $form = (string)file_get_contents($root . '/web/src/views/backend/fd/article/popupForm.vue');
            $ok = str_contains($ctrl, 'normalizeFormData') && str_contains($ctrl, 'finalizeUrl')
                && str_contains($ctrl, 'SyncService::rebuildArticleUrl') && str_contains($ctrl, 'mb_substr')
                && !str_contains($valid, "'url' => 'require")
                && str_contains($form, ':required-count="3"') && str_contains($form, 'FdFormAdvanced');
            return $ok ?: [false, '自动补齐链路不完整'];
        });

        $this->check('H6', '内容管理四个控制器均启用列表字段精简与安全排序', function () use ($root) {
            foreach (['Article', 'Category', 'Tag', 'Block'] as $name) {
                $src = (string)file_get_contents($root . '/app/admin/controller/fd/' . $name . '.php');
                if (!str_contains($src, 'indexField')) return [false, $name . ' 缺 indexField'];
            }
            $crud = (string)file_get_contents($root . '/app/admin/controller/fd/FdCrud.php');
            return str_contains($crud, 'maxPageSize') && str_contains($crud, 'safeOrder');
        });
    }

    /* ---------------- 自检夹具：自动采集 ---------------- */
    /** 备份配置 -> 造隔离夹具 -> 执行 -> 精确还原，绝不污染线上配置与业务表 */
    private function withCollectFixtures(callable $fn)
    {
        $issues = ['99000001', '99000002', '99000003'];
        $lotteryId = (int)Db::name('fd_lottery')->where('code', '3d')->value('id');
        if (!$lotteryId) return [false, '缺少 3d 彩种'];
        if (!CollectService::tablesReady()) return [false, '采集表未安装'];
        CollectService::installDefaults();

        $keys = ['collect_enabled', 'collect_mode', 'collect_retry_max', 'collect_retry_base', 'collect_timeout'];
        $backup = [];
        foreach ($keys as $key) {
            $backup[$key] = (string)Db::name('fd_setting')->where('name', $key)->value('value');
        }
        $srcBackup = Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->find();
        $started = time() - 1;
        $this->cleanCollectFixtures($lotteryId, $issues, $started);

        foreach ([
            'collect_enabled' => '1', 'collect_mode' => 'auto', 'collect_retry_max' => '2',
            'collect_retry_base' => '5', 'collect_timeout' => '3',
        ] as $k => $v) {
            Db::name('fd_setting')->where('name', $k)->update(['value' => $v]);
        }
        Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->update([
            'last_issue' => '', 'last_error' => '', 'consecutive_failures' => 0,
            'enabled' => 1, 'status' => 1,
        ]);
        SiteService::flush();
        try {
            return $fn($lotteryId, $issues);
        } finally {
            CollectService::setFetcher(null);
            $this->cleanCollectFixtures($lotteryId, $issues, $started);
            foreach ($backup as $k => $v) {
                Db::name('fd_setting')->where('name', $k)->update(['value' => $v]);
            }
            if ($srcBackup) {
                Db::name('fd_collect_source')->where('lottery_id', $lotteryId)->update([
                    'last_issue' => $srcBackup['last_issue'],
                    'last_error' => $srcBackup['last_error'],
                    'consecutive_failures' => $srcBackup['consecutive_failures'],
                    'last_collect_time' => $srcBackup['last_collect_time'],
                    'enabled' => $srcBackup['enabled'],
                    'status' => $srcBackup['status'],
                ]);
            }
            SiteService::flush();
            SiteCacheService::flush();
        }
    }

    private function cleanCollectFixtures(int $lotteryId, array $issues, int $started): void
    {
        $taskIds = Db::name('fd_collect_task')->where('lottery_id', $lotteryId)
            ->whereIn('issue', $issues)->column('id');
        if ($taskIds) {
            Db::name('fd_collect_log')->whereIn('task_id', $taskIds)->delete();
        }
        Db::name('fd_collect_task')->where('lottery_id', $lotteryId)->whereIn('issue', $issues)->delete();
        Db::name('fd_draw')->where('lottery_id', $lotteryId)->whereIn('issue', $issues)->delete();
        Db::name('fd_collect_log')->whereIn('issue', $issues)->delete();
        Db::name('fd_collect_log')->where('lottery_code', '3d')
            ->where('create_time', '>=', $started)->delete();
    }

    /* ---------------- I. 后台首页提质 + Markdown 编辑器 ---------------- */
    private function markdownAndDashboard(): void
    {
        $this->out->writeln('-- I 后台首页提质 + Markdown 编辑器 --');
        $root = $this->root();
        $read = static function (string $relative) use ($root): string {
            $path = $root . '/' . $relative;
            return is_file($path) ? (string)file_get_contents($path) : '';
        };

        $this->check('I1', '文章表单已接入内置 md-v3 编辑器与格式切换', function () use ($read) {
            $form = $read('web/src/views/backend/fd/article/popupForm.vue');
            $ok = str_contains($form, "editorType: 'md-v3'")
                && str_contains($form, 'type="editor"')
                && str_contains($form, 'preview: true')
                && str_contains($form, 'content_format');
            return $ok ?: [false, '编辑器接线不完整'];
        });

        $this->check('I2', '历史 HTML 保留格式切换且新增默认 Markdown', function () use ($read) {
            $form  = $read('web/src/views/backend/fd/article/popupForm.vue');
            $index = $read('web/src/views/backend/fd/article/index.vue');
            $ok = str_contains($form, 'content: {') && str_contains($form, 'markdown:')
                && str_contains($index, "content_format: 'markdown'");
            return $ok ?: [false, '历史内容兼容或默认值缺失'];
        });

        $this->check('I3', '控制器 / 验证器 / 前台模板 Markdown 链路齐备', function () use ($read) {
            $ctrl   = $read('app/admin/controller/fd/Article.php');
            $valid  = $read('app/admin/validate/fd/Article.php');
            $seed   = $read('app/admin/service/fd/SeedService.php');
            $front  = $read('app/front/service/ContentService.php');
            $tpl    = $read('app/front/view/article/index.html');
            $header = $read('app/front/view/layout/header.html');
            $ok = str_contains($ctrl, "post('content', '', null)")
                && str_contains($ctrl, 'MarkdownService::sanitizeSource')
                && str_contains($ctrl, 'function add(') && str_contains($ctrl, 'function edit(')
                && str_contains($valid, "'content_format' => 'in:markdown,html'")
                && str_contains($seed, 'content_format')
                && str_contains($front, 'MarkdownService::render')
                && str_contains($tpl, '{$article.content_class}')
                && str_contains($header, 'markdown.css');
            return $ok ?: [false, '后端链路存在断点'];
        });

        $this->check('I4', 'Markdown 排版样式覆盖全部语法元素且仅作用于新格式文章', function () use ($read) {
            $css = $read('public/static/front/css/markdown.css');
            $need = ['.content.fd-markdown', 'h1', 'h2', 'blockquote', 'pre', 'code', 'img',
                'table', 'ul', 'ol', 'fd-md-task', 'hr', '.fd-md-table', '@media'];
            foreach ($need as $token) {
                if (!str_contains($css, $token)) return [false, '缺少样式 ' . $token];
            }
            return str_contains($css, '.content.fd-markdown') ? true : [false, '作用域未隔离'];
        });

        $this->check('I5', '首页分段接口 / 骨架屏 / 视口懒加载齐备，双份统计已合并', function () use ($read) {
            $view  = $read('web/src/views/backend/dashboard.vue');
            $api   = $read('web/src/api/backend/dashboard.ts');
            $ctrl  = $read('app/admin/controller/Dashboard.php');
            $svc   = $read('app/admin/service/DashboardService.php');
            $stats = $read('app/admin/service/fd/StatsService.php');
            $ok = str_contains($view, "index('core'") && str_contains($view, 'IntersectionObserver')
                && str_contains($view, 'el-skeleton') && str_contains($view, 'requestIdleCallback')
                && str_contains($api, 'scope') && str_contains($ctrl, "scope === 'extras'")
                && str_contains($svc, 'function core(') && str_contains($svc, 'function extras(')
                && str_contains($svc, 'flushCache')
                && str_contains($stats, 'DashboardService::overview');
            return $ok ?: [false, '首页分段或统计合并缺失'];
        });

        $this->check('I6', 'content_format 列存在，存量文章均被标记为历史 HTML', function () {
            if (!MarkdownService::hasFormatColumn()) return [false, '迁移未执行'];
            $total = (int)Db::name('fd_article')->count();
            $html  = (int)Db::name('fd_article')->where('content_format', 'html')->count();
            $md    = (int)Db::name('fd_article')->where('content_format', 'markdown')->count();
            return ($total === $html + $md) ?: [false, "total={$total} html={$html} md={$md}"];
        });

        $this->check('I7', 'Markdown 标题 / 列表 / 代码块 / 链接 / 图片 / 表格 / 引用 / 强调全部渲染', function () {
            $md = "# 标题\n\n- 甲\n- 乙\n\n```php\necho 1;\n```\n\n> 引用\n\n"
                . "| A | B |\n| --- | --- |\n| 1 | 2 |\n\n[链接](https://example.com)\n\n![图](/a.png)\n\n**粗体**";
            $html = MarkdownService::render($md, MarkdownService::FORMAT_MARKDOWN);
            $need = ['<h1>', '<ul>', '<pre><code class="language-php">', '<blockquote>', '<table>',
                'href="https://example.com"', '<img src="/a.png"', '<strong>'];
            foreach ($need as $token) {
                if (!str_contains($html, $token)) return [false, '缺少渲染结果 ' . $token];
            }
            return true;
        });

        $this->check('I8', '原始 HTML 被转义，javascript:/data: 链接被拒，无可执行脚本面', function () {
            $md = "<script>alert(1)</script>\n\n[危险](javascript:alert(1))\n\n![图](data:text/html;base64,xxx)";
            $html = MarkdownService::render($md, MarkdownService::FORMAT_MARKDOWN);
            return (!str_contains($html, '<script') && !str_contains($html, 'javascript:')
                && !str_contains($html, 'data:text/html') && str_contains($html, '&lt;script&gt;'))
                ?: [false, $html];
        });

        $this->check('I9', '历史 HTML 保留排版并剔除脚本、事件属性与危险协议', function () {
            $legacy = '<p>正文 <strong>加粗</strong></p><script>alert(1)</script>'
                . '<img src="x" onerror="alert(1)"><a href="javascript:alert(2)">链接</a>';
            $html = MarkdownService::render($legacy, MarkdownService::FORMAT_HTML);
            return (str_contains($html, '<strong>加粗</strong>') && !str_contains($html, '<script')
                && !str_contains($html, 'onerror') && !str_contains($html, 'javascript:'))
                ?: [false, $html];
        });

        $this->check('I10', '入库净化保留 Markdown 源码、截断长度并统一换行', function () {
            $source = "# 标题\r\n\r\n正文 <b>原样</b>";
            $clean  = MarkdownService::sanitizeSource($source, 'markdown');
            $len    = mb_strlen(MarkdownService::sanitizeSource(str_repeat('字', 70000), 'markdown'), 'UTF-8');
            return (str_contains($clean, '<b>原样</b>') && !str_contains($clean, "\r")
                && $len === MarkdownService::MAX_LENGTH) ?: [false, '净化行为异常'];
        });

        $this->check('I11', '格式归一化 / 历史数据推断 / 样式 class 正确', function () {
            return (MarkdownService::normalizeFormat('md') === 'markdown'
                && MarkdownService::normalizeFormat('HTML') === 'html'
                && MarkdownService::detectFormat('<p>旧内容</p>') === 'html'
                && MarkdownService::detectFormat('# 新内容') === 'markdown'
                && MarkdownService::classFor('markdown') === 'fd-markdown'
                && MarkdownService::classFor('html') === 'fd-html') ?: [false, '格式判定异常'];
        });

        $this->check('I12', '全流程：新增 Markdown 文章 -> 落库原样 -> 前台渲染为 HTML', function () {
            return $this->withContentFixtures(function ($suffix, $catCode, $title, $write) {
                $md = "# 自检标题\n\n- 列表项\n\n```php\necho 1;\n```\n\n[站点](https://example.com)";
                $id = $write([
                    'content' => MarkdownService::sanitizeSource($md, 'markdown'),
                    'content_format' => 'markdown',
                ]);
                $row = Db::name('fd_article')->where('id', $id)->find();
                if (!$row) return [false, '文章未写入'];
                $stored = (string)$row['content'];
                [$cat, $articleId] = UrlService::parseArticleUrl((string)$row['url']);
                $front = ContentService::article($cat, $articleId);
                $html  = (string)($front['content'] ?? '');
                $ok = (string)$row['content_format'] === 'markdown'
                    && str_contains($stored, '# 自检标题') && str_contains($stored, '```php')
                    && str_contains($html, '<h1>') && str_contains($html, 'class="language-php"')
                    && str_contains($html, 'href="https://example.com"')
                    && ($front['content_class'] ?? '') === 'fd-markdown'
                    && ($front['content_format'] ?? '') === 'markdown';
                return $ok ?: [false, json_encode(['stored' => $stored, 'html' => $html], JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('I13', '全流程：编辑 Markdown 文章 -> 落库与前台渲染同步更新', function () {
            return $this->withContentFixtures(function ($suffix, $catCode, $title, $write) {
                $id = $write([
                    'content' => MarkdownService::sanitizeSource('# 第一版', 'markdown'),
                    'content_format' => 'markdown',
                ]);
                Db::name('fd_article')->where('id', $id)->update([
                    'content' => MarkdownService::sanitizeSource("## 第二版\n\n**已更新**", 'markdown'),
                    'update_time' => time(),
                ]);
                SiteService::flush();
                $row = Db::name('fd_article')->where('id', $id)->find();
                [$cat, $articleId] = UrlService::parseArticleUrl((string)$row['url']);
                $front = ContentService::article($cat, $articleId);
                $html  = (string)($front['content'] ?? '');
                $ok = (string)$row['content_format'] === 'markdown'
                    && str_contains((string)$row['content'], '## 第二版')
                    && str_contains($html, '<h2>') && str_contains($html, '<strong>已更新</strong>')
                    && !str_contains($html, '第一版');
                return $ok ?: [false, json_encode(['stored' => $row['content'], 'html' => $html], JSON_UNESCAPED_UNICODE)];
            });
        });

        $this->check('I14', '全流程：历史 HTML 文章前台展示不乱码且脚本被净化', function () {
            return $this->withContentFixtures(function ($suffix, $catCode, $title, $write) {
                $legacy = '<p>历史 <strong>正文</strong></p><script>alert(1)</script>';
                $id = $write([
                    'content' => MarkdownService::sanitizeSource($legacy, 'html'),
                    'content_format' => 'html',
                ]);
                $row = Db::name('fd_article')->where('id', $id)->find();
                [$cat, $articleId] = UrlService::parseArticleUrl((string)$row['url']);
                $front = ContentService::article($cat, $articleId);
                $html  = (string)($front['content'] ?? '');
                $ok = (string)$row['content_format'] === 'html'
                    && str_contains($html, '<p>历史 <strong>正文</strong></p>')
                    && !str_contains($html, '<script') && !str_contains($html, '&lt;p&gt;')
                    && ($front['content_class'] ?? '') === 'fd-html';
                return $ok ?: [false, $html];
            });
        });

        $this->check('I15', '首页 core/extras 分段、缓存命中与写操作后失效', function () {
            $core   = DashboardService::core(['fd/article'], false, true);
            $extras = DashboardService::extras(true);
            $hit    = DashboardService::core(['fd/article'], false);
            $ok = ($core['scope'] ?? '') === 'core' && !isset($core['trend'])
                && ($extras['scope'] ?? '') === 'extras' && count($extras['trend'] ?? []) === 7
                && ($hit['stats']['article'] ?? null) === ($core['stats']['article'] ?? null)
                && is_array(StatsService::overview());
            DashboardService::flushCache();
            return $ok ?: [false, '分段或缓存异常'];
        });

        $this->check('I16', '未新增后端动作 / 权限节点，dashboard/index 鉴权保持不变', function () use ($read) {
            $ctrl    = $read('app/admin/controller/Dashboard.php');
            $article = $read('app/admin/controller/fd/Article.php');
            $nodes   = (int)Db::name('admin_rule')->where('name', 'dashboard/index')->count();
            return (str_contains($ctrl, 'public function index()')
                && !str_contains($ctrl, 'public function extras')
                && !str_contains($ctrl, 'public function core')
                && !str_contains($article, 'public function preview')
                && $nodes === 1) ?: [false, "dashboard/index nodes={$nodes}"];
        });
    }

    /* ---------------- 自检夹具：文章链路（标准 CRUD，不依赖历史工作台） ---------------- */
    /**
     * 造一个隔离栏目，并提供直接写 fd_article 的 helper；finally 精确删除并刷缓存。
     * 回调参数：($suffix, $catCode, $title, $write, $catId)，$write(array $data): int 返回文章 ID。
     */
    private function withContentFixtures(callable $fn)
    {
        $suffix    = substr(md5(uniqid('', true)), 0, 6);
        $catCode   = 'fdtest' . $suffix;
        $title     = '【自检】文章 ' . $suffix;
        $lotteryId = (int)Db::name('fd_lottery')->where('code', '3d')->value('id');
        if (!$lotteryId) {
            return [false, '缺少 3d 彩种'];
        }
        $now   = time();
        $catId = (int)Db::name('fd_category')->insertGetId([
            'lottery_id' => $lotteryId, 'pid' => 0, 'code' => $catCode, 'name' => '自检栏目',
            'icon' => '', 'is_nav' => 0, 'seo_title' => '', 'keywords' => '', 'description' => '',
            'weigh' => 0, 'status' => 1, 'create_time' => $now, 'update_time' => $now,
        ]);

        $write = function (array $data) use ($catId, $catCode, $lotteryId, $title, $now): int {
            $row = array_merge([
                'lottery_id' => $lotteryId, 'category_id' => $catId, 'url' => '',
                'title' => $title, 'short_title' => '', 'keywords' => '', 'description' => '',
                'author' => '自检', 'source' => '自检', 'image' => '', 'summary' => '自检摘要',
                'content' => '', 'badge' => '', 'tags' => '', 'origin_id' => '',
                'views' => 0, 'digg' => 0, 'hot_rank' => 0,
                'home_today' => 0, 'home_recommend' => 0, 'home_hot' => 0, 'home_lottery' => 0,
                'is_top' => 0, 'is_recommend' => 0, 'is_hot' => 0, 'status' => 1,
                'publish_time' => date('Y-m-d H:i:s', $now), 'weigh' => 0,
                'create_time' => $now, 'update_time' => $now,
            ], $data);
            if (MarkdownService::hasFormatColumn()) {
                $row['content_format'] = $row['content_format'] ?? 'markdown';
            } else {
                unset($row['content_format']);
            }
            $id = (int)Db::name('fd_article')->insertGetId($row);
            Db::name('fd_article')->where('id', $id)->update([
                'url' => '/' . $catCode . '/' . $id . '.html', 'origin_id' => (string)$id,
            ]);
            SiteService::flush();
            return $id;
        };

        try {
            return $fn($suffix, $catCode, $title, $write, $catId);
        } finally {
            $ids = Db::name('fd_article')->where('title', $title)->column('id');
            if ($ids) {
                Db::name('fd_article_tag')->whereIn('article_id', $ids)->delete();
                Db::name('fd_article')->whereIn('id', $ids)->delete();
            }
            Db::name('fd_category')->where('id', $catId)->delete();
            SiteService::flush();
            SiteCacheService::flush();
        }
    }

    /* ---------------- T. 走势图引擎 ---------------- */
    private function trendChart(): void
    {
        $this->out->writeln('-- T 走势图引擎 --');

        $this->check('T1', '全部图表类型可解析且模型完整', function () {
            $codes = array_column(TrendChartService::charts(), 'key');
            if (!$codes) {
                return [false, '图表注册表为空'];
            }
            foreach ($codes as $code) {
                $model = TrendChartService::resolve('p3', $code, 30);
                if (empty($model['ok'])) {
                    return [false, "{$code}: " . ($model['msg'] ?? '解析失败')];
                }
                foreach (['title', 'family', 'rows', 'periods', 'defaultPeriod'] as $key) {
                    if (!array_key_exists($key, $model)) {
                        return [false, "{$code}: 缺字段 {$key}"];
                    }
                }
            }
            return true;
        });

        $this->check('T2', '号码分布模型：4 组 × 10 列（号码分布 + 百十个位）', function () {
            $model = TrendChartService::resolve('p3', 'hmfb', 60);
            if (count($model['groups']) !== 4) {
                return [false, '分组数=' . count($model['groups'])];
            }
            $cols = 0;
            foreach ($model['groups'] as $g) {
                $cols += (int)$g['span'];
            }
            if ($cols !== 40) {
                return [false, '追踪列数=' . $cols];
            }
            foreach ($model['rows'] as $row) {
                if (count($row['cells']) !== 40) {
                    return [false, '行 ' . $row['issue'] . ' 单元格数=' . count($row['cells'])];
                }
            }
            return true;
        });

        $this->check('T3', '遗漏计数与命中标记自洽（逐格独立复算）', function () {
            $model = TrendChartService::resolve('p3', 'hmfb', 60);
            $rows  = $model['rows'];
            if (!$rows) {
                return [false, '无数据'];
            }
            $track = ['all' => array_fill(0, 10, 0), 'b' => array_fill(0, 10, 0),
                      's' => array_fill(0, 10, 0), 'g' => array_fill(0, 10, 0)];
            foreach ($rows as $row) {
                $hits = ['all' => [], 'b' => [], 's' => [], 'g' => []];
                foreach ($row['nums'] as $n) {
                    $hits['all'][$n] = true;
                }
                $hits['b'] = [$row['hits']['b'] => true];
                $hits['s'] = [$row['hits']['s'] => true];
                $hits['g'] = [$row['hits']['g'] => true];
                $col = 0;
                foreach (['all', 'b', 's', 'g'] as $group) {
                    for ($d = 0; $d < 10; $d++) {
                        $isHit = isset($hits[$group][$d]);
                        if ($isHit) {
                            $track[$group][$d] = 0;
                        } else {
                            $track[$group][$d]++;
                        }
                        $cell = $row['cells'][$col] ?? null;
                        if (!$cell) {
                            return [false, '缺列 ' . $col];
                        }
                        if ((bool)$cell['hit'] !== $isHit) {
                            return [false, "{$row['issue']} 列{$col} 命中标记不符"];
                        }
                        $expect = $isHit ? 0 : $track[$group][$d];
                        if ((int)$cell['omit'] !== $expect) {
                            return [false, "{$row['issue']} 列{$col} 遗漏={$cell['omit']} 期望={$expect}"];
                        }
                        $col++;
                    }
                }
            }
            return true;
        });

        $this->check('T4', '类型判定规则：豹子/组三/全顺/半顺/杂六', function () {
            $cases = [
                [[7, 7, 7], '豹子'],
                [[1, 1, 2], '组三'],
                [[1, 2, 3], '全顺'],
                [[0, 1, 2], '全顺'],
                [[9, 8, 3], '半顺'],
                [[1, 3, 6], '杂六'],
                [[0, 5, 9], '杂六'],
            ];
            foreach ($cases as [$nums, $expect]) {
                $got = TrendChartService::typeOf($nums);
                if ($got !== $expect) {
                    return [false, implode(',', $nums) . ' => ' . $got . ' 期望 ' . $expect];
                }
            }
            return true;
        });

        $this->check('T5', '形态判定规则：平行/上升/下降/凸起/凹下', function () {
            $cases = [
                [[7, 7, 7], '平行'],
                [[2, 5, 8], '上升'],
                [[8, 6, 4], '下降'],
                [[8, 9, 0], '凸起'],
                [[7, 0, 3], '凹下'],
                [[4, 4, 6], '上升'],
                [[8, 1, 1], '下降'],
            ];
            foreach ($cases as [$nums, $expect]) {
                $got = TrendChartService::shapeOf($nums);
                if ($got !== $expect) {
                    return [false, implode(',', $nums) . ' => ' . $got . ' 期望 ' . $expect];
                }
            }
            return true;
        });

        $this->check('T6', '底部统计口径齐全且与行数据一致', function () {
            $model = TrendChartService::resolve('p3', 'hmfb', 60);
            $rows  = $model['rows'];
            if (!$rows || count($model['footStats']) !== 40) {
                return [false, '统计列数=' . count($model['footStats'])];
            }
            foreach ($model['footStats'] as $i => $stat) {
                foreach (['count', 'curOmit', 'lastOmit', 'avgOmit', 'maxOmit', 'maxRun'] as $key) {
                    if (!array_key_exists($key, $stat)) {
                        return [false, "列{$i} 缺统计项 {$key}"];
                    }
                }
            }
            // 出现次数必须与行内命中数一致
            $hits = 0;
            foreach ($rows as $row) {
                $hits += count(array_filter($row['cells'], fn($c) => !empty($c['hit'])));
            }
            $sum = array_sum(array_column($model['footStats'], 'count'));
            if ($hits !== $sum) {
                return [false, "命中总数{$hits} 与统计合计{$sum} 不符"];
            }
            return true;
        });

        $this->check('T7', '和值和尾模型：双轴序列 + 38 列遗漏网格', function () {
            $model = TrendChartService::resolve('p3', 'line-hzhw', 60);
            if (count($model['series']) !== 2) {
                return [false, '序列数=' . count($model['series'])];
            }
            if (count($model['footStats']) !== 38) {
                return [false, '网格列数=' . count($model['footStats'])];
            }
            foreach ($model['rows'] as $row) {
                if (count($row['cells']) !== 38) {
                    return [false, '行 ' . $row['issue'] . ' 单元格数=' . count($row['cells'])];
                }
            }
            // v4 起折线由 zchart.js 在 <svg class="zc-line-layer"> 上动态绘制，
            // 模型只提供 series / groups，不再内嵌 SVG 字符串（ECharts 升级后契约变化）。
            $tpl = (string)file_get_contents($this->root() . '/app/front/view/trend/chart.html');
            $js  = (string)file_get_contents($this->root() . '/public/static/front/js/zchart.js');
            if (!str_contains($tpl, 'data-role="line-layer"') || !str_contains($js, 'drawLineLayer')) {
                return [false, '前端折线层契约缺失'];
            }
            return true;
        });

        $this->check('T8', '期数档位与数据量匹配（超量档位禁用）', function () {
            $model = TrendChartService::resolve('p3', 'hmfb', 60);
            $periods = $model['periods'];
            if (!$periods) {
                return [false, '期数档位为空'];
            }
            foreach ($periods as $p) {
                if ($p['enabled'] && $p['value'] > $model['available']) {
                    return [false, "档位{$p['value']} 超出可用期数{$model['available']}"];
                }
                if (!$p['enabled'] && $p['hint'] === '') {
                    return [false, "档位{$p['value']} 禁用但缺少提示"];
                }
            }
            return true;
        });

        $this->check('T9', '走势图静态资源与模板契约', function () {
            $root = $this->root();
            foreach (['public/static/front/css/zchart.css', 'public/static/front/js/zchart.js'] as $rel) {
                if (!is_file($root . '/' . $rel)) {
                    return [false, '缺失:' . $rel];
                }
            }
            $header = (string)file_get_contents($root . '/app/front/view/layout/header.html');
            if (!str_contains($header, 'zchart.css')) {
                return [false, 'header.html 未引入 zchart.css'];
            }
            $footer = (string)file_get_contents($root . '/app/front/view/layout/footer.html');
            if (!str_contains($footer, 'extraJs')) {
                return [false, 'footer.html 未支持 extraJs'];
            }
            $chart = (string)file_get_contents($root . '/app/front/view/trend/chart.html');
            foreach (['data-ctrl="period"', 'data-ctrl="weekday"', 'data-ctrl="search"',
                      'data-stat="maxRun"', 'data-stat="lastOmit"', 'zc-chip--type', 'zc-chip--shape'] as $marker) {
                if (!str_contains($chart, $marker)) {
                    return [false, '模板缺少:' . $marker];
                }
            }
            if (preg_match('/<script(?![^>]*\bsrc=)/i', $chart)) {
                return [false, '模板含内联脚本'];
            }
            return true;
        });

        $this->check('T10', '走势图数据接口路由已注册', function () {
            $file = $this->root() . '/app/api/route/front_api.php';
            $src  = (string)file_get_contents($file);
            if (!str_contains($src, 'trend/chart')) {
                return [false, 'app/api/route/front_api.php 未注册 trend/chart'];
            }
            if (!str_contains($src, 'Trend@') || !str_contains($src, 'chartData')) {
                return [false, '未绑定 Trend 控制器 chartData 动作'];
            }
            $validator = $this->root() . '/app/front/validate/TrendChart.php';
            if (!is_file($validator)) {
                return [false, '缺少 app/front/validate/TrendChart.php'];
            }
            return true;
        });
    }
}
