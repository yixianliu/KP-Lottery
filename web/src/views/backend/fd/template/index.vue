<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="template" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.template.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="template" />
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
    name: 'fd/template',
})

const { t } = useI18n()
const meta = fdFeatureMeta.template

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Template/'),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.template.col.id.v.label'),
                prop: 'id',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 70,
            },
            {
                label: t('fd.template.col.name.v.label'),
                prop: 'name',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.template.col.name.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 170,
            },
            {
                label: t('fd.template.col.code.v.label'),
                prop: 'code',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.template.col.code.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 150,
            },
            {
                label: t('fd.template.col.scene.v.label'),
                prop: 'scene',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.template.col.scene.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 130,
            },
            {
                label: t('fd.template.col.target.v.label'),
                prop: 'target',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.template.col.target.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 150,
            },
            {
                label: t('fd.template.col.theme.v.label'),
                prop: 'theme',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.template.col.theme.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 130,
            },
            {
                label: t('fd.template.col.density.v.label'),
                prop: 'density',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.template.col.density.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 110,
            },
            {
                label: t('fd.template.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.template.col.status.v.0'), '1': t('fd.template.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('fd.template.col.weigh.v.label'),
                prop: 'weigh',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 80,
            },
            {
                label: t('fd.template.col.create_time.v.label'),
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
            name: '',
            code: '',
            scene: 'global',
            target: '',
            theme: 'classic',
            density: 'comfortable',
            show_index_nav: 1,
            show_footer_links: 1,
            extra_class: '',
            remark: '',
            weigh: 0,
            status: 1,
        },
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)
</script>

<style scoped lang="scss"></style>
