<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="searchlog" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单（只读日志：仅刷新、删除、搜索） -->
        <TableHeader
            :buttons="['refresh', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.searchlog.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="searchlog" />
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
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import PopupForm from './popupForm.vue'
import FdCrudAddons from '../crud/FdCrudAddons.vue'
import FdActionBar from '../crud/FdActionBar.vue'
import { fdFeatureMeta } from '../crud/fdFeatures'

defineOptions({
    name: 'fd/searchlog',
})

const { t } = useI18n()
const meta = fdFeatureMeta.searchlog

const baTable = new baTableClass(
    new baTableApi('/admin/fd.SearchLog/'),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.searchlog.col.id.v.label'),
                prop: 'id',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 70,
            },
            {
                label: t('fd.searchlog.col.keyword.v.label'),
                prop: 'keyword',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.searchlog.col.keyword.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 180,
            },
            {
                label: t('fd.searchlog.col.result_count.v.label'),
                prop: 'result_count',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 90,
            },
            {
                label: t('fd.searchlog.col.ip.v.label'),
                prop: 'ip',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.searchlog.col.ip.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 130,
            },
            {
                label: t('fd.searchlog.col.user_agent.v.label'),
                prop: 'user_agent',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.searchlog.col.user_agent.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 220,
            },
            {
                label: t('fd.searchlog.col.create_time.v.label'),
                prop: 'create_time',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160,
                showOverflowTooltip: true,
            },
        ],
        dblClickNotEditColumn: [undefined, 'status'],
    },
    {
        defaultItems: {},
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)
</script>

<style scoped lang="scss"></style>
