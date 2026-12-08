<template>
    <!-- 对话框表单 -->
    <el-dialog
        class="ba-operate-dialog"
        :close-on-click-modal="false"
        :destroy-on-close="true"
        :model-value="['Add', 'Edit'].includes(baTable.form.operate!)"
        @close="baTable.toggleForm"
    >
        <template #header>
            <div class="title" v-drag="['.ba-operate-dialog', '.el-dialog__header']" v-zoom="'.ba-operate-dialog'">
                {{ baTable.form.operate ? t(baTable.form.operate) : '' }}
            </div>
        </template>
        <el-scrollbar v-loading="baTable.form.loading" class="ba-table-form-scrollbar">
            <div
                class="ba-operate-form"
                :class="'ba-' + baTable.form.operate + '-form'"
                :style="config.layout.shrink ? '' : 'width: calc(100% - ' + baTable.form.labelWidth! / 2 + 'px)'"
            >
                <el-form
                    ref="formRef"
                    @keyup.enter="baTable.onSubmit(formRef)"
                    :model="baTable.form.items"
                    :label-position="config.layout.shrink ? 'top' : 'right'"
                    :label-width="baTable.form.labelWidth + 'px'"
                    :rules="rules"
                    v-if="!baTable.form.loading"
                >
                    <FdFormIntro :required-count="3" />
                    <FdFormGroup title="基础信息" :index="1" :count="5">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.page_key.v.label')"
                                type="select"
                                v-model="baTable.form.items!.page_key"
                                prop="page_key"
                                :placeholder="t('fd.seo.field.page_key.v.placeholder')"
                                :tip="t('fd.seo.field.page_key.v.tip')"
                                clearable
                                filterable
                                allow-create
                            >
                                <template #default>
                                    <el-option
                                        v-for="opt in pageOptions"
                                        :key="opt.page_key"
                                        :label="opt.page_name + ' (' + opt.page_key + ')'"
                                        :value="opt.page_key"
                                    />
                                </template>
                            </FormItem>
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.page_name.v.label')"
                                type="string"
                                v-model="baTable.form.items!.page_name"
                                prop="page_name"
                                :placeholder="t('Please input field', { field: t('fd.seo.field.page_name.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.page_type.v.label')"
                                type="select"
                                v-model="baTable.form.items!.page_type"
                                prop="page_type"
                                :placeholder="t('Please select field', { field: t('fd.seo.field.page_type.v.label') })"
                                :input-attr="{
                                    content: {
                                        page: t('fd.seo.field.page_type.v.page'),
                                        scene: t('fd.seo.field.page_type.v.scene'),
                                        global: t('fd.seo.field.page_type.v.global'),
                                    },
                                }"
                                :tip="t('fd.seo.field.page_type.v.tip')"
                                @change="onPageTypeChange"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.weigh.v.label')"
                                type="number"
                                v-model="baTable.form.items!.weigh"
                                prop="weigh"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.seo.field.status.v.0'), '1': t('fd.seo.field.status.v.1') },
                                }"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormGroup title="SEO 元数据" :index="2" :count="3">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.seo_title.v.label')"
                                type="string"
                                v-model="baTable.form.items!.seo_title"
                                prop="seo_title"
                                :placeholder="t('fd.seo.field.seo_title.v.placeholder')"
                                :tip="t('fd.seo.field.seo_title.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.keywords.v.label')"
                                type="string"
                                v-model="baTable.form.items!.keywords"
                                prop="keywords"
                                :placeholder="t('fd.seo.field.keywords.v.placeholder')"
                            />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem
                                :label="t('fd.seo.field.description.v.label')"
                                type="textarea"
                                v-model="baTable.form.items!.description"
                                prop="description"
                                :placeholder="t('Please input field', { field: t('fd.seo.field.description.v.label') })"
                                :tip="t('fd.seo.field.description.v.tip')"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormAdvanced :count="7">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.canonical.v.label')"
                                type="string"
                                v-model="baTable.form.items!.canonical"
                                prop="canonical"
                                :placeholder="t('fd.seo.field.canonical.v.placeholder')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.robots.v.label')"
                                type="select"
                                v-model="baTable.form.items!.robots"
                                prop="robots"
                                :placeholder="t('Please select field', { field: t('fd.seo.field.robots.v.label') })"
                                :input-attr="{
                                    content: {
                                        'index,follow': t('fd.seo.field.robots.v.index,follow'),
                                        'index,nofollow': t('fd.seo.field.robots.v.index,nofollow'),
                                        'noindex,follow': t('fd.seo.field.robots.v.noindex,follow'),
                                        'noindex,nofollow': t('fd.seo.field.robots.v.noindex,nofollow'),
                                    },
                                }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.priority.v.label')"
                                type="number"
                                v-model="baTable.form.items!.priority"
                                prop="priority"
                                :input-attr="{ step: 1 }"
                                :tip="t('fd.seo.field.priority.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.sitemap_enable.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.sitemap_enable"
                                prop="sitemap_enable"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.seo.field.sitemap_enable.v.0'), '1': t('fd.seo.field.sitemap_enable.v.1') },
                                }"
                                :tip="t('fd.seo.field.sitemap_enable.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.changefreq.v.label')"
                                type="select"
                                v-model="baTable.form.items!.changefreq"
                                prop="changefreq"
                                :input-attr="{
                                    content: {
                                        always: 'always',
                                        hourly: 'hourly',
                                        daily: 'daily',
                                        weekly: 'weekly',
                                        monthly: 'monthly',
                                        yearly: 'yearly',
                                        never: 'never',
                                    },
                                }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.seo.field.sitemap_priority.v.label')"
                                type="number"
                                v-model="baTable.form.items!.sitemap_priority"
                                prop="sitemap_priority"
                                :input-attr="{ step: 0.1, min: 0, max: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem
                                :label="t('fd.seo.field.remark.v.label')"
                                type="textarea"
                                v-model="baTable.form.items!.remark"
                                prop="remark"
                                :placeholder="t('Please input field', { field: t('fd.seo.field.remark.v.label') })"
                            />
                        </div>
                    </FdFormAdvanced>

                    <!-- SEO 生效预览：填写标题后即可看到占位符渲染效果 -->
                    <FdFormGroup title="SEO 预览" :index="5" :count="5">
                        <div class="fd-form-cell is-wide">
                            <div class="fd-preview-card">
                                <div class="fd-preview-head">
                                    <span class="fd-preview-label">{{ t('fd.seo.preview.cardTitle') }}</span>
                                    <el-button size="small" type="primary" :loading="previewLoading" @click="refreshPreview">
                                        {{ t('fd.seo.preview.refresh') }}
                                    </el-button>
                                </div>
                                <div class="fd-preview-body">
                                    <div class="fd-preview-row">
                                        <span class="fd-preview-key">title</span>
                                        <b class="fd-preview-value">{{ preview.seoTitle }}</b>
                                    </div>
                                    <div class="fd-preview-row">
                                        <span class="fd-preview-key">keywords</span>
                                        <b class="fd-preview-value">{{ preview.keywords || '—' }}</b>
                                    </div>
                                    <div class="fd-preview-row">
                                        <span class="fd-preview-key">description</span>
                                        <b class="fd-preview-value">{{ preview.description || '—' }}</b>
                                    </div>
                                </div>
                                <div class="fd-preview-foot">{{ t('fd.seo.preview.footHint') }}</div>
                            </div>
                        </div>
                    </FdFormGroup>
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div class="fd-form-footer" :style="'width: calc(100% - ' + baTable.form.labelWidth! / 1.8 + 'px)'">
                <span class="fd-form-footer-hint"><Icon name="fa fa-check-circle" /> {{ t('fd.shell.footerHint') }}</span>
                <el-button @click="baTable.toggleForm('')">{{ t('Cancel') }}</el-button>
                <el-button v-blur :loading="baTable.form.submitLoading" @click="baTable.onSubmit(formRef)" type="primary">
                    {{ baTable.form.operateIds && baTable.form.operateIds.length > 1 ? t('Save and edit next item') : t('Save') }}
                </el-button>
            </div>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import { inject, onBeforeUnmount, reactive, ref, useTemplateRef, watch, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FormItem from '/@/components/formItem/index.vue'
import FdFormIntro from '../crud/FdFormIntro.vue'
import FdFormGroup from '../crud/FdFormGroup.vue'
import FdFormAdvanced from '../crud/FdFormAdvanced.vue'
import { buildValidatorData } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'
import { useConfig } from '/@/stores/config'
import { fdApi } from '../crud/fdApi'

const { t } = useI18n()

defineOptions({
    name: 'fd/seo/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    page_key: [buildValidatorData({ name: 'required', title: t('fd.seo.field.page_key.v.label') })],
    page_name: [buildValidatorData({ name: 'required', title: t('fd.seo.field.page_name.v.label') })],
    page_type: [buildValidatorData({ name: 'required', title: t('fd.seo.field.page_type.v.label') })],
})

/* ==================== 页面选项（用于 page_key 下拉）==================== */
const pageOptions = ref<any[]>([])

const loadPages = async () => {
    try {
        const data: any = (await fdApi.seoPages(100)) || {}
        // 场景通配键（含「所有走势图详情页」）与单页键一并进入下拉，
        // 否则新增配置时只能手输 scene:trend:chart，容易漏配。
        const pages = [...(data.pages || []), ...(data.scenes || [])]
        pageOptions.value = pages.map((p: any) => ({
            page_key: p.page_key,
            page_name: p.page_type === 'scene' ? `${p.page_name}（场景）` : p.page_name,
            page_type: p.page_type,
        }))
    } catch {
        /* 页面目录加载失败不阻断表单，手输 page_key 即可 */
    }
}

/* ==================== SEO 预览 ==================== */
const preview = reactive<{ seoTitle: string; keywords: string; description: string }>({
    seoTitle: '',
    keywords: '',
    description: '',
})
const previewLoading = ref(false)

const refreshPreview = async () => {
    const items = baTable.form.items
    const key = (items?.page_key || '').trim()
    if (!key) {
        preview.seoTitle = ''
        preview.keywords = ''
        preview.description = ''
        return
    }
    previewLoading.value = true
    try {
        const res: any = await fdApi.seoPreview(key)
        preview.seoTitle = res?.seo?.pageTitle || ''
        preview.keywords = res?.seo?.keywords || ''
        preview.description = res?.seo?.description || ''
    } catch {
        preview.seoTitle = ''
        preview.keywords = ''
        preview.description = ''
    } finally {
        previewLoading.value = false
    }
}

/* 页面类型切换：global 时锁定 page_key 为 global，并提示 */
const onPageTypeChange = (val: string) => {
    const items = baTable.form.items
    if (val === 'global' && items) {
        items.page_key = 'global'
        items.page_name = items.page_name || '全站默认 SEO'
    }
}

watch(
    () => baTable.form.items?.page_key,
    () => {
        // page_key 变更时自动刷新预览
        void refreshPreview()
    }
)

let previewTimer: ReturnType<typeof setTimeout> | null = null
watch(
    () => baTable.form.items?.seo_title,
    () => {
        if (previewTimer) clearTimeout(previewTimer)
        previewTimer = setTimeout(() => void refreshPreview(), 300)
    }
)
onBeforeUnmount(() => {
    if (previewTimer) clearTimeout(previewTimer)
})

onMounted(() => {
    loadPages()
    // 编辑模式下首次打开即预览
    if (baTable.form.operate === 'Edit') {
        void refreshPreview()
    }
})
</script>

<style scoped lang="scss">
.fd-preview-card {
    padding: 12px 14px;
    background: var(--el-color-primary-light-9);
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--el-border-radius-base);
}
.fd-preview-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 600;
    color: var(--el-text-color-primary);
}
.fd-preview-label {
    color: var(--el-text-color-primary);
}
.fd-preview-body {
    font-size: 12px;
    line-height: 1.8;
}
.fd-preview-row {
    display: flex;
    gap: 10px;
    margin-bottom: 4px;
    span.fd-preview-key {
        flex: 0 0 76px;
        color: var(--el-text-color-secondary);
    }
    b.fd-preview-value {
        color: var(--el-text-color-primary);
        word-break: break-all;
        white-space: pre-wrap;
    }
}
.fd-preview-foot {
    margin-top: 8px;
    font-size: 11px;
    color: var(--el-text-color-secondary);
    line-height: 1.6;
}
</style>
