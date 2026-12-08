<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;
use app\front\service\SiteService;

/**
 * 开奖数据完整性校验 + 遗漏区间补采（2026-11-17）
 *
 * 流程：本地时间范围 vs 数据源时间范围 -> 定位遗漏期号 -> 生成补采批次
 *      -> 逐期按序执行 -> 每期提交游标（断点续传）-> 全部完成自动收口。
 *
 * 幂等三保险：
 *  1) 批次唯一批次号 + 同彩种同时只允许一个进行中批次；
 *  2) 任务沿用 uk(lottery_id, issue)，已有成功任务直接计入完成不再抓取；
 *  3) 入库沿用 fd_draw 的 uk(lottery_id, issue) 事务 upsert。
 */
class CollectGapService
{
    public const PENDING  = 0;
    public const RUNNING  = 1;
    public const DONE     = 2;
    public const PAUSED   = 3;
    public const ABORTED  = 4;

    public const STATUS_TEXT = [
        0 => '待补采', 1 => '补采中', 2 => '已完成', 3 => '已暂停', 4 => '已终止',
    ];

    public static function tablesReady(): bool
    {
        return SiteService::tableExists('fd_collect_backfill');
    }

    /** 期号规范化键：纯数字去前导零，消除 '00025111' 与 '25111' 的假遗漏 */
    private static function key(string $issue): string
    {
        $issue = strtoupper(trim($issue));
        return ctype_digit($issue) ? (ltrim($issue, '0') ?: '0') : $issue;
    }

    /**
     * 比对单个 / 全部彩种的本地与数据源时间范围，输出遗漏清单（只读，不写库、不建任务）。
     */
    public static function analyze(int $lotteryId = 0, int $limit = 0): array
    {
        $limit = $limit > 0 ? min(500, $limit) : max(1, CollectConfig::int('collect_gap_max'));
        if (!self::tablesReady() || !CollectService::tablesReady()) {
            return [];
        }
        $query = Db::name('fd_collect_source')->where('status', 1)->where('enabled', 1);
        if ($lotteryId > 0) {
            $query->where('lottery_id', $lotteryId);
        }
        $names = Db::name('fd_lottery')->column('name', 'id');
        $result = [];
        foreach ($query->order('weigh', 'asc')->order('id', 'asc')->select()->toArray() as $source) {
            $lid = (int)$source['lottery_id'];
            $localRows = Db::name('fd_draw')->where('lottery_id', $lid)
                ->field('issue,draw_date')->select()->toArray();
            $localMap = [];
            foreach ($localRows as $row) {
                $localMap[self::key((string)$row['issue'])] = (string)$row['draw_date'];
            }
            $remoteRows = SourceFetcher::fetchHistory($source, 0, max(200, $limit));
            // 源全挂时 fetchHistory 返回 []，若不算出来会显示「遗漏 0 / 数据完整」，掩盖真实故障
            $remoteError = $remoteRows ? [] : SourceFetcher::lastHistoryErrors();
            $remoteMap = [];
            foreach ($remoteRows as $issue => $row) {
                $remoteMap[self::key((string)$issue)] = $issue;
            }

            $localIssues  = array_keys($localMap);
            $remoteIssues = array_values($remoteMap);
            $localMin  = self::extreme($localIssues, false);
            $localMax  = self::extreme($localIssues, true);
            $remoteMin = self::extreme($remoteIssues, false);
            $remoteMax = self::extreme($remoteIssues, true);

            // 遗漏 = 数据源有而本地没有；保留数据源原始期号作为任务目标
            $missing = [];
            foreach ($remoteRows as $issue => $payload) {
                $k = self::key((string)$issue);
                if (!isset($localMap[$k])) {
                    $missing[(string)$issue] = $payload;
                }
            }

            // 数据源只给最新一期时，按连续整数期号推断末段缺口（不猜号码，留给逐期抓取）
            $inferred = false;
            if (count($remoteIssues) <= 1 && $localMax !== '' && $remoteMax !== '') {
                $span = self::numericSpan($localMax, $remoteMax);
                if ($span !== null && $span > 0 && $span <= $limit * 2) {
                    $digits = ctype_digit($localMax) ? strlen($localMax) : 0;
                    for ($n = $span['from']; $n <= $span['to']; $n++) {
                        $issue = $digits > 0 ? str_pad((string)$n, $digits, '0', STR_PAD_LEFT) : (string)$n;
                        $k = self::key($issue);
                        if (isset($localMap[$k]) || isset($remoteMap[$k]) || isset($missing[$issue])) {
                            continue;
                        }
                        $missing[$issue] = ['issue' => $issue, 'need_fetch' => 1];
                        $inferred = true;
                    }
                }
            }

            uksort($missing, fn($a, $b) => CollectService::compareIssue((string)$a, (string)$b));
            $missing = array_slice($missing, 0, $limit, true);
            $result[] = [
                'lottery_id'   => $lid,
                'lottery_code' => (string)$source['lottery_code'],
                'lottery_name' => (string)($names[$lid] ?? $source['lottery_code']),
                'local_min'    => $localMin, 'local_max' => $localMax, 'local_count' => count($localMap),
                'remote_min'   => $remoteMin, 'remote_max' => $remoteMax, 'remote_count' => count($remoteRows),
                'remote_mode'  => count($remoteRows) > 1 ? 'list' : 'latest',
                'missing_count'=> count($missing),
                'remote_error' => $remoteError ? implode('；', array_slice($remoteError, 0, 2)) : '',
                'inferred'     => $inferred,
                'missing_preview' => array_map('strval', array_slice(array_keys($missing), 0, 20)),
                '_missing'     => $missing,
            ];
        }
        return $result;
    }

