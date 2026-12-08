<template>
    <el-card class="fd-studio" shadow="never">
        <template #header>
            <div class="fd-studio-head">
                <div class="fd-studio-heading">
                    <div class="fd-studio-title">
                        模板工作台
                        <el-tag type="primary" effect="plain" size="small">独立模板</el-tag>
                    </div>
                    <div class="fd-studio-subtitle">先挑一套模板，再一键应用到全站或选中页面；需要新配色可直接新建，无需写代码</div>
                </div>
                <el-button v-if="auth('schemesave')" type="primary" :icon="Plus" @click="openCreate">
                    {{ t('fd.template.studio.new') }}
                </el-button>
            </div>
        </template>

        <!-- 概览：让管理人员一眼看到当前生效方案与模板库规模 -->
        <div class="fd-studio-stats">
            <div class="fd-studio-stat is-accent">
                <span class="fd-stat-label">当前生效</span>
                <span class="fd-stat-value">{{ stats.current_name || '—' }}</span>
            </div>
            <div class="fd-studio-stat">
                <span class="fd-stat-label">模板总数</span>
                <span class="fd-stat-value">{{ stats.total }}</span>
            </div>
            <div class="fd-studio-stat">
                <span class="fd-stat-label">已启用</span>
                <span class="fd-stat-value">{{ stats.active }}</span>
            </div>
            <div class="fd-studio-stat">
                <span class="fd-stat-label">自定义</span>
                <span class="fd-stat-value">{{ stats.custom }}</span>
            </div>
            <div class="fd-studio-stat">
                <span class="fd-stat-label">页面绑定</span>
                <span class="fd-stat-value">{{ stats.bindings }}</span>
            </div>
        </div>

        <div class="fd-studio-steps">
            <span class="fd-step"><b>1</b> 选择模板</span>
            <span class="fd-step-arrow">›</span>
            <span class="fd-step"><b>2</b> 设为全站默认 / 应用到选中</span>
            <span class="fd-step-arrow">›</span>
            <span class="fd-step"><b>3</b> 需要细粒度时用下方绑定表</span>
        </div>

        <div class="fd-studio-toolbar">
            <el-input v-model="keyword" clearable :placeholder="t('fd.template.studio.search')" class="fd-studio-search" />
            <el-select v-model="statusFilter" class="fd-studio-status">
                <el-option value="all" :label="t('fd.template.studio.all')" />
                <el-option value="1" :label="t('fd.template.studio.enabled')" />
                <el-option value="0" :label="t('fd.template.studio.disabled')" />
            </el-select>
            <el-button :icon="Refresh" @click="loadAll">刷新</el-button>
            <span class="fd-studio-count">显示 {{ filteredSchemes.length }} / {{ schemes.length }} 套</span>
        </div>

        <div v-loading="loading" class="fd-theme-grid">
            <article
                v-for="scheme in filteredSchemes"
                :key="scheme.code"
                class="fd-theme-card"
                :class="{
                    'is-current': stats.current === scheme.code,
                    'is-disabled': !scheme.status,
                    'is-missing': scheme.file && !scheme.file.exists,
                }"
            >
                <div class="fd-theme-swatch" :style="{ background: scheme.preview || gradient(scheme.accent, scheme.mode) }">
                    <span class="fd-theme-swatch-name">{{ scheme.name }}</span>
                    <el-tag v-if="stats.current === scheme.code" size="small" effect="dark" type="success">当前生效</el-tag>
                </div>
                <div class="fd-theme-body">
                    <div class="fd-theme-meta">
                        <code>{{ scheme.code }}</code>
                        <el-tag size="small" effect="plain" :type="scheme.source === 'builtin' ? 'info' : 'success'">
                            {{ scheme.source === 'builtin' ? '内置' : '自定义' }}
                        </el-tag>
                        <el-tag v-if="!scheme.status" size="small" type="danger" effect="plain">已停用</el-tag>
                        <el-tag v-if="scheme.view?.exists" size="small" type="warning" effect="plain">独立视图</el-tag>
                        <span v-else class="fd-view-shared">共享默认视图</span>
                    </div>
                    <p class="fd-theme-desc">{{ scheme.description || t('fd.template.studio.noDesc') }}</p>
                    <div class="fd-theme-file" :class="scheme.file?.exists ? 'is-ok' : 'is-bad'">
                        <span class="fd-file-dot"></span>
                        <span>{{ scheme.file?.exists ? '独立模板就绪' : '独立模板文件缺失' }}</span>
                        <span class="fd-file-sep">·</span>
                        <span>被 {{ scheme.binding_count }} 条绑定使用</span>
                    </div>
                    <div class="fd-theme-actions">
                        <el-button v-if="auth('applyglobal') && scheme.status" size="small" type="primary" plain @click="applyGlobal(scheme.code)">
                            设为全站默认
                        </el-button>
                        <el-button v-if="auth('apply') && scheme.status" size="small" plain @click="applySelected(scheme.code)">
                            应用到所选
                        </el-button>
                        <el-button size="small" text @click="openFront">前台预览</el-button>
                    </div>
                    <div v-if="scheme.source === 'custom'" class="fd-theme-manage">
                        <el-button v-if="auth('cloneviewset') && !scheme.view?.exists" link size="small" type="warning" @click="cloneViews(scheme)">
                            生成独立视图
                        </el-button>
                        <el-button v-if="auth('schemesave')" link size="small" @click="openEdit(scheme)">编辑</el-button>
                        <el-button v-if="auth('schemetoggle') && scheme.code !== 'classic'" link size="small" @click="toggleScheme(scheme)">
                            {{ scheme.status ? '停用' : '启用' }}
                        </el-button>
                        <el-button v-if="auth('schemedelete')" link size="small" type="danger" @click="deleteScheme(scheme)">删除</el-button>
                    </div>
                </div>
            </article>
            <el-empty v-if="!filteredSchemes.length && !loading" :description="t('fd.template.studio.empty')" />
        </div>

        <div class="fd-studio-foot">
            <div class="fd-priority">
                <strong>{{ t('fd.template.studio.priority') }}</strong>
                精确页面绑定 &gt; 场景绑定 &gt; 全站默认；同范围多条取权重高者，停用配置自动跳过。
            </div>
            <div class="fd-preview-line">
                <el-input v-model="previewKey" size="small" clearable class="fd-preview-input" placeholder="/3d.html" />
                <el-button size="small" @click="doPreview">{{ t('fd.template.studio.preview') }}</el-button>
                <span v-if="previewResult" class="fd-preview-text">
                    命中「{{ previewResult.template.binding_name }}」·
                    <b>{{ previewResult.template.theme_name }}</b>
                    · {{ previewResult.template.source }} · {{ previewResult.template.density }}
                </span>
            </div>
        </div>
    </el-card>

    <!-- 新建/编辑独立模板：只填名称与颜色，CSS 由后端自动生成 -->
    <el-dialog
        v-model="dialogVisible"
        class="fd-scheme-dialog"
        :title="editing ? t('fd.template.studio.edit') : t('fd.template.studio.new')"
        width="560px"
        :close-on-click-modal="false"
        :destroy-on-close="true"
    >
        <el-form ref="formRef" :model="form" :rules="rules" label-width="100px">
            <div class="fd-scheme-live" :style="{ background: gradient(form.accent, form.mode) }">
                <span>{{ form.name || t('fd.template.studio.form.name') }}</span>
                <small>{{ form.mode === 'dark' ? '深色底 · 柔和文字' : '浅色底 · 高对比主色' }}</small>
            </div>
            <el-form-item :label="t('fd.template.studio.form.name')" prop="name">
                <el-input v-model="form.name" maxlength="60" show-word-limit :placeholder="t('fd.template.studio.form.namePlaceholder')" />
            </el-form-item>
            <el-form-item v-if="!editing" :label="t('fd.template.studio.form.code')" prop="code">
                <el-input v-model="form.code" maxlength="32" placeholder="例如 spring_blue" />
            </el-form-item>
            <el-form-item :label="t('fd.template.studio.form.accent')">
                <el-color-picker v-model="form.accent" :predefine="predefineColors" />
                <span class="fd-form-hint">{{ form.accent }}</span>
            </el-form-item>
            <el-form-item :label="t('fd.template.studio.form.mode')">
                <el-radio-group v-model="form.mode">
                    <el-radio-button value="light">浅色</el-radio-button>
                    <el-radio-button value="dark">深色</el-radio-button>
                </el-radio-group>
            </el-form-item>
            <el-form-item :label="t('fd.template.studio.form.description')">
                <el-input v-model="form.description" type="textarea" :rows="2" maxlength="200" show-word-limit />
            </el-form-item>
            <el-form-item :label="t('fd.template.studio.form.weigh')">
                <el-input-number v-model="form.weigh" :min="-99" :max="999" />
            </el-form-item>
            <el-form-item :label="t('fd.template.studio.form.status')">
                <el-switch v-model="form.status" :active-value="1" :inactive-value="0" />
            </el-form-item>
            <el-form-item v-if="!editing" :label="t('fd.template.studio.form.viewSet')">
                <el-switch v-model="form.clone_views" :active-value="1" :inactive-value="0" />
                <span class="fd-form-hint">{{ t('fd.template.studio.form.viewSetTip') }}</span>
            </el-form-item>
            <el-alert type="info" :closable="false" :title="t('fd.template.studio.form.tip')" />
        </el-form>
        <template #footer>
            <el-button @click="dialogVisible = false">{{ t('Cancel') }}</el-button>
            <el-button type="primary" :loading="saving" @click="saveScheme">{{ t('Save') }}</el-button>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { ElMessage, ElMessageBox } from 'element-plus'
