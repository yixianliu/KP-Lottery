<template>
    <div class="fd-draw-balls">
        <template v-if="balls.length">
            <span v-for="(ball, i) in balls" :key="i" class="fd-draw-ball" :class="ballClass(ball)">{{ ball }}</span>
        </template>
        <span v-else class="fd-draw-balls__empty">—</span>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import type { TableColumnCtx } from 'element-plus'
import { getCellValue } from '/@/components/table/index'

interface Props {
    row: TableRow
    field: TableColumn
    column: TableColumnCtx<TableRow>
    index: number
}

const props = defineProps<Props>()

/** 与后端 DrawService::normalizeNumbers 保持同一套分隔符口径 */
const balls = computed<number[]>(() => {
    const raw = String(getCellValue(props.row, props.field, props.column, props.index) ?? '')
    return raw
        .split(/[\s,，、;；]+/)
        .filter((part) => /^\d{1,3}$/.test(part))
        .map((part) => Number(part))
        .filter((part) => part <= 999)
        .slice(0, 30)
})

const ballClass = (ball: number): string => (ball >= 10 ? 'is-wide' : ball % 2 === 0 ? 'is-even' : 'is-odd')
</script>

<style scoped lang="scss">
.fd-draw-balls {
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    justify-content: center;
    gap: 3px;
    line-height: 1;

    &__empty {
        color: var(--el-text-color-placeholder);
    }
}

.fd-draw-ball {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 21px;
    height: 21px;
    border-radius: 50%;
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
    background: linear-gradient(145deg, #f56c6c, #cf3b3b);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.16);

    &.is-even {
        background: linear-gradient(145deg, #5a9cf8, #2f6fd0);
    }

    &.is-wide {
        min-width: 26px;
        padding: 0 3px;
        border-radius: 11px;
        background: linear-gradient(145deg, #a0a8b8, #6b7486);
    }
}
</style>
