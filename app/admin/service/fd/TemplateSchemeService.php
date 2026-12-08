<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;

/**
 * 独立模板方案服务（后台写侧）
 *
 * 一套模板 = fd_template_scheme 一条记录 + public/static/front/css/templates/<code>.css 一个入口文件。
 * 内置 4 套沿用原有 CSS 文件；自定义方案仅写入品牌主色与底色模式，由本服务生成
 * 一套变量覆盖 CSS，避免管理员写字代码，也避免任意 CSS 注入。
 * 所有写操作统一刷新前台缓存，保证「保存即可在前台看到」。
 */
class TemplateSchemeService
{
    private const TABLE = 'fd_template_scheme';

    public static function tableExists(): bool
    {
        try {
            Db::name(self::TABLE)->field('id')->limit(1)->select();
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** 幂等补齐内置方案记录（迁移漏跑时后台仍可展示完整模板库） */
    public static function installDefaults(): int
    {
        if (!self::tableExists()) {
            return 0;
        }
        $now = time();
        $n   = 0;
        foreach (TemplateCatalog::THEMES as $code => $item) {
            if (Db::name(self::TABLE)->where('code', $code)->value('id')) {
                continue;
            }
            Db::name(self::TABLE)->insert([
                'name' => $item['name'], 'code' => $code, 'accent' => $item['accent'],
                'mode' => $code === 'night' ? 'dark' : 'light',
                'description' => $item['desc'], 'source' => 'builtin',
                'weigh' => match ($code) { 'classic' => 40, 'fresh' => 30, 'sunset' => 20, default => 10 },
                'status' => 1, 'create_time' => $now, 'update_time' => $now,
            ]);
            $n++;
        }
        if ($n) {
            SiteCacheService::flush();
        }
        return $n;
    }

    /** 模板库列表（含绑定引用数、CSS 文件状态；不做进程缓存，保证后台即时一致） */
    public static function rows(): array
    {
        if (!self::tableExists()) {
            return [];
        }
        $all = Db::name(self::TABLE)->order('weigh', 'desc')->order('id', 'asc')->select()->toArray();
        $counts = [];
        try {
            $countRows = Db::name('fd_template')->field('theme, count(*) AS cnt')->group('theme')->select()->toArray();
            foreach ($countRows as $row) {
                $counts[(string)$row['theme']] = (int)$row['cnt'];
            }
        } catch (\Throwable) {
            // 绑定表尚未迁移时不影响模板库展示
        }
        $files = TemplateCatalog::files();
        foreach ($all as &$row) {
            $code = (string)$row['code'];
            $row['binding_count'] = $counts[$code] ?? 0;
            $row['file'] = $files[$code] ?? [
                'path' => '/static/front/css/templates/' . $code . '.css',
                'exists' => false, 'size' => 0, 'mtime' => '',
            ];
            $row['preview'] = sprintf(
                'linear-gradient(135deg,%s,%s)',
                (string)$row['accent'],
                self::mix((string)$row['accent'], '#ffffff', 45)
            );
            $row['mode'] = ($row['mode'] ?? 'light') === 'dark' ? 'dark' : 'light';
            $row['view'] = self::viewInfo($code);
        }
        return $all;
    }

    /**
     * 工作台概览。
     * current 取自 global_default 绑定而非首页命中：首页可能另有精确绑定，
     * 若用首页解析结果，「设为全站默认」后卡片数字不变会让管理员误判操作失败。
     * 单页实际命中仍由后台 preview 动作单独展示。
     */
    public static function stats(): array
    {
        $rows = self::rows();
        $bindingTotal = 0;
        $globalTheme = 'classic';
        try {
            $bindingTotal = Db::name('fd_template')->count();
            $globalRow = Db::name('fd_template')->where('code', 'global_default')->find()
                ?: Db::name('fd_template')->where('scene', 'global')->where('status', 1)
                    ->order('weigh', 'desc')->order('id', 'desc')->find();
            if ($globalRow) {
                $globalTheme = (string)$globalRow['theme'];
            }
        } catch (\Throwable) {
        }
        $themeInfo = TemplateCatalog::theme($globalTheme);
        return [
            'total'    => count($rows),
            'active'   => count(array_filter($rows, fn($r) => (int)$r['status'] === 1)),
            'custom'   => count(array_filter($rows, fn($r) => ($r['source'] ?? '') === 'custom')),
            'builtin'  => count(array_filter($rows, fn($r) => ($r['source'] ?? '') === 'builtin')),
            'current'  => $themeInfo ? $globalTheme : 'classic',
            'current_name' => $themeInfo['name'] ?? '经典紫',
            'bindings' => $bindingTotal,
        ];
    }

    /**
     * 新建/编辑独立模板方案。
     * 内置方案不允许改动配色与代号，避免覆盖随版本发布的 CSS 文件。
     */
    public static function save(array $input, int $id = 0): array
    {
        if (!self::tableExists()) {
            throw new \RuntimeException('模板方案表不存在，请先执行数据库迁移');
        }
        $name  = trim((string)($input['name'] ?? ''));
        $code  = strtolower(trim((string)($input['code'] ?? '')));
        $color = strtolower(trim((string)($input['accent'] ?? '')));
        $mode  = (string)($input['mode'] ?? 'light');
        $desc  = trim((string)($input['description'] ?? ''));
        $weigh = (int)($input['weigh'] ?? 0);
        $status = (int)($input['status'] ?? 1);
        $cloneViews = (int)($input['clone_views'] ?? 0) === 1;

        if ($name === '' || mb_strlen($name) > 60) {
            throw new \InvalidArgumentException('模板名称不能为空且不能超过 60 字');
        }
        if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
            throw new \InvalidArgumentException('主色格式应为 #RRGGBB，例如 #9856d9');
        }
        if (!in_array($mode, ['light', 'dark'], true)) {
            throw new \InvalidArgumentException('底色模式只能是浅色或深色');
        }
        if (mb_strlen($desc) > 200) {
            throw new \InvalidArgumentException('方案说明不能超过 200 字');
        }
        if (!in_array($status, [0, 1], true)) {
            throw new \InvalidArgumentException('状态只能是启用或停用');
        }

        $old = $id > 0 ? Db::name(self::TABLE)->where('id', $id)->find() : null;
        if ($id > 0 && !$old) {
            throw new \RuntimeException('模板方案不存在');
        }
        if ($old && ($old['source'] ?? '') === 'builtin') {
            throw new \RuntimeException('内置模板为系统方案，不能编辑；如需要新配色请新建独立模板');
        }
        if (!$old) {
            if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/', $code)) {
                throw new \InvalidArgumentException('模板代号需以小写字母开头，仅含小写字母、数字、下划线，长度 2-32');
            }
            if (isset(TemplateCatalog::THEMES[$code])) {
                throw new \InvalidArgumentException('该代号已由内置模板占用，请换一个');
            }
            if (Db::name(self::TABLE)->where('code', $code)->value('id')) {
                throw new \InvalidArgumentException('模板代号已存在，请换一个');
            }
            if (is_file(self::cssDir() . $code . '.css')) {
                throw new \InvalidArgumentException('同名 CSS 文件已存在，请换一个模板代号');
            }
            if ($cloneViews && is_dir(self::viewDir($code))) {
                throw new \InvalidArgumentException('同名前台视图目录已存在，请换一个模板代号');
            }
        } else {
            $code = (string)$old['code'];
        }

        $data = [
            'name' => $name, 'accent' => $color, 'mode' => $mode,
            'description' => $desc, 'weigh' => $weigh, 'status' => $status,
            'update_time' => time(),
        ];
        $path = self::cssDir() . $code . '.css';
        if (!$old) {
            $data += [
                'code' => $code, 'source' => 'custom',
                'create_time' => time(),
            ];
        }
        $viewCount = 0;
        self::writeCss($code, $color, $mode);
        try {
            if ($cloneViews && !$old) {
                $viewCount = self::cloneViewSet($code);
            }
            if ($old) {
                Db::name(self::TABLE)->where('id', $id)->update($data);
            } else {
                $id = (int)Db::name(self::TABLE)->insertGetId($data);
            }
        } catch (\Throwable $e) {
            if (!$old) {
                if (is_file($path)) {
                    @unlink($path);
                }
                if ($viewCount) {
                    self::removeViewSet($code);
                }
            }
            throw $e;
        }
        SiteCacheService::flush();
        return [
            'id' => $id, 'code' => $code,
            'path' => '/static/front/css/templates/' . $code . '.css',
            'view' => self::viewInfo($code),
        ];
    }

