<template>
    <div class="default-main ba-table-box fd-draw-page">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="draw" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 数据概览：一眼看清记录规模与各彩种最新期号，避免反复切筛选/翻页 -->
        <div class="fd-draw-stats" v-if="stats.total > 0">
            <div class="fd-draw-stat is-primary">
                <span class="fd-draw-stat-label">开奖记录</span>
                <span class="fd-draw-stat-value">{{ stats.total }}</span>
                <span class="fd-draw-stat-sub">累计期数</span>
            </div>
            <div class="fd-draw-stat">
                <span class="fd-draw-stat-label">启用记录</span>
                <span class="fd-draw-stat-value">{{ stats.enabled }}</span>
                <span class="fd-draw-stat-sub">{{ stats.disabled }} 条已停用</span>
            </div>
            <div class="fd-draw-stat">
                <span class="fd-draw-stat-label">在册彩种</span>
                <span class="fd-draw-stat-value">{{ stats.by_lottery.length }}</span>
                <span class="fd-draw-stat-sub">有开奖数据</span>
            </div>
            <div class="fd-draw-stat fd-draw-stat--wide">
                <span class="fd-draw-stat-label">各彩种最新期号</span>
                <div class="fd-draw-stat-lottos">
                    <span v-for="item in stats.by_lottery.slice(0, 6)" :key="item.lottery_id" class="fd-draw-lotto-chip">
                        <b>{{ item.lottery_name }}</b>
                        <em>第 {{ item.latest_issue }} 期</em>
                    </span>
                    <span v-if="!stats.by_lottery.length" class="fd-draw-stat-sub">暂无数据</span>
                </div>
            </div>
        </div>

        <!-- 快捷筛选：彩种 + 今日 + 开机号/试机号，一键收窄数据 -->
        <div class="fd-draw-quick">
            <span class="fd-draw-quick-label">快捷筛选</span>
            <el-radio-group v-model="quickLottery" size="small" @change="applyQuick">
                <el-radio-button value="">全部彩种</el-radio-button>
                <el-radio-button v-for="item in stats.by_lottery" :key="item.lottery_id" :value="item.lottery_id">
                    {{ item.lottery_name }}
                </el-radio-button>
            </el-radio-group>
            <el-divider direction="vertical" />
            <el-checkbox v-model="quickToday" size="small" @change="applyQuick">仅今日</el-checkbox>
            <el-checkbox v-model="quickKaiji" size="small" @change="applyQuick">有开机号</el-checkbox>
            <el-checkbox v-model="quickTrial" size="small" @change="applyQuick">有试机号</el-checkbox>
            <el-button link size="small" :disabled="!hasQuick" @click="clearQuick">清除筛选</el-button>
        </div>

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.draw.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="draw" />
            </template>
        </TableHeader>

        <!-- 表格 -->
        <Table />

        <!-- 表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">
import { computed, onMounted, provide, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import baTableClass from '/@/utils/baTable'
import { baTableApi } from '/@/api/common'
import { defaultOptButtons } from '/@/components/table'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import PopupForm from './popupForm.vue'
import FdCrudAddons from '../crud/FdCrudAddons.vue'
import FdActionBar from '../crud/FdActionBar.vue'
import { fdFeatureMeta } from '../crud/fdFeatures'
import createAxios from '/@/utils/axios'

defineOptions({
    name: 'fd/draw',
})

const { t } = useI18n()
const meta = fdFeatureMeta.draw

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Draw/'),
    {
        filter: {
            limit: 50,
            order: 'issue desc',
        },
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.draw.col.lottery_id.v.label'),
                prop: 'lottery_id',
                formatter: (row: any) => row?.lottery_name || `ID ${row?.lottery_id ?? ''}`,
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 130,
            },
            {
                label: t('fd.draw.col.issue.v.label'),
                prop: 'issue',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.draw.col.issue.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 118,
                className: 'fd-draw-issue-cell',
            },
            {
                label: t('fd.draw.col.numbers.v.label'),
                prop: 'numbers',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.draw.col.numbers.v.operatorPlaceholder'),
                sortable: 'custom',
                render: 'fdDrawBalls',
                minWidth: 320,
            },
            {
                label: t('fd.draw.col.kaiji.v.label'),
                prop: 'kaiji',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.draw.col.kaiji.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 110,
                className: 'fd-draw-kaiji-cell',
            },
            {
                label: t('fd.draw.col.trial.v.label'),
                prop: 'trial',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.draw.col.trial.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 100,
            },
            {
                label: t('fd.draw.col.prize.v.label'),
                prop: 'prize',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.draw.col.prize.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 110,
            },
            {
                label: t('fd.draw.col.sum_value.v.label'),
                prop: 'sum_value',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 88,
            },
            {
                label: t('fd.draw.col.span_value.v.label'),
                prop: 'span_value',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 88,
            },
            {
                label: t('fd.draw.col.draw_date.v.label'),
                prop: 'draw_date',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.draw.col.draw_date.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 122,
            },
            {
                label: t('fd.draw.col.weekday.v.label'),
                prop: 'weekday',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.draw.col.weekday.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 76,
            },
            {
                label: t('fd.draw.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 88,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.draw.col.status.v.0'), '1': t('fd.draw.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('Operate'),
                align: 'center',
                width: 130,
                render: 'buttons',
                buttons: defaultOptButtons(['edit', 'delete']),
                operator: false,
                fixed: 'right',
            },
        ],
        dblClickNotEditColumn: [undefined, 'status'],
    },
    {
        defaultItems: {
            status: 1,
            sum_value: 0,
            span_value: 0,
            weigh: 0,
        },
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)

