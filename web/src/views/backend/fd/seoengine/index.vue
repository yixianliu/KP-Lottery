<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="seoengine" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.seoengine.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="seoengine" />
            </template>
        </TableHeader>

        <Table />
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

defineOptions({ name: 'fd/seoengine' })

const { t } = useI18n()
const meta = fdFeatureMeta.seoengine

const baTable = new baTableClass(
    new baTableApi('/admin/fd.SeoEngine/'),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            { label: t('fd.seoengine.col.id.v.label'), prop: 'id', align: 'center', operator: '=', sortable: 'custom', width: 70 },
            { label: t('fd.seoengine.col.engine.v.label'), prop: 'engine', align: 'center', operator: 'LIKE', sortable: 'custom', width: 100 },
            { label: t('fd.seoengine.col.name.v.label'), prop: 'name', align: 'center', operator: 'LIKE', sortable: 'custom', width: 190, showOverflowTooltip: true },
            {
                label: t('fd.seoengine.col.verify_type.v.label'), prop: 'verify_type', align: 'center', operator: '=',
                render: 'tag', width: 110,
                replaceValue: { meta: 'Meta', file: '文件', none: '无需' },
                custom: { meta: 'primary', file: 'success', none: 'info' },
            },
            { label: t('fd.seoengine.col.verify_content.v.label'), prop: 'verify_content', align: 'center', operator: 'LIKE', minWidth: 220, showOverflowTooltip: true },
            {
                label: t('fd.seoengine.col.filing_required.v.label'), prop: 'filing_required', align: 'center', operator: '=',
                render: 'tag', width: 110,
                replaceValue: { '0': '无需备案', '1': '需要备案' },
                custom: { '0': 'success', '1': 'warning' },
            },
            {
                label: t('fd.seoengine.col.enabled.v.label'), prop: 'enabled', align: 'center', operator: '=',
                render: 'tag', width: 100,
                replaceValue: { '0': '未启用', '1': '已启用' },
                custom: { '0': 'info', '1': 'success' },
            },
            { label: t('fd.seoengine.col.weigh.v.label'), prop: 'weigh', align: 'center', operator: '=', sortable: 'custom', width: 80 },
            {
                label: t('fd.seoengine.col.status.v.label'), prop: 'status', align: 'center', operator: '=',
                render: 'tag', width: 90,
                replaceValue: { '0': '禁用', '1': '启用' },
                custom: { '0': 'danger', '1': 'success' },
            },
            { label: t('fd.seoengine.col.create_time.v.label'), prop: 'create_time', align: 'center', render: 'datetime', operator: 'RANGE', sortable: 'custom', width: 160 },
            { label: t('Operate'), align: 'center', width: '130', render: 'buttons', buttons: defaultOptButtons(['edit', 'delete']), operator: false },
        ],
        dblClickNotEditColumn: [undefined, 'status', 'enabled'],
    },
    {
        defaultItems: {
            engine: '', name: '', site_url: '', verify_type: 'meta', verify_content: '',
            verify_file: '', filing_required: 0, enabled: 1, weigh: 0, status: 1, remark: '',
        },
        labelWidth: 140,
    }
)

baTable.mount()
baTable.getData()
provide('baTable', baTable)
</script>

<style scoped lang="scss"></style>