    /** 删除自定义模板：被绑定引用时禁止删除，避免前台样式断链 */
    public static function delete(int $id): void
    {
        if (!self::tableExists()) {
            throw new \RuntimeException('模板方案表不存在，请先执行数据库迁移');
        }
        $row = Db::name(self::TABLE)->where('id', $id)->find();
        if (!$row) {
            throw new \RuntimeException('模板方案不存在');
        }
        if (($row['source'] ?? '') === 'builtin') {
            throw new \RuntimeException('内置模板不能删除');
        }
        $used = Db::name('fd_template')->where('theme', $row['code'])->count();
        if ($used) {
            throw new \RuntimeException('该模板已被 ' . $used . ' 条页面绑定使用，请先修改绑定再删除');
        }
        Db::name(self::TABLE)->where('id', $id)->delete();
        self::removeCss((string)$row['code']);
        self::removeViewSet((string)$row['code']);
        SiteCacheService::flush();
    }

    /** 启用/停用模板；classic 是前台兜底方案，禁止停用 */
    public static function toggle(int $id, int $status): array
    {
        if (!in_array($status, [0, 1], true)) {
            throw new \InvalidArgumentException('状态只能是 0（停用）或 1（启用）');
        }
        $row = Db::name(self::TABLE)->where('id', $id)->find();
        if (!$row) {
            throw new \RuntimeException('模板方案不存在');
        }
        if ($status === 0 && $row['code'] === 'classic') {
            throw new \RuntimeException('经典紫是前台兜底方案，不能停用');
        }
        Db::name(self::TABLE)->where('id', $id)->update(['status' => $status, 'update_time' => time()]);
        SiteCacheService::flush();
        return ['id' => $id, 'code' => (string)$row['code'], 'status' => $status];
    }

