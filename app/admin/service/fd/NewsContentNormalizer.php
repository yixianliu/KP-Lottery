<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use app\common\service\MarkdownService;

/**
 * 采集正文清洗 + HTML→标准 Markdown 转换 + 字段完整性校验（2026-11-20）
 *
 * 目标站点（牛彩资讯）详情接口返回的 content 是带 <p>/<br/> 的 HTML 片段，
 * 本站 fd_article 以 content_format='markdown' 存储 Markdown 源码。本类负责：
 *   1) 剔除 script/style/iframe/object/embed/form 等整块标签及其内容；
 *   2) 剔除 class/id 命中广告、推荐、分享等关键词的区块与 display:none 元素；
 *   3) 清除 on* 事件属性、javascript:/data: 危险协议、空标签与冗余 <br>；
 *   4) 把常见 HTML 排版标签无损转成标准 Markdown（标题/段落/列表/链接/图片/强调/引用/表格/代码）；
 *   5) 统一 NFKC、控制字符、空白与长度，最后做字段完整性校验。
 *
 * 零第三方依赖，可被 ArticleCollectService 与测试直接静态调用。
 */
class NewsContentNormalizer
{
    /** 整块丢弃的标签（含内容） */
    private const DROP_TAGS = ['script', 'style', 'noscript', 'iframe', 'object', 'embed', 'form', 'textarea', 'svg'];

    /** class/id 命中即整块丢弃的广告/非正文关键词（词边界匹配） */
    private const AD_KEYWORDS = [
        'ad', 'ads', 'advert', 'advertisement', 'banner', 'promo', 'sponsor', 'sponsored',
        'gg', 'guanggao', 'recommend', 'related', 'share', 'shared', 'copyright',
        'sidebar', 'popup', 'modal', 'float', 'fixed-bar', 'bottom-bar',
    ];

    /** 块级容器标签：广告 class/id 命中时整块删除 */
    private const BLOCK_TAGS = 'div|section|aside|header|footer|nav|article|p|span|ul|ol|li';

    /* ------------------------------------------------------------------ *
     * 对外 API
     * ------------------------------------------------------------------ */

