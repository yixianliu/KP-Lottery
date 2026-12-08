<template>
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
            <div class="ba-operate-form" :class="'ba-' + baTable.form.operate + '-form'">
                <el-form
                    ref="formRef"
                    @keyup.enter="baTable.onSubmit(formRef)"
                    :model="baTable.form.items"
                    :label-width="baTable.form.labelWidth + 'px'"
                    :rules="rules"
                    v-if="!baTable.form.loading"
                >
                    <FdFormGroup title="基础信息" :index="1" :count="4">
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seoengine.field.engine.v.label')" type="string" v-model="baTable.form.items!.engine" prop="engine"
                                :placeholder="t('fd.seoengine.field.engine.v.placeholder')" :disabled="baTable.form.operate === 'Edit'" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seoengine.field.name.v.label')" type="string" v-model="baTable.form.items!.name" prop="name" />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem :label="t('fd.seoengine.field.site_url.v.label')" type="string" v-model="baTable.form.items!.site_url" prop="site_url" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seoengine.field.weigh.v.label')" type="number" v-model="baTable.form.items!.weigh" prop="weigh" :input-attr="{ step: 1 }" />
                        </div>
                    </FdFormGroup>
                    <FdFormGroup title="站点验证" :index="2" :count="3">
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seoengine.field.verify_type.v.label')" type="select" v-model="baTable.form.items!.verify_type" prop="verify_type"
                                :input-attr="{ content: { meta: 'Meta 标签', file: '验证文件', none: '无需验证' } }" />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem :label="t('fd.seoengine.field.verify_content.v.label')" type="string" v-model="baTable.form.items!.verify_content" prop="verify_content"
                                :placeholder="t('fd.seoengine.field.verify_content.v.placeholder')" :tip="t('fd.seoengine.field.verify_content.v.tip')" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seoengine.field.verify_file.v.label')" type="string" v-model="baTable.form.items!.verify_file" prop="verify_file" />
                        </div>
                    </FdFormGroup>
                    <FdFormAdvanced :count="3">
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seoengine.field.filing_required.v.label')" type="radio" v-model="baTable.form.items!.filing_required" prop="filing_required"
                                :input-attr="{ border: true, content: { '0': '无需备案', '1': '需要备案' } }"
                                :tip="t('fd.seoengine.field.filing_required.v.tip')" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seoengine.field.enabled.v.label')" type="radio" v-model="baTable.form.items!.enabled" prop="enabled"
                                :input-attr="{ border: true, content: { '0': '未启用', '1': '已启用' } }" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seoengine.field.status.v.label')" type="radio" v-model="baTable.form.items!.status" prop="status"
                                :input-attr="{ border: true, content: { '0': '禁用', '1': '启用' } }" />
                        </div>
                    </FdFormAdvanced>
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div class="fd-form-footer">
                <span class="fd-form-footer-hint"><Icon name="fa fa-check-circle" /> {{ t('fd.shell.footerHint') }}</span>
                <el-button @click="baTable.toggleForm('')">{{ t('Cancel') }}</el-button>
                <el-button v-blur :loading="baTable.form.submitLoading" @click="baTable.onSubmit(formRef)" type="primary">{{ t('Save') }}</el-button>
            </div>
        </template>
    </el-dialog>
</template>

<script setup lang="ts">
import { inject, reactive, useTemplateRef } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FormItem from '/@/components/formItem/index.vue'
import FdFormGroup from '../crud/FdFormGroup.vue'
import FdFormAdvanced from '../crud/FdFormAdvanced.vue'
import { buildValidatorData } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'

defineOptions({ name: 'fd/seoengine/popupForm' })

const { t } = useI18n()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    engine: [buildValidatorData({ name: 'required', title: t('fd.seoengine.field.engine.v.label') })],
    name: [buildValidatorData({ name: 'required', title: t('fd.seoengine.field.name.v.label') })],
})
</script>
