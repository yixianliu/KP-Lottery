<template>
    <div class="default-main ba-table-box fd-seo-list">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="seo" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 配置概览：统计不受分页影响，点击类型胶囊即可反查列表 -->
        <div class="fd-seo-stats" v-if="stats.total">
            <div class="fd-seo-stat is-primary">
                <span class="fd-seo-stat-label">{{ t('fd.seo.stats.total') }}</span>
                <span class="fd-seo-stat-value">{{ stats.total }}</span>
                <span class="fd-seo-stat-sub">{{ t('fd.seo.stats.totalHint') }}</span>
            </div>
            <div class="fd-seo-stat">
                <span class="fd-seo-stat-label">{{ t('fd.seo.stats.enabled') }}</span>
                <span class="fd-seo-stat-value">{{ stats.enabled }}</span>
                <span class="fd-seo-stat-sub">{{ stats.disabled }} {{ t('fd.seo.stats.disabled') }}</span>
            </div>
            <div class="fd-seo-stat">
                <span class="fd-seo-stat-label">{{ t('fd.seo.stats.sitemap') }}</span>
                <span class="fd-seo-stat-value">{{ stats.sitemap }}</span>
                <span class="fd-seo-stat-sub">{{ t('fd.seo.stats.sitemapHint') }}</span>
            </div>
            <div class="fd-seo-stat fd-seo-stat--wide">
                <span class="fd-seo-stat-label">{{ t('fd.seo.stats.byType') }}</span>
                <div class="fd-seo-stat-chips">
                    <button
                        v-for="item in stats.by_type"
                        :key="item.page_type"
                        type="button"
                        class="fd-seo-type-chip"
                        :class="{ 'is-on': quickType === item.page_type }"
                        @click="toggleType(item.page_type)"
                    >
                        <b>{{ item.label }}</b
                        ><em>{{ item.total }}</em>
                    </button>
                </div>
            </div>
        </div>

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.seo.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="seo" />
            </template>
        </TableHeader>

        <!-- 表格 -->
        <Table />

        <!-- 表单 -->
        <PopupForm />

        <!-- SEO 生效预览（列表内一键查看，无需进编辑页） -->
        <el-dialog v-model="previewVisible" :title="t('fd.seo.preview.title')" width="640px" top="8vh" destroy-on-close>
            <el-alert v-if="previewError" :title="previewError" type="error" show-icon :closable="false" class="fd-preview-error" />
            <el-form v-loading="previewLoading" label-position="top" label-width="90px" class="fd-preview-form">
                <el-form-item :label="t('fd.seo.field.page_key.v.label')">
                    <el-input :value="previewRow?.page_key || ''" readonly />
                </el-form-item>
                <el-form-item :label="t('fd.seo.field.page_name.v.label')">
                    <el-input :value="previewRow?.page_name || ''" readonly />
                </el-form-item>
                <el-form-item :label="t('fd.seo.field.page_type.v.label')">
                    <el-tag :type="pageTypeTag(previewRow?.page_type)" size="small">
                        {{ pageTypeLabel(previewRow?.page_type) }}
                    </el-tag>
                </el-form-item>
                <el-form-item :label="t('fd.seo.preview.finalTitle')">
                    <el-input type="textarea" :rows="2" readonly :value="previewResult.seo.pageTitle || t('fd.seo.preview.loading')" />
                    <div class="fd-field-help">{{ t('fd.seo.preview.titleHint') }}</div>
                </el-form-item>
                <el-form-item v-if="previewResult.segments.length" :label="t('fd.seo.preview.segments')">
                    <div class="fd-preview-segments">
                        <template v-for="(seg, idx) in previewResult.segments" :key="seg.text">
                            <el-link v-if="seg.page_key && auth('edit')" type="primary" :underline="false" @click.prevent="editSegment(seg)">
                                {{ seg.text }}
                            </el-link>
                            <code v-else>{{ seg.text }}</code>
                            <span v-if="idx < previewResult.segments.length - 1" class="fd-preview-seg-dash">-</span>
                        </template>
                    </div>
                    <div class="fd-field-help">{{ t('fd.seo.preview.segmentHint') }}</div>
                </el-form-item>
                <el-form-item :label="t('fd.seo.preview.keywordsLabel')">
                    <el-input type="textarea" :rows="2" readonly :value="previewResult.seo.keywords || t('fd.seo.preview.fallback')" />
                </el-form-item>
                <el-form-item :label="t('fd.seo.preview.descriptionLabel')">
                    <el-input type="textarea" :rows="3" readonly :value="previewResult.seo.description || t('fd.seo.preview.fallback')" />
                </el-form-item>
                <el-form-item label="canonical">
                    <el-input readonly :value="previewResult.seo.canonical || t('fd.seo.preview.autoCanonical')" />
                </el-form-item>
                <el-form-item label="robots">
                    <el-tag size="small" :type="previewResult.seo.robots === 'index,follow' ? 'success' : 'info'">
                        {{ previewResult.seo.robots || 'index,follow' }}
                    </el-tag>
                </el-form-item>
                <el-form-item :label="t('fd.seo.preview.chainLabel')">
                    <div class="fd-preview-chain">
                        <el-tag v-for="(node, idx) in previewResult.chain" :key="idx" size="small" effect="plain" type="primary">
                            {{ node.key }} · {{ node.type_text }}
                        </el-tag>
                        <span v-if="!previewResult.chain.length">{{ t('fd.seo.preview.chainEmpty') }}</span>
                    </div>
                </el-form-item>
            </el-form>
            <template #footer>
                <el-button @click="previewVisible = false">{{ t('Close') }}</el-button>
                <el-button v-if="auth('add') && previewRow" type="primary" @click="createFromPreview">
                    {{ t('fd.seo.preview.edit') }}
                </el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { onMounted, provide, reactive, ref } from 'vue'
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
import { fdApi } from '../crud/fdApi'
import { auth } from '/@/utils/common'

