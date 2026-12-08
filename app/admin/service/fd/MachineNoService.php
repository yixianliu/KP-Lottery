<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;

/**
 * 开机号 / 试机号补采服务（2026-11-23）
 *
 * 与开奖主链路的关系：
 *  - 开奖号 / 奖号由 CollectService::upsertDraw() 从牛彩 API 写入 fd_draw；
 *  - 开机号牛彩 API 不提供，只能从 cz89 五个 SSR 页面采集：
 *      3d/kjih、3d/sjh、ssq/kjih、dlt/kjih、p3/sjh；
 *  - 本服务把 cz89 表格行按「彩种 + 期号」合并进同一张 fd_draw，
 *    前台开机号/试机号独立板块与开奖结果共用同一数据源。
 *
 * 幂等：Unique(lottery_id, issue) 防重复；已有记录只补空字段或值变化时更新。
 */
class MachineNoService
{
    /**
     * 5 个采集站点：配置键 => [库内彩种 code, 类型, 说明, 展示名]
     * 每个站点在后台「自动采集」页有独立 URL 配置项。
     */
    public const SITES = [
        'collect_machine_3d_kaiji'  => ['3d', 'kaiji', '福彩3D开机号',  'https://www.cz89.com/kaijiang/3d/kjih'],
        'collect_machine_3d_trial'  => ['3d', 'trial',  '福彩3D试机号',  'https://www.cz89.com/kaijiang/3d/sjh'],
        'collect_machine_ssq_kaiji' => ['ssq', 'kaiji', '双色球开机号',  'https://www.cz89.com/kaijiang/ssq/kjih'],
        'collect_machine_dlt_kaiji' => ['dlt', 'kaiji', '大乐透开机号',  'https://www.cz89.com/kaijiang/dlt/kjih'],
        'collect_machine_p3_trial'  => ['p3', 'trial',  '排列三试机号',  'https://www.cz89.com/kaijiang/p3/sjh'],
    ];

    /** 彩种能力：[kaiji=>是否有开机号, trial=>是否有试机号, digits=>号码位数] */
    public const SUPPORTED = [
        '3d'  => ['kaiji' => true,  'trial' => true,  'digits' => 3],
        'ssq' => ['kaiji' => true,  'trial' => false, 'digits' => 7],
        'dlt' => ['kaiji' => true,  'trial' => false, 'digits' => 7],
        'p3'  => ['kaiji' => false, 'trial' => true,  'digits' => 3],
    ];

    public static function supports(string $code): bool
    {
        return isset(self::SUPPORTED[strtolower(trim($code))]);
    }

    public static function hasKaiji(string $code): bool
    {
        return (bool)(self::SUPPORTED[strtolower(trim($code))]['kaiji'] ?? false);
    }

    /** 供 CLI/后台按彩种列出可补采的 (code,type) 组合 */
    public static function tasks(?string $onlyCode = null, ?string $onlyType = null): array
    {
        $out = [];
        foreach (self::SITES as $entry) {
            [$code, $type, $label] = $entry;
            if ($onlyCode !== null && $onlyCode !== '' && $code !== $onlyCode) {
                continue;
            }
            if ($onlyType !== null && $onlyType !== '' && $type !== $onlyType) {
                continue;
            }
            $out[] = ['code' => $code, 'type' => $type, 'label' => $label];
        }
        return $out;
    }

    /**
     * 补采指定彩种/类型的开机号或试机号并合并入 fd_draw。
     *
     * @return array{code:string,type:string,source:int,updated:int,created:int,errors:array}
     */
    public static function backfill(string $code, string $type = 'kaiji', int $lotteryId = 0, int $limit = 60): array
    {
        $code      = strtolower(trim($code));
        $type      = $type === 'trial' ? 'trial' : 'kaiji';
        $result    = ['code' => $code, 'type' => $type, 'source' => 0, 'updated' => 0, 'created' => 0, 'errors' => []];
        if (!self::supports($code) || empty(self::SUPPORTED[$code][$type]) || !\app\front\service\SiteService::tableExists('fd_draw')) {
            $result['errors'][] = '彩种不支持该类型或 fd_draw 未安装';
            return $result;
        }
        if ($lotteryId <= 0) {
            $lotteryId = (int)Db::name('fd_lottery')->where('code', $code)->value('id');
        }
        if ($lotteryId <= 0) {
            $result['errors'][] = '未找到彩种对应的 fd_lottery 记录';
            return $result;
        }
        try {
            $rows = SourceFetcher::fetchMachineRows($code, $type, 0, $limit);
        } catch (\Throwable $e) {
            $result['errors'][] = $e->getMessage();
            return $result;
        }
        $result['source'] = count($rows);
        foreach ($rows as $row) {
            try {
                $outcome = self::mergeRow($lotteryId, $code, $type, $row);
                if ($outcome === 'updated') {
                    $result['updated']++;
                } elseif ($outcome === 'created') {
                    $result['created']++;
                }
            } catch (\Throwable $e) {
                $result['errors'][] = (string)($row['issue'] ?? '?') . ': ' . $e->getMessage();
            }
        }
        if ($result['updated'] || $result['created']) {
            SiteCacheService::flush();
        }
        return $result;
    }

