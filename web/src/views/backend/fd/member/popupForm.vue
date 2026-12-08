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
                    <FdFormGroup title="基础信息" :index="1" :count="6">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.member.field.username.v.label')"
                                type="string"
                                v-model="baTable.form.items!.username"
                                prop="username"
                                :placeholder="t('Please input field', { field: t('fd.member.field.username.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                v-if="baTable.form.operate == 'Add'"
                                :label="t('fd.member.field.password.v.label')"
                                type="password"
                                v-model="baTable.form.items!.password"
                                prop="password"
                                :placeholder="t('Please input field', { field: t('fd.member.field.password.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.member.field.nickname.v.label')"
                                type="string"
                                v-model="baTable.form.items!.nickname"
                                prop="nickname"
                                :placeholder="t('Please input field', { field: t('fd.member.field.nickname.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.member.field.mobile.v.label')"
                                type="string"
                                v-model="baTable.form.items!.mobile"
                                prop="mobile"
                                :placeholder="t('Please input field', { field: t('fd.member.field.mobile.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.member.field.email.v.label')"
                                type="string"
                                v-model="baTable.form.items!.email"
                                prop="email"
                                :placeholder="t('Please input field', { field: t('fd.member.field.email.v.label') })"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.member.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.member.field.status.v.0'), '1': t('fd.member.field.status.v.1') },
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
    name: 'fd/member/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    username: [buildValidatorData({ name: 'required', title: t('fd.member.field.username.v.label') })],
    password: [buildValidatorData({ name: 'required', title: t('fd.member.field.password.v.label') })],
})
</script>
