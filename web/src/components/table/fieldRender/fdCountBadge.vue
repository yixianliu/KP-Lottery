<template>
    <div class="fd-count-badge">
        <el-tooltip :content="tip" :disabled="count > 0" placement="top">
            <el-tag :type="count > 0 ? 'success' : 'warning'" effect="light" size="small">{{ count }}</el-tag>
        </el-tooltip>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { TableColumnCtx } from 'element-plus'
import { getCellValue } from '/@/components/table/index'

interface Props {
    row: TableRow
    field: TableColumn
    column: TableColumnCtx<TableRow>
    index: number
}

const props = defineProps<Props>()
const { t } = useI18n()

const count = computed<number>(() => Number(getCellValue(props.row, props.field, props.column, props.index) ?? 0))
const tip = computed<string>(() => t('fd.shell.emptyCount'))
</script>

<style scoped lang="scss">
.fd-count-badge {
    display: inline-flex;
    justify-content: center;
}
</style>
