<template>
    <div class="fd-cat-name" :class="'fd-cat-name--l' + level" :style="lotteryStyle">
        <span v-if="level === 1" class="fd-cat-name__dot" aria-hidden="true"></span>
        <el-tooltip :content="levelTip" placement="top" :show-after="400">
            <el-tag class="fd-cat-name__level" :type="levelTagType" effect="plain" size="small">{{ levelLabel }}</el-tag>
        </el-tooltip>
        <span v-if="level === 1 && code" class="fd-cat-name__code" :title="code">{{ code }}</span>
        <span v-if="level === 3" class="fd-cat-name__branch" aria-hidden="true">└</span>
        <a v-if="url" class="fd-cat-name__link" :href="url" target="_blank" rel="noopener noreferrer" :title="visitTip" @click.stop>
            <span class="fd-cat-name__text">{{ name }}</span>
            <el-icon class="fd-cat-name__external"><TopRight /></el-icon>
        </a>
        <span v-else class="fd-cat-name__text" :title="noLinkTip">{{ name }}</span>
        <span v-if="level > 1 && path" class="fd-cat-name__path" :title="path">{{ path }}</span>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { TopRight } from '@element-plus/icons-vue'
import { useI18n } from 'vue-i18n'
import type { TableColumnCtx } from 'element-plus'

interface Props {
    row: TableRow
    field: TableColumn
    column: TableColumnCtx<TableRow>
    index: number
}

const props = defineProps<Props>()
const { t } = useI18n()

const level = computed<number>(() => Number(props.row?.fd_level ?? 0))
const name = computed<string>(() => String(props.row?.name ?? ''))
const code = computed<string>(() => String(props.row?.code ?? ''))
const url = computed<string>(() => String(props.row?.front_url ?? ''))
const path = computed<string>(() => String(props.row?.path ?? ''))
const lotteryColor = computed<string>(() => String(props.row?.lottery_color ?? '').trim())
/** 彩种品牌色来自 fd_lottery.color，缺失时由 CSS 回退到主题色 */
const lotteryStyle = computed<Record<string, string>>(() =>
    level.value === 1 && lotteryColor.value ? { '--fd-lot-color': lotteryColor.value } : {}
)

const levelLabel = computed<string>(() => {
    if (level.value === 1) return t('fd.category.level.lottery')
    if (level.value === 2) return t('fd.category.level.first')
    if (level.value === 3) return t('fd.category.level.second')
    return t('fd.category.level.category')
})
const levelTip = computed<string>(() => {
    if (level.value === 1) return t('fd.category.level.lotteryTip')
    if (level.value === 2) return t('fd.category.level.firstTip')
    if (level.value === 3) return t('fd.category.level.secondTip')
    return t('fd.category.level.categoryTip')
})
const levelTagType = computed<string>(() => (level.value === 1 ? 'primary' : level.value === 2 ? 'success' : 'info'))
const visitTip = computed<string>(() => t('fd.category.col.name.v.visitTip'))
const noLinkTip = computed<string>(() => t('fd.category.col.name.v.noLinkTip'))
</script>

<style scoped lang="scss">
.fd-cat-name {
    display: flex;
    align-items: center;
    gap: 6px;
    min-width: 0;
    line-height: 22px;

    &__level {
        flex: none;
        height: 20px;
        padding: 0 5px;
        font-size: 12px;
        line-height: 18px;
    }

    &__dot {
        flex: none;
        width: 9px;
        height: 9px;
        border-radius: 50%;
        background: var(--fd-lot-color, var(--el-color-primary));
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--fd-lot-color, var(--el-color-primary)) 18%, transparent);
    }

    &__code {
        flex: none;
        padding: 0 4px;
        border-radius: 3px;
        background: var(--el-fill-color);
        color: var(--el-text-color-secondary);
        font-family: var(--el-font-family, monospace);
        font-size: 11px;
    }

    &__branch {
        flex: none;
        color: var(--el-text-color-placeholder);
        font-size: 13px;
    }

    &__link {
        display: inline-flex;
        flex: 0 1 auto;
        align-items: center;
        gap: 3px;
        min-width: 0;
        color: var(--el-color-primary);
        text-decoration: none;

        &:hover .fd-cat-name__text {
            text-decoration: underline;
        }
    }

    &__text {
        flex: 0 1 auto;
        min-width: 40px;
        max-width: 230px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    &__external {
        flex: none;
        font-size: 12px;
    }

    &__path {
        flex: 0 1 auto;
        min-width: 80px;
        max-width: 190px;
        overflow: hidden;
        color: var(--el-text-color-secondary);
        font-size: 12px;
        text-overflow: ellipsis;
        white-space: nowrap;

        &::before {
            margin-right: 5px;
            content: '/';
            color: var(--el-border-color);
        }
    }

    &--l1 {
        padding: 3px 6px;
        border-left: 3px solid var(--fd-lot-color, var(--el-color-primary));
        border-radius: 0 4px 4px 0;
        background: var(--el-fill-color-lighter);
        font-weight: 600;
    }

    &--l2,
    &--l3 {
        padding-left: 6px;
    }
}
</style>