defineOptions({
    name: 'fd/seo',
})

const { t } = useI18n()
const meta = fdFeatureMeta.seo

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Seo/'),
    {
        filter: {
            limit: 50,
        },
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.seo.col.page_key.v.label'),
                prop: 'page_key',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.seo.col.page_key.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 220,
            },
            {
                label: t('fd.seo.col.page_name.v.label'),
                prop: 'page_name',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.seo.col.page_name.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 200,
            },
            {
                label: t('fd.seo.col.page_type.v.label'),
                prop: 'page_type',
                align: 'center',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 200,
                render: 'tag',
                replaceValue: {
                    global: t('fd.seo.field.page_type.v.global'),
                    scene: t('fd.seo.field.page_type.v.scene'),
                    page: t('fd.seo.field.page_type.v.page'),
                },
                custom: { global: 'info', scene: 'primary', page: 'success' },
            },
            {
                label: t('fd.seo.col.seo_title.v.label'),
                prop: 'seo_title',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.seo.col.seo_title.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.seo.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.seo.col.status.v.0'), '1': t('fd.seo.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('fd.seo.col.weigh.v.label'),
                prop: 'weigh',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 80,
            },
            {
                label: t('fd.seo.col.priority.v.label'),
                prop: 'priority',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 80,
            },
            {
                label: t('Operate'),
                align: 'center',
                width: '190',
                render: 'buttons',
                buttons: [
                    ...defaultOptButtons(['edit', 'delete']),
                    {
                        render: 'basicButton',
                        name: 'preview',
                        title: t('fd.seo.preview.title'),
                        text: t('fd.seo.preview.text'),
                        type: 'info',
                        icon: 'fa fa-eye',
                        class: 'table-row-preview',
                        click: (row: any) => openPreview(row),
                    },
                ],
                operator: false,
                fixed: 'right',
            },
        ],
        dblClickNotEditColumn: [undefined, 'status'],
    },
    {
        defaultItems: {
            page_key: '',
            page_name: '',
            page_type: 'page',
            seo_title: '',
            keywords: '',
            description: '',
            canonical: '',
            robots: 'index,follow',
            priority: 0,
            remark: '',
            weigh: 0,
            status: 1,
            sitemap_enable: 0,
            changefreq: '',
            sitemap_priority: '0.5',
        },
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)

/* ==================== 配置概览 ==================== */
const stats = reactive<any>({ total: 0, enabled: 0, disabled: 0, sitemap: 0, by_type: [] })
const loadStats = async () => {
    try {
        Object.assign(stats, (await fdApi.seoStats()) || {})
    } catch {
        /* 概览失败不影响列表 */
    }
}
const quickType = ref('')
const toggleType = (type: string) => {
    quickType.value = quickType.value === type ? '' : type
    const search = (baTable.table.filter?.search || []).filter((s: any) => s.field !== 'page_type')
    if (quickType.value) search.push({ field: 'page_type', val: quickType.value, operator: '=', render: '' })
    baTable.setFilterSearchData(search, 'cover')
    if (baTable.table.filter) baTable.table.filter.page = 1
    baTable.getData()
}

/* ==================== SEO 生效预览 ==================== */
const previewVisible = ref(false)
const previewRow = ref<any>(null)
const previewLoading = ref(false)
const previewError = ref('')
const previewResult = reactive<{ seo: Record<string, any>; chain: any[]; segments: any[]; configs: any[] }>({
    seo: {},
    chain: [],
    segments: [],
    configs: [],
})

const openPreview = async (row: any) => {
    previewRow.value = row
    previewResult.seo = {}
    previewResult.chain = []
    previewResult.segments = []
    previewResult.configs = []
    previewError.value = ''
    previewVisible.value = true
    previewLoading.value = true
    try {
        const res: any = await fdApi.seoPreview(row.page_key)
        previewResult.seo = res?.seo || {}
        previewResult.chain = res?.chain || []
        previewResult.segments = res?.segments || []
        previewResult.configs = res?.configs || []
    } catch (e: any) {
        previewError.value = e?.message || t('fd.seo.preview.fail')
    } finally {
        previewLoading.value = false
    }
}

onMounted(loadStats)

