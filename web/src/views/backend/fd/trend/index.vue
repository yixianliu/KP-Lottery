<template>
    <div class="default-main ba-table-box fd-trend-page">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="trend" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 入口概览：全量统计，点彩种胶囊即可把下方列表收窄到该彩种 -->
        <div class="fd-trend-stats" v-if="stats.total">
            <div class="fd-trend-stat is-primary">
                <span class="fd-trend-stat-label">{{ t('fd.trend.stats.total') }}</span>
                <span class="fd-trend-stat-value">{{ stats.total }}</span>
                <span class="fd-trend-stat-sub">{{ t('fd.trend.stats.totalHint') }}</span>
            </div>
            <div class="fd-trend-stat">
                <span class="fd-trend-stat-label">{{ t('fd.trend.stats.enabled') }}</span>
                <span class="fd-trend-stat-value">{{ stats.enabled }}</span>
                <span class="fd-trend-stat-sub">{{ stats.disabled }} {{ t('fd.trend.stats.disabled') }}</span>
            </div>
            <div class="fd-trend-stat">
                <span class="fd-trend-stat-label">{{ t('fd.trend.stats.groups') }}</span>
                <span class="fd-trend-stat-value">{{ stats.groups }}</span>
                <span class="fd-trend-stat-sub">{{ t('fd.trend.stats.groupsHint') }}</span>
            </div>
            <div class="fd-trend-stat fd-trend-stat--wide">
                <span class="fd-trend-stat-label">{{ t('fd.trend.stats.byLottery') }}</span>
                <div class="fd-trend-stat-chips">
                    <button
                        v-for="item in stats.by_lottery"
                        :key="item.lottery_id"
                        type="button"
                        class="fd-trend-lotto-chip"
                        :class="{ 'is-on': quickLottery === item.lottery_id }"
                        :title="`${item.enabled} / ${item.total}`"
                        @click="toggleLottery(item.lottery_id)"
                    >
                        <b>{{ item.lottery_name }}</b
                        ><em>{{ item.total }}</em>
                    </button>
                    <span v-if="!stats.by_lottery.length" class="fd-trend-stat-sub">{{ t('fd.trend.stats.none') }}</span>
                </div>
            </div>
        </div>

        <!-- 快捷筛选：与表头筛选可叠加；分组下拉直接来自后台真实分组 -->
        <div class="fd-trend-quick" v-if="stats.total">
            <span class="fd-trend-quick-label">{{ t('fd.trend.stats.quick') }}</span>
            <el-radio-group v-model="quickLottery" size="small" @change="applyQuick">
                <el-radio-button value="">{{ t('fd.trend.stats.allLotteries') }}</el-radio-button>
                <el-radio-button v-for="item in stats.by_lottery" :key="item.lottery_id" :value="item.lottery_id">
                    {{ item.lottery_name }}
                </el-radio-button>
            </el-radio-group>
            <el-divider direction="vertical" />
            <el-select
                v-model="quickGroup"
                clearable
                filterable
                size="small"
                class="fd-trend-quick-group"
                :placeholder="t('fd.trend.stats.groupPlaceholder')"
                @change="applyQuick"
            >
                <el-option v-for="g in stats.by_group" :key="g.group_name" :label="`${g.group_name} (${g.total})`" :value="g.group_name" />
            </el-select>
            <el-button link size="small" :disabled="!hasQuick" @click="clearQuick">{{ t('fd.trend.stats.clear') }}</el-button>
        </div>

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.trend.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="trend" />
            </template>
        </TableHeader>

        <!-- 表格 -->
        <Table>
            <template #trendUrl>
                <el-table-column
                    prop="url"
                    align="center"
                    sortable="custom"
                    :show-overflow-tooltip="true"
                    :label="t('fd.trend.col.url.v.label')"
                    :width="210"
                >
                    <template #default="scope">
                        <a :href="scope.row.url" target="_blank" rel="noopener noreferrer" class="fd-trend-url">
                            {{ scope.row.url }}
                        </a>
                    </template>
                </el-table-column>
            </template>
        </Table>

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
import { fdApi } from '../crud/fdApi'

defineOptions({
    name: 'fd/trend',
})

const { t } = useI18n()
const meta = fdFeatureMeta.trend

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Trend/'),
    {
        filter: {
            limit: 50,
        },
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.trend.col.lottery_id.v.label'),
                prop: 'lottery_id',
                formatter: (row: any) => row?.lottery_name || `ID ${row?.lottery_id ?? ''}`,
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 140,
            },
            {
                label: t('fd.trend.col.code.v.label'),
                prop: 'code',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.trend.col.code.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 140,
            },
            {
                label: t('fd.trend.col.name.v.label'),
                prop: 'name',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.trend.col.name.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 150,
            },
            {
                label: t('fd.trend.col.group_name.v.label'),
                prop: 'group_name',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.trend.col.group_name.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.trend.col.url.v.label'),
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.trend.col.url.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                render: 'slot',
                slotName: 'trendUrl',
                width: 210,
            },
            {
                label: t('fd.trend.col.weigh.v.label'),
                prop: 'weigh',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 80,
            },
            {
                label: t('fd.trend.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.trend.col.status.v.0'), '1': t('fd.trend.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('Operate'),
                align: 'center',
                width: '200',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['edit', 'delete']),
                    {
                        render: 'tipButton',
                        name: 'preview',
                        title: t('fd.trend.preview'),
                        text: t('fd.trend.preview'),
                        type: 'primary',
                        icon: 'fa fa-external-link',
                        click: (row) => {
                            if (row.url) {
                                window.open(row.url, '_blank')
                            }
                        },
                    },
                ],
                operator: false,
                fixed: 'right',
            },
        ],
        dblClickNotEditColumn: [undefined, 'status'],
    },
    {
        defaultItems: {
            status: 1,
            lottery_id: 0,
            weigh: 0,
        },
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)

