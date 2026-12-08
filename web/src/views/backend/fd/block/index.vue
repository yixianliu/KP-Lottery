<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="block" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.block.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="block" />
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

defineOptions({
    name: 'fd/block',
})

const { t } = useI18n()
const meta = fdFeatureMeta.block

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Block/'),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.block.col.code.v.label'),
                prop: 'code',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.block.col.code.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.block.col.title.v.label'),
                prop: 'title',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.block.col.title.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.block.col.data_source.v.label'),
                prop: 'data_source',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.block.col.data_source.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 110,
            },
            {
                label: t('fd.block.col.lottery_code.v.label'),
                prop: 'lottery_code',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.block.col.lottery_code.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 100,
            },
            {
                label: t('fd.block.col.category_code.v.label'),
                prop: 'category_code',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.block.col.category_code.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 120,
            },
            {
                label: t('fd.block.col.limit_num.v.label'),
                prop: 'limit_num',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 90,
            },
            {
                label: t('fd.block.col.weigh.v.label'),
                prop: 'weigh',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 80,
            },
            {
                label: t('fd.block.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.block.col.status.v.0'), '1': t('fd.block.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('Operate'),
                align: 'center',
                width: '130',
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
            data_source: 'today',
            limit_num: 8,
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
