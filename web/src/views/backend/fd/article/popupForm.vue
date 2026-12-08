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
                    <FdFormGroup title="内容归属" :index="1" :count="5">
                        <div class="fd-form-cell is-linked">
                            <FormItem
                                :label="t('fd.article.field.lottery_id.v.label')"
                                type="remoteSelect"
                                v-model="baTable.form.items!.lottery_id"
                                prop="lottery_id"
                                :placeholder="t('Please select field', { field: t('fd.article.field.lottery_id.v.label') })"
                                :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/fd.Lottery/index' }"
                                :block-help="t('fd.article.field.lottery_id.v.help')"
                            />
                        </div>
                        <div class="fd-form-cell is-linked">
                            <FormItem
                                :key="'fd-category-' + (baTable.form.items!.lottery_id || 0)"
                                :label="t('fd.article.field.category_id.v.label')"
                                type="remoteSelect"
                                v-model="baTable.form.items!.category_id"
                                prop="category_id"
                                :placeholder="t('Please select field', { field: t('fd.article.field.category_id.v.label') })"
                                :input-attr="{
                                    pk: 'id',
                                    field: 'name',
                                    remoteUrl: '/admin/fd.Category/select',
                                    params: { lottery_id: baTable.form.items!.lottery_id || '' },
                                }"
                            />
                        </div>
                        <div class="fd-form-cell is-wide fd-form-link-hint">
                            <span class="fd-form-link-hint__dot" />
                            {{ t('fd.article.field.category_id.v.help') }}
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.title.v.label')"
                                type="string"
                                v-model="baTable.form.items!.title"
                                prop="title"
                                :placeholder="t('fd.article.field.title.v.placeholder')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.article.field.status.v.0'), '1': t('fd.article.field.status.v.1') },
                                }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.publish_time.v.label')"
                                type="datetime"
                                v-model="baTable.form.items!.publish_time"
                                prop="publish_time"
                                :block-help="t('fd.article.field.publish_time.v.help')"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormGroup title="正文信息" :index="2" :count="3">
                        <div class="fd-form-cell is-wide">
                            <FormItem
                                :label="t('fd.article.field.summary.v.label')"
                                type="textarea"
                                v-model="baTable.form.items!.summary"
                                prop="summary"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.content_format.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.content_format"
                                prop="content_format"
                                :input-attr="{
                                    border: true,
                                    content: {
                                        markdown: t('fd.article.field.content_format.v.markdown'),
                                        html: t('fd.article.field.content_format.v.html'),
                                    },
                                }"
                                :tip="t('fd.article.field.content_format.v.tip')"
                                :block-help="t('fd.article.field.content_format.v.help')"
                            />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem
                                :label="t('fd.article.field.content.v.label')"
                                type="editor"
                                v-model="baTable.form.items!.content"
                                prop="content"
                                :input-attr="{ editorType: 'md-v3', preview: true, language: 'zh-CN', height: '420px' }"
                                :block-help="t('fd.article.field.content.v.help')"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormGroup title="SEO 与展示" :index="3" :count="5">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.keywords.v.label')"
                                type="string"
                                v-model="baTable.form.items!.keywords"
                                prop="keywords"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.description.v.label')"
                                type="string"
                                v-model="baTable.form.items!.description"
                                prop="description"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.article.field.image.v.label')" type="string" v-model="baTable.form.items!.image" prop="image" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.article.field.badge.v.label')" type="string" v-model="baTable.form.items!.badge" prop="badge" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.tags.v.label')"
                                type="string"
                                v-model="baTable.form.items!.tags"
                                prop="tags"
                                :tip="t('fd.article.field.tags.v.tip')"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormAdvanced :count="7">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.url.v.label')"
                                type="string"
                                v-model="baTable.form.items!.url"
                                prop="url"
                                :placeholder="t('fd.article.field.url.v.placeholder')"
                                :block-help="t('fd.article.field.url.v.help')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.short_title.v.label')"
                                type="string"
                                v-model="baTable.form.items!.short_title"
                                prop="short_title"
                                :placeholder="t('fd.article.field.short_title.v.placeholder')"
                                :block-help="t('fd.article.field.short_title.v.help')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.author.v.label')"
                                type="string"
                                v-model="baTable.form.items!.author"
                                prop="author"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.source.v.label')"
                                type="string"
                                v-model="baTable.form.items!.source"
                                prop="source"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.views.v.label')"
                                type="number"
                                v-model="baTable.form.items!.views"
                                prop="views"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.digg.v.label')"
                                type="number"
                                v-model="baTable.form.items!.digg"
                                prop="digg"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.article.field.hot_rank.v.label')"
                                type="number"
                                v-model="baTable.form.items!.hot_rank"
                                prop="hot_rank"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                    </FdFormAdvanced>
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
import { inject, reactive, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FormItem from '/@/components/formItem/index.vue'
import FdFormIntro from '../crud/FdFormIntro.vue'
import FdFormGroup from '../crud/FdFormGroup.vue'
import FdFormAdvanced from '../crud/FdFormAdvanced.vue'
import { buildValidatorData } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'
import { useConfig } from '/@/stores/config'

const { t } = useI18n()

defineOptions({
    name: 'fd/article/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    lottery_id: [buildValidatorData({ name: 'required', title: t('fd.article.field.lottery_id.v.label') })],
    category_id: [buildValidatorData({ name: 'required', title: t('fd.article.field.category_id.v.label') })],
    title: [buildValidatorData({ name: 'required', title: t('fd.article.field.title.v.label') })],
})

// 所属彩种变化时清空已选栏目并强制重建下拉（remoteSelect 不 watch params），
// 只保留「彩种 → 栏目」单向联动；编辑态首帧赋值不会进入该分支。
watch(
    () => baTable.form.items!.lottery_id,
    (lotteryId, oldLotteryId) => {
        if (oldLotteryId && String(lotteryId) !== String(oldLotteryId)) {
            baTable.form.items!.category_id = ''
        }
    }
)
</script>

<style scoped lang="scss">
.fd-form-cell.is-linked :deep(.el-form-item) {
    margin-bottom: 8px;
}
.fd-form-link-hint {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-top: -2px;
    margin-bottom: 12px;
    padding: 6px 10px;
    font-size: 12px;
    line-height: 1.6;
    color: var(--el-text-color-secondary);
    background: var(--el-fill-color-lighter);
    border-radius: var(--el-border-radius-base);
}
.fd-form-link-hint__dot {
    width: 6px;
    height: 6px;
    flex: 0 0 6px;
    border-radius: 50%;
    background: var(--el-color-primary);
}
</style>
