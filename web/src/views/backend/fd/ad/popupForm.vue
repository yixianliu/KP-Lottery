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
                        :label="t('fd.ad.Position')"
                        type="string"
                        v-model="baTable.form.items!.position"
                        prop="position"
                        :placeholder="t('Please input field', { field: t('fd.ad.Position') })"
                    />
                    <FormItem
                        :label="t('fd.ad.Ad title')"
                        type="string"
                        v-model="baTable.form.items!.title"
                        prop="title"
                        :placeholder="t('Please input field', { field: t('fd.ad.Ad title') })"
                    />
                    <FormItem
                        :label="t('fd.ad.Image')"
                        type="string"
                        v-model="baTable.form.items!.image"
                        prop="image"
                        :placeholder="t('Please input field', { field: t('fd.ad.Image') })"
                    />
                    <FormItem
                        :label="t('fd.ad.Jump link')"
                        type="string"
                        v-model="baTable.form.items!.url"
                        prop="url"
                        :placeholder="t('Please input field', { field: t('fd.ad.Jump link') })"
                    />
                    <FormItem
                        :label="t('fd.ad.Weigh')"
                        type="number"
                        v-model="baTable.form.items!.weigh"
                        prop="weigh"
                        :input-attr="{ step: 1 }"
                    />
                    <FormItem
                        :label="t('fd.ad.Status')"
                        type="radio"
                        v-model="baTable.form.items!.status"
                        prop="status"
                        :input-attr="{
                            border: true,
                            content: { '0': t('fd.ad.Disable'), '1': t('fd.ad.Enable') },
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
    name: 'fd/ad/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass



const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    position: [buildValidatorData({ name: 'required', title: t('fd.ad.Position') })],
    title: [buildValidatorData({ name: 'required', title: t('fd.ad.Ad title') })],
})

</script>
