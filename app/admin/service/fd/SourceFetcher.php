<?php
declare(strict_types=1);

namespace app\admin\service\fd;

/**
 * 开奖数据源抓取 + 归一化
 *
 * 契约：
 *  - fetch() 永远返回统一结构 ['issue','numbers','date','kaiji','trial','prize','source_url','raw']，
 *    下游 CollectService 不关心数据源是 JSON 接口、HTML 页面还是测试桩；
 *  - 多个数据源以 | 分隔，按序级联，第一个成功即返回；全部失败抛异常进入重试队列；
 *  - setFetcher() 供 CLI 自检 / 本地联调注入数据源桩，避免测试依赖外网；
 *  - fetchMachineRows() 针对 cz89 开机号 / 试机号 SSR 表格，返回整段历史行供补采合并。
 */
class SourceFetcher
{
    /**
     * 牛彩数据源：配置入口是 https://niucai.cz89.com/（React SPA），
     * 真实开奖数据来自其公开 API，库内彩种 code → lottery_id 固定映射如下。
     * 该源在 urls() 中恒排第一位：失败后才级联到 source_url / 默认 3d345 模板。
     */
    private const NIUCAI_API = 'https://lottery-api.cz89.com/api/v1';

    private const NIUCAI_ID = [
        '3d'  => 12, 'ssq' => 11, 'p3' => 16, 'p5' => 17,
        'dlt' => 14, 'qxc' => 15, 'qlc' => 13, 'kl8' => 89,
    ];

    /** 供配置页 / 自检读取牛彩 API 基址（不暴露私服地址） */
    public static function niucaiApiBase(): string
    {
        return self::NIUCAI_API;
    }

    /** 库内彩种 code 对应的牛彩 lottery_id，未覆盖彩种返回 0 */
    public static function niucaiLotteryId(string $code): int
    {
        $code = strtolower(trim($code));
        return self::NIUCAI_ID[$code] ?? 0;
    }

    /** @var null|\Closure(array,array):mixed 测试桩：(source, urls) => raw body | 归一化数组 */
    private static ?\Closure $fetcher = null;

    /** @var null|\Closure(array,array,int,string):mixed 历史列表桩：(source, urls, limit, issue) => 行数组 */
    private static ?\Closure $historyFetcher = null;

    /** @var string[] 最近一次 fetchHistory() 的源故障；补采分析据此区分「数据完整」与「源全挂」 */
    private static array $lastHistoryErrors = [];

    public static function lastHistoryErrors(): array
    {
        return self::$lastHistoryErrors;
    }

    public static function setFetcher(?callable $fn): void
    {
        self::$fetcher = $fn ? \Closure::fromCallable($fn) : null;
    }

    public static function isStubbed(): bool
    {
        return self::$fetcher !== null;
    }

    public static function setHistoryFetcher(?callable $fn): void
    {
        self::$historyFetcher = $fn ? \Closure::fromCallable($fn) : null;
    }

    public static function isHistoryStubbed(): bool
    {
        return self::$historyFetcher !== null;
    }

    /**
     * 3d345.com 对外彩种编码与本站库内 code 对照。
     *
     * 历史种子把库内 code 直接拼进 /lotteries/{code}/detail，导致
     * p5 / qxc / qlc 全部 404。此处统一纠正（与 LotteryChartCatalogService::CODES 同口径），
     * 同时兜住默认模板 collect_source_default，重装库也不再复发。
     */
    private const PUBLIC_CODE = [
        'p3'  => 'pl3',
        'p5'  => 'pl5',
        'qxc' => '7xc',
        'qlc' => '7lc',
    ];

    public static function collectionCode(string $code): string
    {
        $code = strtolower(trim($code));
        return self::PUBLIC_CODE[$code] ?? $code;
    }

    /**
     * 解析实际请求的 URL 列表（未配置任何源时返回空数组，调用方静默跳过）。
     * $kind=draw|history|issue：牛彩源按用途切换「最新一期 / 历史列表」接口；
     * 无论哪种用途，牛彩恒为第一个候选（最高优先级），其后才是 source_url 与 3d345 兜底模板。
     */
    public static function urls(array $source, string $kind = 'draw'): array
    {
        $raw  = (string)($source['source_url'] ?? '');
        $code = strtolower(trim((string)($source['lottery_code'] ?? '')));
        $publicCode = self::collectionCode($code);
        $list = array_values(array_filter(array_map('trim', explode('|', $raw)), fn($u) => $u !== ''));
        // 2026-11-18：牛彩采集源最高优先级。关闭（配置置空）后自动回退原有级联顺序。
        if (CollectConfig::niucaiSource() !== '' && ($niucaiId = self::niucaiLotteryId($code)) > 0) {
            $endpoint = in_array($kind, ['history', 'issue'], true)
                ? '/lottery/histories?lottery_id=' . $niucaiId . '&page=1&size=100'
                : '/lottery/draw?lottery_id=' . $niucaiId;
            array_unshift($list, self::NIUCAI_API . $endpoint);
        }
        $tpl  = CollectConfig::get('collect_source_default');
        if ($tpl !== '') {
            $list[] = str_replace(['{code}', '{lottery}'], $publicCode, $tpl);
        }
        // 3d345.com 的历史种子写死库内 code；按公开编码纠正，并补上缺失的 /detail 后缀
        $list = array_map(static function (string $url) use ($publicCode): string {
            if (stripos($url, '3d345.com') === false) {
                return $url;
            }
            $url = str_replace(['{code}', '{lottery}'], $publicCode, $url);
            $url = preg_replace_callback('#(/lotteries/)([a-z0-9]+)(?=/|$)#i', static function ($m): string {
                $segment = strtolower($m[2]);
                return $m[1] . (self::PUBLIC_CODE[$segment] ?? $segment);
            }, $url) ?? $url;
            if (preg_match('#^https?://[^/]+/lotteries/[a-z0-9]+/?$#i', $url)) {
                $url = rtrim($url, '/') . '/detail';
            }
            return $url;
        }, $list);
        return array_values(array_unique(array_filter(
            $list,
            fn($u) => (bool)preg_match('#^https?://#i', $u)
        )));
    }