import { Plus, Refresh } from '@element-plus/icons-vue'
import type baTableClass from '/@/utils/baTable'
import { auth } from '/@/utils/common'
import { fdApi } from './fdApi'
import { themeOptions } from '../entities'

defineOptions({ name: 'fd/template/gallery' })

const props = defineProps<{ baTable: baTableClass }>()
const { t } = useI18n()

interface SchemeRow {
    id: number
    name: string
    code: string
    accent: string
    mode: 'light' | 'dark'
    description: string
    source: 'builtin' | 'custom'
    status: number
    weigh: number
    binding_count: number
    preview: string
    file?: { path: string; exists: boolean; size: number; mtime: string }
    view?: { exists: boolean; path: string; files: number; mtime: string }
}
interface Stats {
    total: number
    active: number
    custom: number
    builtin: number
    current: string
    current_name: string
    bindings: number
}

const schemes = ref<SchemeRow[]>([])
const stats = ref<Stats>({ total: 0, active: 0, custom: 0, builtin: 0, current: '', current_name: '', bindings: 0 })
const keyword = ref('')
const statusFilter = ref('all')
const loading = ref(false)
const saving = ref(false)
const previewKey = ref('/index.html')
const previewResult = ref<any>(null)

const dialogVisible = ref(false)
const editing = ref<SchemeRow | null>(null)
const formRef = useTemplateRef('formRef')
const form = reactive({
    name: '',
    code: '',
    accent: '#9856d9',
    mode: 'light' as 'light' | 'dark',
    description: '',
    weigh: 0,
    status: 1,
    clone_views: 1,
})
const predefineColors = ['#9856d9', '#0e9f8a', '#e2761b', '#5b8def', '#d9363e', '#2f7d32', '#6b7280']
const rules = computed(() => ({
    name: [{ required: true, message: t('fd.template.studio.form.nameRequired'), trigger: 'blur' }],
    code: editing.value
        ? []
        : [{ required: true, pattern: /^[a-z][a-z0-9_]{1,31}$/, message: t('fd.template.studio.form.codeRule'), trigger: 'blur' }],
}))

