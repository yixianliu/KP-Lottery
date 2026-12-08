<template>
    <el-dialog
        class="ba-operate-dialog"
        :close-on-click-modal="false"
        :destroy-on-close="true"
        :model-value="['Add', 'Edit'].includes(baTable.form.operate!)"
        @close="baTable.toggleForm"
    >
        <template #header>
            <div class="title">{{ baTable.form.operate ? t(baTable.form.operate) : '' }}</div>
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
                    <FdFormGroup title="提交信息" :index="1" :count="4">
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seosubmit.field.engine.v.label')" type="string" v-model="baTable.form.items!.engine" prop="engine" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seosubmit.field.engine_name.v.label')" type="string" v-model="baTable.form.items!.engine_name" prop="engine_name" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seosubmit.field.submit_type.v.label')" type="select" v-model="baTable.form.items!.submit_type" prop="submit_type"
                                :input-attr="{ content: { url: '网址清单', sitemap: '站点地图' } }" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seosubmit.field.url_count.v.label')" type="number" v-model="baTable.form.items!.url_count" prop="url_count" />
                        </div>
                    </FdFormGroup>
                    <FdFormAdvanced :count="3">
                        <div class="fd-form-cell is-wide">
                            <FormItem :label="t('fd.seosubmit.field.result.v.label')" type="textarea" v-model="baTable.form.items!.result" prop="result" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seosubmit.field.status.v.label')" type="radio" v-model="baTable.form.items!.status" prop="status"
                                :input-attr="{ border: true, content: { '0': '待提交', '1': '已提交', '2': '失败' } }" />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem :label="t('fd.seosubmit.field.operator.v.label')" type="string" v-model="baTable.form.items!.operator" prop="operator" />
                        </div>
                    </FdFormAdvanced>
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div class="fd-form-footer">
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

defineOptions({ name: 'fd/seosubmit/popupForm' })

const { t } = useI18n()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    engine: [buildValidatorData({ name: 'required', title: t('fd.seosubmit.field.engine.v.label') })],
})
</script>
