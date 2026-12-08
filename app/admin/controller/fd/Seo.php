<?php
declare(strict_types=1);

namespace app\admin\controller\fd;

use app\admin\model\fd\Seo as FdModel;
use app\admin\service\fd\SeoCatalog;
use app\admin\service\fd\SiteCacheService;
use app\admin\validate\fd\Seo as SeoValidate;
use app\admin\validate\fd\SeoUnfiled as SeoUnfiledValidate;
use app\common\service\UnfiledSeoService;
use app\front\service\SeoService;
use think\facade\Db;

/**
 * SEO 管理（fd_seo）
 *
 * 标准 CRUD（index/add/edit/del/sortable/batch）由 FdCrud 基类提供，
 * 权限节点为 fd/seo/*；以下动作实现「零门槛配置 + 优先级预览 + 全局一键保存」。
 * 前台所有页面的最终元数据统一由 app\front\service\SeoService 解析。
 */
class Seo extends FdCrud
{
    protected object $model;

    protected string|array $preExcludeFields = ['create_time', 'update_time'];

    protected string|array $quickSearchField = 'page_key,page_name,seo_title';

    protected string|array $defaultSortField = 'priority,desc';

    protected string|array $indexField = [
        'id', 'page_key', 'page_name', 'page_type', 'seo_title', 'keywords', 'description',
        'canonical', 'robots', 'priority', 'remark', 'weigh', 'status',
        'sitemap_enable', 'changefreq', 'sitemap_priority',
        'create_time', 'update_time',
    ];

    protected array $batchFields = ['status', 'weigh', 'priority', 'page_type'];

    protected bool $modelSceneValidate = true;

    /** 概览为只读聚合，供非超管账号直接打开列表页使用 */
    protected array $noNeedPermission = ['stats'];

    public function initialize(): void
    {
        parent::initialize();
        $this->model = new FdModel();
    }

    /** SEO 概览：全量统计，不受分页与筛选影响，点击卡片可直接反查列表 */
    public function stats(): void
    {
        $rows = Db::name('fd_seo')->field('page_type,status,sitemap_enable')->select()->toArray();
        $labels = ['global' => '全局配置', 'scene' => '场景配置', 'page' => '单页配置'];

        $total = count($rows);
        $enabled = 0;
        $sitemap = 0;
        $byType = [];
        foreach ($rows as $row) {
            $type = (string)($row['page_type'] ?? '');
            $on = (int)($row['status'] ?? 0) === 1;
            $enabled += $on ? 1 : 0;
            $sitemap += (int)($row['sitemap_enable'] ?? 0) === 1 ? 1 : 0;
            if (!isset($byType[$type])) {
                $byType[$type] = [
                    'page_type' => $type,
                    'label' => $labels[$type] ?? ($type ?: '未分类'),
                    'total' => 0,
                    'enabled' => 0,
                ];
            }
            $byType[$type]['total']++;
            $byType[$type]['enabled'] += $on ? 1 : 0;
        }
        $types = array_values($byType);
        usort($types, static fn($a, $b) => $b['total'] <=> $a['total']);

        $this->success('', [
            'total' => $total,
            'enabled' => $enabled,
            'disabled' => $total - $enabled,
            'sitemap' => $sitemap,
            'types' => count($types),
            'by_type' => $types,
        ]);
    }

    /** 可配置页面清单 + 场景通配键 + 类型说明（后台下拉直接选，不用记格式） */
    public function pages(): void
    {
        $this->success('', SeoCatalog::pages((int)$this->request->param('limit/d', 20)));
    }

    /**
     * 检测前台全部页面的 SEO 联动状态（配置覆盖 + 实际命中链）。
     * 只读：不写库、不改配置，可反复调用。
     */
    public function scan(): void
    {
        $limit = (int)$this->request->param('limit/d', 30);
        $this->success('', SeoCatalog::scanPages($limit));
    }

    /**
     * 一键同步：把检测出的未配置页面批量建立 SEO 规则，前台下一次请求立即生效。
     * 只接受本次检测清单内的 page_key，防止构造任意键污染配置表。
     */
    public function syncPages(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $keys = array_values(array_unique(array_filter((array)$this->request->post('keys/a', []))));
        if (!$keys) {
            $this->error('请先勾选要同步的页面');
        }
        if (count($keys) > 200) {
            $this->error('一次最多同步 200 个页面');
        }
        $catalog = SeoCatalog::scanPages(200);
        $allowed = [];
        foreach ($catalog['list'] as $page) {
            $allowed[(string)$page['page_key']] = $page;
        }
        $now = time();
        $created = $skipped = 0;
        foreach ($keys as $key) {
            $key = (string)$key;
            if (!isset($allowed[$key]) || Db::name('fd_seo')->where('page_key', $key)->value('id')) {
                $skipped++;
                continue;
            }
            $page = $allowed[$key];
            Db::name('fd_seo')->insert([
                'page_key' => $key,
                'page_name' => (string)$page['page_name'],
                'page_type' => (string)$page['page_type'] === 'scene' ? 'scene' : 'page',
                'seo_title' => '{title}',
                'keywords' => '',
                'description' => '',
                'canonical' => '',
                'robots' => 'index,follow',
                'priority' => 0,
                'remark' => '页面检测一键同步创建，可按需填写标题/关键词/描述',
                'weigh' => 0,
                'status' => 1,
                'create_time' => $now,
                'update_time' => $now,
            ]);
            $created++;
        }
        SiteCacheService::flush();
        $this->success("已同步 {$created} 个页面，前台规则立即生效（跳过 {$skipped} 个）", [
            'created' => $created, 'skipped' => $skipped,
        ]);
    }

