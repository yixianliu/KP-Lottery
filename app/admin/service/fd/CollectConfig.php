<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use think\facade\Db;
use app\front\service\SiteService;

/**
 * 自动采集配置中心（复用既有 fd_setting 表，兼容现有数据存储结构）
 *
 * 铁律：总开关 collect_enabled 必须「实时生效」——每次判定都直读 DB，
 * 不做任何静态/进程级缓存；后台开关写入后同时清掉前台站点缓存。
 * 新增配置一律走 installDefaults()/save()，禁止裸 Db::insert 造成默认值漂移。
 */
class CollectConfig
{
    public const GROUP = 'collect';

    /** 全部配置项默认值（后台页面、CLI、自检共用同一份字典，杜绝三处漂移） */
    public const DEFAULTS = [
        'collect_enabled'        => '1',    // 功能总开关：1 开启 / 0 关闭
        'collect_mode'           => 'auto', // auto=懒调度+计划任务 / cron=仅计划任务
        'collect_interval'       => '300',  // 懒调度节流间隔（秒）
        'collect_retry_max'      => '3',    // 单个任务最大尝试次数
        'collect_retry_base'     => '60',   // 指数退避基数（秒）
        'collect_timeout'        => '5',    // 单个数据源请求超时（秒）
        'collect_log_keep_days'  => '30',   // 日志保留天数
        'collect_lazy_budget'    => '1',    // 单次懒调度最多处理的任务数
        'collect_source_default' => 'https://www.3d345.com/lotteries/{code}/detail', // 默认数据源模板，支持 {code} 占位符
        // 2026-11-18 新增：牛彩数据源（站点 https://niucai.cz89.com/，实际读公开 API）恒为第一优先级
        'collect_source_niucai'  => 'https://niucai.cz89.com/',
        // 2026-11-23 开机号/试机号 5 个独立站点（牛彩 cz89 SSR 页面，后台可单独改地址）
        'collect_machine_3d_kaiji'  => 'https://www.cz89.com/kaijiang/3d/kjih',
        'collect_machine_3d_trial'  => 'https://www.cz89.com/kaijiang/3d/sjh',
        'collect_machine_ssq_kaiji' => 'https://www.cz89.com/kaijiang/ssq/kjih',
        'collect_machine_dlt_kaiji' => 'https://www.cz89.com/kaijiang/dlt/kjih',
        'collect_machine_p3_trial'  => 'https://www.cz89.com/kaijiang/p3/sjh',
        'collect_insecure_ssl'   => '0',    // 仅内网自签证书源时开启

        // ---- 2026-11-17 完整性补采 / 宝塔守护 / 文章采集 / 异常告警 ----
        'collect_gap_enabled'    => '1',    // 数据完整性校验 + 遗漏补采总开关
        'collect_gap_max'        => '30',   // 单次扫描最多补采期数（防止一次拉爆源站）
        'collect_bt_guard'       => '1',    // 宝塔资源守护：负载/内存/磁盘超阈值时暂停采集
        'collect_cpu_max'        => '2.0',  // 1 分钟平均负载阈值（Windows 无负载时自动跳过）
        'collect_mem_max'        => '85',   // 内存占用百分比阈值
        'collect_disk_min'       => '200',  // 站点所在磁盘最小剩余空间（MB）
        'collect_alert_webhook'  => '',     // 异常告警 Webhook（POST JSON），留空=仅写日志
        'collect_alert_level'    => 'error',// 触发告警的最低级别：error / warn
        'collect_article_enabled' => '1',   // 文章采集总开关
        'collect_article_limit'  => '400',  // 单轮文章采集总入库上限（按站点全部彩种分配）
        'collect_article_per_lottery' => '60', // 每个彩种单轮目标入库数（与总数上限取小）
        'collect_article_pages'  => '3',    // 每个彩种标签最多拉取的列表页数（每页 100 条候选）
        'collect_article_auto_publish' => '0', // 采集文章是否直接发布（0=草稿 1=发布）
        // 2026-11-20 起：文章采集源改为牛彩资讯（SPA 入口，真实数据走公开 API），weigh=0 第一优先级
        'collect_article_source' => 'https://niucai.cz89.com/news',
    ];