const filteredSchemes = computed(() => {
    const kw = keyword.value.trim().toLowerCase()
    return schemes.value.filter((row) => {
        if (statusFilter.value !== 'all' && String(row.status) !== statusFilter.value) return false
        if (!kw) return true
        return [row.name, row.code, row.description].some((v) =>
            String(v || '')
                .toLowerCase()
                .includes(kw)
        )
    })
})

const gradient = (accent: string, mode: string): string => `linear-gradient(135deg,${accent || '#9856d9'},${mode === 'dark' ? '#1d2433' : '#c58af0'})`

const loadAll = async () => {
    loading.value = true
    try {
        const [listRes, statsRes, catalogRes, previewRes] = await Promise.allSettled([
            fdApi.templateSchemes(),
            fdApi.templateStats(),
            fdApi.templateCatalog(),
            fdApi.templatePreview('/index.html'),
        ])
        if (listRes.status === 'fulfilled' && listRes.value?.list) schemes.value = listRes.value.list
        if (statsRes.status === 'fulfilled' && statsRes.value) stats.value = statsRes.value
        if (catalogRes.status === 'fulfilled' && catalogRes.value?.themes?.length) {
            const files = catalogRes.value.files || {}
            schemes.value = schemes.value.length
                ? schemes.value
                : catalogRes.value.themes.map((item) => ({
                      id: 0,
                      name: item.name,
                      code: item.code,
                      accent: item.accent,
                      mode: 'light' as const,
                      description: item.desc,
                      source: item.source as 'builtin' | 'custom',
                      status: item.status,
                      weigh: 0,
                      binding_count: 0,
                      preview: item.preview,
                      file: files[item.code],
                  }))
        }
        if (!schemes.value.length) {
            schemes.value = themeOptions.map((item) => ({
                id: 0,
                name: item.label,
                code: item.value,
                accent: item.color,
                mode: 'light' as const,
                description: item.desc,
                source: 'builtin' as const,
                status: 1,
                weigh: 0,
                binding_count: 0,
                preview: item.color,
                file: undefined,
            }))
        }
        // 概览只反映全站默认绑定；单页实际命中由下方预览区展示，避免两者口径混淆
        if (previewRes.status === 'fulfilled' && previewRes.value?.template) {
            previewResult.value = previewRes.value
        }
    } finally {
        loading.value = false
    }
}