    /**
     * 创建补采批次。同彩种已有 待处理/补采中 批次时直接复用，杜绝重复补采。
     * @param bool $manual 手动触发可绕过 collect_gap_enabled 总开关
     */
    public static function start(int $lotteryId = 0, int $maxIssues = 0, bool $manual = false): array
    {
        if (!self::tablesReady() || (!$manual && !CollectConfig::gapEnabled())) {
            return ['created' => 0, 'skipped' => 0, 'batches' => []];
        }
        $maxIssues = $maxIssues > 0 ? min(200, $maxIssues) : max(1, CollectConfig::int('collect_gap_max'));
        $created = $skipped = 0;
        $ids = [];
        $now = time();
        foreach (self::analyze($lotteryId, $maxIssues) as $item) {
            if ($item['missing_count'] < 1) {
                continue;
            }
            $lid = (int)$item['lottery_id'];
            $active = (int)Db::name('fd_collect_backfill')->where('lottery_id', $lid)
                ->whereIn('status', [self::PENDING, self::RUNNING])->order('id', 'desc')->value('id');
            if ($active) {
                $skipped++;
                $ids[] = $active;
                continue;
            }
            $issues = array_map('strval', array_keys($item['_missing']));
            $payloads = [];
            foreach ($item['_missing'] as $issue => $payload) {
                $payloads[(string)$issue] = $payload;
            }
            $batchNo = 'BF' . date('YmdHis') . strtoupper(bin2hex(random_bytes(2)));
            $id = (int)Db::name('fd_collect_backfill')->insertGetId([
                'lottery_id'    => $lid,
                'lottery_code'  => $item['lottery_code'],
                'batch_no'      => $batchNo,
                'range_start'   => $issues[0],
                'range_end'     => $issues[count($issues) - 1],
                'expected_total'=> count($payloads),
                'cursor'        => 0, 'done' => 0, 'failed' => 0,
                'payloads'      => json_encode($payloads, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'last_error'    => '', 'started_at' => 0, 'finished_at' => 0,
                'weigh' => 0, 'status' => self::PENDING,
                'create_time' => $now, 'update_time' => $now,
            ]);
            $created++;
            $ids[] = $id;
            CollectService::log('info', 'backfill', '已创建遗漏补采批次', [
                'lottery_id' => $lid, 'lottery_code' => $item['lottery_code'],
                'batch_no' => $batchNo, 'issues' => count($payloads),
                'range' => $issues[0] . '~' . $issues[count($issues) - 1],
            ], 'draw');
        }
        return ['created' => $created, 'skipped' => $skipped, 'batches' => $ids];
    }

    /**
     * 推进补采批次：每处理一期就提交一次游标，进程被杀 / 超时后下一轮从游标继续。
     * @return array{processed:int,done:int,failed:int,batches:int,paused:int,completed:int}
     */
    public static function process(int $limit = 20, int $timeBudget = 25, string $lotteryCode = '', bool $force = false): array
    {
        $summary = ['processed' => 0, 'done' => 0, 'failed' => 0, 'batches' => 0, 'paused' => 0, 'completed' => 0];
        if (!self::tablesReady() || !CollectService::tablesReady()) {
            return $summary;
        }
        // 自动巡检受总开关约束；管理员手动「立即推进」可绕过（与 tick(manual=true) 同语义）
        if (!$force && !CollectConfig::gapEnabled()) {
            return $summary;
        }
        $limit   = max(1, min(200, $limit));
        $started = microtime(true);
        $health  = ServerHealth::check();
        $query = Db::name('fd_collect_backfill')->whereIn('status', [self::PENDING, self::RUNNING]);
        if ($lotteryCode !== '') {
            $query->where('lottery_code', $lotteryCode);
        }
        $rows = $query->order('id', 'asc')->limit(20)->select()->toArray();

        foreach ($rows as $batch) {
            if ($summary['processed'] >= $limit) {
                break;
            }
            $summary['batches']++;
            $id        = (int)$batch['id'];
            $payloads  = json_decode((string)$batch['payloads'], true);
            if (!is_array($payloads)) {
                Db::name('fd_collect_backfill')->where('id', $id)->update([
                    'status' => self::ABORTED, 'last_error' => '批次数据损坏，无法解析', 'update_time' => time(),
                ]);
                continue;
            }
            $keys      = array_keys($payloads);
            $cursor    = max(0, min(count($keys), (int)$batch['cursor']));
            $done      = (int)$batch['done'];
            $failed    = (int)$batch['failed'];
            if ((int)$batch['status'] === self::PENDING) {
                Db::name('fd_collect_backfill')->where('id', $id)->update([
                    'status' => self::RUNNING, 'started_at' => time(), 'update_time' => time(),
                ]);
            }
            $source = Db::name('fd_collect_source')->where('lottery_id', (int)$batch['lottery_id'])->find();
            if (!$source) {
                Db::name('fd_collect_backfill')->where('id', $id)->update([
                    'status' => self::ABORTED, 'last_error' => '采集源配置不存在', 'update_time' => time(),
                ]);
                continue;
            }

            while ($cursor < count($keys) && $summary['processed'] < $limit) {
                if (!$health['ok']) {
                    Db::name('fd_collect_backfill')->where('id', $id)->update([
                        'status' => self::PAUSED, 'last_error' => $health['reason'], 'update_time' => time(),
                    ]);
                    $summary['paused']++;
                    CollectService::log('warn', 'backfill', '资源守护触发，补采已暂停（可从游标继续）', [
                        'batch_id' => $id, 'reason' => $health['reason'],
                    ], 'draw');
                    CollectAlert::fire('warn', '补采暂停', $health['reason'], ['batch_id' => $id]);
                    break 2;
                }
                if (microtime(true) - $started > $timeBudget) {
                    break 2;
                }
                $issue  = (string)$keys[$cursor];
                $payload = $payloads[$issue];
                $ok = true;
                $error = '';
                try {
                    if (!is_array($payload) || !empty($payload['need_fetch'])) {
                        $payload = SourceFetcher::fetchByIssue($source, $issue);
                        $payloads[$issue] = $payload;
                    }
                    $taskId = CollectService::enqueueBackfillTask($source, $payload);
                    if ($taskId > 0) {
                        $ok = CollectService::executeTask($taskId, $payload, 0, true);
                    }
                } catch (\Throwable $e) {
                    $ok = false;
                    $error = mb_substr($e->getMessage(), 0, 500);
                }
                $cursor++;
                $summary['processed']++;
                $ok ? $done++ : $failed++;
                // 关键：每一期都提交游标，保证任意时刻中断都不会重头再来
                Db::name('fd_collect_backfill')->where('id', $id)->update([
                    'cursor' => $cursor, 'done' => $done, 'failed' => $failed,
                    'payloads' => json_encode($payloads, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                    'last_error' => $error, 'update_time' => time(),
                ]);
                if (!$ok) {
                    CollectService::log('error', 'backfill', '补采单期失败，已跳过并记录', [
                        'batch_id' => $id, 'issue' => $issue, 'error' => $error,
                    ], 'draw');
                    CollectAlert::fire('error', '补采失败', "期号 {$issue} 补采失败：{$error}", [
                        'batch_id' => $id, 'issue' => $issue,
                    ]);
                }
            }
            // 汇总按「本轮新增」统计，游标里的 done/failed 是批次累计值
            $summary['done'] += $done - (int)$batch['done'];
            $summary['failed'] += $failed - (int)$batch['failed'];
            if ($cursor >= count($keys)) {
                Db::name('fd_collect_backfill')->where('id', $id)->update([
                    'status' => self::DONE, 'finished_at' => time(), 'update_time' => time(),
                ]);
                $summary['completed']++;
                SiteCacheService::flush();
                CollectService::log('info', 'backfill', '遗漏补采批次已完成', [
                    'batch_id' => $id, 'done' => $done, 'failed' => $failed,
                ], 'draw');
            }
        }
        return $summary;
    }

    public static function pause(int $id): bool
    {
        if (!self::tablesReady()) {
            return false;
        }
        $n = Db::name('fd_collect_backfill')->where('id', $id)
            ->whereIn('status', [self::PENDING, self::RUNNING])
            ->update(['status' => self::PAUSED, 'update_time' => time()]);
        return $n > 0;
    }

    public static function resume(int $id): bool
    {
        if (!self::tablesReady()) {
            return false;
        }
        $n = Db::name('fd_collect_backfill')->where('id', $id)
            ->whereIn('status', [self::PAUSED, self::ABORTED])
            ->update(['status' => self::PENDING, 'last_error' => '', 'update_time' => time()]);
        return $n > 0;
    }

    public static function batches(int $limit = 20): array
    {
        if (!self::tablesReady()) {
            return ['list' => [], 'total' => 0, 'counts' => []];
        }
        $limit = max(1, min(100, $limit));
        $counts = [];
        foreach (Db::name('fd_collect_backfill')->field('status,count(*) n')->group('status')->select()->toArray() as $row) {
            $counts[(int)$row['status']] = (int)$row['n'];
        }
        $list = Db::name('fd_collect_backfill')->order('id', 'desc')->limit($limit)->select()->toArray();
        foreach ($list as &$row) {
            $total = max(1, (int)$row['expected_total']);
            $row['status_text'] = self::STATUS_TEXT[(int)$row['status']] ?? '未知';
            $row['progress'] = (int)round(((int)$row['cursor'] / $total) * 100);
            $rows = json_decode((string)$row['payloads'], true);
            $row['issues'] = is_array($rows) ? array_slice(array_keys($rows), 0, 30) : [];
            $row['time_text'] = date('Y-m-d H:i:s', (int)$row['create_time']);
        }
        return ['list' => $list, 'total' => (int)Db::name('fd_collect_backfill')->count(), 'counts' => $counts];
    }

    public static function status(): array
    {
        return [
            'enabled' => CollectConfig::gapEnabled(),
            'batches' => self::batches(10),
            'health'  => ServerHealth::status(),
        ];
    }

    /** 取期号集合中的最小 / 最大值（按业务比较规则，非字典序） */
    private static function extreme(array $issues, bool $max): string
    {
        $best = '';
        foreach ($issues as $issue) {
            $issue = (string)$issue;
            if ($issue === '') {
                continue;
            }
            if ($best === '') {
                $best = $issue;
                continue;
            }
            $cmp = CollectService::compareIssue($issue, $best);
            if (($max && $cmp > 0) || (!$max && $cmp < 0)) {
                $best = $issue;
            }
        }
        return $best;
    }

    /** 两端均为纯数字且长度一致时返回整数区间；否则返回 null（不做危险推断） */
    private static function numericSpan(string $fromIssue, string $toIssue): ?array
    {
        if (!ctype_digit($fromIssue) || !ctype_digit($toIssue)
            || strlen($fromIssue) !== strlen($toIssue)) {
            return null;
        }
        $from = (int)$fromIssue;
        $to   = (int)$toIssue;
        return $to > $from ? ['from' => $from + 1, 'to' => $to] : null;
    }
}
