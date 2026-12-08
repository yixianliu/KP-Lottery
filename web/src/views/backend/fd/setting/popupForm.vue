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
                    <!-- 基础信息：名称/标题/值，日常最常用 -->
                    <FdFormGroup title="基础信息" :index="1" :count="3">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.setting.field.name.v.label')"
                                type="string"
                                v-model="baTable.form.items!.name"
                                prop="name"
                                :placeholder="t('Please input field', { field: t('fd.setting.field.name.v.label') })"
                                tip="仅支持字母、数字和下划线，全站唯一，不可重复"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.setting.field.title.v.label')"
                                type="string"
                                v-model="baTable.form.items!.title"
                                prop="title"
                                :placeholder="t('Please input field', { field: t('fd.setting.field.title.v.label') })"
                                tip="在前台页面和后台列表中展示的配置名称"
                            />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem
                                :label="t('fd.setting.field.value.v.label')"
                                type="textarea"
                                v-model="baTable.form.items!.value"
                                prop="value"
                                :placeholder="t('Please input field', { field: t('fd.setting.field.value.v.label') })"
                                :input-attr="{ maxlength: 2000 }"
                                tip="配置的具体值，保存后前台即时生效"
                            />
                        </div>
                    </FdFormGroup>
                    <!-- 高级选项：分组/权重/状态，一般无需修改 -->
                    <FdFormGroup title="高级选项" :index="2" :count="3">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.setting.field.group_code.v.label')"
                                type="select"
                                v-model="baTable.form.items!.group_code"
                                prop="group_code"
                                :input-attr="{ content: { base: t('fd.setting.groups.base'), seo: t('fd.setting.groups.seo'), collect: t('fd.setting.groups.collect') } }"
                                tip="配置所属分组，用于后台列表分类展示"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.setting.field.weigh.v.label')"
                                type="number"
                                v-model="baTable.form.items!.weigh"
                                prop="weigh"
                                :input-attr="{ step: 1, min: 0, max: 9999 }"
                                tip="数值越大越靠前，相同分组内按权重降序排列"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.setting.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.setting.field.status.v.0'), '1': t('fd.setting.field.status.v.1') },
                                }"
                                tip="禁用后前台不再读取该配置"
                            />
                        </div>
                    </FdFormGroup>
                </el-form>
            </div>
        </el-scrollbar>
        <template #footer>
            <div class="fd-form-footer" :style="'width: calc(100% - ' + baTable.form.labelWidth! / 1.8 + 'px)'">
                <span class="fd-form-footer-hint"><Icon name="fa fa-check-circle" /> {{ t('fd.shell.footerHint') }}</span>
                <span class="fd-form-footer-hint fd-form-footer-hint-info">{{ t('fd.setting.footer.searchLinkage') }}</span>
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
    name: 'fd/setting/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    name: [
        buildValidatorData({ name: 'required', title: t('fd.setting.field.name.v.label') }),
        { pattern: /^[a-zA-Z0-9_]+$/, message: t('fd.setting.validate.nameAlphaDash'), trigger: 'blur' },
        { max: 60, message: t('fd.setting.validate.nameMax'), trigger: 'blur' },
    ],
    title: [
        buildValidatorData({ name: 'required', title: t('fd.setting.field.title.v.label') }),
        { max: 120, message: t('fd.setting.validate.titleMax'), trigger: 'blur' },
    ],
    value: [{ max: 2000, message: t('fd.setting.validate.valueMax'), trigger: 'blur' }],
    weigh: [
        buildValidatorData({ name: 'number', title: t('fd.setting.field.weigh.v.label') }),
        { min: 0, max: 9999, type: 'number', message: t('fd.setting.validate.weighRange'), trigger: 'blur' },
    ],
})
</script>