    public const TITLES = [
        'collect_enabled'        => '自动采集总开关',
        'collect_mode'           => '触发模式',
        'collect_interval'       => '自动巡检间隔（秒）',
        'collect_retry_max'      => '异常重试上限',
        'collect_retry_base'     => '重试退避基数（秒）',
        'collect_timeout'        => '数据源超时（秒）',
        'collect_log_keep_days'  => '日志保留天数',
        'collect_lazy_budget'    => '单次前台请求处理上限',
        'collect_source_default' => '默认数据源模板',
        'collect_source_niucai'  => '牛彩数据源（最高优先级）',
        'collect_machine_3d_kaiji'  => '福彩3D开机号数据源（cz89）',
        'collect_machine_3d_trial'  => '福彩3D试机号数据源（cz89）',
        'collect_machine_ssq_kaiji' => '双色球开机号数据源（cz89）',
        'collect_machine_dlt_kaiji' => '大乐透开机号数据源（cz89）',
        'collect_machine_p3_trial'  => '排列三试机号数据源（cz89）',
        'collect_insecure_ssl'   => '跳过 HTTPS 证书校验',
        'collect_gap_enabled'    => '完整性校验与遗漏补采',
        'collect_gap_max'        => '单次补采最大期数',
        'collect_bt_guard'       => '宝塔资源守护',
        'collect_cpu_max'        => 'CPU负载阈值',
        'collect_mem_max'        => '内存占用阈值(%)',
        'collect_disk_min'       => '磁盘最小剩余(MB)',
        'collect_alert_webhook'  => '异常告警Webhook',
        'collect_alert_level'    => '告警最低级别',
        'collect_article_enabled' => '文章采集总开关',
        'collect_article_limit'  => '文章采集单轮总上限',
        'collect_article_per_lottery' => '每彩种单轮采集数',
        'collect_article_pages'  => '每彩种拉取页数',
        'collect_article_auto_publish' => '采集文章直接发布',
        'collect_article_source' => '文章采集源（牛彩资讯·最高优先级）',
    ];

    /** 配置表是否已安装（未执行迁移时调用方应安全降级，不能让前台 500） */
    public static function tableExists(): bool
    {
        return SiteService::tableExists('fd_setting');
    }

    /** 读取全部配置（默认值 + DB 覆盖值） */
    public static function all(): array
    {
        $result = self::DEFAULTS;
        if (!self::tableExists()) {
            return $result;
        }
        try {
            foreach (Db::name('fd_setting')->where('group_code', self::GROUP)
                ->field('name,value')->select()->toArray() as $row) {
                $name = (string)$row['name'];
                if (array_key_exists($name, $result)) {
                    $result[$name] = (string)$row['value'];
                }
            }
        } catch (\Throwable $e) {
            // 表结构未就绪时返回默认值，但必须留痕，避免宝塔环境静默降级难排查
            \think\facade\Log::warning('[fd.collect] 采集配置读取失败：' . $e->getMessage());
        }
        return $result;
    }

    public static function get(string $key): string
    {
        $all = self::all();
        return (string)($all[$key] ?? self::DEFAULTS[$key] ?? '');
    }

    public static function int(string $key): int
    {
        return (int)self::get($key);
    }

    /** 总开关：每次调用直读 DB，配置变更即时生效 */
    public static function enabled(): bool
    {
        if (!self::tableExists()) {
            return false;
        }
        try {
            // 必须限定 group_code：fd_setting 是全站共用表，其它分组的同名键不得影响采集总开关
            $value = Db::name('fd_setting')->where('name', 'collect_enabled')
                ->where('group_code', self::GROUP)->value('value');
            // 未安装任何配置时默认关闭，避免未配置数据源就向外发请求
            return $value !== null && (string)$value === '1';
        } catch (\Throwable $e) {
            \think\facade\Log::warning('[fd.collect] 总开关读取失败：' . $e->getMessage());
            return false;
        }
    }

    public static function lazyEnabled(): bool
    {
        return self::enabled() && self::get('collect_mode') === 'auto';
    }

    /** 完整性校验 + 遗漏补采：必须同时满足总开关与本功能开关 */
    public static function gapEnabled(): bool
    {
        return self::enabled() && self::get('collect_gap_enabled') === '1';
    }

    public static function articleEnabled(): bool
    {
        return self::get('collect_article_enabled') === '1';
    }

    /**
     * 采集文章是否直接发布（2026-11-27 修复：此前该配置只有表单没有消费方）。
     * 直读 DB，与 articleEnabled() 同口径，后台勾选后下一轮采集立即生效。
     */
    public static function articleAutoPublish(): bool
    {
        return self::get('collect_article_auto_publish') === '1';
    }

