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
                    <FdFormIntro :required-count="4" />
                    <FdFormGroup :title="t('fd.trend.form.sectionEntry')" :index="1" :count="2">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.trend.field.lottery_id.v.label')"
                                type="remoteSelect"
                                v-model="baTable.form.items!.lottery_id"
                                prop="lottery_id"
                                :placeholder="t('Please select field', { field: t('fd.trend.field.lottery_id.v.label') })"
                                :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/fd.Lottery/index' }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.trend.field.code.v.label')"
                                type="string"
                                v-model="baTable.form.items!.code"
                                prop="code"
                                :placeholder="t('Please input field', { field: t('fd.trend.field.code.v.label') })"
                            />
                        </div>
                    </FdFormGroup>

                    <FdFormGroup :title="t('fd.trend.form.sectionDisplay')" :index="2" :count="3">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.trend.field.name.v.label')"
                                type="string"
                                v-model="baTable.form.items!.name"
                                prop="name"
                                :placeholder="t('Please input field', { field: t('fd.trend.field.name.v.label') })"
                                :input-attr="{ tip: t('fd.trend.form.nameTip') }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.trend.field.group_name.v.label')"
                                type="string"
                                v-model="baTable.form.items!.group_name"
                                prop="group_name"
                                :placeholder="t('Please input field', { field: t('fd.trend.field.group_name.v.label') })"
                                :input-attr="{ tip: t('fd.trend.form.groupTip') }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.trend.field.url.v.label')"
                                type="string"
                                v-model="baTable.form.items!.url"
                                prop="url"
                                :placeholder="t('Please input field', { field: t('fd.trend.field.url.v.label') })"
                                :input-attr="{
                                    tip: t('fd.trend.tip.url'),
                                }"
                            />
                        </div>
                    </FdFormGroup>

                    <FdFormGroup :title="t('fd.trend.form.sectionPublish')" :index="3" :count="2">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.trend.field.weigh.v.label')"
                                type="number"
                                v-model="baTable.form.items!.weigh"
                                prop="weigh"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.trend.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.trend.field.status.v.0'), '1': t('fd.trend.field.status.v.1') },
                                }"
                            />
                        </div>
                    </FdFormGroup>

                    <!-- 前台呈现即时预览：保存前即可确认「彩种 / 分组 / 名称」是否一致 -->
                    <div class="fd-trend-preview">
                        <div class="fd-trend-preview-head">
                            <Icon name="fa fa-eye" />
                            <span>{{ t('fd.trend.form.previewTitle') }}</span>
                        </div>
                        <div class="fd-trend-preview-path">
                            <span>{{ previewLottery }}</span>
                            <i>/</i>
                            <span>{{ previewGroup }}</span>
                            <i>/</i>
                            <b>{{ previewName }}</b>
                        </div>
                        <div class="fd-trend-preview-url">{{ previewUrl || t('fd.trend.form.previewEmpty') }}</div>
                    </div>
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
import { computed, inject, reactive, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FormItem from '/@/components/formItem/index.vue'
import FdFormIntro from '../crud/FdFormIntro.vue'
import FdFormGroup from '../crud/FdFormGroup.vue'
import { lookupLabel } from '../crud/fdLookups'
import { buildValidatorData } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'
import { useConfig } from '/@/stores/config'

const { t } = useI18n()

defineOptions({
    name: 'fd/trend/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const previewLottery = computed(() => lookupLabel('lotteries', baTable.form.items?.lottery_id, '—'))
const previewGroup = computed(() => baTable.form.items?.group_name || '—')
const previewName = computed(() => baTable.form.items?.name || '—')
const previewUrl = computed(() => String(baTable.form.items?.url || ''))

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    lottery_id: [buildValidatorData({ name: 'required', title: t('fd.trend.field.lottery_id.v.label') })],
    code: [buildValidatorData({ name: 'required', title: t('fd.trend.field.code.v.label') })],
    name: [buildValidatorData({ name: 'required', title: t('fd.trend.field.name.v.label') })],
    url: [
        buildValidatorData({ name: 'required', title: t('fd.trend.field.url.v.label') }),
        {
            validator: (_rule: any, value: any, callback: any) => {
                const url = String(value || '').trim()
                if (!url) return callback()
                if (!/^\/zoushi-chart\/[a-zA-Z0-9_-]+\/[a-zA-Z0-9_-]+\/?$/.test(url)) {
                    return callback(new Error(t('fd.trend.form.urlInvalid')))
                }
                callback()
            },
            trigger: 'blur',
        },
    ],
})
</script>

<style scoped lang="scss">
.fd-trend-preview {
    margin-top: 14px;
    padding: 12px 14px;
    border: 1px dashed var(--el-border-color);
    border-radius: 8px;
    background: var(--el-fill-color-lighter);
}
.fd-trend-preview-head {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 8px;
    color: var(--el-text-color-secondary);
    font-size: 12px;
    font-weight: 600;
}
.fd-trend-preview-path {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    font-size: 13px;

    i {
        color: var(--el-text-color-placeholder);
        font-style: normal;
    }
    b {
        color: var(--el-color-primary);
    }
}
.fd-trend-preview-url {
    margin-top: 6px;
    color: var(--el-text-color-secondary);
    font-size: 11px;
    word-break: break-all;
}
</style>
