<?php
declare(strict_types=1);

namespace app\admin\service\fd;

use app\admin\validate\fd\Draw as DrawValidate;
use think\facade\Db;

/**
 * 开奖记录业务服务（2026-11-19）
 *
 * 把「号码串 → 和值 / 跨度 / 星期」这一组派生逻辑收口到唯一出口：
 *  - 后台手工录入表单实时预览（fd.Draw/derive）
 *  - 后台保存时的验证器前置校验
 *  - 自动采集入库（CollectService::upsertDraw）
 * 三处共用同一口径，避免运营手填与机器采集算出不一致的派生字段。
 */
class DrawService
{
    /** 期号最多包含的号码个数，超出视为脏数据 */
    public const MAX_DIGITS = 30;

    private const WEEKDAYS = ['日', '一', '二', '三', '四', '五', '六'];

    /** 乐透彩主区球数：和值 / 极距只计主区，蓝球 / 后区不参与（与走势图口径一致） */
    private const LOTTERY_MAIN = ['ssq' => 6, 'dlt' => 5, 'qlc' => 7, 'kl8' => 20];

    /** 号码串转整数数组：兼容英文/中文逗号、空格、顿号、分号 */
    public static function normalizeNumbers(string|array $numbers): array
    {
        $parts = is_array($numbers)
            ? $numbers
            : preg_split('/[\s,，、;；]+/u', trim($numbers), -1, PREG_SPLIT_NO_EMPTY);
        $digits = [];
        foreach ((array)$parts as $part) {
            $part = trim((string)$part);
            if ($part === '' || !preg_match('/^\d{1,3}$/', $part)) {
                continue;
            }
            $digit = (int)$part;
            if ($digit > 999) {
                continue;
            }
            $digits[] = $digit;
        }
        return array_values($digits);
    }

    /** 合法号码串：至少 1 个、最多 MAX_DIGITS 个 0~999 的整数 */
    public static function validateNumbers(string $numbers): bool
    {
        $numbers = trim($numbers);
        if ($numbers === '' || !preg_match('/^[\d\s,，、;；]+$/u', $numbers)) {
            return false;
        }
        $digits = self::normalizeNumbers($numbers);
        return $digits !== [] && count($digits) <= self::MAX_DIGITS;
    }

    /**
     * 由号码与开奖日期推导派生字段。
     *
     * $lotteryCode 用于区分乐透彩主区 / 附加区：双色球 6 红 + 1 蓝、大乐透 5 + 2，
     * 和值与极距只取主区；3D / 排列三 / 排列五 / 七星彩每一位都属主区，维持全量口径。
     *
     * @return array{numbers:string,sum_value:int,span_value:int,weekday:string}
     */
    public static function derive(string $numbers = '', string $drawDate = '', string $lotteryCode = ''): array
    {
        $digits = self::normalizeNumbers($numbers);
        $main = $lotteryCode !== ''
            ? array_slice($digits, 0, (int)(self::LOTTERY_MAIN[$lotteryCode] ?? count($digits)))
            : $digits;
        return [
            'numbers'    => implode(',', $digits),
            'sum_value'  => $main ? array_sum($main) : 0,
            'span_value' => $main ? max($main) - min($main) : 0,
            'weekday'    => self::weekdayOf($drawDate),
        ];
    }

    /** 日期字符串 → 中文星期；格式不合法时返回空串，交给验证器拦截 */
    public static function weekdayOf(string $date): string
    {
        $date = trim($date);
        if ($date === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return '';
        }
        $timestamp = strtotime($date);
        return $timestamp === false ? '' : self::WEEKDAYS[(int)date('w', $timestamp)];
    }

    /** 号码串的规整展示（列表彩球渲染用），非法字符直接忽略 */
    public static function balls(string $numbers): array
    {
        return self::normalizeNumbers($numbers);
    }

    /**
     * 列表行装饰：把 lottery_id 解析成 lottery_name，前端直接显示彩种名称。
     *
     * 一次聚合查询补齐当前页全部行，避免逐行查库；ID 先经 Draw 验证器净化，
     * 兼容模型对象与普通数组行（与 Article 控制器的同口径做法一致）。
     *
     * @param array|\think\model\Collection $items
     */
    public static function injectLotteryNames(&$items): void
    {
        if (empty($items)) {
            return;
        }

        $ids = [];
        foreach ($items as $item) {
            $ids[] = is_object($item) ? ($item->lottery_id ?? 0) : ($item['lottery_id'] ?? 0);
        }
        $ids = (new DrawValidate())->validLotteryIds($ids);
        $names = $ids ? Db::name('fd_lottery')->whereIn('id', $ids)->column('name', 'id') : [];

        foreach ($items as &$item) {
            $id = (int)(is_object($item) ? ($item->lottery_id ?? 0) : ($item['lottery_id'] ?? 0));
            $name = (string)($names[$id] ?? '');
            if (is_object($item)) {
                $item->lottery_name = $name;
            } else {
                $item['lottery_name'] = $name;
            }
        }
        unset($item);
    }
}