    /** 预览某页面最终生效的 SEO 与完整优先级链 */
    public function preview(): void
    {
        $key = (string)$this->request->param('key/s', 'global');
        $this->success('', SeoService::preview($key));
    }

    /**
     * 一键保存全局 SEO 配置（不存在则创建，复用验证器 global 场景）
     * 避免管理人员先查 ID 再走新增/编辑的冗余步骤。
     */
    public function saveGlobal(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $data = [
            'seo_title'   => (string)$this->request->post('seo_title/s', ''),
            'keywords'    => (string)$this->request->post('keywords/s', ''),
            'description' => (string)$this->request->post('description/s', ''),
            'canonical'   => (string)$this->request->post('canonical/s', ''),
            'robots'      => (string)$this->request->post('robots/s', 'index,follow'),
        ];
        try {
            (new SeoValidate())->scene('global')->check($data);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }

        $now = time();
        $id  = Db::name('fd_seo')->where('page_key', 'global')->value('id');
        $row = $data + ['update_time' => $now];
        if ($id) {
            Db::name('fd_seo')->where('id', $id)->update($row);
        } else {
            $row += [
                'page_key' => 'global', 'page_name' => '全站默认 SEO', 'page_type' => 'global',
                'priority' => 0, 'remark' => '由「全局 SEO」面板保存', 'weigh' => 0,
                'status' => 1, 'create_time' => $now,
            ];
            $id = Db::name('fd_seo')->insertGetId($row);
        }
        SiteCacheService::flush();
        $this->success('全局 SEO 已保存，前台立即生效', ['id' => (int)$id] + $data);
    }

    /** 幂等初始化全局默认配置 */
    public function initDefaults(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $n = SeoCatalog::installDefaults();
        $this->success($n ? '已初始化全局 SEO 配置' : '全局 SEO 配置已存在，无需重复初始化', ['count' => $n]);
    }

    /* ==================== 无备案域名 SEO 适配 ==================== */

    /** 站点域名 / 备案模式 / 页脚提示等配置 */
    public function site(): void
    {
        $this->success('', [
            'settings'     => UnfiledSeoService::settings(),
            'filing_modes' => UnfiledSeoService::FILING_MODES,
            'domain'       => UnfiledSeoService::domain(),
        ]);
    }

    /** 保存无备案域名配置（fd_setting upsert，立即刷新前台缓存） */
    public function saveSite(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $data = [
            'seo_site_domain'     => trim((string)$this->request->post('seo_site_domain/s', '')),
            'seo_filing_mode'     => (string)$this->request->post('seo_filing_mode/s', 'unfiled'),
            'seo_sitemap_enabled' => (string)$this->request->post('seo_sitemap_enabled/s', '1'),
            'seo_footer_notice'   => trim((string)$this->request->post('seo_footer_notice/s', '')),
        ];
        try {
            (new SeoUnfiledValidate())->scene('site')->check($data);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $n = 0;
        $now = time();
        foreach ($data as $name => $value) {
            $row = Db::name('fd_setting')->where('name', $name)->field('id')->find();
            if ($row) {
                Db::name('fd_setting')->where('id', $row['id'])->update(['value' => $value, 'update_time' => $now]);
            } else {
                Db::name('fd_setting')->insert([
                    'name' => $name, 'value' => $value, 'title' => $name, 'group_code' => 'seo',
                    'weigh' => 0, 'status' => 1, 'create_time' => $now, 'update_time' => $now,
                ]);
            }
            $n++;
        }
        SiteCacheService::flush();
        $this->success('无备案域名 SEO 配置已保存，前台立即生效', ['count' => $n] + $data);
    }

    /** 批量保存搜索引擎验证码（不新增引擎，由标准 CRUD 负责新增） */
    public function saveEngines(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $rows = $this->request->post('rows/a', []);
        if (!is_array($rows) || !$rows) {
            $this->error('请提交搜索引擎配置');
        }
        $validate = new SeoUnfiledValidate();
        $n = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $item = [
                'engine'         => (string)($row['engine'] ?? ''),
                'verify_type'    => (string)($row['verify_type'] ?? 'meta'),
                'verify_content' => trim((string)($row['verify_content'] ?? '')),
            ];
            try {
                $validate->scene('engine')->check($item);
            } catch (\Throwable $e) {
                $this->error($item['engine'] . '：' . $e->getMessage());
            }
            Db::name('fd_seo_engine')->where('engine', $item['engine'])->update([
                'verify_type'    => $item['verify_type'],
                'verify_content' => $item['verify_content'],
                'update_time'    => time(),
            ]);
            $n++;
        }
        SiteCacheService::flush();
        $this->success('搜索引擎验证信息已保存', ['count' => $n]);
    }