    /**
     * 抓取并归一化为标准开奖数据
     * @throws \RuntimeException 所有数据源均失败或数据无法解析时
     */
    public static function fetch(array $source, int $timeout = 0): array
    {
        $code    = (string)($source['lottery_code'] ?? '');
        $urls    = self::urls($source);
        $timeout = $timeout > 0 ? min(30, $timeout) : max(1, CollectConfig::int('collect_timeout'));

        if (self::$fetcher) {
            $raw = (self::$fetcher)($source, $urls);
            if (is_array($raw) && (array_key_exists('issue', $raw) || array_key_exists('numbers', $raw))) {
                return self::normalize($raw, $code, 'stub');
            }
            $body = is_array($raw) ? json_encode($raw, JSON_UNESCAPED_UNICODE) : (string)$raw;
            return self::parse((string)$body, $code, 'stub');
        }

        if (!$urls) {
            throw new \RuntimeException('未配置可用数据源（source_url / 默认模板）');
        }

        $errors = [];
        foreach ($urls as $url) {
            try {
                $body = self::httpGet($url, $timeout);
                return self::parse($body, $code, $url);
            } catch (\Throwable $e) {
                $errors[] = $url . ' => ' . $e->getMessage();
            }
        }
        throw new \RuntimeException('全部数据源采集失败：' . implode('；', array_slice($errors, 0, 3)));
    }

    /**
     * 拉取数据源可提供的历史开奖列表（完整性校验的输入）。
     *
     * 数据源能力分三档，逐档降级，任何一档都返回统一结构 [issue => 归一化行]：
     *  1) 注入的历史桩（测试 / 私有 API 适配）；
     *  2) 页面中的历史表格（3d345.com 走势页等，<tr> 内含球号 span）或 JSON 数组；
     *  3) 仅有最新一期的详情页 —— 退化为单行，补采服务据此只做「末段连续期号」推断。
     */
    public static function fetchHistory(array $source, int $timeout = 0, int $limit = 200): array
    {
        $code    = (string)($source['lottery_code'] ?? '');
        $urls    = self::urls($source, 'history');
        $timeout = $timeout > 0 ? min(30, $timeout) : max(1, CollectConfig::int('collect_timeout'));
        $limit   = max(1, min(500, $limit));
        $rows    = [];
        $errors  = [];
        self::$lastHistoryErrors = [];

        if (self::$historyFetcher) {
            $raw  = (self::$historyFetcher)($source, $urls, $limit, '');
            $rows = self::normalizeRows($raw, $code, 'stub');
        } else {
            foreach ($urls as $url) {
                try {
                    $parsed = self::parseHistory(self::httpGet($url, $timeout), $code, $url, $limit);
                    if ($parsed) {
                        $rows = $parsed;
                        break;
                    }
                } catch (\Throwable $e) {
                    $errors[] = $url . ' => ' . $e->getMessage();
                }
            }
            if (!$rows && !$errors) {
                $errors[] = '数据源未提供可识别的历史列表';
            }
            if (!$rows) {
                // 只有最新一期的详情页：仍把这一期交给补采服务，至少保证末段可比对
                try {
                    $one        = self::fetch($source, $timeout);
                    $rows[$one['issue']] = $one;
                } catch (\Throwable $e) {
                    $errors[] = '最新期兜底：' . $e->getMessage();
                }
            }
            self::$lastHistoryErrors = array_slice($errors, 0, 5);
        }

        uksort($rows, function ($a, $b) {
            return \app\admin\service\fd\CollectService::compareIssue((string)$a, (string)$b);
        });
        return array_slice($rows, -$limit, $limit, true);
    }

    /** 按指定期号抓取：优先 {issue} 占位符地址，其次从历史列表中命中 */
    public static function fetchByIssue(array $source, string $issue, int $timeout = 0): array
    {
        if ($issue === '') {
            throw new \RuntimeException('目标期号不能为空');
        }
        $code = (string)($source['lottery_code'] ?? '');
        $urls = self::urls($source, 'issue');

        if (self::$historyFetcher) {
            $raw  = (self::$historyFetcher)($source, $urls, 300, $issue);
            foreach (self::normalizeRows($raw, $code, 'stub') as $row) {
                if (\app\admin\service\fd\CollectService::compareIssue((string)$row['issue'], $issue) === 0) {
                    return $row;
                }
            }
            // 桩只实现了最新一期抓取时，仍允许其返回目标期号
            if (self::$fetcher) {
                $one = self::fetch($source, $timeout);
                if (\app\admin\service\fd\CollectService::compareIssue((string)$one['issue'], $issue) === 0) {
                    return $one;
                }
            }
            throw new \RuntimeException('测试数据源未返回目标期号 ' . $issue);
        }

        $timeout = $timeout > 0 ? min(30, $timeout) : max(1, CollectConfig::int('collect_timeout'));
        $byIssue = [];
        foreach ($urls as $url) {
            if (stripos($url, '{issue}') !== false || stripos($url, '{period}') !== false) {
                $byIssue[] = str_replace(['{issue}', '{period}'], [$issue, $issue], $url);
            }
        }
        foreach ($byIssue as $url) {
            try {
                $one = self::parse(self::httpGet($url, $timeout), $code, $url);
                if (\app\admin\service\fd\CollectService::compareIssue((string)$one['issue'], $issue) === 0) {
                    return $one;
                }
            } catch (\Throwable) {
            }
        }
        foreach ($urls as $url) {
            try {
                foreach (self::parseHistory(self::httpGet($url, $timeout), $code, $url, 500) as $row) {
                    if (\app\admin\service\fd\CollectService::compareIssue((string)$row['issue'], $issue) === 0) {
                        return $row;
                    }
                }
            } catch (\Throwable) {
            }
        }
        throw new \RuntimeException('数据源中未找到期号 ' . $issue . '（可为采集源配置 {issue} 占位符地址）');
    }