/** 走势图详情标题第一段：点击直接进入对应彩种级 SEO 配置 */
const editSegment = (seg: any) => {
    if (!seg?.page_key) return
    const hit = previewResult.configs.find((row: any) => row.page_key === seg.page_key)
    previewVisible.value = false
    if (hit?.id && auth('edit')) {
        baTable.toggleForm('Edit', [String(hit.id)])
        return
    }
    if (auth('add')) {
        baTable.toggleForm('Add')
        Object.assign(baTable.form.items!, {
            page_key: seg.page_key,
            page_name: seg.text,
            page_type: 'page',
        })
    }
}

const createFromPreview = () => {
    const key = previewRow.value?.page_key || ''
    baTable.toggleForm('Add')
    Object.assign(baTable.form.items!, {
        page_key: key,
        page_name: previewRow.value?.page_name || key,
        page_type: previewRow.value?.page_type || 'page',
    })
}

const pageTypeTag = (type: string | undefined) => {
    switch (type) {
        case 'global':
            return 'info'
        case 'scene':
            return 'primary'
        case 'page':
            return 'success'
        default:
            return 'info'
    }
}

const pageTypeLabel = (type: string | undefined) => {
    switch (type) {
        case 'global':
            return t('fd.seo.field.page_type.v.global')
        case 'scene':
            return t('fd.seo.field.page_type.v.scene')
        case 'page':
            return t('fd.seo.field.page_type.v.page')
        default:
            return String(type || '')
    }
}
</script>

<style scoped lang="scss">
.fd-seo-list {
    --fd-seo-accent: var(--el-color-success);
    --fd-seo-line: var(--el-border-color-lighter);
}
.fd-field-help {
    width: 100%;
    font-size: 12px;
    line-height: 1.6;
    color: var(--el-text-color-secondary);
}
.fd-preview-form {
    padding-right: 4px;
}
.fd-preview-error {
    margin-bottom: 12px;
}
.fd-preview-segments {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    padding: 6px 10px;
    border: 1px dashed var(--el-border-color);
    border-radius: var(--el-border-radius-base);
    background: var(--el-bg-color-overlay);
    font-size: 12px;

    code {
        padding: 1px 5px;
        border-radius: 4px;
        background: var(--el-fill-color-light);
        color: var(--el-text-color-regular);
    }
}
.fd-preview-seg-dash {
    color: var(--el-text-color-placeholder);
}
.fd-preview-chain {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin-top: 6px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}

.fd-seo-stats {
    display: grid;
    grid-template-columns: repeat(3, minmax(120px, 1fr)) minmax(260px, 2fr);
    gap: 12px;
    margin: 4px 0 12px;
}
.fd-seo-stat {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-height: 84px;
    padding: 14px 16px;
    border: 1px solid var(--fd-seo-line);
    border-radius: 10px;
    background: var(--el-bg-color-overlay);
    transition:
        box-shadow 0.2s ease,
        transform 0.2s ease;

    &:hover {
        box-shadow: 0 4px 16px rgba(0, 0, 0, 0.06);
        transform: translateY(-1px);
    }
    &.is-primary {
        border-color: color-mix(in srgb, var(--fd-seo-accent) 35%, transparent);
        background: linear-gradient(135deg, color-mix(in srgb, var(--fd-seo-accent) 10%, #fff), var(--el-bg-color-overlay));
    }
    &--wide {
        justify-content: center;
    }
}
.fd-seo-stat-label {
    color: var(--el-text-color-secondary);
    font-size: 12px;
}
.fd-seo-stat-value {
    color: var(--el-text-color-primary);
    font-size: 26px;
    font-weight: 700;
    font-variant-numeric: tabular-nums;
    line-height: 1.1;
}
.is-primary .fd-seo-stat-value {
    color: var(--fd-seo-accent);
}
.fd-seo-stat-sub {
    color: var(--el-text-color-placeholder);
    font-size: 11px;
}
.fd-seo-stat-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    margin-top: 6px;
}
.fd-seo-type-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 9px;
    border: 1px solid transparent;
    border-radius: 999px;
    background: var(--el-fill-color-light);
    color: var(--el-text-color-regular);
    font-size: 11px;
    cursor: pointer;
    transition:
        border-color 0.15s ease,
        background 0.15s ease;

    b {
        font-weight: 600;
    }
    em {
        font-style: normal;
        font-variant-numeric: tabular-nums;
        color: var(--el-text-color-secondary);
    }
    &:hover {
        border-color: var(--fd-seo-accent);
    }
    &.is-on {
        border-color: var(--fd-seo-accent);
        background: color-mix(in srgb, var(--fd-seo-accent) 12%, transparent);
        color: var(--fd-seo-accent);
    }
}

@media (max-width: 1200px) {
    .fd-seo-stats {
        grid-template-columns: repeat(2, minmax(120px, 1fr));
    }
    .fd-seo-stat--wide {
        grid-column: 1 / -1;
    }
}
@media (max-width: 768px) {
    .fd-seo-stats {
        grid-template-columns: 1fr 1fr;
    }
}
</style>
