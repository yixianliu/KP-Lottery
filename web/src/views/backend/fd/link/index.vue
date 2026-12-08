<template>
    <div class="default-main ba-table-box">
        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('Quick search placeholder', { fields: t('fd.link.title') })"
        >
            <template #refreshAppend>
                <el-dropdown v-if="auth('batch')" class="table-header-operate btns-ml-12" @command="onBatchCommand">
                    <el-button v-blur type="primary" plain :disabled="!selection.length">
                        <Icon name="fa fa-tasks" />
                        <span class="table-header-operate-text">{{ t('fd.link.Batch operation') }}</span>
                        <el-icon class="el-icon--right"><ArrowDown /></el-icon>
                    </el-button>
                    <template #dropdown>
                        <el-dropdown-menu>
                            <el-dropdown-item command="enable">{{ t('fd.link.Batch enable') }}</el-dropdown-item>
                            <el-dropdown-item command="disable">{{ t('fd.link.Batch disable') }}</el-dropdown-item>
                        </el-dropdown-menu>
                    </template>
                </el-dropdown>
            </template>
        </TableHeader>

        <!-- 表格 -->
        <Table ref="tableRef" />

        <!-- 编辑和新增表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">

import { computed, onMounted, provide, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { ArrowDown } from '@element-plus/icons-vue'
import { ElMessage } from 'element-plus'
import { auth } from '/@/utils/common'
import { baTableApi } from '/@/api/common'
import { defaultOptButtons } from '/@/components/table'
import TableHeader from '/@/components/table/header/index.vue'
import Table from '/@/components/table/index.vue'
import baTableClass from '/@/utils/baTable'
import PopupForm from './popupForm.vue'
const { t } = useI18n()

defineOptions({
    name: 'fd/link',
})


const tableRef = useTemplateRef('tableRef')

const optButtons = defaultOptButtons(['edit', 'delete'])

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Link/'),
    {
        dblClickNotEditColumn: [undefined, 'status'],
        column: [
            { type: 'selection', align: 'center', operator: false },
            { label: t('fd.link.ID'), prop: 'id', align: 'center', operator: '=', sortable: 'custom', width: 70 },
            {
                label: t('fd.link.Group code'),
                prop: 'group_code',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('Fuzzy query'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 130,
            },
            {
                label: t('fd.link.Link title'),
                prop: 'title',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('Fuzzy query'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 170,
            },
            {
                label: t('fd.link.Link url'),
                prop: 'url',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('Fuzzy query'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 220,
            },
            {
                label: t('fd.link.Target'),
                prop: 'target',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('Fuzzy query'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 90,
            },
            {
                label: t('fd.link.Rel'),
                prop: 'rel',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('Fuzzy query'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 100,
            },
            { label: t('fd.link.Weigh'), prop: 'weigh', align: 'center', operator: '=', sortable: 'custom', width: 80 },
            {
                label: t('fd.link.Status'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.link.Disable'), '1': t('fd.link.Enable') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('Operate'),
                align: 'center',
                width: '130',
                render: 'buttons',
                buttons: optButtons,
                operator: false,
            },
        ],
    },
    {
        defaultItems: {
            status: 1,
            target: '_blank',
            rel: 'nofollow',
            weigh: 0,
        },
        labelWidth: 160,
    }
)

provide('baTable', baTable)

const selection = computed<TableRow[]>(() => baTable.table.selection || [])

const onBatchCommand = (command: 'enable' | 'disable') => {
    runBatch('status', command === 'enable' ? 1 : 0)
}

const runBatch = async (field: string, value: number | string) => {
    const ids = selection.value.map((row) => row.id)
    if (!ids.length) {
        ElMessage.warning(t('fd.link.Please select data'))
        return
    }
    try {
        await baTable.api.postData('batch', { ids, field, value })
        ElMessage.success(t('fd.link.Batch success'))
        baTable.getData()
    } catch (e: any) {
        ElMessage.error(e?.message || t('fd.link.Operation failed'))
    }
}

onMounted(() => {
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})

</script>

<style scoped lang="scss">
.table-header-operate {
    margin-left: 12px;
}
.table-header-operate-text {
    margin-left: 6px;
}
</style>