    /**
     * 开机号 / 试机号历史事件抓取（牛彩 cz89 SSR 页面）。
     *
     * 站点 URL 由 collect_machine_{code}_{type} 配置项提供（后台自动采集页可改），
     * 未配置时按 code/type 猜测 cz89 默认路径。type=kaiji 的 3d/ssq/dlt 页面表头不同，
     * parseCz89Machine 按表头文字自适应，因此同一份解析可覆盖全部 5 个站点。
     *
     * @return array<string,array> issue => row
     */
    public static function fetchMachineRows(string $code, string $type = 'kaiji', int $timeout = 0, int $limit = 60): array
    {
        $code    = strtolower(trim($code));
        $type    = $type === 'trial' ? 'trial' : 'kaiji';
        $limit   = max(1, min(200, $limit));
        $timeout = $timeout > 0 ? min(30, $timeout) : max(1, CollectConfig::int('collect_timeout'));
        $key     = 'collect_machine_' . $code . '_' . $type;
        $url     = CollectConfig::get($key);
        if ($url === '') {
            $url = 'https://www.cz89.com/kaijiang/' . $code . '/' . ($type === 'trial' ? 'sjh' : 'kjih');
        }
        // 支持多源级联（| 分隔），兼容老版本单模板写法
        $urls = array_values(array_filter(array_map(
            'trim',
            explode('|', str_replace(['{code}', '{lottery}', '{type}'], [$code, $code, $type], $url))
        ), fn($u) => $u !== '' && (bool)preg_match('#^https?://#i', $u)));

        $rows = [];
        if (self::$historyFetcher) {
            $raw  = (self::$historyFetcher)(['lottery_code' => $code, 'machine_type' => $type], $urls, $limit, 'machine');
            foreach ((array)$raw as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $row = self::normalizeMachineRow($item, $code);
                if ($row) {
                    $rows[$row['issue']] = $row;
                }
            }
        } else {
            $errors = [];
            foreach ($urls as $u) {
                try {
                    $parsed = self::parseCz89Machine(self::httpGet($u, $timeout), $code, $type, $u, $limit);
                    if ($parsed) {
                        $rows = $parsed;
                        break;
                    }
                } catch (\Throwable $e) {
                    $errors[] = $u . ' => ' . $e->getMessage();
                }
            }
            if (!$rows && $errors) {
                throw new \RuntimeException('开机号/试机号数据源采集失败：' . implode('；', array_slice($errors, 0, 2)));
            }
        }
        uksort($rows, fn($a, $b) => \app\admin\service\fd\CollectService::compareIssue((string)$a, (string)$b));
        return array_slice($rows, -$limit, $limit, true);
    }

