<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="seosubmit" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <TableHeader
            :buttons="['refresh', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.seosubmit.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="seosubmit" />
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

defineOptions({ name: 'fd/seosubmit' })

const { t } = useI18n()
const meta = fdFeatureMeta.seosubmit

const baTable = new baTableClass(
    new baTableApi('/admin/fd.SeoSubmit/'),
    {
        column: [
            { type: 'selection', align: 'center', operator: false },
            { label: t('fd.seosubmit.col.id.v.label'), prop: 'id', align: 'center', operator: '=', width: 70 },
            { label: t('fd.seosubmit.col.engine.v.label'), prop: 'engine', align: 'center', operator: 'LIKE', width: 100 },
            { label: t('fd.seosubmit.col.engine_name.v.label'), prop: 'engine_name', align: 'center', operator: 'LIKE', width: 190 },
            {
                label: t('fd.seosubmit.col.submit_type.v.label'), prop: 'submit_type', align: 'center', operator: '=',
                render: 'tag', width: 110,
                replaceValue: { sitemap: '站点地图', url: '网址清单' },
                custom: { sitemap: 'primary', url: 'success' },
            },
            { label: t('fd.seosubmit.col.url_count.v.label'), prop: 'url_count', align: 'center', operator: '=', width: 100 },
            { label: t('fd.seosubmit.col.result.v.label'), prop: 'result', align: 'center', operator: 'LIKE', minWidth: 260, showOverflowTooltip: true },
            {
                label: t('fd.seosubmit.col.status.v.label'), prop: 'status', align: 'center', operator: '=',
                render: 'tag', width: 100,
                replaceValue: { '0': '待提交', '1': '已提交', '2': '失败' },
                custom: { '0': 'warning', '1': 'success', '2': 'danger' },
            },
            { label: t('fd.seosubmit.col.operator.v.label'), prop: 'operator', align: 'center', operator: 'LIKE', width: 120 },
            { label: t('fd.seosubmit.col.create_time.v.label'), prop: 'create_time', align: 'center', render: 'datetime', operator: 'RANGE', sortable: 'custom', width: 160 },
            { label: t('Operate'), align: 'center', width: '130', render: 'buttons', buttons: defaultOptButtons(['edit', 'delete']), operator: false },
        ],
        dblClickNotEditColumn: [undefined, 'status'],
    },
    {
        defaultItems: { engine: '', engine_name: '', submit_type: 'url', url_count: 0, result: '', status: 0, operator: '' },
        labelWidth: 130,
    }
)

baTable.mount()
baTable.getData()
provide('baTable', baTable)
</script>

<style scoped lang="scss"></style>
