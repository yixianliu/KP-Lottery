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
                    <FdFormIntro :required-count="3" />
                    <FdFormGroup title="基础信息" :index="1" :count="5">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.lottery_id.v.label')"
                                type="remoteSelect"
                                v-model="baTable.form.items!.lottery_id"
                                prop="lottery_id"
                                :placeholder="t('Please select field', { field: t('fd.category.field.lottery_id.v.label') })"
                                :input-attr="{ pk: 'id', field: 'name', remoteUrl: '/admin/fd.Lottery/index' }"
                                :block-help="t('fd.category.field.lottery_id.v.help')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.name.v.label')"
                                type="string"
                                v-model="baTable.form.items!.name"
                                prop="name"
                                :placeholder="t('fd.category.field.name.v.placeholder')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.code.v.label')"
                                type="string"
                                v-model="baTable.form.items!.code"
                                prop="code"
                                :placeholder="t('fd.category.field.code.v.placeholder')"
                                :block-help="t('fd.category.field.code.v.help')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.pid.v.label')"
                                type="select"
                                v-model="baTable.form.items!.pid"
                                prop="pid"
                                :input-attr="{
                                    content: parentOptions,
                                    filterable: true,
                                    clearable: true,
                                    'filter-placeholder': t('fd.category.field.pid.v.pickerTip'),
                                }"
                                :block-help="t('fd.category.field.pid.v.help') + t('fd.category.field.pid.v.pickerTip')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.status.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.status"
                                prop="status"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.category.field.status.v.0'), '1': t('fd.category.field.status.v.1') },
                                }"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormGroup title="展示设置" :index="2" :count="3">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.is_nav.v.label')"
                                type="radio"
                                v-model="baTable.form.items!.is_nav"
                                prop="is_nav"
                                :input-attr="{
                                    border: true,
                                    content: { '0': t('fd.category.field.is_nav.v.0'), '1': t('fd.category.field.is_nav.v.1') },
                                }"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.weigh.v.label')"
                                type="number"
                                v-model="baTable.form.items!.weigh"
                                prop="weigh"
                                :input-attr="{ step: 1 }"
                                :block-help="t('fd.category.field.weigh.v.help')"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.icon.v.label')"
                                type="string"
                                v-model="baTable.form.items!.icon"
                                prop="icon"
                                :placeholder="t('fd.category.field.icon.v.placeholder')"
                            />
                        </div>
                    </FdFormGroup>
                    <FdFormAdvanced :count="3">
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.seo_title.v.label')"
                                type="string"
                                v-model="baTable.form.items!.seo_title"
                                prop="seo_title"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.keywords.v.label')"
                                type="string"
                                v-model="baTable.form.items!.keywords"
                                prop="keywords"
                            />
                        </div>
                        <div class="fd-form-cell">
                            <FormItem
                                :label="t('fd.category.field.description.v.label')"
                                type="string"
                                v-model="baTable.form.items!.description"
                                prop="description"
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
import { inject, onMounted, reactive, useTemplateRef } from 'vue'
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
    name: 'fd/category/popupForm',
})

const config = useConfig()
const formRef = useTemplateRef('formRef')
const baTable = inject('baTable') as baTableClass

/**
 * 上级栏目由已有 tree 接口生成扁平选项（彩种 / 一级 / 二级），运营无需再手输数字 ID。
 * 编辑态剔除自身，避免形成自引用环；接口异常时仍保留「顶级栏目」可提交。
 */
const parentOptions = reactive<Record<string, string>>({ '0': t('fd.category.field.pid.v.none') })
onMounted(async () => {
    try {
        const selfId = Number(baTable.form.items?.id ?? 0)
        const res = await fdApi.categoryTree(selfId)
        // 服务端已生成含完整路径的扁平选项；老版本接口无 flat 时回退前端拼装
        if (res?.flat && Object.keys(res.flat).length > 1) {
            Object.assign(parentOptions, res.flat)
            parentOptions['0'] = t('fd.category.field.pid.v.none')
            return
        }
        for (const lottery of res?.list || []) {
            for (const cat of lottery.children || []) {
                if (Number(cat.value) !== selfId) {
                    parentOptions[String(cat.value)] = `${lottery.label} / ${cat.label}`
                }
                for (const sub of cat.children || []) {
                    if (Number(sub.value) === selfId) continue
                    const label = String(sub.label).replace(/^\s*└\s*/, '')
                    parentOptions[String(sub.value)] = `${lottery.label} / ${cat.label} / ${label}`
                }
            }
        }
    } catch {
        /* 选项加载失败不阻塞表单填写 */
    }
})

const rules: Partial<Record<string, FormItemRule[]>> = reactive({
    lottery_id: [buildValidatorData({ name: 'required', title: t('fd.category.field.lottery_id.v.label') })],
    name: [buildValidatorData({ name: 'required', title: t('fd.category.field.name.v.label') })],
    code: [
        buildValidatorData({ name: 'required', title: t('fd.category.field.code.v.label') }),
        { pattern: /^[A-Za-z0-9_-]+$/, message: '仅支持字母、数字、下划线和短横线', trigger: 'blur' },
        { max: 60, message: t('fd.category.field.code.v.label') + '不能超过 60 个字符', trigger: 'blur' },
    ],
})
</script>
