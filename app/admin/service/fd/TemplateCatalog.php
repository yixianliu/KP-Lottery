<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;
use app\front\service\TemplateService;

/**
 * 模板方案目录 + 初始化服务（后台侧）
 *
 * 职责边界：
 *  - 本类负责「方案目录、场景字典、默认绑定数据、一键初始化/切换」等写侧能力；
 *  - 前台 app\front\service\TemplateService 负责「按当前页面解析生效模板」的读侧能力；
 *  - 两侧共用同一套 theme / scene 代号，避免后台选得到、前台认不出。
 */
class TemplateCatalog
{
    /** 内置模板方案：代号 => 元信息（前台 CSS 由 public/static/front/css/fd-template.css 提供） */
    public const THEMES = [
        'classic' => [
            'name' => '经典紫', 'accent' => '#9856d9', 'desc' => '与参考站一致的紫色主视觉，稳妥通用，推荐作为全站默认',
            'preview' => 'linear-gradient(135deg,#9856d9,#c58af0)', 'icon' => 'fa fa-magic',
        ],
        'fresh' => [
            'name' => '清新蓝绿', 'accent' => '#0e9f8a', 'desc' => '清爽的青绿色系，适合资讯与开奖数据类页面',
            'preview' => 'linear-gradient(135deg,#0e9f8a,#5dd6bd)', 'icon' => 'fa fa-leaf',
        ],
        'sunset' => [
            'name' => '暖阳橙', 'accent' => '#e2761b', 'desc' => '暖色高对比，适合活动运营期突出内容板块',
            'preview' => 'linear-gradient(135deg,#e2761b,#ffb35c)', 'icon' => 'fa fa-sun-o',
        ],
        'night' => [
            'name' => '夜间护眼', 'accent' => '#5b8def', 'desc' => '深色背景 + 柔和蓝主色，降低夜间阅读疲劳',
            'preview' => 'linear-gradient(135deg,#1d2433,#5b8def)', 'icon' => 'fa fa-moon-o',
        ],
    ];

    /** 可绑定的页面场景：代号 => [名称, 页面标识填写提示] */
    public const SCENES = [
        'global'   => ['全站（兜底）', '留空即可，作用于所有没有单独配置的页面'],
        'home'     => ['首页', '留空即可；如需按域名区分可填自定义标识'],
        'channel'  => ['彩种频道页', '填彩种代码，如 3d；留空表示所有频道页'],
        'category' => ['栏目列表页', '填栏目代码，如 3dyc；留空表示所有栏目页'],
        'article'  => ['文章详情页', '填文章 ID 或伪静态地址，如 /3dtm/205441.html；留空表示所有文章页'],
        'lottery'  => ['开奖公告页', '填彩种代码，如 3d；留空表示所有开奖页'],
        'trend'    => ['走势图页', '填彩种代码，如 3d；留空表示所有走势图页'],
        'tool'     => ['工具页', '填彩种代码，如 3d；留空表示所有工具页'],
        'search'   => ['搜索结果页', '留空即可'],
        'tag'      => ['标签聚合页', '填标签代码；留空表示所有标签页'],
        'about'    => ['关于我们等静态页', '留空即可'],
        'member'   => ['会员 / 达人入驻页', '留空即可'],
        'other'    => ['其它页面', '填页面相对地址，如 /some/path.html'],
    ];

    /**
     * 方案列表（供后台工作台/绑定表单/前台解析共用）
     *
     * 2026-11-30 模板方案独立化：来源改为 fd_template_scheme 表，管理员可新建多套模板；
     * 表不可用时回退到内置 THEMES 常量，保证迁移前后台页面均不白屏。
     * $activeOnly=true 时只返回启用方案（前台解析使用），后台工作台传 false 看全量。
     */
    public static function themes(bool $activeOnly = false): array
    {
        $rows = self::schemeRows($activeOnly);
        if (!$rows) {
            $list = [];
            foreach (self::THEMES as $code => $item) {
                $list[] = ['value' => $code, 'code' => $code, 'source' => 'builtin', 'status' => 1,
                    'view_set' => TemplateSchemeService::viewSet($code)] + $item;
            }
            return $list;
        }
        $list = [];
        foreach ($rows as $row) {
            $code   = (string)$row['code'];
            $accent = (string)($row['accent'] ?? '#9856d9');
            $base   = self::THEMES[$code] ?? [];
            $list[] = [
                'value'  => $code,
                'code'   => $code,
                'name'   => (string)($row['name'] ?? ($base['name'] ?? $code)),
                'desc'   => (string)($row['description'] ?? ($base['desc'] ?? '')),
                'accent' => $accent,
                'preview' => sprintf('linear-gradient(135deg,%s,%s)', $accent, self::tint($accent, 45)),
                'icon'   => (string)($base['icon'] ?? 'fa fa-paint-brush'),
                'source' => (string)($row['source'] ?? 'custom'),
                'status' => (int)($row['status'] ?? 1),
                'view_set' => TemplateSchemeService::viewSet($code),
            ];
        }
        return $list;
    }

    /** 方案详情；只认启用方案，classic 作为系统兜底始终可用 */
    public static function theme(string $code): array
    {
        foreach (self::themes(true) as $item) {
            if ($item['code'] === $code) {
                return $item;
            }
        }
        if ($code === 'classic') {
            return ['value' => 'classic', 'code' => 'classic', 'source' => 'builtin', 'status' => 1,
                'view_set' => TemplateSchemeService::viewSet('classic')] + self::THEMES['classic'];
        }
        return [];
    }

