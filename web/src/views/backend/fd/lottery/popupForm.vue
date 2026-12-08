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
                    <FdFormIntro :required-count="2" />
                    <FdFormGroup title="基础信息" :index="1" :count="12">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.code.v.label')"
                                type="string"
                                v-model="baTable.form.items!.code"
                                prop="code"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.code.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.name.v.label')"
                                type="string"
                                v-model="baTable.form.items!.name"
                                prop="name"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.name.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.short_name.v.label')"
                                type="string"
                                v-model="baTable.form.items!.short_name"
                                prop="short_name"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.short_name.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.icon.v.label')"
                                type="string"
                                v-model="baTable.form.items!.icon"
                                prop="icon"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.icon.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.color.v.label')"
                                type="color"
                                v-model="baTable.form.items!.color"
                                prop="color"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.draw_rule.v.label')"
                                type="string"
                                v-model="baTable.form.items!.draw_rule"
                                prop="draw_rule"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.draw_rule.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.official_url.v.label')"
                                type="string"
                                v-model="baTable.form.items!.official_url"
                                prop="official_url"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.official_url.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.seo_title.v.label')"
                                type="string"
                                v-model="baTable.form.items!.seo_title"
                                prop="seo_title"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.seo_title.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.keywords.v.label')"
                                type="string"
                                v-model="baTable.form.items!.keywords"
                                prop="keywords"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.keywords.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.description.v.label')"
                                type="string"
                                v-model="baTable.form.items!.description"
                                prop="description"
                                :placeholder="t('Please input field', { field: t('fd.lottery.field.description.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.weigh.v.label')"
                                type="number"
                                v-model="baTable.form.items!.weigh"
                                prop="weigh"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.lottery.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.lottery.field.status.v.0'), '1': t('fd.lottery.field.status.v.1') },
                                }"
                            />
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
import { inject, reactive, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FormItem from '/@/components/formItem/index.vue'
import FdFormIntro from '../crud/FdFormIntro.vue'
import FdFormGroup from '../crud/FdFormGroup.vue'
import { buildValidatorData } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'
import { useConfig } from '/@/stores/config'

const { t } = useI18n()

defineOptions({
    name: 'fd/lottery/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    code: [buildValidatorData({ name: 'required', title: t('fd.lottery.field.code.v.label') })],
    name: [buildValidatorData({ name: 'required', title: t('fd.lottery.field.name.v.label') })],
})
</script>
