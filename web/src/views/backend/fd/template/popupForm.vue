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
                    <FdFormGroup title="基础信息" :index="1" :count="6">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.name.v.label')"
                                type="string"
                                v-model="baTable.form.items!.name"
                                prop="name"
                                :placeholder="t('Please input field', { field: t('fd.template.field.name.v.label') })"
                                :tip="t('fd.template.field.name.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.code.v.label')"
                                type="string"
                                v-model="baTable.form.items!.code"
                                prop="code"
                                :placeholder="t('Please input field', { field: t('fd.template.field.code.v.label') })"
                                :tip="t('fd.template.field.code.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.scene.v.label')"
                                type="select"
                                v-model="baTable.form.items!.scene"
                                prop="scene"
                                :placeholder="t('Please select field', { field: t('fd.template.field.scene.v.label') })"
                                :input-attr="{
                                    content: {
                                        global: t('fd.template.field.scene.v.global'),
                                        home: t('fd.template.field.scene.v.home'),
                                        channel: t('fd.template.field.scene.v.channel'),
                                        category: t('fd.template.field.scene.v.category'),
                                        article: t('fd.template.field.scene.v.article'),
                                        lottery: t('fd.template.field.scene.v.lottery'),
                                        trend: t('fd.template.field.scene.v.trend'),
                                        tool: t('fd.template.field.scene.v.tool'),
                                        search: t('fd.template.field.scene.v.search'),
                                        tag: t('fd.template.field.scene.v.tag'),
                                        about: t('fd.template.field.scene.v.about'),
                                        member: t('fd.template.field.scene.v.member'),
                                        other: t('fd.template.field.scene.v.other'),
                                    },
                                }"
                                :tip="t('fd.template.field.scene.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.target.v.label')"
                                type="string"
                                v-model="baTable.form.items!.target"
                                prop="target"
                                :placeholder="t('fd.template.field.target.v.placeholder')"
                                :tip="t('fd.template.field.target.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.weigh.v.label')"
                                type="number"
                                v-model="baTable.form.items!.weigh"
                                prop="weigh"
                                :input-attr="{ step: 1 }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.template.field.status.v.0'), '1': t('fd.template.field.status.v.1') },
                                }"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormGroup title="外观设置" :index="2" :count="4">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.theme.v.label')"
                                type="select"
                                v-model="baTable.form.items!.theme"
                                prop="theme"
                                :placeholder="t('Please select field', { field: t('fd.template.field.theme.v.label') })"
                                :input-attr="{ content: themeContent }"
                                :tip="t('fd.template.field.theme.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.density.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.density"
                                prop="density"
                                :input-attr="{
                                    border: true,
                                    content: {
                                        comfortable: t('fd.template.field.density.v.comfortable'),
                                        compact: t('fd.template.field.density.v.compact'),
                                    },
                                }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.show_index_nav.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.show_index_nav"
                                prop="show_index_nav"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.template.field.show_index_nav.v.0'), '1': t('fd.template.field.show_index_nav.v.1') },
                                }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.show_footer_links.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.show_footer_links"
                                prop="show_footer_links"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.template.field.show_footer_links.v.0'), '1': t('fd.template.field.show_footer_links.v.1') },
                                }"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormAdvanced :count="2">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.template.field.extra_class.v.label')"
                                type="string"
                                v-model="baTable.form.items!.extra_class"
                                prop="extra_class"
                                :placeholder="t('Please input field', { field: t('fd.template.field.extra_class.v.label') })"
                                :tip="t('fd.template.field.extra_class.v.tip')"
                            />
                        </div>
                        <div class="fd-form-cell is-wide">
                            <FormItem
                                :label="t('fd.template.field.remark.v.label')"
                                type="textarea"
                                v-model="baTable.form.items!.remark"
                                prop="remark"
                                :placeholder="t('Please input field', { field: t('fd.template.field.remark.v.label') })"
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
import { inject, onMounted, reactive, ref, useTemplateRef } from 'vue'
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
    name: 'fd/template/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

/** 模板方案直接读模板库，新增独立模板后表单立即可选，无需改代码或语言包 */
const themeContent = ref<Record<string, string>>({
    classic: t('fd.template.field.theme.v.classic'),
    fresh: t('fd.template.field.theme.v.fresh'),
    sunset: t('fd.template.field.theme.v.sunset'),
    night: t('fd.template.field.theme.v.night'),
})
onMounted(() => {
    fdApi
        .templateCatalog()
        .then((catalog) => {
            const list = catalog?.themes || []
            if (list.length) {
                themeContent.value = Object.fromEntries(list.map((item) => [item.code, item.name || item.code]))
            }
        })
        .catch(() => {
            /* 目录接口不可用时保留内置方案兜底，表单仍可保存 */
        })
})

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    name: [buildValidatorData({ name: 'required', title: t('fd.template.field.name.v.label') })],
    code: [buildValidatorData({ name: 'required', title: t('fd.template.field.code.v.label') })],
    scene: [buildValidatorData({ name: 'required', title: t('fd.template.field.scene.v.label') })],
    theme: [buildValidatorData({ name: 'required', title: t('fd.template.field.theme.v.label') })],
})
</script>