const refreshAfterWrite = async () => {
    await loadAll()
    props.baTable.getData()
}

const applyGlobal = async (code: string) => {
    try {
        await props.baTable.api.postData('applyGlobal', { theme: code })
        ElMessage.success('已设为全站默认，前台立即生效')
        await refreshAfterWrite()
    } catch (e: any) {
        ElMessage.error(e?.message || '切换失败')
    }
}

const applySelected = async (code: string) => {
    const rows = (props.baTable.table.selection || []) as Record<string, any>[]
    if (!rows.length) {
        ElMessage.warning('请先在下方表格勾选要切换的页面绑定')
        return
    }
    try {
        await Promise.all(rows.map((row) => props.baTable.api.postData('apply', { id: row.id, theme: code })))
        ElMessage.success(`已应用到 ${rows.length} 条页面绑定`)
        await refreshAfterWrite()
    } catch (e: any) {
        ElMessage.error(e?.message || '部分配置切换失败')
    }
}

const openCreate = () => {
    editing.value = null
    Object.assign(form, {
        name: '',
        code: '',
        accent: '#9856d9',
        mode: 'light',
        description: '',
        weigh: 0,
        status: 1,
        clone_views: 1,
    })
    dialogVisible.value = true
}

const openEdit = (row: SchemeRow) => {
    editing.value = row
    Object.assign(form, {
        name: row.name,
        code: row.code,
        accent: row.accent,
        mode: row.mode,
        description: row.description,
        weigh: row.weigh,
        status: row.status,
    })
    dialogVisible.value = true
}

