<?php
declare(strict_types=1);

namespace app\common\service;

/**
 * 正文 Markdown 服务（福多多内容站扩展层，零第三方依赖）
 *
 * 设计契约：
 *  1. 存储的是「源码」而不是渲染后的 HTML：Markdown 源码原样入库，历史 HTML 经 AntiXSS 净化后入库；
 *  2. 所有 HTML 转义集中在渲染侧：渲染时先转义再解析，任何原始 HTML 都不会被当作标签执行；
 *  3. 链接 / 图片强制协议白名单（http/https/mailto/tel/相对路径），拒绝 javascript:/data: 等危险协议；
 *  4. Markdown 渲染结果本身即可信（全转义 + URL 白名单），不再二次 AntiXSS 净化，
 *     避免误伤代码块里的 HTML 示例；仅历史 HTML 走 clean_xss()（BuildAdmin 内置 AntiXSS）；
 *  5. 通过 content_format 显式区分 markdown / html，历史 HTML 内容零改动即可继续正常展示；
 *  6. 不修改任何系统核心文件，全部逻辑通过本服务类 + 自有控制器/服务/验证器扩展实现。
 *
 * 覆盖语法：ATX 标题、段落与软/硬换行、有序/无序/任务列表（含嵌套）、围栏代码块、
 * 行内代码、引用、GFM 表格（含对齐）、分隔线、链接、图片、自动链接、
 * 粗体 / 斜体 / 删除线、反斜杠转义。
 */
class MarkdownService
{
    public const FORMAT_MARKDOWN = 'markdown';
    public const FORMAT_HTML     = 'html';

    /** 与 fd_article.content (text) 及验证器 max:65535 保持一致 */
    public const MAX_LENGTH = 65535;

    /** 允许出现在 href / src 中的协议 */
    private const SAFE_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /* ------------------------------------------------------------------ *
     * 对外 API
     * ------------------------------------------------------------------ */

    /**
     * 归一化正文格式。空值按内容特征推断（兼容未带格式标记的历史数据）。
     */
    public static function normalizeFormat(mixed $format, string $source = ''): string
    {
        $value = is_string($format) ? strtolower(trim($format)) : '';
        if (in_array($value, [self::FORMAT_MARKDOWN, 'md', 'commonmark', 'gfm'], true)) {
            return self::FORMAT_MARKDOWN;
        }
        if (in_array($value, [self::FORMAT_HTML, 'htm', 'rich', 'raw'], true)) {
            return self::FORMAT_HTML;
        }
        return self::detectFormat($source);
    }

    /**
     * 历史数据格式推断：含典型 HTML 块级标签 / 注释的一律按 HTML 处理。
     * 仅用于「没有 content_format 标记」的兜底场景；新数据由前端显式传格式。
     */
    public static function detectFormat(string $source): string
    {
        if ($source === '') {
            return self::FORMAT_MARKDOWN;
        }
        if (preg_match(
            '/<!--|<\s*\/?\s*(p|div|h[1-6]|ul|ol|li|table|thead|tbody|tr|td|th|blockquote|pre|section|article|span|strong|em|br|img|a|iframe|script|style|center|font)\b/i',
            $source
        )) {
            return self::FORMAT_HTML;
        }
        return self::FORMAT_MARKDOWN;
    }