    /** 单行合并：只写当前站点负责的字段，避免试机号采集误覆盖开机号 */
    private static function mergeRow(int $lotteryId, string $code, string $type, array $row): string
    {
        $issue = (string)($row['issue'] ?? '');
        $kaiji = (string)($row['kaiji'] ?? '');
        $trial = (string)($row['trial'] ?? '');
        $prize = (string)($row['prize'] ?? '');
        if ($issue === '' || ($kaiji === '' && $trial === '' && $prize === '')) {
            return '';
        }
        $exists = Db::name('fd_draw')->where('lottery_id', $lotteryId)->where('issue', $issue)->find();
        if ($exists) {
            $patch = ['update_time' => time()];
            if ($type === 'kaiji' && $kaiji !== '' && $kaiji !== (string)($exists['kaiji'] ?? '')) {
                $patch['kaiji'] = $kaiji;
            }
            if ($type === 'trial') {
                if ($trial !== '' && $trial !== (string)($exists['trial'] ?? '')) {
                    $patch['trial'] = $trial;
                }
                if ($prize !== '' && $prize !== (string)($exists['prize'] ?? '')) {
                    $patch['prize'] = $prize;
                }
            }
            if (count($patch) > 1) {
                Db::name('fd_draw')->where('id', (int)$exists['id'])->update($patch);
                return 'updated';
            }
            return '';
        }
        // 无对应开奖记录：3 位彩有奖号才补建；大彩种开机号直接补建（号码本身完整）
        $canCreate = $type === 'kaiji' && strlen($kaiji) > 3
            ? true
            : ($type === 'trial' ? strlen($trial) === 3 : false);
        if (!$canCreate) {
            return '';
        }
        $numbers = $type === 'trial' ? $trial : $kaiji;
        // 3d/p3 的开机号/试机号是三位连写（如 938），必须拆成 9,3,8 再派生；
        // 否则 DrawService 会把 938 当成一个号码，前台按逗号拆分后整行数字为空。
        if ((int)(self::SUPPORTED[$code]['digits'] ?? 0) === 3 && preg_match('/^\d{3}$/', (string)$numbers)) {
            $numbers = implode(',', str_split((string)$numbers));
        }
        $date    = (string)($row['date'] ?? '') ?: date('Y-m-d');
        $derived = DrawService::derive($numbers, $date, $code);
        try {
            Db::name('fd_draw')->insert([
                'lottery_id' => $lotteryId,
                'issue'      => $issue,
                'numbers'    => $derived['numbers'],
                'kaiji'      => $kaiji,
                'trial'      => $trial,
                'prize'      => $prize ?: ($type === 'trial' ? $trial : ''),
                'sum_value'  => $derived['sum_value'],
                'span_value' => $derived['span_value'],
                'draw_date'  => $date,
                'weekday'    => $derived['weekday'],
                'detail'     => json_encode([
                    'source_url' => CollectConfig::get('collect_machine_' . $code . '_' . $type),
                    'collected_at' => date('Y-m-d H:i:s'),
                    'trigger' => 'machine_backfill',
                ], JSON_UNESCAPED_UNICODE),
                'weigh'      => 0,
                'status'     => 1,
                'create_time'=> time(),
                'update_time'=> time(),
            ]);
            return 'created';
        } catch (\Throwable $e) {
            if (stripos($e->getMessage(), 'Duplicate') === false) {
                throw $e;
            }
            return '';
        }
    }
}