    /* ------------------------- 独立前台视图集 ------------------------- */

    private static function viewRoot(): string
    {
        return root_path() . 'app' . DIRECTORY_SEPARATOR . 'front' . DIRECTORY_SEPARATOR
            . 'view' . DIRECTORY_SEPARATOR;
    }

    private static function viewDir(string $code): string
    {
        self::assertCode($code);
        return self::viewRoot() . 'templates' . DIRECTORY_SEPARATOR . $code . DIRECTORY_SEPARATOR;
    }

    /** 前台渲染用的视图前缀；无独立视图副本时返回空串（走默认视图） */
    public static function viewSet(string $code): string
    {
        return is_dir(self::viewRoot() . 'templates' . DIRECTORY_SEPARATOR . $code)
            ? 'templates/' . $code
            : '';
    }

    /** 工作台展示用：视图副本是否存在、文件数、最后修改时间 */
    public static function viewInfo(string $code): array
    {
        $dir = self::viewDir($code);
        $relative = 'app/front/view/templates/' . $code;
        if (!is_dir($dir)) {
            return ['exists' => false, 'path' => $relative, 'files' => 0, 'mtime' => ''];
        }
        $files = 0;
        $latest = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files++;
                $latest = max($latest, (int)$file->getMTime());
            }
        }
        return [
            'exists' => true, 'path' => $relative, 'files' => $files,
            'mtime' => $latest ? date('Y-m-d H:i:s', $latest) : '',
        ];
    }

    /**
     * 复制默认前台视图到 templates/<code>/，形成可独立修改的模板副本。
     * 只复制 app/front/view 下的 .html，跳过 templates/ 自身，杜绝嵌套复制。
     */
    public static function cloneViewSet(string $code): int
    {
        $dest = self::viewDir($code);
        if (is_dir($dest)) {
            throw new \RuntimeException('该模板已有独立视图副本');
        }
        $src = self::viewRoot();
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));
        $count = 0;
        foreach ($iterator as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($src)));
            if (str_starts_with($relative, 'templates/')) {
                continue;
            }
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'html') {
                continue;
            }
            $target = $dest . str_replace('/', DIRECTORY_SEPARATOR, $relative);
            if (!is_dir(dirname($target)) && !@mkdir(dirname($target), 0755, true) && !is_dir(dirname($target))) {
                throw new \RuntimeException('创建视图目录失败：' . dirname($target));
            }
            if (!@copy($file->getPathname(), $target)) {
                throw new \RuntimeException('复制视图文件失败：' . $relative);
            }
            $count++;
        }
        if (!$count) {
            throw new \RuntimeException('未找到可复制的默认视图文件');
        }
        return $count;
    }

    /** 为已存在的自定义模板补建独立视图副本 */
    public static function ensureViewSet(int $id): array
    {
        $row = Db::name(self::TABLE)->where('id', $id)->find();
        if (!$row) {
            throw new \RuntimeException('模板方案不存在');
        }
        if (($row['source'] ?? '') !== 'custom') {
            throw new \RuntimeException('内置模板不支持创建视图副本');
        }
        $count = self::cloneViewSet((string)$row['code']);
        SiteCacheService::flush();
        return ['copied' => $count] + self::viewInfo((string)$row['code']);
    }

    /** 删除模板自己的视图副本；路径严格限定在 templates/<code>/ 内 */
    public static function removeViewSet(string $code): int
    {
        $dir = self::viewDir($code);
        if (!is_dir($dir)) {
            return 0;
        }
        $removed = 0;
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } elseif (@unlink($item->getPathname())) {
                $removed++;
            }
        }
        @rmdir($dir);
        return max(0, $removed);
    }

    private static function assertCode(string $code): void
    {
        if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/', $code)) {
            throw new \InvalidArgumentException('非法的模板代号');
        }
    }

    private static function cssDir(): string
    {
        return root_path() . 'public' . DIRECTORY_SEPARATOR . 'static' . DIRECTORY_SEPARATOR
            . 'front' . DIRECTORY_SEPARATOR . 'css' . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR;
    }

    /** 由主色 + 底色模式生成独立 CSS 入口，只写变量覆盖，不写入任意用户输入 */
    private static function writeCss(string $code, string $accent, string $mode): void
    {
        $dir = self::cssDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new \RuntimeException('模板 CSS 目录不可写：' . $dir);
        }
        $ink  = self::mix($accent, '#000000', 22);
        $soft = self::mix($accent, '#ffffff', 91);
        if ($mode === 'dark') {
            $tokens = [
                '--fd-accent' => $accent, '--fd-accent-ink' => self::mix($accent, '#ffffff', 35),
                '--fd-accent-soft' => self::mix($accent, '#151a24', 78),
                '--fd-surface' => '#202634', '--fd-page-bg' => '#151a24',
                '--fd-text' => '#e6eaf2', '--fd-muted' => '#98a2b8', '--fd-border' => '#323b4d',
            ];
        } else {
            $tokens = [
                '--fd-accent' => $accent, '--fd-accent-ink' => $ink, '--fd-accent-soft' => $soft,
                '--fd-surface' => '#ffffff', '--fd-page-bg' => '#ededed',
                '--fd-text' => '#333333', '--fd-muted' => '#989898', '--fd-border' => '#eeeeee',
            ];
        }
        $lines = [
            '/* ==========================================================================',
            ' | 福多多独立模板 · ' . $code . '（后台模板工作台生成）',
            ' | 基础层 ../fd-template.css + 本方案变量覆盖。请勿手工改写本文件。',
            ' | ========================================================================== */',
            "@import url('../fd-template.css');",
            '',
            "html[data-fd-tpl='" . $code . "'] {",
        ];
        foreach ($tokens as $key => $value) {
            $lines[] = '    ' . $key . ': ' . $value . ';';
        }
        $lines[] = '}';
        if ($mode === 'dark') {
            $lines[] = '';
            $lines[] = "html[data-fd-tpl='" . $code . "'] { color-scheme: dark; }";
        }
        $lines[] = '';
        $bytes = @file_put_contents($dir . $code . '.css', implode("\n", $lines), LOCK_EX);
        if ($bytes === false) {
            throw new \RuntimeException('模板 CSS 写入失败，请检查 public/static/front/css/templates 目录权限');
        }
    }

    private static function removeCss(string $code): void
    {
        $file = self::cssDir() . $code . '.css';
        if (is_file($file)) {
            @unlink($file);
        }
    }

    /** 颜色混合：percent 为第二个颜色所占比例（0-100），用于派生深色/浅色令牌 */
    private static function mix(string $a, string $b, int $percent): string
    {
        $rgb = static fn(string $hex): array => [
            hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2)),
        ];
        [$r1, $g1, $b1] = $rgb($a);
        [$r2, $g2, $b2] = $rgb($b);
        $p = max(0, min(100, $percent)) / 100;
        $channel = static fn(int $v1, int $v2): int => (int)round($v1 * (1 - $p) + $v2 * $p);
        return sprintf('#%02x%02x%02x', $channel($r1, $r2), $channel($g1, $g2), $channel($b1, $b2));
    }
}
