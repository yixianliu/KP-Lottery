<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="tool" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.tool.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="tool" />
            </template>
        </TableHeader>

        <!-- 表格 -->
        <Table />

        <!-- 表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">
import { provide } from 'vue'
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
import { relationFormatter } from '../crud/fdLookups'

defineOptions({
    name: 'fd/tool',
})

const { t } = useI18n()
const meta = fdFeatureMeta.tool

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Tool/'),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.tool.col.lottery_id.v.label'),
                prop: 'lottery_id',
                formatter: relationFormatter('lotteries'),
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 140,
            },
            {
                label: t('fd.tool.col.code.v.label'),
                prop: 'code',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.tool.col.code.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.tool.col.name.v.label'),
                prop: 'name',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.tool.col.name.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.tool.col.group_name.v.label'),
                prop: 'group_name',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.tool.col.group_name.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.tool.col.url.v.label'),
                prop: 'url',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.tool.col.url.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.tool.col.weigh.v.label'),
                prop: 'weigh',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 80,
            },
            {
                label: t('fd.tool.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.tool.col.status.v.0'), '1': t('fd.tool.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('Operate'),
                align: 'center',
                width: '130',
                render: 'buttons',
                buttons: defaultOptButtons(['edit', 'delete']),
                operator: false,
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
</script>

<style scoped lang="scss"></style>