    /**
     * 入库前净化：控制字符清理、换行归一、长度截断；HTML 格式额外做 AntiXSS 净化。
     * Markdown 源码不做 HTML 转义/strip_tags，否则 ``` <div> ``` 等语法会被破坏。
     */
    public static function sanitizeSource(string $source, string $format = ''): string
    {
        $format = self::normalizeFormat($format, $source);
        $source = str_replace(["\r\n", "\r"], "\n", $source);
        $source = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $source);
        if (mb_strlen($source, 'UTF-8') > self::MAX_LENGTH) {
            $source = mb_substr($source, 0, self::MAX_LENGTH, 'UTF-8');
        }
        return $format === self::FORMAT_HTML ? self::cleanHtml($source) : $source;
    }

    /**
     * 渲染为可安全 |raw 输出的 HTML。
     * - markdown：语法解析时所有用户文本已转义、URL 已过白名单，输出即可信 HTML；
     * - html    ：历史 HTML 属不可信输入，必须经 AntiXSS 净化后输出。
     */
    public static function render(string $source, string $format = ''): string
    {
        $format = self::normalizeFormat($format, $source);
        if ($source === '') {
            return '';
        }
        return $format === self::FORMAT_HTML
            ? self::cleanHtml($source)
            : self::renderMarkdown($source);
    }

    /** 供前台模板给容器附加排版 class：历史 HTML 不套 Markdown 样式，展示零变化 */
    public static function classFor(string $format, string $source = ''): string
    {
        return self::normalizeFormat($format, $source) === self::FORMAT_MARKDOWN
            ? 'fd-markdown'
            : 'fd-html';
    }

    /** 纯文本摘要（SEO / 列表摘要兜底） */
    public static function toPlainText(string $source, string $format = ''): string
    {
        $text = strip_tags(self::render($source, $format));
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * 存量库兼容：content_format 列是否已由迁移创建（进程内只探测一次）。
     * 未跑迁移时所有调用方自动退化为「按内容特征推断格式」，业务不中断。
     */
    public static function hasFormatColumn(): bool
    {
        static $exists = null;
        if ($exists !== null) {
            return $exists;
        }
        try {
            $table  = \think\facade\Db::name('fd_article')->getTable();
            $exists = !empty(\think\facade\Db::query("SHOW COLUMNS FROM `{$table}` LIKE 'content_format'"));
        } catch (\Throwable) {
            $exists = false;
        }
        return $exists;
    }

    /* ------------------------------------------------------------------ *
     * 块级解析
     * ------------------------------------------------------------------ */

    private static function renderMarkdown(string $source): string
    {
        $lines = explode("\n", str_replace("\r", '', $source));
        $total = count($lines);
        $out   = [];
        $i     = 0;

        while ($i < $total) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            // 围栏代码块 ``` / ~~~
            if (preg_match('/^\s{0,3}(`{3,}|~{3,})\s*([^`~]*)$/', $line, $m)) {
                $fenceChar = $m[1][0];
                $fenceLen  = strlen($m[1]);
                $lang      = (string)preg_replace('/[^a-zA-Z0-9_+\-#.]/', '', strtolower(trim($m[2])));
                $code      = [];
                $i++;
                while ($i < $total) {
                    if (preg_match('/^\s{0,3}' . preg_quote($fenceChar, '/') . '{' . $fenceLen . ',}\s*$/', $lines[$i])) {
                        $i++;
                        break;
                    }
                    $code[] = $lines[$i];
                    $i++;
                }
                $class = $lang !== '' ? ' class="language-' . self::esc($lang) . '"' : '';
                $out[] = '<pre><code' . $class . '>' . self::esc(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            // 分隔线（必须置于列表判断之前，避免 --- 被当成无序列表）
            if (self::isHr($line)) {
                $out[] = '<hr />';
                $i++;
                continue;
            }

            // ATX 标题 # ~ ######
            if (preg_match('/^\s{0,3}(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m)) {
                $level = strlen($m[1]);
                $out[] = '<h' . $level . '>' . self::inline(trim($m[2])) . '</h' . $level . '>';
                $i++;
                continue;
            }

            // GFM 表格：表头 + 对齐分隔行
            if (str_contains($line, '|') && $i + 1 < $total && self::isTableDelimiter($lines[$i + 1])) {
                $head   = self::splitTableRow($line);
                $aligns = self::parseTableAlign($lines[$i + 1]);
                $i     += 2;
                $body   = [];
                while ($i < $total && trim($lines[$i]) !== '' && str_contains($lines[$i], '|')) {
                    $body[] = self::splitTableRow($lines[$i]);
                    $i++;
                }
                $out[] = self::buildTable($head, $aligns, $body);
                continue;
            }

            // 引用（连续 > 行递归渲染，支持引用内嵌套列表/代码块）
            if (preg_match('/^\s{0,3}>/', $line)) {
                $quoted = [];
                while ($i < $total && preg_match('/^\s{0,3}>\s?(.*)$/', $lines[$i], $m)) {
                    $quoted[] = $m[1];
                    $i++;
                }
                $out[] = '<blockquote>' . self::renderMarkdown(implode("\n", $quoted)) . '</blockquote>';
                continue;
            }

            // 有序 / 无序 / 任务列表（含缩进嵌套）
            if (self::listMarker($line) !== null) {
                [$html, $i] = self::buildList($lines, $i);
                $out[] = $html;
                continue;
            }

            // 普通段落：连续非块级行合并，段内换行渲染为 <br />
            $para = [];
            while ($i < $total && trim($lines[$i]) !== '' && !self::isBlockStart($lines, $i)) {
                $para[] = rtrim($lines[$i]);
                $i++;
            }
            if (!$para) {
                // 防御性兜底：任何未识别行都不会造成死循环
                $para[] = rtrim($line);
                $i++;
            }
            $out[] = '<p>' . self::inline(implode("\n", $para)) . '</p>';
        }

        return implode("\n", $out);
    }

    private static function isHr(string $line): bool
    {
        return (bool)preg_match(
            '/^\s{0,3}(?:\*\s*){3,}$|^\s{0,3}(?:-\s*){3,}$|^\s{0,3}(?:_\s*){3,}$/',
            $line
        );
    }

    /** 判断第 $i 行是否应终止当前段落 */
    private static function isBlockStart(array $lines, int $i): bool
    {
        $line = $lines[$i];
        if (preg_match('/^\s{0,3}(`{3,}|~{3,})/', $line) || preg_match('/^\s{0,3}#{1,6}\s+/', $line)) {
            return true;
        }
        if (self::isHr($line) || preg_match('/^\s{0,3}>/', $line) || self::listMarker($line) !== null) {
            return true;
        }
        return str_contains($line, '|')
            && isset($lines[$i + 1])
            && self::isTableDelimiter($lines[$i + 1]);
    }

    /* ------------------------------------------------------------------ *
     * 列表 / 表格
     * ------------------------------------------------------------------ */

    /** @return array{indent:int,ordered:bool,text:string}|null */
    private static function listMarker(string $line): ?array
    {
        if (!preg_match('/^(\s*)([-*+]|\d{1,9}[.)])\s+(.*)$/', $line, $m)) {
            return null;
        }
        return [
            'indent'  => strlen(str_replace("\t", '    ', $m[1])),
            'ordered' => !in_array($m[2], ['-', '*', '+'], true),
            'text'    => $m[3],
        ];
    }

    /** @return array{0:string,1:int} 列表 HTML 与 consumed 到的行号 */
    private static function buildList(array $lines, int $start): array
    {
        $first      = self::listMarker($lines[$start]);
        $baseIndent = $first['indent'];
        $ordered    = $first['ordered'];
        $tag        = $ordered ? 'ol' : 'ul';
        $total      = count($lines);
        $items      = [];
        $i          = $start;
        $hasTask    = false;

        while ($i < $total) {
            $marker = self::listMarker($lines[$i]);
            if ($marker === null || $marker['indent'] < $baseIndent) {
                break;
            }
            if ($marker['indent'] > $baseIndent) {
                // 更深缩进 -> 子列表，挂到上一个列表项
                [$child, $i] = self::buildList($lines, $i);
                if ($items) {
                    $items[count($items) - 1]['children'] .= $child;
                }
                continue;
            }
            if ($marker['ordered'] !== $ordered) {
                break;
            }

            $text       = $marker['text'];
            $taskPrefix = '';
            if (preg_match('/^\[([ xX])\]\s+(.*)$/', $text, $tm)) {
                $checked    = strtolower($tm[1]) === 'x';
                $taskPrefix = '<span class="fd-md-task' . ($checked ? ' is-done' : '')
                    . '" aria-hidden="true"></span> ';
                $text       = $tm[2];
                $hasTask    = true;
            }

            $i++;
            // 缩进行但不是新列表项 -> 作为当前项的续行
            $continuation = [];
            while (
                $i < $total && trim($lines[$i]) !== ''
                && self::listMarker($lines[$i]) === null
                && preg_match('/^\s{2,}/', $lines[$i])
            ) {
                $continuation[] = trim($lines[$i]);
                $i++;
            }
            if ($continuation) {
                $text .= ' ' . implode(' ', $continuation);
            }

            $items[] = [
                'content'  => $taskPrefix . self::inline($text),
                'children' => '',
            ];

            if ($i < $total && ($next = self::listMarker($lines[$i])) !== null && $next['indent'] > $baseIndent) {
                [$child, $i] = self::buildList($lines, $i);
                $items[count($items) - 1]['children'] .= $child;
            }
        }

        $html = '<' . $tag . ($hasTask ? ' class="fd-md-task-list"' : '') . '>';
        foreach ($items as $item) {
            $html .= '<li>' . $item['content'] . $item['children'] . '</li>';
        }
        return [$html . '</' . $tag . '>', $i];
    }

    private static function isTableDelimiter(string $line): bool
    {
        $cells = self::splitTableRow($line);
        if (!$cells) {
            return false;
        }
        foreach ($cells as $cell) {
            if (!preg_match('/^\s*:?-{1,}:?\s*$/', $cell)) {
                return false;
            }
        }
        return true;
    }

    /** @return string[] */
    private static function splitTableRow(string $line): array
    {
        $line = trim($line);
        if (str_starts_with($line, '|')) {
            $line = substr($line, 1);
        }
        if (str_ends_with($line, '|')) {
            $line = substr($line, 0, -1);
        }
        return array_map('trim', explode('|', $line));
    }

    /** @return string[] class 名（不用内联 style，避免被 AntiXSS 处理） */
    private static function parseTableAlign(string $line): array
    {
        $out = [];
        foreach (self::splitTableRow($line) as $cell) {
            $left  = str_starts_with($cell, ':');
            $right = str_ends_with($cell, ':');
            $out[] = $left && $right ? 'is-center' : ($right ? 'is-right' : ($left ? 'is-left' : ''));
        }
        return $out;
    }

    private static function buildTable(array $head, array $aligns, array $body): string
    {
        $html = '<div class="fd-md-table"><table><thead><tr>';
        foreach ($head as $idx => $cell) {
            $cls = $aligns[$idx] ?? '';
            $html .= '<th' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>' . self::inline((string)$cell) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($body as $row) {
            $html .= '<tr>';
            foreach ($head as $idx => $_) {
                $cls = $aligns[$idx] ?? '';
                $html .= '<td' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>'
                    . self::inline((string)($row[$idx] ?? '')) . '</td>';
            }
            $html .= '</tr>';
        }
        return $html . '</tbody></table></div>';
    }

    /* ------------------------------------------------------------------ *
     * 行内解析（先抽 token -> 全量转义 -> 还原，杜绝原始 HTML 执行）
     * ------------------------------------------------------------------ */

    private static function inline(string $text): string
    {
        $tokens = [];
        $stash  = static function (string $html) use (&$tokens): string {
            $key           = "\x02MD" . count($tokens) . "\x03";
            $tokens[$key]  = $html;
            return $key;
        };

        // 1) 反斜杠转义
        $text = (string)preg_replace_callback(
            '/\\\\([\\\\`*_{}\[\]()#+\-.!>~|])/',
            static fn(array $m): string => $stash(self::esc($m[1])),
            $text
        );

        // 2) 行内代码：内容不再参与其它规则
        $text = (string)preg_replace_callback(
            '/(`+)(.+?)\1/s',
            static fn(array $m): string => $stash('<code>' . self::esc(trim($m[2])) . '</code>'),
            $text
        );

        // 3) 图片 ![alt](url "title")；URL 允许一层括号，保证 javascript:alert(1) 被整体识别并拒绝
        $text = (string)preg_replace_callback(
            '/!\[([^\]]*)\]\(\s*((?:[^\s()]|\([^\s()]*\))+)(?:\s+["\']([^"\']*)["\'])?\s*\)/',
            static function (array $m) use ($stash): string {
                $url = self::safeUrl($m[2]);
                if ($url === '') {
                    return $stash(self::esc($m[1]));
                }
                $title = isset($m[3]) && $m[3] !== '' ? ' title="' . self::esc($m[3]) . '"' : '';
                return $stash('<img src="' . $url . '" alt="' . self::esc($m[1]) . '"' . $title . ' loading="lazy" />');
            },
            $text
        );

        // 4) 链接 [text](url "title")
        $text = (string)preg_replace_callback(
            '/\[([^\]]*)\]\(\s*((?:[^\s()]|\([^\s()]*\))+)(?:\s+["\']([^"\']*)["\'])?\s*\)/',
            static function (array $m) use ($stash): string {
                $url = self::safeUrl($m[2]);
                if ($url === '') {
                    return $stash(self::esc($m[1]));
                }
                $title = isset($m[3]) && $m[3] !== '' ? ' title="' . self::esc($m[3]) . '"' : '';
                return $stash('<a href="' . $url . '" rel="noopener noreferrer nofollow"' . $title . '>'
                    . self::inline($m[1]) . '</a>');
            },
            $text
        );

        // 5) 自动链接 <https://...> / <mailto:...>；其它 <tag> 一律走转义
        $text = (string)preg_replace_callback(
            '/<((?:https?:\/\/|mailto:|tel:)[^\s<>]+)>/i',
            static function (array $m) use ($stash): string {
                $url = self::safeUrl($m[1]);
                return $url === ''
                    ? $stash(self::esc($m[0]))
                    : $stash('<a href="' . $url . '" rel="noopener noreferrer nofollow">' . self::esc($m[1]) . '</a>');
            },
            $text
        );

        // 6) 剩余文本全量转义：原始 HTML 只会变成实体文本
        $html = self::esc($text);

        // 7) 强调 / 删除线（在已转义文本上处理，不会引入标签）
        $html = (string)preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $html);
        $html = (string)preg_replace('/__(.+?)__/s', '<strong>$1</strong>', $html);
        $html = (string)preg_replace('/~~(.+?)~~/s', '<del>$1</del>', $html);
        $html = (string)preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)/s', '<em>$1</em>', $html);
        $html = (string)preg_replace('/(?<!_)_([^_\n]+)_(?!_)/s', '<em>$1</em>', $html);

        // 8) 段落内软换行 / 行尾两空格硬换行
        $html = (string)preg_replace('/ {2,}\n/', "\n", $html);
        $html = str_replace("\n", "<br />\n", $html);

        // 9) 回填被保护的 token
        return $tokens ? strtr($html, $tokens) : $html;
    }

    /**
     * URL 安全校验：解码实体 -> 剔除控制字符与空白 -> 协议白名单 -> 转义输出。
     * 相对路径、锚点、协议相对 URL 均放行；javascript:/data:/vbscript:/file: 一律拒绝。
     */
    private static function safeUrl(string $url): string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $url = (string)preg_replace('/[\x00-\x20\x7F]/', '', $url);
        if ($url === '') {
            return '';
        }
        if (preg_match('/^(?:javascript|data|vbscript|file|about|blob):/i', $url)) {
            return '';
        }
        if (preg_match('/^([a-z][a-z0-9+.-]*):/i', $url, $m)) {
            if (!in_array(strtolower($m[1]), self::SAFE_SCHEMES, true)) {
                return '';
            }
            if (!preg_match('/^(?:https?:\/\/|mailto:|tel:)/i', $url)) {
                return '';
            }
        }
        return self::esc($url);
    }

    private static function esc(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    /** 历史 HTML 净化：优先使用 BuildAdmin 内置 AntiXSS，缺失时降级为排版标签白名单 */
    private static function cleanHtml(string $html): string
    {
        if ($html === '') {
            return '';
        }
        // 先整体移除危险标签及其内容，避免 AntiXSS 只替换标签、残留脚本正文文本
        $html = (string)preg_replace(
            '/<\s*(script|iframe|object|embed|form)\b[^>]*>[\s\S]*?<\s*\/\s*\1\s*>/i',
            '',
            $html
        );
        $html = (string)preg_replace('/<\s*\/?\s*(script|iframe|object|embed|form)\b[^>]*>/i', '', $html);
        if (function_exists('clean_xss')) {
            $html = clean_xss($html);
        }
        // AntiXSS 会把危险协议的 href 替换成 cleanXss(...) 文本，统一收敛为 '#'
        $html = (string)preg_replace_callback(
            '/\b(href|src)\s*=\s*(["\'])(.*?)\2/i',
            static function (array $m): string {
                $url = trim(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (preg_match('/^(?:javascript|data|vbscript|file):|cleanXss/i', $url)) {
                    return strtolower($m[1]) === 'href' ? 'href="#"' : '';
                }
                return $m[0];
            },
            $html
        );
        return strip_tags(
            $html,
            '<p><br><h1><h2><h3><h4><h5><h6><ul><ol><li><blockquote><pre><code><strong><em><del>'
            . '<a><img><table><thead><tbody><tr><th><td><hr><div><span>'
        );
    }
}