    /**
     * 解析 cz89 开机号 / 试机号 SSR 表格（5 个站点表头自适应）。
     *  3D kjih   : 期数 | 开奖日期 | 开机号 | 试机号 | 奖号 | 同号个数 | 牛胆 | 中出 | 杀码 | 中出
     *  3D sjh    : 期数 | 开奖日期 | 开机号 | 试机号 | 奖号 | 同号个数 | 大小比 ...
     *  ssq/dlt   : 期数 | 日期 | 开机号 | 奇偶比 | 大小比 | 跨度（无试机号/奖号列）
     *  p3 sjh    : 期数 | 开奖日期 | 试机号 | 奖号 | 同号个数 | 大小比 | 奇偶比
     * 按表头文字定位列索引，缺失列返回空串，交给 MachineNoService 只补对应字段。
     */
    private static function parseCz89Machine(string $body, string $code, string $type, string $url, int $limit): array
    {
        if ($body === '' || stripos($body, '<table') === false) {
            return [];
        }
        if (!preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $body, $trMatches)) {
            return [];
        }
        $headers = [];
        $rows    = [];
        foreach ($trMatches[1] as $tr) {
            if (!preg_match_all('/<th\b[^>]*>(.*?)<\/th>/is', $tr, $th)) {
                continue;
            }
            $cells = array_map(static fn($c) => trim(html_entity_decode(strip_tags($c), ENT_QUOTES, 'UTF-8')), $th[1]);
            if (in_array('期数', $cells, true) || in_array('期号', $cells, true)) {
                $headers = $cells;
            }
            continue;
        }
        if (!$headers) {
            return [];
        }
        $col = static function (array $h, array $names): int {
            foreach ($names as $name) {
                $idx = array_search($name, $h, true);
                if ($idx !== false) {
                    return (int)$idx;
                }
            }
            return -1;
        };
        $iIssue = $col($headers, ['期数', '期号']);
        $iDate  = $col($headers, ['开奖日期', '日期']);
        $iKj    = $col($headers, ['开机号']);
        $iTrial = $col($headers, ['试机号']);
        $iPrize = $col($headers, ['奖号', '开奖号', '开奖号码']);
        if ($iIssue < 0) {
            return [];
        }
        foreach ($trMatches[1] as $tr) {
            if (stripos($tr, '<td') === false) {
                continue;
            }
            if (!preg_match_all('/<td\b[^>]*>(.*?)<\/td>/is', $tr, $td)) {
                continue;
            }
            $cells = array_map(static function ($c) {
                $txt = html_entity_decode(strip_tags($c), ENT_QUOTES, 'UTF-8');
                return preg_replace('/\s+/u', ' ', trim($txt)) ?? '';
            }, $td[1]);
            $issue = preg_replace('/\D/', '', $cells[$iIssue] ?? '') ?? '';
            if (!preg_match('/^\d{4,12}$/', $issue)) {
                continue;
            }
            $norm = self::normalizeMachineRow([
                'issue' => $issue,
                'date'  => $iDate >= 0 ? ($cells[$iDate] ?? '') : '',
                'kaiji' => $iKj >= 0 ? ($cells[$iKj] ?? '') : '',
                'trial' => $iTrial >= 0 ? ($cells[$iTrial] ?? '') : '',
                'prize' => $iPrize >= 0 ? ($cells[$iPrize] ?? '') : '',
            ], $code);
            if ($norm) {
                $rows[$norm['issue']] = $norm;
            }
        }
        uksort($rows, fn($a, $b) => \app\admin\service\fd\CollectService::compareIssue((string)$a, (string)$b));
        return array_slice($rows, -$limit, $limit, true);
    }

    /**
     * 开机号行归一化：
     *  3 位数字彩（3d/p3）只取 3 位；双色球/大乐透保留 6+1 / 5+2 全部号码（逗号分隔、前导 0）。
     * 空值不覆盖，由 MachineNoService 决定合并策略。
     */
    private static function normalizeMachineRow(array $item, string $code = ''): ?array
    {
        $issue = preg_replace('/\D/', '', (string)($item['issue'] ?? '')) ?? '';
        if (!preg_match('/^\d{4,12}$/', $issue)) {
            return null;
        }
        $isDigit = in_array(strtolower(trim($code)), ['3d', 'p3'], true);
        $pick = static function ($key) use ($isDigit): string {
            $raw = (string)($key ?? '');
            if ($isDigit) {
                $digits = preg_replace('/\D/', '', $raw) ?? '';
                return strlen($digits) >= 3 ? substr($digits, 0, 3) : '';
            }
            // 大彩种：cell 形如 "01,07,19,23,24,32 + 12"，拆为保留前导 0 的 7 位号码串
            if (!preg_match_all('/\d{1,2}/', $raw, $m)) {
                return '';
            }
            $balls = [];
            foreach ($m[0] as $ball) {
                $n = (int)$ball;
                if ($n >= 1 && $n <= 35) {
                    $balls[] = str_pad((string)$n, 2, '0', STR_PAD_LEFT);
                }
            }
            return implode(',', array_slice($balls, 0, 7));
        };
        $date = (string)($item['date'] ?? '');
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            // cz89 展示 "11-22(周日)"：用期号前 4 位作年份，跨年也正确（2027001 的 01-01 归 2027）
            $year = substr($issue, 0, 4);
            if (!preg_match('/^20\d{2}$/', $year)) {
                $year = date('Y');
            }
            $md = preg_replace('/\(.*$/u', '', $date) ?? '';
            $ts = strtotime($year . '-' . trim($md));
            $date = $ts ? date('Y-m-d', $ts) : '';
        }
        return [
            'issue' => $issue,
            'date'  => $date,
            'kaiji' => $pick($item['kaiji'] ?? ''),
            'trial' => $pick($item['trial'] ?? ''),
            'prize' => $pick($item['prize'] ?? ''),
        ];
    }

    /** 供文章采集等模块复用的统一 HTTP 出口（超时 / 编码 / 重试策略与开奖采集一致） */
    public static function request(string $url, int $timeout = 0): string
    {
        $timeout = $timeout > 0 ? min(30, $timeout) : max(1, CollectConfig::int('collect_timeout'));
        return self::httpGet($url, $timeout);
    }

    /** 把任意桩返回值（行数组 / 单行 / HTML / JSON 文本）统一归一化并按期号去重 */
    private static function normalizeRows($raw, string $code, string $url): array
    {
        if (is_string($raw)) {
            return self::parseHistory($raw, $code, $url);
        }
        if (!is_array($raw)) {
            return [];
        }
        $list = [];
        if (array_key_exists('issue', $raw) || array_key_exists('expect', $raw)) {
            $list[] = $raw;
        } else {
            // 直接以期号为键的行数组（测试桩 / 历史列表缓存）：值本身就是行对象
            $candidates = array_values(array_filter($raw, 'is_array'));
            if ($candidates && (isset($candidates[0]['issue']) || isset($candidates[0]['expect']))) {
                $list = $candidates;
            } else {
                $list = self::extractList($raw, 0) ?? [];
            }
        }
        $rows = [];
        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }
            try {
                $row        = self::normalize($item, $code, $url);
                $rows[$row['issue']] = $row;
            } catch (\Throwable) {
                // 单行脏数据不影响整批历史解析
            }
        }
        return $rows;
    }

    /** 递归查找「数组元素本身是含期号+号码的对象」的列表 */
    private static function extractList(array $node, int $depth): ?array
    {
        if ($depth > 5) {
            return null;
        }
        foreach ($node as $value) {
            if (!is_array($value)) {
                continue;
            }
            $first = reset($value);
            if (is_array($first) && (isset($first['issue']) || isset($first['expect']))
                && (isset($first['numbers']) || isset($first['openCode']) || isset($first['opencode']))) {
                return array_values(array_filter($value, 'is_array'));
            }
        }
        foreach ($node as $value) {
            if (!is_array($value)) {
                continue;
            }
            $hit = self::extractList($value, $depth + 1);
            if ($hit) {
                return $hit;
            }
        }
        return null;
    }

    /**
     * 从历史列表页解析多行开奖数据：<tr> 内带 ball 类名的号码 span，或 JSON 行数组。
     * 只接受「期号 + 3~8 个球号」同时出现的行，避免把走势统计数字误当开奖号码。
     */
    public static function parseHistory(string $body, string $code, string $url, int $limit = 200): array
    {
        $body = trim(self::toUtf8($body));
        if ($body === '') {
            return [];
        }
        $decoded = json_decode($body, true);
        if (is_array($decoded)) {
            // 牛彩历史列表：data.list[] 里的 period/result1/result2 与最新一期接口同结构
            if ((int)($decoded['code'] ?? -1) === 0 && is_array($decoded['data']['list'] ?? null)) {
                $niucaiRows = [];
                foreach ($decoded['data']['list'] as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    try {
                        $row = self::niucaiRow($item, $code, $url);
                        $niucaiRows[$row['issue']] = $row;
                    } catch (\Throwable) {
                        // 单行脏数据不影响历史批次的其它期号
                    }
                }
                if ($niucaiRows) {
                    ksort($niucaiRows);
                    return array_slice($niucaiRows, -$limit, null, true);
                }
            }
            $rows = self::normalizeRows($decoded, $code, $url);
            if ($rows) {
                return array_slice($rows, -$limit, null, true);
            }
        }
        $result = [];
        if (preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/is', $body, $matches)) {
            foreach ($matches[1] as $tr) {
                $row = self::parseHistoryRow($tr, $code, $url);
                if ($row) {
                    $result[$row['issue']] = $row;
                }
            }
        }
        if (!$result) {
            // 无表格结构时退化为单期解析（例如只有最新一期的详情页）
            try {
                $one = self::parse($body, $code, $url);
                return [$one['issue'] => $one];
            } catch (\Throwable) {
                return [];
            }
        }
        uksort($result, fn($a, $b) => \app\admin\service\fd\CollectService::compareIssue((string)$a, (string)$b));
        return array_slice($result, -$limit, null, true);
    }

    private static function parseHistoryRow(string $tr, string $code, string $url): ?array
    {
        $text = strip_tags(str_replace('>', '> ', $tr));
        $text = preg_replace('/\s+/', ' ', trim($text)) ?? '';
        $issue = '';
        if (preg_match('/\bdata-(?:period|issue|expect|qihao)=["\']?(\d{4,12})/i', $tr, $m)) {
            $issue = $m[1];
        } elseif (preg_match('/第\s*(\d{4,12})\s*期/u', $text, $m)) {
            $issue = $m[1];
        } elseif (preg_match('/(?:^|\s)(\d{7,12})(?=\s|$)/', $text, $m)) {
            $issue = $m[1];
        }
        if ($issue === '') {
            return null;
        }
        $balls = [];
        if (preg_match_all('/<span\b[^>]*class=["\'][^"\']*ball[^"\']*["\'][^>]*>\s*(\d{1,2})\s*<\/span>/is', $tr, $m)) {
            $balls = $m[1];
        }
        if (!$balls) {
            // 无 span 时，从「开奖号码 / 奖号」标签后取 3~8 个数字
            if (preg_match('/(?:开奖号码|奖号|开奖结果)[^0-9]{0,12}((?:[0-9]{1,2}[\s,，+]+){2,7}[0-9]{1,2})/u', $text, $m)) {
                $balls = preg_split('/[^0-9]+/', $m[1], -1, PREG_SPLIT_NO_EMPTY) ?: [];
            }
        }
        $digits = array_values(array_filter(array_map('intval', $balls), fn($n) => $n >= 0 && $n <= 99));
        if (count($digits) < 3 || count($digits) > 8) {
            return null;
        }
        $date = '';
        if (preg_match('/(20\d{2}-\d{2}-\d{2})/', $text, $m)) {
            $date = $m[1];
        }
        try {
            return self::normalize([
                'issue'   => $issue,
                'numbers' => implode(',', $digits),
                'date'    => $date,
            ], $code, $url, $tr);
        } catch (\Throwable) {
            return null;
        }
    }

    /** 把 JSON / HTML 响应解析成标准结构 */
    public static function parse(string $body, string $code, string $url): array
    {
        $body = trim($body);
        if ($body === '') {
            throw new \RuntimeException('数据源返回空内容');
        }
        // 2026-11-18 牛彩公开 API：优先级最高的源，必须最先识别，避免落到通用 extract() 后丢号码
        if (stripos($url, 'lottery-api.cz89.com') !== false || stripos($url, 'niucai.cz89.com') !== false
            || (str_contains($body, '"result1"') && str_contains($body, '"period"'))) {
            $hit = self::parseNiucai($body, $code, $url);
            if ($hit !== null) {
                return $hit;
            }
        }
        // 3d345.com（福多多）开奖公告页为服务端渲染的 HTML，期号/号码格式与通用解析器不匹配，
        // 优先走专属解析；失败再回退通用解析。
        if (stripos($url, '3d345.com') !== false) {
            $hit = self::parse3d345($body, $code);
            if ($hit !== null) {
                return $hit;
            }
        }
        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            // HTML 页面内嵌 JSON：逐个尝试平铺片段，避免贪婪正则把整页脚本吞成不可解析的大块
            if (preg_match_all('/\{[^{}]*\}/s', $body, $matches)) {
                foreach ($matches[0] as $fragment) {
                    $try = json_decode($fragment, true);
                    if (!is_array($try)) {
                        continue;
                    }
                    $hit = self::extract($try, 0);
                    if ($hit) {
                        return self::normalize($hit, $code, $url, $body);
                    }
                }
            }
            // 兼容嵌套 JSON：从首个 { 到末个 } 再整体尝试一次
            $start = strpos($body, '{');
            $end   = strrpos($body, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($body, $start, $end - $start + 1), true);
            }
        }
        if (is_array($decoded)) {
            $hit = self::extract($decoded, 0);
            if ($hit) {
                return self::normalize($hit, $code, $url, $body);
            }
        }
        // 纯 HTML 兜底：按关键字正则抽取
        $issue = $numbers = '';
        if (preg_match('/(?:issue|expect|qihao|period|期号)["\']?\s*[:：>]\s*[^0-9]{0,8}(\d{4,12})/iu', $body, $m)) {
            $issue = $m[1];
        }
        if (preg_match('/(?:numbers|opencode|openCode|winningNumber|开奖号码)["\']?\s*[:：>]\s*[^0-9]{0,8}([0-9,，\s|+]{3,40})/iu', $body, $m)) {
            $numbers = $m[1];
        }
        if ($issue === '' || $numbers === '') {
            throw new \RuntimeException('开奖数据解析失败：未识别到期号或号码');
        }
        return self::normalize(['issue' => $issue, 'numbers' => $numbers], $code, $url, $body);
    }

    /** 在嵌套 JSON 中递归寻找「期号 + 号码」组合 */
    private static function extract(array $node, int $depth): ?array
    {
        if ($depth > 5) {
            return null;
        }
        $issueKeys   = ['issue', 'expect', 'qihao', 'period', 'term', 'drawIssue', 'issueNo', 'issue_no', '期号'];
        $numberKeys  = ['numbers', 'openCode', 'opencode', 'winNumber', 'winningNumber', 'winning_numbers',
                        'result', 'num', 'haoma', 'ball', 'award', 'code', '开奖号码'];
        $lower = [];
        foreach ($node as $k => $v) {
            $lower[strtolower((string)$k)] = $v;
        }
        $issue = '';
        $numbers = null;
        foreach ($issueKeys as $key) {
            if (isset($lower[$key]) && is_scalar($lower[$key]) && (string)$lower[$key] !== '') {
                $issue = (string)$lower[$key];
                break;
            }
        }
        foreach ($numberKeys as $key) {
            if (!isset($lower[$key])) {
                continue;
            }
            $candidate = $lower[$key];
            if (is_string($candidate) && preg_match('/^[0-9,，\s|+]+$/', $candidate)) {
                $numbers = $candidate;
                break;
            }
            if (is_array($candidate) && $candidate && count(array_filter($candidate, 'is_numeric')) >= 3) {
                $numbers = implode(',', $candidate);
                break;
            }
        }
        if ($issue !== '' && $numbers !== null) {
            $row = ['issue' => $issue, 'numbers' => $numbers];
            foreach (['date', 'drawDate', 'draw_date', 'openTime', 'drawTime', 'time', '开奖日期'] as $key) {
                if (isset($lower[strtolower($key)]) && is_scalar($lower[strtolower($key)])) {
                    $row['date'] = (string)$lower[strtolower($key)];
                    break;
                }
            }
            foreach (['trial', 'testCode', 'sjh', '试机号'] as $key) {
                if (isset($lower[strtolower($key)]) && is_scalar($lower[strtolower($key)])) {
                    $row['trial'] = (string)$lower[strtolower($key)];
                    break;
                }
            }
            foreach (['kaiji', 'kjih', 'openCode', '开机号'] as $key) {
                if (isset($lower[strtolower($key)]) && is_scalar($lower[strtolower($key)])) {
                    $row['kaiji'] = (string)$lower[strtolower($key)];
                    break;
                }
            }
            foreach (['prize', 'award', '奖号'] as $key) {
                if (isset($lower[strtolower($key)]) && is_scalar($lower[strtolower($key)])) {
                    $row['prize'] = (string)$lower[strtolower($key)];
                    break;
                }
            }
            return $row;
        }
        foreach ($node as $value) {
            if (!is_array($value)) {
                continue;
            }
            $hit = self::extract($value, $depth + 1);
            if ($hit) {
                return $hit;
            }
        }
        return null;
    }

    /**
     * 牛彩公开 API 单行解析：{"code":0,"data":{"period","result1","result2","draw_time"}}
     * 结构不合规时返回 null，让 fetch() 继续级联下一个源；脏数据引起的异常交给调用方收敛。
     */
    private static function parseNiucai(string $body, string $code, string $url): ?array
    {
        $json = json_decode($body, true);
        if (!is_array($json) || (int)($json['code'] ?? -1) !== 0 || !is_array($json['data'] ?? null)) {
            return null;
        }
        return self::niucaiRow($json['data'], $code, $url, $body);
    }

    /**
     * 牛彩一行开奖 → 本站标准结构。
     * 福彩3D 的 result2 是「试机号」不能并入奖号；快乐8 .result1 本身即为 20 个号；
     * 其余彩种 result1 + result2 才是完整奖号（双色球 6+1、大乐透 5+2、七星彩 6+1、七乐彩 7+1）。
     */
    private static function niucaiRow(array $data, string $code, string $url, string $raw = ''): ?array
    {
        $code   = strtolower(trim($code));
        $period = (string)($data['period'] ?? '');
        $r1     = $data['result1'] ?? null;
        if ($period === '' || !is_array($r1) || count($r1) < 3) {
            return null;
        }
        $numbers = array_values(array_map('strval', $r1));
        $trial   = '';
        $r2      = $data['result2'] ?? null;
        if (is_array($r2) && $r2) {
            if ($code === '3d') {
                $trial = implode(',', $r2);
            } elseif ($code !== 'kl8') {
                $numbers = array_merge($numbers, array_map('strval', $r2));
            }
        }
        $date = '';
        if (!empty($data['draw_time']) && is_numeric($data['draw_time'])) {
            $date = date('Y-m-d', (int)$data['draw_time']);
        }
        return self::normalize([
            'issue'   => $period,
            'numbers' => implode(',', $numbers),
            'date'    => $date,
            'trial'   => $trial,
        ], $code, $url, $raw !== '' ? $raw : json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /**
     * 3d345.com（福多多）开奖公告页专属解析。
     * 页面服务端渲染，期号形如「第 2026301 期 / 2026301期」，开奖号码形如「8 4 9」
     * （空格分隔，部分彩种含「+」分隔的蓝球，如「1 2 3 4 5 6 + 7」）。
     */
    private static function parse3d345(string $body, string $code): ?array
    {
        // 先去标签、剔除日期、压缩空白，得到纯净文本。3d345 开奖详情页为服务端渲染，
        // 期号与号码分散在多个元素 / 被标签隔开，必须基于去标签后的文本匹配。
        $text = strip_tags(str_replace('>', '> ', $body));
        $text = preg_replace('/\d{4}-\d{2}-\d{2}/', ' ', $text);
        $text = preg_replace('/\s+/', ' ', $text);

        $issue = '';
        // 最新一期：优先取详情标题「第 2026301 期开奖详情」（各彩种详情页统一格式，期号紧贴「期」）。
        // 末位兜底：直接匹配「<期号>期开奖详情」以应对无「第」前缀的写法（基于去标签文本，避免被标签隔断）。
        if (preg_match('/第\s*(\d{4,12})\s*期/', $text, $m)) {
            $issue = $m[1];
        } elseif (preg_match('/(\d{4,12})\s*期开奖详情/', $text, $m)) {
            $issue = $m[1];
        }
        if ($issue === '') {
            return null;
        }
        // 号码：取「开奖结果」之后首个「3~8 个 1~2 位数（空格或 + 分隔）」片段，
        // 避免误命中页面其它统计数字（和值、跨度、遗漏等）。
        $numbers = null;
        if (preg_match('/开奖[结果号码]*[^0-9]{0,8}?(\d{1,2}(?:[\s+]+\d{1,2}){2,7})/', $text, $m)) {
            $numbers = $m[1];
        }
        if ($numbers === null) {
            return null;
        }
        $numbers = preg_replace('/[\s+]/', ',', trim($numbers));
        $digits  = array_values(array_filter(explode(',', $numbers), 'ctype_digit'));
        if (count($digits) < 3 || count($digits) > 8) {
            return null;
        }
        return self::normalize([
            'issue'   => $issue,
            'numbers' => $numbers,
        ], $code, 'https://www.3d345.com', $body);
    }

    /** 归一化为 fd_draw 可直接使用的字段 */
    public static function normalize(array $row, string $code, string $url, string $rawBody = ''): array
    {
        $issue = preg_replace('/[^0-9A-Za-z\-]/', '', (string)($row['issue'] ?? ''));
        if ($issue === '' || mb_strlen($issue) > 32) {
            throw new \RuntimeException('开奖期号不合法：' . substr((string)($row['issue'] ?? ''), 0, 32));
        }
        // 牛彩/cz89 API 对多个彩种返回 5 位「YYNNN」（如 26319 / 26061），而本站与
        // 3d345.com 统一存 7 位「YYYYNNN」（2026319 / 2026061）。5 位期号字符串排序会
        // 排在 7 位之后被误当成最新期，导致走势图窗口与参考站整体错位；此处统一补齐年份。
        if (preg_match('/^\d{5}$/', $issue)) {
            $issue = '20' . $issue;
        }

        $numbers = $row['numbers'] ?? [];
        if (is_string($numbers)) {
            $numbers = preg_split('/[^0-9]+/', $numbers, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        $digits = [];
        foreach ((array)$numbers as $part) {
            if (!is_numeric($part)) {
                continue;
            }
            $n = (int)$part;
            if ($n < 0 || $n > 99) {
                continue;
            }
            $digits[] = $n;
        }
        // 快乐8 每期 20 个号码，其它彩种最多 8 个；牛彩 API 的 20 号行必须能入库
        $maxDigits = strtolower(trim($code)) === 'kl8' ? 20 : 8;
        if (count($digits) < 3 || count($digits) > $maxDigits) {
            throw new \RuntimeException('开奖号码不合法（需 3~' . $maxDigits . ' 个 0~99 的数字）：' .
                json_encode($row['numbers'] ?? '', JSON_UNESCAPED_UNICODE));
        }

        $date = (string)($row['date'] ?? '');
        if ($date === '') {
            $date = date('Y-m-d');
        } else {
            $ts = strtotime($date);
            $date = $ts ? date('Y-m-d', $ts) : date('Y-m-d');
        }
        $kaiji = preg_replace('/[^0-9]/', '', (string)($row['kaiji'] ?? ''));
        $trial = preg_replace('/[^0-9]/', '', (string)($row['trial'] ?? ''));
        $prize = preg_replace('/[^0-9]/', '', (string)($row['prize'] ?? ''));
        if ($prize === '' && count($digits) === 3) {
            $prize = implode('', $digits);
        }

        return [
            'issue'      => $issue,
            'numbers'    => implode(',', array_map('strval', $digits)),
            'digits'     => $digits,
            'date'       => $date,
            'kaiji'      => $kaiji,
            'trial'      => $trial,
            'prize'      => $prize,
            'source_url' => mb_substr($url, 0, 500),
            'raw'        => mb_substr($rawBody !== '' ? $rawBody : json_encode($row, JSON_UNESCAPED_UNICODE), 0, 500),
            'lottery_code' => $code,
        ];
    }

    /**
     * HTTP 抓取（cURL 优先，缺失时回退 stream）：统一超时、压缩、编码，
     * 并对超时 / 429 / 5xx 这类瞬时故障做一次短退避重试。
     */
    private static function httpGet(string $url, int $timeout): string
    {
        $insecure = CollectConfig::get('collect_insecure_ssl') === '1';
        $last     = '';
        $caRetry  = false;
        for ($i = 0; $i < 3; $i++) {
            try {
                $body = function_exists('curl_init')
                    ? self::curlGet($url, $timeout, $insecure)
                    : self::streamGet($url, $timeout, $insecure);
                return self::toUtf8($body);
            } catch (\Throwable $e) {
                $last = $e->getMessage();
                // Windows / 部分宝塔环境未配置 curl.cainfo，合法 HTTPS 源会报
                // "unable to get local issuer certificate"。仅在明确是 CA 缺失时降级
                // 重试一次并写 warning 留痕；其它错误维持原有"超时/429/5xx 重试一次"。
                if (!$insecure && !$caRetry && self::isCaError($last)) {
                    $caRetry  = true;
                    $insecure = true;
                    \think\facade\Log::warning('[fd.collect] 本机缺少 CA 证书配置，已跳过证书校验重试：' . $url);
                    continue;
                }
                if ($i < 2 && self::isRetryable($last)) {
                    usleep(200000);
                    continue;
                }
                throw $e;
            }
        }
        throw new \RuntimeException($last !== '' ? $last : '数据源请求失败');
    }

    /** 判定是否为"本机缺 CA 证书"类错误（区别于源站证书真的过期/域名不符） */
    private static function isCaError(string $error): bool
    {
        return stripos($error, 'unable to get local issuer certificate') !== false
            || stripos($error, 'certificate verify failed') !== false
            || stripos($error, 'SSL certificate problem') !== false
            || stripos($error, 'CURLE_SSL_CACERT') !== false;
    }

    private static function isRetryable(string $error): bool
    {
        return str_contains($error, '可能超时') || str_contains($error, 'timed out')
            || str_contains($error, 'timeout') || str_contains($error, 'HTTP 429')
            || (bool)preg_match('/HTTP 5\d\d/', $error);
    }

    private static function curlGet(string $url, int $timeout, bool $insecure): string
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('curl 初始化失败');
        }
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; FdAutoCollect/1.0)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json, text/html, */*'],
            CURLOPT_ENCODING       => '', // 自动协商 gzip / deflate / br，避免拿到压缩二进制
            CURLOPT_SSL_VERIFYPEER => !$insecure,
            CURLOPT_SSL_VERIFYHOST => $insecure ? 0 : 2,
        ]);
        // 宝塔常见 PHP 环境未设置 openssl.cafile：显式指向系统 CA bundle
        if (!$insecure && stripos($url, 'https://') === 0 && ($ca = self::caBundle())) {
            curl_setopt($ch, CURLOPT_CAINFO, $ca);
        }
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false || $err !== '') {
            throw new \RuntimeException('请求失败（可能超时）：' . $err);
        }
        if ($code >= 400) {
            throw new \RuntimeException('HTTP ' . $code);
        }
        return (string)$body;
    }

    private static function streamGet(string $url, int $timeout, bool $insecure): string
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout'       => $timeout,
                'ignore_errors' => true,
                'header'        => "Accept: application/json, text/html\r\nUser-Agent: FdAutoCollect/1.0\r\nAccept-Encoding: identity\r\n",
            ],
            'ssl' => ['verify_peer' => !$insecure, 'verify_peer_name' => !$insecure],
        ]);
        $body = @file_get_contents($url, false, $ctx);
        $status = 0;
        if (isset($http_response_header) && is_array($http_response_header)) {
            foreach ($http_response_header as $line) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', (string)$line, $m)) {
                    $status = (int)$m[1];
                }
            }
        }
        if ($status >= 400) {
            throw new \RuntimeException('HTTP ' . $status);
        }
        if ($body === false || $body === '') {
            throw new \RuntimeException('请求失败：stream 读取为空');
        }
        return (string)$body;
    }

    /** 去掉 BOM，并把 GBK / GB18030 等源站编码统一转换为 UTF-8 */
    private static function toUtf8(string $body): string
    {
        $body = (string)preg_replace('/^\xEF\xBB\xBF/', '', $body);
        if (function_exists('mb_check_encoding') && !mb_check_encoding($body, 'UTF-8')) {
            $converted = @mb_convert_encoding($body, 'UTF-8', ['GB18030', 'GBK', 'BIG5', 'UTF-8']);
            if (is_string($converted) && $converted !== '') {
                return $converted;
            }
        }
        return $body;
    }

    /** 常见 Linux / 宝塔 CA bundle 路径，缺失时返回 null 交由 curl 默认处理 */
    private static function caBundle(): ?string
    {
        foreach ([
            '/etc/ssl/certs/ca-certificates.crt',
            '/etc/pki/tls/certs/ca-bundle.crt',
            '/etc/ssl/cert.pem',
            '/usr/local/ssl/certs/ca-bundle.crt',
        ] as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }
        return null;
    }
}