    public static function cpuMax(): float
    {
        return (float)self::get('collect_cpu_max');
    }

    public static function memMax(): int
    {
        return self::int('collect_mem_max');
    }

    public static function diskMin(): int
    {
        return self::int('collect_disk_min');
    }

    /** 告警是否覆盖某个级别：error 恒告警，warn 需明确配置 */
    public static function alertOn(string $level): bool
    {
        $webhook = self::get('collect_alert_webhook');
        if ($webhook === '') {
            return false;
        }
        return $level === 'error' || self::get('collect_alert_level') === 'warn';
    }

    /** 幂等写入默认配置（不覆盖管理员已改过的值） */
    public static function installDefaults(): int
    {
        if (!self::tableExists()) {
            return 0;
        }
        $now = time();
        $n   = 0;
        foreach (self::DEFAULTS as $name => $value) {
            if (Db::name('fd_setting')->where('name', $name)->where('group_code', self::GROUP)->value('id')) {
                continue;
            }
            Db::name('fd_setting')->insert([
                'name' => $name, 'value' => (string)$value,
                'title' => self::TITLES[$name] ?? $name, 'group_code' => self::GROUP,
                'weigh' => $n * 10, 'status' => 1,
                'create_time' => $now, 'update_time' => $now,
            ]);
            $n++;
        }
        // 回填空值：已存在的 collect_source_default 行若仍为空，则补齐为 3d345.com 默认模板，
        // 使既有安装的自动采集立即拥有可用数据源，无需人工重填。
        $srcRow = Db::name('fd_setting')->where('name', 'collect_source_default')
            ->where('group_code', self::GROUP)->find();
        if ($srcRow && (string)$srcRow['value'] === '') {
            Db::name('fd_setting')->where('id', (int)$srcRow['id'])->update([
                'value'       => self::DEFAULTS['collect_source_default'],
                'update_time' => $now,
            ]);
        }
        // 2026-11-18 新增源配置同样回填，避免存量库升级后两个源仍为空
        foreach (['collect_source_niucai', 'collect_article_source'] as $newKey) {
            $row = Db::name('fd_setting')->where('name', $newKey)
                ->where('group_code', self::GROUP)->find();
            if ($row && (string)$row['value'] === '') {
                Db::name('fd_setting')->where('id', (int)$row['id'])->update([
                    'value'       => self::DEFAULTS[$newKey],
                    'update_time' => $now,
                ]);
            }
        }
        return $n;
    }

    /** 牛彩数据源开关/地址（非空即注入为第一优先级源） */
    public static function niucaiSource(): string
    {
        return trim(self::get('collect_source_niucai'));
    }

    /** 文章采集源地址（非空则由 ArticleCollectService 幂等落库，weigh=0） */
    public static function articleSource(): string
    {
        return trim(self::get('collect_article_source'));
    }

    /** 文章采集单轮总上限 */
    public static function articleLimit(): int
    {
        return max(1, self::int('collect_article_limit'));
    }

    /** 每个彩种单轮目标入库数 */
    public static function articlePerLottery(): int
    {
        return max(1, self::int('collect_article_per_lottery'));
    }

    /** 每个彩种标签最多拉取页数 */
    public static function articlePages(): int
    {
        return max(1, self::int('collect_article_pages'));
    }

    /**
     * 保存配置项（严格白名单 + 类型/范围校验）
     * @throws \InvalidArgumentException
     */
    public static function save(array $items): int
    {
        if (!self::tableExists()) {
            throw new \InvalidArgumentException('配置表未安装，请先执行 php think migrate:run');
        }
        $normalized = [];
        foreach ($items as $name => $value) {
            $name = (string)$name;
            if (!array_key_exists($name, self::DEFAULTS)) {
                throw new \InvalidArgumentException('未知配置项：' . $name);
            }
            if (is_array($value) || is_object($value)) {
                throw new \InvalidArgumentException('配置值只能是标量：' . $name);
            }
            $normalized[$name] = self::normalize($name, (string)$value);
        }

        $now = time();
        $n   = 0;
        foreach ($normalized as $name => $value) {
            $id = Db::name('fd_setting')->where('name', $name)->where('group_code', self::GROUP)->value('id');
            if ($id) {
                Db::name('fd_setting')->where('id', $id)->update([
                    'value' => $value, 'update_time' => $now,
                    'group_code' => self::GROUP, 'title' => self::TITLES[$name] ?? $name,
                ]);
            } else {
                Db::name('fd_setting')->insert([
                    'name' => $name, 'value' => $value, 'title' => self::TITLES[$name] ?? $name,
                    'group_code' => self::GROUP, 'weigh' => 0, 'status' => 1,
                    'create_time' => $now, 'update_time' => $now,
                ]);
            }
            $n++;
        }
        self::flush();
        return $n;
    }