/** 入口概览：一次聚合接口，不受分页与当前筛选影响 */
const stats = reactive<any>({ total: 0, enabled: 0, disabled: 0, groups: 0, by_lottery: [], by_group: [] })
const loadStats = async () => {
    try {
        Object.assign(stats, (await fdApi.trendStats()) || {})
    } catch {
        /* 概览失败不影响列表 */
    }
}

const quickLottery = ref<any>('')
const quickGroup = ref('')
const hasQuick = computed(() => quickLottery.value !== '' || quickGroup.value !== '')
const quickFields = ['lottery_id', 'group_name']

const applyQuick = () => {
    const search: any[] = []
    if (quickLottery.value !== '') {
        search.push({ field: 'lottery_id', val: quickLottery.value, operator: '=', render: '' })
    }
    if (quickGroup.value !== '') {
        search.push({ field: 'group_name', val: quickGroup.value, operator: 'LIKE', render: '' })
    }
    baTable.setFilterSearchData(search, 'merge')
    if (baTable.table.filter) baTable.table.filter.page = 1
    baTable.getData()
}

const toggleLottery = (id: any) => {
    quickLottery.value = quickLottery.value === id ? '' : id
    applyQuick()
}

const clearQuick = () => {
    quickLottery.value = ''
    quickGroup.value = ''
    const keep = (baTable.table.filter?.search || []).filter((s: any) => !quickFields.includes(s.field))
    baTable.setFilterSearchData(keep, 'cover')
    if (baTable.table.filter) baTable.table.filter.page = 1
    baTable.getData()
}

onMounted(loadStats)
</script>

<style scoped lang="scss">
.fd-trend-page {
    --fd-trend-accent: var(--el-color-primary);
    --fd-trend-line: var(--el-border-color-lighter);
}

.fd-trend-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(120px, 1fr)) minmax(260px, 2fr);
    gap: 12px;
    margin: 4px 0 12px;
}
.fd-trend-stat {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-height: 84px;
    padding: 14px 16px;
    border: 1px solid var(--fd-trend-line);
    border-radius: 10px;
    background: var(--el-bg-color-overlay);
    transition:
        box-shadow 0.2s ease,
        transform 0.2s ease;

    &:hover {
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
        transform: translateY(-1px);
    }
    &.is-primary {
        border-color: color-mix(in srgb, var(--fd-trend-accent) 35%, transparent);
        background: linear-gradient(135deg, color-mix(in srgb, var(--fd-trend-accent) 10%, #fff), var(--el-bg-color-overlay));
    }
    &--wide {
        justify-content: center;
    }
}
.fd-trend-stat-label {
    color: var(--el-text-color-secondary);
    font-size: 12px;
}
.fd-trend-stat-value {
    color: var(--el-text-color-primary);
    font-size: 26px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    line-height: 1.1;
}
.is-primary .fd-trend-stat-value {
    color: var(--fd-trend-accent);
}
.fd-trend-stat-sub {
    color: var(--el-text-color-placeholder);
    font-size: 11px;
}
.fd-trend-stat-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
}
.fd-trend-lotto-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 9px;
    border: 1px solid transparent;
    border-radius: 999px;
    background: var(--el-fill-color-light);
    color: var(--el-text-color-regular);
    font-size: 11px;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background 0.15s ease;

    b {
        font-weight: 600;
    }
    em {
        font-style: normal;
        font-variant-numeric: tabular-nums;
        color: var(--el-text-color-secondary);
    }
    &:hover {
        border-color: var(--fd-trend-accent);
    }
    &.is-on {
        border-color: var(--fd-trend-accent);
        background: color-mix(in srgb, var(--fd-trend-accent) 12%, transparent);
        color: var(--fd-trend-accent);
    }
}

.fd-trend-quick {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px 12px;
    margin-bottom: 12px;
    padding: 10px 14px;
    border: 1px solid var(--fd-trend-line);
    border-radius: 8px;
    background: var(--el-bg-color-overlay);
}
.fd-trend-quick-label {
    color: var(--el-text-color-secondary);
    font-size: 12px;
    font-weight: 600;
}
.fd-trend-quick-group {
    width: 190px;
}

.fd-trend-url {
    color: var(--el-color-primary, #409eff);
    text-decoration: underline;
    cursor: pointer;
    &:hover {
        opacity: 0.85;
        text-decoration: none;
    }
}

@media (max-width: 1200px) {
    .fd-trend-stats {
        grid-template-columns: repeat(2, minmax(120px, 1fr));
    }
    .fd-trend-stat--wide {
        grid-column: 1 / -1;
    }
}
@media (max-width: 768px) {
    .fd-trend-stats {
        grid-template-columns: 1fr 1fr;
    }
    .fd-trend-quick-group {
        width: 100%;
    }
    .fd-trend-quick :deep(.el-divider) {
        display: none;
    }
}
</style>