const saveScheme = async () => {
    try {
        await (formRef.value as any)?.validate()
    } catch {
        return
    }
    saving.value = true
    try {
        await fdApi.templateSchemeSave({
            id: editing.value?.id || 0,
            name: form.name,
            code: form.code,
            accent: form.accent,
            mode: form.mode,
            description: form.description,
            weigh: form.weigh,
            status: form.status,
            clone_views: editing.value ? 0 : form.clone_views,
        })
        ElMessage.success(editing.value ? '模板已更新' : '独立模板已创建，可立即选用')
        dialogVisible.value = false
        await loadAll()
    } catch (e: any) {
        ElMessage.error(e?.message || '保存失败')
    } finally {
        saving.value = false
    }
}

const toggleScheme = async (row: SchemeRow) => {
    try {
        await fdApi.templateSchemeToggle(row.id, row.status ? 0 : 1)
        await loadAll()
    } catch (e: any) {
        ElMessage.error(e?.message || '操作失败')
    }
}

const cloneViews = async (row: SchemeRow) => {
    try {
        const res = await fdApi.templateCloneViewSet(row.id)
        ElMessage.success(`已复制 ${res?.copied || 0} 个视图文件，前台现在按该模板独立渲染`)
        await loadAll()
    } catch (e: any) {
        ElMessage.error(e?.message || '创建独立视图失败')
    }
}

const deleteScheme = async (row: SchemeRow) => {
    try {
        await ElMessageBox.confirm(`确定删除「${row.name}」吗？被页面绑定使用的模板无法删除。`, t('Hint'), {
            type: 'warning',
            confirmButtonText: t('Delete'),
            cancelButtonText: t('Cancel'),
        })
        await fdApi.templateSchemeDelete(row.id)
        ElMessage.success('模板已删除')
        await loadAll()
    } catch (e: any) {
        if (e !== 'cancel') ElMessage.error(e?.message || '删除失败')
    }
}

const doPreview = async () => {
    try {
        const res = await fdApi.templatePreview(previewKey.value || '/index.html')
        previewResult.value = res
    } catch (e: any) {
        ElMessage.error(e?.message || '预览失败')
    }
}

const openFront = () => window.open('/', '_blank')

onMounted(loadAll)
</script>

