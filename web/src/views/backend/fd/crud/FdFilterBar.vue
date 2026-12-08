<template>
    <el-card v-if="filters.length || quickViews.length" class="fd-filter-bar" shadow="never">
        <!-- 常用条件一键套用：省去每次逐个下拉选择 -->
        <div v-if="quickViews.length" class="fd-quick-views">
            <span class="fd-filter-caption">{{ t('fd.shell.quickViews') }}</span>
            <el-button
                v-for="(v, idx) in quickViews"
                :key="v.label"
                size="small"
                :type="activeView === idx ? 'primary' : 'default'"
                :plain="activeView !== idx"
                @click="applyQuickView(v, idx)"
            >
                <Icon v-if="v.icon" :name="v.icon" />
                <span class="fd-btn-text">{{ v.label }}</span>
            </el-button>
            <span class="fd-filter-spacer" />
            <span v-if="rowCount !== null" class="fd-filter-count">{{ t('fd.shell.currentRows', { n: rowCount }) }}</span>
        </div>

        <el-form inline class="fd-filter-form" @submit.prevent>
            <el-form-item v-for="f in visibleFilters" :key="f.prop" :label="labelOf(f)">
                <el-select
                    v-if="f.type === 'select'"
                    v-model="values[f.prop]"
                    :style="{ width: (f.width || 150) + 'px' }"
                    clearable
                    filterable
                    :placeholder="t('fd.shell.filterHint')"
                    @change="onFieldChange"
                >
                    <el-option v-for="o in optionsFor(f)" :key="String(o.value)" :label="o.label" :value="o.value" />
                </el-select>
                <el-input
                    v-else
                    v-model="values[f.prop]"
                    :style="{ width: (f.width || 150) + 'px' }"
                    clearable
                    :placeholder="t('fd.shell.filterHint')"
                    @input="debouncedApply"
                    @keyup.enter="apply"
                />
            </el-form-item>
            <el-form-item v-if="hasAdvanced">
                <el-button text type="primary" @click="showAdvanced = !showAdvanced">
                    <Icon name="fa fa-sliders" />
                    <span class="fd-btn-text">{{ showAdvanced ? t('fd.shell.lessFilter') : t('fd.shell.moreFilter') }}</span>
                    <Icon :name="showAdvanced ? 'fa fa-angle-up' : 'fa fa-angle-down'" />
                </el-button>
            </el-form-item>
            <el-form-item>
                <el-button @click="reset">
                    <Icon name="fa fa-undo" />
                    <span class="fd-btn-text">{{ t('fd.shell.reset') }}</span>
                </el-button>
            </el-form-item>
        </el-form>

        <!-- 已生效条件可视化：可直接点 × 取消单个条件 -->
        <div v-if="activeTags.length" class="fd-filter-active">
            <span class="fd-filter-caption">{{ t('fd.shell.activeFilters') }}</span>
            <el-tag
                v-for="tag in activeTags"
                :key="tag.prop"
                size="small"
                type="info"
                closable
                disable-transitions
                @close="clearField(tag.prop)"
            >
                {{ tag.label }}：{{ tag.text }}
            </el-tag>
            <el-button link type="primary" @click="reset">{{ t('fd.shell.clearAll') }}</el-button>
        </div>
    </el-card>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref, unref, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import type baTableClass from '/@/utils/baTable'
import type { FdFilter, FdQuickView } from '../entities'

defineOptions({ name: 'fd/filterBar' })

const props = defineProps<{
    baTable: baTableClass
    filters: FdFilter[]
    quickViews: FdQuickView[]
    pageKey: string
    /** 关联名称字典（来自各实体标准 index 接口）；Ref 在模板中自动解包 */
    lookups?: Record<string, { value: string | number; label: string }[]> | Ref<Record<string, any>>
}>()

const { t } = useI18n()
const route = useRoute()
const values = reactive<Record<string, any>>({})
const showAdvanced = ref(false)
const activeView = ref(-1)
/** 快捷视图引入的额外字段（可能不在 filters 中）及其比较符 */
const viewOperators = reactive<Record<string, string>>({})
const managedFields = computed(() => {
    const set = new Set(props.filters.map((f) => f.prop))
    for (const view of props.quickViews) for (const key of Object.keys(view.values)) set.add(key)
    return set
})
const visibleFilters = computed(() => props.filters.filter((f) => !f.advanced || showAdvanced.value))
const hasAdvanced = computed(() => props.filters.some((f) => f.advanced))
const rowCount = computed<number | null>(() => {
    const total = (props.baTable.table as any)?.total
    return typeof total === 'number' && total > 0 ? total : null
})

const labelOf = (f: FdFilter) => {
    const key = `fd.${props.pageKey}.filter.${f.prop}.v.label`
    const translated = t(key)
    return translated === key ? f.label : translated
}

