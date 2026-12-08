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
                    <FdFormGroup title="基础信息" :index="1" :count="6">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.lottery_id.v.label')"
                                type="remoteSelect"
                                v-model="baTable.form.items!.lottery_id"
                                prop="lottery_id"
                                :placeholder="t('Please select field', { field: t('fd.draw.field.lottery_id.v.label') })"
                                :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/fd.Lottery/index' }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.issue.v.label')"
                                type="string"
                                v-model="baTable.form.items!.issue"
                                prop="issue"
                                :placeholder="t('Please input field', { field: t('fd.draw.field.issue.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.numbers.v.label')"
                                type="string"
                                v-model="baTable.form.items!.numbers"
                                prop="numbers"
                                :placeholder="t('Please input field', { field: t('fd.draw.field.numbers.v.label') })"
                                :block-help="t('fd.draw.numbersHelp')"
                            />
                        </div>
                        <div class="fd-form-cell is-wide fd-derive-preview" v-if="derivePreview">
                            <span class="fd-derive-preview__label">{{ t('fd.shell.derivePreview') }}</span>
                            <el-tag type="info" effect="plain" size="small">
                                {{ t('fd.draw.derivePreview', derivePreview) }}
                            </el-tag>
                            <span class="fd-derive-preview__hint">{{ t('fd.shell.deriveHint') }}</span>
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.kaiji.v.label')"
                                type="string"
                                v-model="baTable.form.items!.kaiji"
                                prop="kaiji"
                                :placeholder="t('Please input field', { field: t('fd.draw.field.kaiji.v.label') })"
                                :block-help="t('fd.draw.machineHelp')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.trial.v.label')"
                                type="string"
                                v-model="baTable.form.items!.trial"
                                prop="trial"
                                :placeholder="t('Please input field', { field: t('fd.draw.field.trial.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.prize.v.label')"
                                type="string"
                                v-model="baTable.form.items!.prize"
                                prop="prize"
                                :placeholder="t('Please input field', { field: t('fd.draw.field.prize.v.label') })"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormAdvanced :count="7">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.sum_value.v.label')"
                                type="number"
                                v-model="baTable.form.items!.sum_value"
                                prop="sum_value"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.span_value.v.label')"
                                type="number"
                                v-model="baTable.form.items!.span_value"
                                prop="span_value"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.draw_date.v.label')"
                                type="date"
                                v-model="baTable.form.items!.draw_date"
                                prop="draw_date"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.weekday.v.label')"
                                type="string"
                                v-model="baTable.form.items!.weekday"
                                prop="weekday"
                                :placeholder="t('Please input field', { field: t('fd.draw.field.weekday.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem
                                :label="t('fd.draw.field.detail.v.label')"
                                type="textarea"
                                v-model="baTable.form.items!.detail"
                                prop="detail"
                                :placeholder="t('Please input field', { field: t('fd.draw.field.detail.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.weigh.v.label')"
                                type="number"
                                v-model="baTable.form.items!.weigh"
                                prop="weigh"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.draw.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.draw.field.status.v.0'), '1': t('fd.draw.field.status.v.1') },
                                }"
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
import { inject, reactive, ref, useTemplateRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FormItem from '/@/components/formItem/index.vue'
import FdFormIntro from '../crud/FdFormIntro.vue'
import FdFormGroup from '../crud/FdFormGroup.vue'
import FdFormAdvanced from '../crud/FdFormAdvanced.vue'
import { fdApi } from '../crud/fdApi'
import { buildValidatorData } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'
import { useConfig } from '/@/stores/config'

const { t } = useI18n()

defineOptions({
    name: 'fd/draw/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    lottery_id: [buildValidatorData({ name: 'required', title: t('fd.draw.field.lottery_id.v.label') })],
    issue: [buildValidatorData({ name: 'required', title: t('fd.draw.field.issue.v.label') })],
    numbers: [
        buildValidatorData({ name: 'required', title: t('fd.draw.field.numbers.v.label') }),
        { pattern: /^[\d\s,，、;；]+$/, message: t('fd.draw.numbersHelp'), trigger: 'blur' },
    ],
})

/**
 * 号码 / 日期变化后由服务端统一派生和值、跨度与星期（与自动采集同一算法）。
 * 输入防抖 250ms；接口异常时只隐藏预览，不阻塞表单填写与提交。
 */
const derivePreview = ref<{ sum: number; span: number; weekday: string } | null>(null)
let deriveTimer = 0
/** 编辑态首次派生只做预览，不覆盖历史值；真正改动号码/日期后才回填 */
let skipNextFill = false

watch(
    () => [baTable.form.items?.numbers, baTable.form.items?.draw_date],
    () => {
        window.clearTimeout(deriveTimer)
        deriveTimer = window.setTimeout(async () => {
            const items: anyObj = baTable.form.items ?? {}
            const numbers = String(items.numbers ?? '')
            const drawDate = String(items.draw_date ?? '')
            if (!numbers && !drawDate) {
                derivePreview.value = null
                return
            }
            try {
                const result = await fdApi.deriveNumbers(numbers, drawDate)
                const preview = {
                    sum: Number(result?.sum_value ?? 0),
                    span: Number(result?.span_value ?? 0),
                    weekday: String(result?.weekday ?? ''),
                }
                derivePreview.value = preview
                if (skipNextFill) {
                    skipNextFill = false
                } else {
                    items.sum_value = preview.sum
                    items.span_value = preview.span
                    items.weekday = preview.weekday
                }
            } catch {
                derivePreview.value = null
            }
        }, 250)
    }
)

watch(
    () => baTable.form.operate,
    (operate) => {
        window.clearTimeout(deriveTimer)
        derivePreview.value = null
        skipNextFill = operate === 'Edit'
    }
)
</script>

<style scoped lang="scss">
.fd-derive-preview {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    padding: 6px 10px;
    border-radius: 6px;
    background: var(--el-fill-color-light);

    &__label {
        color: var(--el-text-color-primary);
        font-size: 12px;
        font-weight: 600;
    }

    &__hint {
        color: var(--el-text-color-secondary);
        font-size: 12px;
    }
}
</style>
