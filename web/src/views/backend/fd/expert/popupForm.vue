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
                    <FdFormGroup title="基础信息" :index="1" :count="10">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.member_id.v.label')"
                                type="number"
                                v-model="baTable.form.items!.member_id"
                                prop="member_id"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.realname.v.label')"
                                type="string"
                                v-model="baTable.form.items!.realname"
                                prop="realname"
                                :placeholder="t('Please input field', { field: t('fd.expert.field.realname.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.mobile.v.label')"
                                type="string"
                                v-model="baTable.form.items!.mobile"
                                prop="mobile"
                                :placeholder="t('Please input field', { field: t('fd.expert.field.mobile.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.email.v.label')"
                                type="string"
                                v-model="baTable.form.items!.email"
                                prop="email"
                                :placeholder="t('Please input field', { field: t('fd.expert.field.email.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.qq.v.label')"
                                type="string"
                                v-model="baTable.form.items!.qq"
                                prop="qq"
                                :placeholder="t('Please input field', { field: t('fd.expert.field.qq.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem
                                :label="t('fd.expert.field.intro.v.label')"
                                type="textarea"
                                v-model="baTable.form.items!.intro"
                                prop="intro"
                                :placeholder="t('Please input field', { field: t('fd.expert.field.intro.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.category_id.v.label')"
                                type="number"
                                v-model="baTable.form.items!.category_id"
                                prop="category_id"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.audit_status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.audit_status"
                                prop="audit_status"
                                :input-attr="{
                                    border: true,
                                    content: {
                                        '0': t('fd.expert.field.audit_status.v.0'),
                                        '1': t('fd.expert.field.audit_status.v.1'),
                                        '2': t('fd.expert.field.audit_status.v.2'),
                                    },
                                }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.remark.v.label')"
                                type="string"
                                v-model="baTable.form.items!.remark"
                                prop="remark"
                                :placeholder="t('Please input field', { field: t('fd.expert.field.remark.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.expert.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.expert.field.status.v.0'), '1': t('fd.expert.field.status.v.1') },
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
    name: 'fd/expert/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    realname: [buildValidatorData({ name: 'required', title: t('fd.expert.field.realname.v.label') })],
    mobile: [buildValidatorData({ name: 'required', title: t('fd.expert.field.mobile.v.label') })],
})
</script>
