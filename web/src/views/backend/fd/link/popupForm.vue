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
            <div class="ba-operate-form" :class="'ba-' + baTable.form.operate + '-form'">
                <el-form
                    ref="formRef"
                    @keyup.enter="baTable.onSubmit(formRef)"
                    :model="baTable.form.items"
                    :label-position="config.layout.shrink ? 'top' : 'right'"
                    :label-width="baTable.form.labelWidth + 'px'"
                    :rules="rules"
                    v-if="!baTable.form.loading"
                >
                    <FormItem
                        :label="t('fd.link.Group code')"
                        type="string"
                        v-model="baTable.form.items!.group_code"
                        prop="group_code"
                        :placeholder="t('Please input field', { field: t('fd.link.Group code') })"
                    />
                    <FormItem
                        :label="t('fd.link.Link title')"
                        type="string"
                        v-model="baTable.form.items!.title"
                        prop="title"
                        :placeholder="t('Please input field', { field: t('fd.link.Link title') })"
                    />
                    <FormItem
                        :label="t('fd.link.Link url')"
                        type="string"
                        v-model="baTable.form.items!.url"
                        prop="url"
                        :placeholder="t('Please input field', { field: t('fd.link.Link url') })"
                    />
                    <FormItem
                        :label="t('fd.link.Target')"
                        type="string"
                        v-model="baTable.form.items!.target"
                        prop="target"
                        :placeholder="t('Please input field', { field: t('fd.link.Target') })"
                    />
                    <FormItem
                        :label="t('fd.link.Rel')"
                        type="string"
                        v-model="baTable.form.items!.rel"
                        prop="rel"
                        :placeholder="t('Please input field', { field: t('fd.link.Rel') })"
                    />
                    <FormItem
                        :label="t('fd.link.Weigh')"
                        type="number"
                        v-model="baTable.form.items!.weigh"
                        prop="weigh"
                        :input-attr="{ step: 1 }"
                    />
                    <FormItem
                        :label="t('fd.link.Status')"
                        type="radio"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{
                            border: true,
                            content: { '0': t('fd.link.Disable'), '1': t('fd.link.Enable') },
                        }"
                    />
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div :style="'width: calc(100% - ' + baTable.form.labelWidth! / 1.8 + 'px)'">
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
import { buildValidatorData } from '/@/utils/validate'
import type { FormItemRule } from 'element-plus'
import { useConfig } from '/@/stores/config'
const { t } = useI18n()

defineOptions({
    name: 'fd/link/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass



const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    group_code: [buildValidatorData({ name: 'required', title: t('fd.link.Group code') })],
    title: [buildValidatorData({ name: 'required', title: t('fd.link.Link title') })],
    url: [buildValidatorData({ name: 'required', title: t('fd.link.Link url') })],
})

</script>