/** 概览数据：一次聚合接口，与 t('fd.draw.col.*') 共用后端统计口径 */
const stats = reactive<any>({ total: 0, enabled: 0, disabled: 0, by_lottery: [], latest: {} })
const loadStats = async () => {
    try {
        const res: any = await createAxios({ url: '/admin/fd.Draw/stats', method: 'get' })
        Object.assign(stats, res?.data || {})
    } catch {
        /* 概览失败不影响列表 */
    }
}

/** 快捷筛选走 baTable 的公共搜索通道，与列头筛选/快捷搜索可叠加 */
const quickLottery = ref<any>('')
const quickToday = ref(false)
const quickKaiji = ref(false)
const quickTrial = ref(false)
const hasQuick = computed(() => quickLottery.value !== '' || quickToday.value || quickKaiji.value || quickTrial.value)

const today = () => {
    const d = new Date()
    const p = (n: number) => String(n).padStart(2, '0')
    return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`
}

const applyQuick = () => {
    const search: any[] = []
    if (quickLottery.value !== '') {
        search.push({ field: 'lottery_id', val: quickLottery.value, operator: '=', render: '' })
    }
    if (quickToday.value) {
        search.push({ field: 'draw_date', val: today(), operator: 'LIKE', render: '' })
    }
    if (quickKaiji.value) {
        search.push({ field: 'kaiji', val: '_', operator: 'LIKE', render: '' })
    }
    if (quickTrial.value) {
        search.push({ field: 'trial', val: '_', operator: 'LIKE', render: '' })
    }
    // 先移除旧的快捷条件（按 field 精确覆盖），再合并用户自列的公共搜索
    baTable.setFilterSearchData(search, 'merge')
    baTable.table.filter!.page = 1
    baTable.getData()
}

const clearQuick = () => {
    quickLottery.value = ''
    quickToday.value = false
    quickKaiji.value = false
    quickTrial.value = false
    const keep = (baTable.table.filter?.search || []).filter(
        (s: any) => !['lottery_id', 'draw_date', 'kaiji', 'trial'].includes(s.field)
    )
    baTable.setFilterSearchData(keep, 'cover')
    baTable.table.filter!.page = 1
    baTable.getData()
}

onMounted(loadStats)
</script>

<style scoped lang="scss">
.fd-draw-page {
    --fd-draw-accent: var(--el-color-primary);
    --fd-draw-line: var(--el-border-color-lighter);
}

.fd-draw-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(120px, 1fr)) minmax(280px, 2fr);
    gap: 12px;
    margin: 4px 0 12px;
}
.fd-draw-stat {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-height: 84px;
    padding: 14px 16px;
    border: 1px solid var(--fd-draw-line);
    border-radius: 10px;
    background: var(--el-bg-color-overlay);
    transition: box-shadow 0.2s ease, transform 0.2s ease;

    &:hover {
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
        transform: translateY(-1px);
    }

    &.is-primary {
        border-color: color-mix(in srgb, var(--fd-draw-accent) 35%, transparent);
        background: linear-gradient(135deg, color-mix(in srgb, var(--fd-draw-accent) 10%, #fff), var(--el-bg-color-overlay));
    }

    &--wide { justify-content: center; }
}
.fd-draw-stat-label { color: var(--el-text-color-secondary); font-size: 12px; }
.fd-draw-stat-value {
    color: var(--el-text-color-primary);
    font-size: 26px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    line-height: 1.1;
}
.is-primary .fd-draw-stat-value { color: var(--fd-draw-accent); }
.fd-draw-stat-sub { color: var(--el-text-color-placeholder); font-size: 11px; }
.fd-draw-stat-lottos { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; }
.fd-draw-lotto-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 9px;
    border-radius: 999px;
    background: var(--el-fill-color-light);
    font-size: 11px;

    b { color: var(--el-text-color-regular); font-weight: 600; }
    em { color: var(--el-text-color-secondary); font-style: normal; font-variant-numeric: tabular-nums; }
}

.fd-draw-quick {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 12px;
    margin-bottom: 12px;
    padding: 10px 14px;
    border: 1px solid var(--fd-draw-line);
    border-radius: 8px;
    background: var(--el-bg-color-overlay);
}
.fd-draw-quick-label { color: var(--el-text-color-secondary); font-size: 12px; font-weight: 600; }

:deep(.fd-draw-issue-cell .cell) {
    color: var(--el-text-color-primary);
    font-weight: 600;
    font-variant-numeric: tabular-nums;
}
:deep(.fd-draw-kaiji-cell .cell) {
    color: var(--fd-draw-accent);
    font-weight: 700;
    font-variant-numeric: tabular-nums;
}

@media (max-width: 1200px) {
    .fd-draw-stats { grid-template-columns: repeat(2, minmax(120px, 1fr)); }
    .fd-draw-stat--wide { grid-column: 1 / -1; }
}
@media (max-width: 768px) {
    .fd-draw-stats { grid-template-columns: 1fr 1fr; }
    .fd-draw-quick { gap: 6px; }
}
</style>