    /** robots.txt 实时预览（与前台 /robots.txt 同源） */
    public function robots(): void
    {
        $this->success('', ['robots' => UnfiledSeoService::robotsTxt()]);
    }

    /** sitemap.xml 实时预览（与前台 /sitemap.xml 同源） */
    public function sitemap(): void
    {
        $this->success('', UnfiledSeoService::sitemapXml());
    }

    /** 生成待提交 URL 清单：无备案站点以人工提交为主，不依赖需备案的推送 API */
    public function submitUrls(): void
    {
        $limit = (int)$this->request->param('limit/d', 500);
        $urls  = UnfiledSeoService::submissionUrls($limit);
        $this->success('', [
            'domain'      => UnfiledSeoService::domain(),
            'filing_mode' => UnfiledSeoService::filingMode(),
            'urls'        => $urls,
            'text'        => implode("\n", $urls),
            'count'       => count($urls),
            'hint'        => UnfiledSeoService::isUnfiled()
                ? '未备案域名：请复制清单到 Google Search Console / Bing Webmaster Tools 的 URL 提交入口；百度推送要求大陆备案，未启用。'
                : '已备案域名：可复制清单到各搜索平台提交，或按需接入主动推送 API。',
        ]);
    }

    /** 记录一次提交动作，供后台闭环追踪 */
    public function submit(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $engine = (string)$this->request->post('engine/s', '');
        $type   = (string)$this->request->post('submit_type/s', 'url');
        try {
            (new SeoUnfiledValidate())->scene('submit')->check(['engine' => $engine, 'submit_type' => $type]);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
        }
        $row = Db::name('fd_seo_engine')->where('engine', $engine)->find();
        if (!$row) {
            $this->error('该搜索引擎尚未配置，请先在「搜索引擎」中新增');
        }
        $urls = UnfiledSeoService::submissionUrls(500);
        if ($type === 'sitemap') {
            $urls = [UnfiledSeoService::absolute('/sitemap.xml')];
        }
        try {
            $admin = $this->auth->getAdmin();
            $operator = (string)($admin['nickname'] ?: $admin['username'] ?: 'admin');
        } catch (\Throwable) {
            $operator = 'admin';
        }
        $id = UnfiledSeoService::recordSubmit([
            'engine'      => $engine,
            'engine_name' => $row['name'],
            'submit_type' => $type,
            'url_count'   => count($urls),
            'urls'        => $urls,
            'result'      => '已生成待提交清单，等待在站长平台提交',
            'status'      => 0,
            'operator'    => $operator,
        ]);
        $this->success('提交清单已生成，请在站长平台完成提交后标记状态', [
            'id' => $id, 'count' => count($urls), 'text' => implode("\n", $urls),
        ]);
    }

    /** 标记提交结果 */
    public function markSubmitted(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $id     = (int)$this->request->post('id/d', 0);
        $status = (int)$this->request->post('status/d', 1);
        if ($id <= 0 || !in_array($status, [0, 1, 2], true)) {
            $this->error('参数错误');
        }
        UnfiledSeoService::markSubmitted($id, $status);
        $this->success('状态已更新');
    }

    /** 最近提交记录 */
    public function submissions(): void
    {
        $this->success('', [
            'list'   => UnfiledSeoService::submissions((int)$this->request->param('limit/d', 20)),
            'status' => UnfiledSeoService::SUBMIT_STATUS,
        ]);
    }

    /** 上线前检查清单 */
    public function health(): void
    {
        $items = UnfiledSeoService::health();
        $ok = count(array_filter($items, fn($i) => !$i['ok']));
        $this->success('', ['items' => $items, 'pending' => $ok, 'passed' => $ok === 0]);
    }

    /** 幂等填充演示数据（幂等，不覆盖已配置内容） */
    public function seedDemo(): void
    {
        if (!$this->request->isPost()) {
            $this->error(__('Parameter error'));
        }
        $stat = UnfiledSeoService::seedDemo(true);
        SiteCacheService::flush();
        $this->success('演示数据已就绪', $stat);
    }
}