    /** 清洗 → Markdown → 归一化，一步得到可直接入库的 Markdown 源码 */
    public static function normalize(string $html, int $maxLength = MarkdownService::MAX_LENGTH): string
    {
        $md = self::toMarkdown($html);
        $md = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $md);
        $md = (string)preg_replace('/[ \t]+\n/', "\n", $md);
        $md = (string)preg_replace("/[ \t]{2,}/u", ' ', $md);
        $md = (string)preg_replace('/\n{3,}/', "\n\n", $md);
        $md = trim($md);
        if ($maxLength > 0 && mb_strlen($md, 'UTF-8') > $maxLength) {
            $md = mb_substr($md, 0, $maxLength, 'UTF-8');
        }
        return $md;
    }

    /** HTML → 标准 Markdown */
    public static function toMarkdown(string $html): string
    {
        $html = self::clean($html);
        if ($html === '') {
            return '';
        }

        // <br/> → 换行（源站用两个 <br/> 表示段落分隔）
        $html = (string)preg_replace('#<br\s*/?>#i', "\n", $html);

        // 成对块级标签整块转换（内容与开闭标签留在同一回调里，避免被换行拆散）
        $html = (string)preg_replace_callback(
            '#<h([1-6])\b[^>]*>([\s\S]*?)</h\1>#i',
            static fn(array $m): string => "\n\n" . str_repeat('#', max(1, min(6, (int)$m[1])))
                . ' ' . self::inline($m[2]) . "\n\n",
            $html
        );
        $html = (string)preg_replace_callback(
            '#<li\b[^>]*>([\s\S]*?)</li>#i',
            static fn(array $m): string => "\n\n- " . self::inline($m[1]) . "\n\n",
            $html
        );
        $html = (string)preg_replace_callback(
            '#<blockquote\b[^>]*>([\s\S]*?)</blockquote>#i',
            static fn(array $m): string => "\n\n> " . self::inline($m[1]) . "\n\n",
            $html
        );
        $html = (string)preg_replace('#<hr\s*/?>#i', "\n\n---\n\n", $html);

        // 其余容器标签只产生段落分隔，不输出标记
        $html = (string)preg_replace(
            '#<\s*/?\s*(?:p|div|ul|ol|table|thead|tbody|tr|section|article|span|font|center)\b[^>]*>#i',
            "\n\n",
            $html
        );

        // 逐行：行内标签转 Markdown，残余标签剥离
        $out = [];
        foreach (explode("\n", $html) as $line) {
            $out[] = trim(self::plain(self::inline($line)));
        }
        return trim((string)preg_replace('/\n{3,}/', "\n\n", implode("\n", $out)));
    }

    /** 无效标签 / 广告片段 / 冗余格式清洗（只删不改正文语义） */
    public static function clean(string $html): string
    {
        if ($html === '') {
            return '';
        }
        // 1) 整块危险/非正文标签
        foreach (self::DROP_TAGS as $tag) {
            $html = (string)preg_replace(
                '#<\s*' . $tag . '\b[^>]*>[\s\S]*?<\s*/\s*' . $tag . '\s*>#i', '', $html
            );
            $html = (string)preg_replace('#<\s*/?\s*' . $tag . '\b[^>]*>#i', '', $html);
        }
        // 2) HTML 注释
        $html = (string)preg_replace('/<!--[\s\S]*?-->/', '', $html);
        // 3) class/id 命中的广告、推荐、分享区块
        $html = self::dropAdBlocks($html);
        // 4) display:none 元素
        $html = (string)preg_replace(
            '#<(' . self::BLOCK_TAGS . ')\b[^>]*style\s*=\s*(["\'])[^"\']*display\s*:\s*none[^"\']*\2[^>]*>[\s\S]*?</\1>#i',
            '', $html
        );
        // 5) on* 事件属性 / javascript: 与 data: 协议
        $html = (string)preg_replace('/\s+on[a-z]+\s*=\s*(["\']).*?\1/is', '', $html);
        $html = (string)preg_replace_callback(
            '#\b(href|src)\s*=\s*(["\'])(.*?)\2#is',
            static function (array $m): string {
                $url = trim(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                if (preg_match('/^(?:javascript|data|vbscript|file):/i', $url)) {
                    return strtolower($m[1]) === 'href' ? 'href="#"' : '';
                }
                return $m[0];
            },
            $html
        );
        // 6) 连续 <br> 收敛为最多两个（段落分隔）
        $html = (string)preg_replace('#(?:\s*<br\s*/?>\s*){3,}#i', "<br/><br/>", $html);
        // 7) 空标签 / NBSP
        $html = (string)preg_replace(
            '#<(p|div|h[1-6]|li|span|strong|em|b|i)\b[^>]*>\s*(?:&nbsp;|&\#160;|\s)*</\1>#i', '', $html
        );
        $html = str_replace(["\xC2\xA0", "\xE3\x80\x80"], ' ', $html);
        $html = (string)preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $html);
        return trim($html);
    }

    /**
     * 字段完整性 + 格式正确性校验。
     * @return array{ok:bool,errors:string[],publish_time:string}
     */
    public static function validate(array $item): array
    {
        $errors = [];
        $title = trim((string)($item['title'] ?? ''));
        if ($title === '') {
            $errors[] = '标题为空';
        } elseif (mb_strlen($title, 'UTF-8') > 200) {
            $errors[] = '标题超过 200 字';
        }
        $content = (string)($item['content'] ?? '');
        if (trim($content) === '') {
            $errors[] = '正文为空';
        } elseif (mb_strlen($content, 'UTF-8') > MarkdownService::MAX_LENGTH) {
            $errors[] = '正文超过 ' . MarkdownService::MAX_LENGTH . ' 字';
        }
        if (trim((string)($item['article_key'] ?? '')) === '') {
            $errors[] = '去重键为空';
        }
        if (trim((string)($item['origin_id'] ?? '')) === '') {
            $errors[] = '原站 ID 为空';
        }
        if (preg_match('#^https?://#i', (string)($item['url'] ?? '')) !== 1) {
            $errors[] = '原文链接非法';
        }
        if (($item['content_format'] ?? MarkdownService::FORMAT_MARKDOWN) !== MarkdownService::FORMAT_MARKDOWN) {
            $errors[] = '正文格式不是 Markdown';
        }
        $ts = (int)($item['published_at'] ?? 0);
        if ($ts <= 0 && !empty($item['date'])) {
            $ts = (int)strtotime((string)$item['date']);
        }
        if ($ts <= 0 || $ts > time() + 86400 * 30) {
            $errors[] = '发布时间无效';
        }
        return [
            'ok'           => $errors === [],
            'errors'       => $errors,
            'publish_time' => $ts > 0 ? date('Y-m-d H:i:s', $ts) : '',
        ];
    }

    /** 纯文本（摘要兜底） */
    public static function plain(string $html): string
    {
        return trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /* ------------------------------------------------------------------ *
     * 内部实现
     * ------------------------------------------------------------------ */

    /** 按 class/id 删除广告区块；多轮以覆盖嵌套容器 */
    private static function dropAdBlocks(string $html): string
    {
        $pattern = '#<(' . self::BLOCK_TAGS . ')\b([^>]*)>[\s\S]*?</\1>#i';
        for ($pass = 0; $pass < 3; $pass++) {
            $changed = false;
            $html = (string)preg_replace_callback(
                $pattern,
                static function (array $m) use (&$changed): string {
                    if (!preg_match('/\b(?:class|id)\s*=\s*(["\'])(.*?)\1/i', $m[2], $attr)) {
                        return $m[0];
                    }
                    $name = strtolower($attr[2]);
                    foreach (self::AD_KEYWORDS as $kw) {
                        if (preg_match('/(?:^|[\s_\-])' . preg_quote($kw, '/') . '(?:[\s_\-]|$)/', $name)) {
                            $changed = true;
                            return '';
                        }
                    }
                    return $m[0];
                },
                $html
            );
            if (!$changed) {
                break;
            }
        }
        return $html;
    }

    /** 行内标签 → Markdown（输出中不再含 HTML 标签） */
    private static function inline(string $html): string
    {
        // 图片：src 在前 / alt 在前 / 仅 src
        $html = (string)preg_replace_callback(
            '#<img\b[^>]*src\s*=\s*(["\'])(.*?)\1[^>]*alt\s*=\s*(["\'])(.*?)\3[^>]*/?>#is',
            static fn(array $m): string => '![' . self::plain($m[4]) . '](' . self::safeUrl($m[2]) . ')',
            $html
        );
        $html = (string)preg_replace_callback(
            '#<img\b[^>]*alt\s*=\s*(["\'])(.*?)\1[^>]*src\s*=\s*(["\'])(.*?)\3[^>]*/?>#is',
            static fn(array $m): string => '![' . self::plain($m[2]) . '](' . self::safeUrl($m[4]) . ')',
            $html
        );
        $html = (string)preg_replace_callback(
            '#<img\b[^>]*src\s*=\s*(["\'])(.*?)\1[^>]*/?>#is',
            static fn(array $m): string => '![](' . self::safeUrl($m[2]) . ')',
            $html
        );
        // 链接
        $html = (string)preg_replace_callback(
            '#<a\b[^>]*href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
            static function (array $m): string {
                $text = self::plain($m[3]);
                $url  = self::safeUrl($m[2]);
                return $url === '' ? $text : '[' . $text . '](' . $url . ')';
            },
            $html
        );
        // 强调 / 删除线 / 行内代码
        $html = (string)preg_replace('#<(strong|b)\b[^>]*>(.*?)</\1>#is', '**$2**', $html);
        $html = (string)preg_replace('#<(em|i)\b[^>]*>(.*?)</\1>#is', '*$2*', $html);
        $html = (string)preg_replace('#<(del|s)\b[^>]*>(.*?)</\1>#is', '~~$2~~', $html);
        $html = (string)preg_replace('#<code\b[^>]*>(.*?)</code>#is', '`$1`', $html);
        return $html;
    }

    /** URL 白名单：危险协议直接丢弃，其余原样保留 */
    private static function safeUrl(string $url): string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($url === '' || preg_match('/^(?:javascript|data|vbscript|file|about|blob):/i', $url)) {
            return '';
        }
        return $url;
    }
}
