<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="expert" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.expert.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="expert" />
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
    name: 'fd/expert',
})

const { t } = useI18n()
const meta = fdFeatureMeta.expert

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Expert/'),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.expert.col.id.v.label'),
                prop: 'id',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 70,
            },
            {
                label: t('fd.expert.col.member_id.v.label'),
                prop: 'member_id',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 90,
            },
            {
                label: t('fd.expert.col.realname.v.label'),
                prop: 'realname',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.expert.col.realname.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 120,
            },
            {
                label: t('fd.expert.col.mobile.v.label'),
                prop: 'mobile',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.expert.col.mobile.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 130,
            },
            {
                label: t('fd.expert.col.email.v.label'),
                prop: 'email',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.expert.col.email.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 160,
            },
            {
                label: t('fd.expert.col.qq.v.label'),
                prop: 'qq',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.expert.col.qq.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 110,
            },
            {
                label: t('fd.expert.col.audit_status.v.label'),
                prop: 'audit_status',
                align: 'center',
                width: 100,
                render: 'tag',
                operator: '=',
                replaceValue: {
                    '0': t('fd.expert.col.audit_status.v.0'),
                    '1': t('fd.expert.col.audit_status.v.1'),
                    '2': t('fd.expert.col.audit_status.v.2'),
                },
                custom: { '0': 'warning', '1': 'success', '2': 'danger' },
            },
            {
                label: t('fd.expert.col.remark.v.label'),
                prop: 'remark',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.expert.col.remark.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 160,
            },
            {
                label: t('fd.expert.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.expert.col.status.v.0'), '1': t('fd.expert.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('fd.expert.col.create_time.v.label'),
                prop: 'create_time',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160,
                showOverflowTooltip: true,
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
            audit_status: 0,
            member_id: 0,
            category_id: 0,
        },
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)
</script>

<style scoped lang="scss"></style>