<style scoped lang="scss">
.fd-studio {
    margin-bottom: 12px;
    :deep(.el-card__header) {
        padding: 14px 16px;
    }
    :deep(.el-card__body) {
        padding: 14px 16px 12px;
    }
}
.fd-studio-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.fd-studio-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 15px;
    font-weight: 700;
    color: var(--el-text-color-primary);
}
.fd-studio-subtitle {
    margin-top: 4px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-studio-stats {
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 8px;
}
.fd-studio-stat {
    display: flex;
    flex-direction: column;
    gap: 4px;
    padding: 10px 12px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--el-border-radius-base);
    background: var(--el-fill-color-lighter);
    &.is-accent {
        border-color: var(--el-color-primary-light-5);
        background: var(--el-color-primary-light-9);
    }
}
.fd-stat-label {
    font-size: 11px;
    color: var(--el-text-color-secondary);
}
.fd-stat-value {
    overflow: hidden;
    font-size: 15px;
    font-weight: 700;
    color: var(--el-text-color-primary);
    text-overflow: ellipsis;
    white-space: nowrap;
}
.fd-studio-steps {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-top: 12px;
    padding: 8px 12px;
    border-radius: var(--el-border-radius-base);
    background: var(--el-fill-color-light);
}
.fd-step {
    font-size: 12px;
    color: var(--el-text-color-regular);
    b {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 18px;
        height: 18px;
        margin-right: 4px;
        border-radius: 50%;
        background: var(--el-color-primary);
        color: #fff;
        font-size: 11px;
    }
}
.fd-step-arrow {
    color: var(--el-text-color-placeholder);
}
.fd-studio-toolbar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin: 12px 0;
}
.fd-studio-search {
    width: 240px;
    max-width: 100%;
}
.fd-studio-status {
    width: 130px;
}
.fd-studio-count {
    margin-left: auto;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-theme-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(230px, 1fr));
    gap: 12px;
    min-height: 80px;
}
.fd-theme-card {
    overflow: hidden;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--el-border-radius-base);
    transition:
        border-color 0.2s,
        box-shadow 0.2s,
        transform 0.2s;
    &:hover {
        transform: translateY(-2px);
        box-shadow: var(--el-box-shadow-light);
    }
    &.is-current {
        border-color: var(--el-color-primary);
    }
    &.is-disabled,
    &.is-missing {
        opacity: 0.72;
    }
}
.fd-theme-swatch {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 8px;
    min-height: 72px;
    padding: 12px 14px;
    color: #fff;
}
.fd-theme-swatch-name {
    font-size: 15px;
    font-weight: 700;
    letter-spacing: 0.5px;
    text-shadow: 0 1px 2px rgb(0 0 0 / 18%);
}
.fd-theme-body {
    padding: 10px 12px 12px;
}
.fd-theme-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    code {
        padding: 1px 5px;
        border-radius: 3px;
        background: var(--el-fill-color-light);
        font-size: 11px;
    }
}
.fd-view-shared {
    font-size: 11px;
    color: var(--el-text-color-secondary);
}
.fd-theme-desc {
    min-height: 36px;
    margin: 8px 0 0;
    font-size: 12px;
    line-height: 1.55;
    color: var(--el-text-color-regular);
}
.fd-theme-file {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 5px;
    margin-top: 6px;
    font-size: 11px;
    color: var(--el-text-color-secondary);
}
.fd-file-dot {
    flex: none;
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: var(--el-color-info);
}
.fd-theme-file.is-ok .fd-file-dot {
    background: var(--el-color-success);
}
.fd-theme-file.is-bad {
    color: var(--el-color-danger);
    .fd-file-dot {
        background: var(--el-color-danger);
    }
}
.fd-file-sep {
    color: var(--el-border-color);
}
.fd-theme-actions,
.fd-theme-manage {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 4px;
    margin-top: 8px;
}
.fd-theme-manage {
    margin-top: 2px;
}
.fd-studio-foot {
    margin-top: 14px;
    padding-top: 12px;
    border-top: 1px dashed var(--el-border-color-lighter);
}
.fd-priority {
    font-size: 12px;
    line-height: 1.6;
    color: var(--el-text-color-secondary);
    strong {
        color: var(--el-text-color-regular);
    }
}
.fd-preview-line {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-top: 8px;
}
.fd-preview-input {
    width: 220px;
    max-width: 100%;
}
.fd-preview-text {
    font-size: 12px;
    color: var(--el-text-color-regular);
    b {
        color: var(--el-color-primary);
    }
}
.fd-scheme-live {
    display: flex;
    flex-direction: column;
    justify-content: center;
    gap: 4px;
    min-height: 90px;
    margin-bottom: 16px;
    padding: 0 18px;
    border-radius: var(--el-border-radius-base);
    color: #fff;
    font-size: 16px;
    font-weight: 700;
    text-shadow: 0 1px 2px rgb(0 0 0 / 18%);
    small {
        font-size: 11px;
        font-weight: 400;
    }
}
.fd-form-hint {
    margin-left: 10px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
:deep(.fd-scheme-dialog) {
    .el-dialog__body {
        padding-top: 8px;
    }
}
@media (max-width: 900px) {
    .fd-studio-stats {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
@media (max-width: 640px) {
    .fd-studio-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
    .fd-studio-search,
    .fd-studio-status,
    .fd-preview-input {
        width: 100%;
    }
    .fd-studio-count {
        margin-left: 0;
    }
    .fd-theme-grid {
        grid-template-columns: 1fr;
    }
    :deep(.fd-scheme-dialog) {
        width: calc(100% - 24px) !important;
        .el-form-item {
            flex-wrap: wrap;
        }
    }
}
</style>