    /** 一键总开关：只改一个键，写入后立刻对所有触发入口生效 */
    public static function toggle(bool $on): bool
    {
        self::save(['collect_enabled' => $on ? '1' : '0']);
        return self::enabled();
    }

    public static function flush(): void
    {
        SiteService::flush();
        SiteCacheService::flush();
    }

    /** 单键校验：白名单之外的值一律拒绝，避免把错误配置写进生产库 */
    private static function normalize(string $name, string $value): string
    {
        $value = trim($value);
        $range = [
            'collect_interval'      => [30, 86400],
            'collect_retry_max'     => [1, 10],
            'collect_retry_base'    => [5, 7200],
            'collect_timeout'       => [1, 30],
            'collect_log_keep_days' => [1, 365],
            'collect_lazy_budget'   => [0, 10],
            'collect_gap_max'       => [1, 200],
            'collect_mem_max'       => [10, 100],
            'collect_disk_min'      => [10, 100000],
            'collect_article_limit' => [1, 5000],
            'collect_article_per_lottery' => [1, 1000],
            'collect_article_pages' => [1, 30],
        ];
        if (isset($range[$name])) {
            if (!ctype_digit($value)) {
                throw new \InvalidArgumentException(self::TITLES[$name] . ' 必须是整数');
            }
            $int = (int)$value;
            [$min, $max] = $range[$name];
            if ($int < $min || $int > $max) {
                throw new \InvalidArgumentException(self::TITLES[$name] . " 需在 {$min}~{$max} 之间");
            }
            return (string)$int;
        }
        if ($name === 'collect_cpu_max') {
            if (!is_numeric($value) || (float)$value < 0.1 || (float)$value > 128) {
                throw new \InvalidArgumentException('CPU 负载阈值需在 0.1~128 之间');
            }
            return (string)(float)$value;
        }
        foreach (['collect_enabled', 'collect_insecure_ssl', 'collect_gap_enabled',
                  'collect_bt_guard', 'collect_article_enabled', 'collect_article_auto_publish'] as $flag) {
            if ($name === $flag) {
                if (!in_array($value, ['0', '1'], true)) {
                    throw new \InvalidArgumentException(self::TITLES[$name] . ' 只能是 0 或 1');
                }
                return $value;
            }
        }
        if ($name === 'collect_mode') {
            if (!in_array($value, ['auto', 'cron'], true)) {
                throw new \InvalidArgumentException('触发模式只能是 auto 或 cron');
            }
            return $value;
        }
        if ($name === 'collect_alert_level') {
            if (!in_array($value, ['error', 'warn'], true)) {
                throw new \InvalidArgumentException('告警最低级别只能是 error 或 warn');
            }
            return $value;
        }
        if ($name === 'collect_alert_webhook') {
            if ($value !== '' && !preg_match('#^https?://#i', $value)) {
                throw new \InvalidArgumentException('告警 Webhook 需为 http(s) 地址');
            }
            if (mb_strlen($value) > 500) {
                throw new \InvalidArgumentException('告警 Webhook 不能超过 500 字符');
            }
            return $value;
        }
        $isMachineUrl = str_starts_with($name, 'collect_machine_');
        if (in_array($name, ['collect_source_default', 'collect_source_niucai', 'collect_article_source'], true) || $isMachineUrl) {
            // 必须真正是 http(s) URL：仅含 {code} 占位符的相对路径会被 urls() 静默过滤掉
            if ($value !== '' && !preg_match('#^https?://#i', $value)) {
                if ($name === 'collect_source_default') {
                    throw new \InvalidArgumentException('默认数据源模板需为 http(s) URL，可包含 {code} 占位符');
                }
                throw new \InvalidArgumentException(self::TITLES[$name] . '需为 http(s) URL');
            }
            if (mb_strlen($value) > 500) {
                throw new \InvalidArgumentException(self::TITLES[$name] . '不能超过 500 字符');
            }
        }
        return $value;
    }
}