    /** 数据库方案记录（读侧直查，避免常驻进程跨请求缓存导致切换不生效） */
    private static function schemeRows(bool $activeOnly): array
    {
        if (!TemplateSchemeService::tableExists()) {
            return [];
        }
        try {
            $query = Db::name('fd_template_scheme');
            if ($activeOnly) {
                $query->where('status', 1);
            }
            return $query->order('weigh', 'desc')->order('id', 'asc')->select()->toArray();
        } catch (\Throwable) {
            return [];
        }
    }

    /** 生成卡片预览用的浅色渐变终点 */
    private static function tint(string $hex, int $percent): string
    {
        if (!preg_match('/^#[0-9a-f]{6}$/i', $hex)) {
            return '#ffffff';
        }
        $p = max(0, min(100, $percent)) / 100;
        $out = [];
        foreach ([1, 3, 5] as $offset) {
            $channel = hexdec(substr($hex, $offset, 2));
            $out[] = sprintf('%02x', (int)round($channel * (1 - $p) + 255 * $p));
        }
        return '#' . implode('', $out);
    }

    /**
     * 独立模板文件清单（2026-11-27 模板独立化）
     * 每套方案对应 public/static/front/css/templates/<code>.css 独立入口文件。
     * 后台画廊据此展示「文件就绪 / 缺失」，避免切换到不存在的文件导致前台丢样式。
     */
    public static function files(): array
    {
        $dir = root_path() . 'public' . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR
            . 'front' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR;
        $result = [];
        foreach (self::themes() as $item) {
            $code = (string)$item['code'];
            $file = $dir . $code . '.css';
            $exists = is_file($file);
            $result[$code] = [
                'code'   => $code,
                'path'   => '/static/front/css/templates/' . $code . '.css',
                'exists' => $exists,
                'size'   => $exists ? (int)filesize($file) : 0,
                'mtime'  => $exists ? date('Y-m-d H:i:s', (int)filemtime($file)) : '',
            ];
        }
        return $result;
    }

    /** 场景代号 => 中文名（模型获取器与前端共用） */
    public static function scenes(): array
    {
        return array_map(fn($item) => $item[0], self::SCENES);
    }

    /** 场景配置字典（含填写提示，供后台表单引导） */
    public static function sceneOptions(): array
    {
        $list = [];
        foreach (self::SCENES as $code => [$name, $tip]) {
            $list[] = ['value' => $code, 'label' => $name, 'tip' => $tip];
        }
        return $list;
    }

    /** 首次安装时的默认绑定：全站兜底 + 首页示例（均为启用状态） */
    public static function defaultBindings(): array
    {
        return [
            [
                'name' => '全站默认模板', 'code' => 'global_default', 'scene' => 'global', 'target' => '',
                'theme' => 'classic', 'density' => 'comfortable', 'show_index_nav' => 1,
                'show_footer_links' => 1, 'extra_class' => '', 'remark' => '所有页面的兜底方案，修改后全站即时生效',
                'weigh' => 0, 'status' => 1,
            ],
            [
                'name' => '首页模板', 'code' => 'home_default', 'scene' => 'home', 'target' => '',
                'theme' => 'classic', 'density' => 'comfortable', 'show_index_nav' => 1,
                'show_footer_links' => 1, 'extra_class' => '', 'remark' => '仅作用于首页；留空页面标识即覆盖整个首页场景',
                'weigh' => 10, 'status' => 1,
            ],
        ];
    }

    /**
     * 幂等初始化默认绑定；返回新增条数。表不存在时安全跳过（提示先跑迁移）。
     */
    public static function installDefaults(): int
    {
        // 模板方案实体先幂等补齐，旧站点升级后也能立刻在模板工作台看到完整方案库
        TemplateSchemeService::installDefaults();
        if (!TemplateService::tableExists()) {
            return 0;
        }
        $now = time();
        $n   = 0;
        foreach (self::defaultBindings() as $row) {
            if (Db::name('fd_template')->where('code', $row['code'])->value('id')) {
                continue;
            }
            Db::name('fd_template')->insert($row + ['create_time' => $now, 'update_time' => $now]);
            $n++;
        }
        if ($n) {
            SiteCacheService::flush();
        }
        return $n;
    }

    /**
     * 一键切换：把指定绑定行（或全站默认行）切到某个模板方案。
     * 走 DB 更新后显式刷新缓存，保证前台下一次请求立即读到新方案。
     */
    public static function apply(int $id, string $theme, string $density = ''): array
    {
        if (self::theme($theme) === []) {
            throw new \InvalidArgumentException('未知的模板方案：' . $theme);
        }
        if ($density !== '' && !in_array($density, ['comfortable', 'compact'], true)) {
            throw new \InvalidArgumentException('未知的布局密度：' . $density);
        }
        $row = Db::name('fd_template')->where('id', $id)->find();
        if (!$row) {
            throw new \RuntimeException('模板配置不存在');
        }
        $data = ['theme' => $theme, 'update_time' => time()];
        if ($density !== '') {
            $data['density'] = $density;
        }
        Db::name('fd_template')->where('id', $id)->update($data);
        SiteCacheService::flush();
        return [
            'id' => $id, 'code' => (string)$row['code'], 'scene' => (string)$row['scene'],
            'target' => (string)$row['target'], 'theme' => $theme,
            'theme_name' => self::theme($theme)['name'], 'density' => $data['density'] ?? (string)$row['density'],
            'flushed' => true,
        ];
    }
}