/** 动态选项来自关联字典，静态选项直接取 f.options */
const optionsFor = (f: FdFilter) => {
    if (f.options?.length) return f.options
    if (!f.optionKey) return []
    const source: any = unref(props.lookups as any)
    const raw: any = source?.[f.optionKey]
    return Array.isArray(raw) ? raw : []
}

const operatorOf = (prop: string): string => {
    if (viewOperators[prop]) return viewOperators[prop]
    const f = props.filters.find((item) => item.prop === prop)
    return f?.operator || (f?.type === 'input' ? 'LIKE' : '=')
}

/**
 * 写回原生筛选条件：先剔除本条筛选管理的字段（支持清空），
 * 再追加当前有值的条件，用 cover 覆盖回去并刷新表格。
 * 保留 ComSearch 产生的其它条件，不与之互相踩踏。
 * operator 契约：BuildAdmin ComSearchData 只认 '=' / 'LIKE' / 'RANGE' 等大写符号。
 */
const apply = () => {
    const managed = managedFields.value
    const others = ((props.baTable.table.filter?.search as any[]) || []).filter((item) => !managed.has(item.field))
    const current: any[] = []
    for (const prop of Object.keys(values)) {
        const val = values[prop]
        if (val === '' || val === undefined || val === null) continue
        current.push({ field: prop, val, operator: operatorOf(prop) })
    }
    props.baTable.setFilterSearchData([...others, ...current], 'cover')
    // 切换条件必须回到第一页，否则停留在高页码会出现「明明有数据却显示空表」
    if (props.baTable.table.filter) props.baTable.table.filter.page = 1
    props.baTable.onTableHeaderAction('refresh', {})
}

let timer: ReturnType<typeof setTimeout> | null = null
const debouncedApply = () => {
    if (timer) clearTimeout(timer)
    timer = setTimeout(apply, 300)
}
onBeforeUnmount(() => {
    if (timer) clearTimeout(timer)
})

/** 手动改字段后取消快捷视图高亮，避免 chip 与实际条件不一致 */
const onFieldChange = () => {
    activeView.value = -1
    debouncedApply()
}

const applyQuickView = (view: FdQuickView, idx: number) => {
    if (timer) clearTimeout(timer)
    for (const prop of managedFields.value) values[prop] = ''
    for (const [prop, val] of Object.entries(view.values)) values[prop] = val
    Object.keys(viewOperators).forEach((k) => delete viewOperators[k])
    if (view.operator) Object.assign(viewOperators, view.operator)
    activeView.value = idx
    apply()
}

const clearField = (prop: string) => {
    if (timer) clearTimeout(timer)
    values[prop] = ''
    activeView.value = -1
    apply()
}

const reset = () => {
    if (timer) clearTimeout(timer)
    for (const prop of managedFields.value) values[prop] = ''
    Object.keys(viewOperators).forEach((k) => delete viewOperators[k])
    activeView.value = props.quickViews.length ? 0 : -1
    apply()
}

const activeTags = computed(() => {
    const tags: { prop: string; label: string; text: string }[] = []
    for (const f of props.filters) {
        const val = values[f.prop]
        if (val === '' || val === undefined || val === null) continue
        const option = optionsFor(f).find((o) => String(o.value) === String(val))
        tags.push({ prop: f.prop, label: labelOf(f), text: option?.label ?? String(val) })
    }
    return tags
})

/** 外部链接会带 query 预置筛选，如 /admin/fd/article?lottery_id=3 */
const applyRouteFilters = () => {
    let matched = false
    for (const f of props.filters) {
        const q = route.query[f.prop]
        if (q !== undefined && q !== '') {
            values[f.prop] = Array.isArray(q) ? q[0] : q
            matched = true
        }
    }
    if (matched) {
        activeView.value = -1
        apply()
    }
}

onMounted(() => {
    if (props.quickViews.length) activeView.value = 0
    applyRouteFilters()
})
</script>

<style scoped lang="scss">
.fd-filter-bar {
    margin-bottom: 12px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 10px;
    :deep(.el-card__body) {
        padding: 12px 16px 2px;
    }
}
.fd-quick-views {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    padding-bottom: 10px;
    border-bottom: 1px dashed var(--el-border-color-lighter);
    .el-button {
        margin: 0;
        border-radius: 6px;
    }
}
.fd-filter-caption {
    margin-right: 4px;
    font-size: 12px;
    font-weight: 600;
    white-space: nowrap;
    color: var(--el-text-color-secondary);
}
.fd-filter-spacer {
    flex: 1 1 auto;
}
.fd-filter-count {
    font-size: 12px;
    white-space: nowrap;
    color: var(--el-text-color-secondary);
}
.fd-filter-form {
    padding-top: 12px;
    :deep(.el-form-item) {
        margin-bottom: 12px;
    }
}
.fd-filter-active {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    padding: 0 0 10px;
    .el-tag {
        border-radius: 6px;
    }
}
.fd-btn-text {
    margin-left: 5px;
}
@media screen and (max-width: 767px) {
    .fd-filter-count {
        display: none;
    }
}
</style>
