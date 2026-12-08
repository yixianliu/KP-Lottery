<template>
    <template v-if="visibleActions.length || batchFields.length">
        <!-- 选中反馈 + 最高频的状态操作直接放一级按钮，省去「下拉选字段 -> 填值 -> 确定」三步 -->
        <span v-if="selection.length" class="fd-selection-chip">{{ t('fd.shell.selectionTip', { n: selection.length }) }}</span>
        <template v-if="canQuickStatus">
            <el-button class="btns-ml-12" v-blur type="success" plain :disabled="!selection.length" @click="quickStatus(1)">
                <Icon name="fa fa-check" />
                <span class="table-header-operate-text">{{ t('fd.shell.quickEnable') }}</span>
            </el-button>
            <el-button v-blur type="info" plain :disabled="!selection.length" @click="quickStatus(0)">
                <Icon name="fa fa-ban" />
                <span class="table-header-operate-text">{{ t('fd.shell.quickDisable') }}</span>
            </el-button>
        </template>

        <!-- 自定义业务动作：全部走 auth() 按钮权限门禁，与 BuildAdmin TableHeader 内置按钮一致 -->
        <el-dropdown v-if="visibleActions.length" class="table-header-operate btns-ml-12" @command="onActionCommand">
            <el-button v-blur type="primary" plain>
                <Icon name="fa fa-bolt" />
                <span class="table-header-operate-text">{{ t('fd.shell.customActions') }}</span>
                <el-icon class="el-icon--right"><ArrowDown /></el-icon>
            </el-button>
            <template #dropdown>
                <el-dropdown-menu>
                    <el-dropdown-item
                        v-for="(a, idx) in visibleActions"
                        :key="a.key + '-' + idx"
                        :command="idx"
                        :disabled="a.needSelection && !selection.length"
                    >
                        <Icon v-if="a.icon" :name="a.icon" />
                        <span class="fd-action-label">{{ a.label }}</span>
                    </el-dropdown-item>
                </el-dropdown-menu>
            </template>
        </el-dropdown>

        <!-- 批量改字段：选中行后调用原生 batch 动作（后端字段白名单兜底） -->
        <el-dropdown v-if="batchFields.length" class="table-header-operate btns-ml-12" @command="onBatchCommand">
            <el-button v-blur type="primary" plain :disabled="!selection.length">
                <Icon name="fa fa-tasks" />
                <span class="table-header-operate-text">{{ t('fd.shell.batchEditField') }}</span>
                <el-icon class="el-icon--right"><ArrowDown /></el-icon>
            </el-button>
            <template #dropdown>
                <el-dropdown-menu>
                    <el-dropdown-item v-for="f in batchFields" :key="f.field" :command="f.field">
                        {{ t('fd.shell.batchEdit') }}{{ fieldLabel(f) }}
                    </el-dropdown-item>
                </el-dropdown-menu>
            </template>
        </el-dropdown>

        <!-- 批量改字段：目标值录入 -->
        <el-dialog v-model="batchDialog.show" :title="t('fd.shell.batchEdit') + batchDialog.label" width="420px" :close-on-click-modal="false">
            <el-form label-position="top" @submit.prevent>
                <el-form-item :label="t('fd.shell.targetValue')">
                    <el-select v-if="batchDialog.field?.type === 'enum'" v-model="batchDialog.value" style="width: 100%">
                        <el-option v-for="o in batchDialog.field.options || []" :key="String(o.value)" :label="o.label" :value="o.value" />
                    </el-select>
                    <el-input-number v-else-if="batchDialog.field?.type === 'number'" v-model="batchDialog.value" :step="1" style="width: 100%" />
                    <el-input v-else v-model="batchDialog.value" :placeholder="t('fd.shell.inputNewValue')" />
                </el-form-item>
                <p class="fd-batch-tip">{{ t('fd.shell.batchTip', { n: selection.length }) }}</p>
            </el-form>
            <template #footer>
                <el-button @click="batchDialog.show = false">{{ t('fd.shell.cancel') }}</el-button>
                <el-button type="primary" :loading="batchDialog.loading" @click="submitBatch">{{ t('fd.shell.confirmEdit') }}</el-button>
            </template>
        </el-dialog>

        <!-- 批量改「彩种 + 栏目」：选题后联动栏目，一次提交两个字段 -->
        <el-dialog v-model="attrDialog.show" class="fd-attr-dialog" width="540px" :close-on-click-modal="false" :destroy-on-close="true">
            <template #header>
                <div class="fd-attr-head">
                    <span class="fd-attr-head__icon"
                        ><el-icon><Connection /></el-icon
                    ></span>
                    <div>
                        <h3 class="fd-attr-head__title">{{ t('fd.shell.attrTitle') }}</h3>
                        <p class="fd-attr-head__sub">{{ t('fd.shell.batchTip', { n: selection.length }) }}</p>
                    </div>
                </div>
            </template>
            <div class="fd-attr-steps">
                <section class="fd-attr-step" :class="{ 'is-empty': !attrDialog.lotteryId }">
                    <span class="fd-attr-step__no">1</span>
                    <div class="fd-attr-step__main">
                        <label class="fd-attr-step__label">{{ t('fd.shell.attrLottery') }}</label>
                        <el-select
                            v-model="attrDialog.lotteryId"
                            filterable
                            clearable
                            :loading="attrDialog.lotteryLoading"
                            :placeholder="t('fd.shell.attrLotteryPlaceholder')"
                            @change="onAttrLotteryChange"
                        >
                            <el-option v-for="o in lotteryOptions" :key="String(o.value)" :label="o.label" :value="o.value" />
                        </el-select>
                        <p class="fd-attr-step__hint">{{ t('fd.shell.attrLotteryHint') }}</p>
                    </div>
                </section>
                <section class="fd-attr-step" :class="{ 'is-empty': !attrDialog.categoryId }">
                    <span class="fd-attr-step__no">2</span>
                    <div class="fd-attr-step__main">
                        <label class="fd-attr-step__label">{{ t('fd.shell.attrCategory') }}</label>
                        <el-select
                            v-model="attrDialog.categoryId"
                            filterable
                            clearable
                            :disabled="!attrDialog.lotteryId"
                            :loading="attrDialog.categoryLoading"
                            :placeholder="attrDialog.lotteryId ? t('fd.shell.attrCategoryPlaceholder') : t('fd.shell.attrSelectLotteryFirst')"
                            :no-data-text="t('fd.shell.attrCategoryEmpty')"
                        >
                            <el-option v-for="o in categoryOptions" :key="String(o.id)" :label="o.name" :value="o.id" />
                        </el-select>
                        <p class="fd-attr-step__hint">{{ t('fd.shell.attrCategoryHint') }}</p>
                    </div>
                </section>
            </div>
            <div v-if="attrLotteryLabel && attrCategoryLabel" class="fd-attr-preview">
                <span class="fd-attr-preview__label">{{ t('fd.shell.attrPreview') }}</span>
                <span class="fd-attr-preview__value">{{ attrLotteryLabel }}<b>/</b>{{ attrCategoryLabel }}</span>
            </div>
            <p class="fd-attr-tip">{{ t('fd.shell.attrTip') }}</p>
            <template #footer>
                <el-button @click="attrDialog.show = false">{{ t('fd.shell.cancel') }}</el-button>
                <el-button
                    type="primary"
                    :loading="attrDialog.loading"
                    :disabled="!attrDialog.lotteryId || !attrDialog.categoryId"
                    @click="submitAttribution"
                >
                    {{ t('fd.shell.confirmEdit') }}
                </el-button>
            </template>
        </el-dialog>

        <!-- 动作结果（如栏目树、同步 URL 统计、批量保存结果） -->
        <el-dialog v-model="resultDialog.show" :title="resultDialog.title" width="560px">
            <pre class="fd-result-pre">{{ resultDialog.text }}</pre>
            <template #footer>
                <el-button type="primary" @click="resultDialog.show = false">{{ t('fd.shell.close') }}</el-button>
            </template>
        </el-dialog>
    </template>
</template>

<script setup lang="ts">
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ArrowDown, Connection } from '@element-plus/icons-vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import { auth } from '/@/utils/common'
import type baTableClass from '/@/utils/baTable'
import type { FdBatchField } from '../entities'
import { fdApi, type FdSelectOption } from './fdApi'
import type { FdFeatureMeta } from './fdFeatures'

defineOptions({ name: 'fd/actionBar' })

const props = defineProps<{
    baTable: baTableClass
    meta: FdFeatureMeta
    pageKey: string
}>()

const { t } = useI18n()
const selection = computed<Record<string, any>[]>(() => (props.baTable.table.selection || []) as Record<string, any>[])
const allRows = computed<Record<string, any>[]>(() => (props.baTable.table.data || []) as Record<string, any>[])
const visibleActions = computed(() => props.meta.actions.filter((a) => auth(a.auth)))
const batchFields = computed(() => (auth('batch') ? props.meta.batchFields : []))
const canQuickStatus = computed(() => batchFields.value.some((f) => f.field === 'status'))

const fieldLabel = (f: FdBatchField) => {
    const key = `fd.${props.pageKey}.batch.${f.field}.v.label`
    const translated = t(key)
    return translated === key ? f.label : translated
}

const batchDialog = reactive<{ show: boolean; label: string; field: FdBatchField | null; value: any; loading: boolean }>({
    show: false,
    label: '',
    field: null,
    value: '',
    loading: false,
})
const resultDialog = reactive({ show: false, title: '', text: '' })

/** 合并后的「彩种 → 栏目」弹窗状态 */
const attrDialog = reactive({
    show: false,
    loading: false,
    lotteryLoading: false,
    categoryLoading: false,
    lotteryId: '' as string | number,
    categoryId: '' as string | number,
})
const lotteryOptions = ref<FdSelectOption[]>([])
const categoryOptions = ref<Array<{ id: string | number; name: string }>>([])
const attrLotteryLabel = computed(() => lotteryOptions.value.find((o) => String(o.value) === String(attrDialog.lotteryId))?.label ?? '')
const attrCategoryLabel = computed(() => {
    // 栏目选项自带「彩种 / 栏目」路径，预览里去掉重复的彩种前缀，只留「彩种 / 栏目」
    const name = categoryOptions.value.find((o) => String(o.id) === String(attrDialog.categoryId))?.name ?? ''
    const prefix = attrLotteryLabel.value ? `${attrLotteryLabel.value} / ` : ''
    return name.startsWith(prefix) ? name.slice(prefix.length) : name
})

const loadLotteryOptions = async () => {
    attrDialog.lotteryLoading = true
    try {
        lotteryOptions.value = await fdApi.lotteryOptions()
    } catch (e: any) {
        ElMessage.error(e?.message || t('fd.shell.attrLoadFailed'))
    } finally {
        attrDialog.lotteryLoading = false
    }
}

const onAttrLotteryChange = async () => {
    // 换彩种后旧栏目一定失效，先清空再按新彩种拉栏目（与文章新增表单同一口径）
    attrDialog.categoryId = ''
    categoryOptions.value = []
    if (!attrDialog.lotteryId) return
    attrDialog.categoryLoading = true
    try {
        const res = await fdApi.categorySelectOptions(attrDialog.lotteryId)
        categoryOptions.value = res?.options ?? []
    } catch (e: any) {
        ElMessage.error(e?.message || t('fd.shell.attrLoadFailed'))
    } finally {
        attrDialog.categoryLoading = false
    }
}

const submitAttribution = async () => {
    if (!attrDialog.lotteryId || !attrDialog.categoryId) {
        ElMessage.warning(t('fd.shell.fillTargetValue'))
        return
    }
    attrDialog.loading = true
    try {
        await props.baTable.api.postData('batch', {
            ids: selection.value.map((row) => row.id),
            field: 'lottery_category',
            lottery_id: attrDialog.lotteryId,
            category_id: attrDialog.categoryId,
        })
        attrDialog.show = false
        ElMessage.success(t('fd.shell.operationDone'))
        props.baTable.getData()
    } catch (e: any) {
        ElMessage.error(e?.message || t('fd.shell.batchOpFailed'))
    } finally {
        attrDialog.loading = false
    }
}

const onBatchCommand = (field: string) => {
    const f = props.meta.batchFields.find((item) => item.field === field)
    if (!f) return
    if (!selection.value.length) {
        ElMessage.warning(t('fd.shell.pleaseSelectData'))
        return
    }
    batchDialog.field = f
    batchDialog.label = fieldLabel(f)
    if (f.type === 'attribution') {
        attrDialog.lotteryId = ''
        attrDialog.categoryId = ''
        categoryOptions.value = []
        attrDialog.show = true
        void loadLotteryOptions()
        return
    }
    batchDialog.value = f.type === 'number' ? 0 : ''
    batchDialog.show = true
}

const submitBatch = async () => {
    if (!batchDialog.field) return
    if (batchDialog.value === '' || batchDialog.value === null || batchDialog.value === undefined) {
        ElMessage.warning(t('fd.shell.fillTargetValue'))
        return
    }
    batchDialog.loading = true
    try {
        await props.baTable.api.postData('batch', {
            ids: selection.value.map((row) => row.id),
            field: batchDialog.field.field,
            value: batchDialog.value,
        })
        batchDialog.show = false
        ElMessage.success(t('fd.shell.operationDone'))
        props.baTable.getData()
    } catch (e: any) {
        ElMessage.error(e?.message || t('fd.shell.batchOpFailed'))
    } finally {
        batchDialog.loading = false
    }
}

/** 一键启用/禁用：仍走 FdCrud::batch() 的字段白名单与数据权限，不绕过后端鉴权 */
const quickStatus = async (value: 0 | 1) => {
    if (!selection.value.length) {
        ElMessage.warning(t('fd.shell.pleaseSelectData'))
        return
    }
    const label = value === 1 ? t('fd.shell.quickEnable') : t('fd.shell.quickDisable')
    try {
        await ElMessageBox.confirm(t('fd.shell.batchTip', { n: selection.value.length }), label, { type: 'warning' })
    } catch {
        return
    }
    try {
        await props.baTable.api.postData('batch', {
            ids: selection.value.map((row) => row.id),
            field: 'status',
            value,
        })
        ElMessage.success(label)
        props.baTable.getData()
    } catch (e: any) {
        ElMessage.error(e?.message || t('fd.shell.batchOpFailed'))
    }
}

const onActionCommand = async (idx: number) => {
    const action = visibleActions.value[idx]
    if (!action) return
    if (action.needSelection && !selection.value.length) {
        ElMessage.warning(t('fd.shell.pleaseSelectData'))
        return
    }
    if (action.confirm) {
        try {
            await ElMessageBox.confirm(action.confirm, action.label, { type: 'warning' })
        } catch {
            return
        }
    }
    let input: string | undefined
    if (action.prompt) {
        try {
            const res = await ElMessageBox.prompt(action.prompt.message, action.label, {
                inputValue: action.prompt.defaultValue || '',
                inputValidator: (val: string) => (val ? true : t('fd.shell.fillTargetValue')),
            })
            input = res.value
        } catch {
            return
        }
    }
    const payload = action.payload ? action.payload(selection.value, allRows.value, input) : {}
    try {
        const res: any = await props.baTable.api.postData(action.key, payload)
        if (action.showResult) {
            resultDialog.title = t('fd.shell.actionResult') + ' · ' + action.label
            resultDialog.text = JSON.stringify(res?.data ?? {}, null, 2)
            resultDialog.show = true
        } else {
            ElMessage.success(action.label)
        }
        props.baTable.getData()
    } catch (e: any) {
        ElMessage.error(e?.message || t('fd.shell.opFailed'))
    }
}
</script>

<style scoped lang="scss">
.fd-selection-chip {
    display: inline-flex;
    align-items: center;
    height: 24px;
    padding: 0 10px;
    margin-right: 4px;
    font-size: 12px;
    color: var(--el-color-primary);
    background: var(--el-color-primary-light-9);
    border-radius: 999px;
    white-space: nowrap;
}
.fd-action-label {
    margin-left: 4px;
}
.fd-batch-tip {
    margin: 4px 0 0;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-result-pre {
    max-height: 50vh;
    overflow: auto;
    padding: 12px;
    font-size: 12px;
    line-height: 1.6;
    white-space: pre-wrap;
    word-break: break-all;
    background: var(--el-fill-color-lighter);
    border-radius: 6px;
}

/* 批量改「彩种 / 栏目」：两步走布局，全部走 Element 主题变量，深色模式自动适配 */
.fd-attr-head {
    display: flex;
    align-items: center;
    gap: 12px;
    padding-right: 26px;
}
.fd-attr-head__icon {
    flex: 0 0 38px;
    height: 38px;
    display: grid;
    place-items: center;
    font-size: 18px;
    color: var(--el-color-primary);
    background: var(--el-color-primary-light-9);
    border: 1px solid var(--el-color-primary-light-5);
    border-radius: 11px;
}
.fd-attr-head__title {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
    color: var(--el-text-color-primary);
}
.fd-attr-head__sub {
    margin: 4px 0 0;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-attr-steps {
    display: flex;
    flex-direction: column;
    gap: 18px;
    padding: 10px 2px 4px;
}
.fd-attr-step {
    position: relative;
    display: flex;
    gap: 14px;
}
.fd-attr-step:not(:last-child)::after {
    content: '';
    position: absolute;
    left: 15px;
    top: 34px;
    bottom: -20px;
    width: 1px;
    background: var(--el-border-color);
}
.fd-attr-step__no {
    flex: 0 0 32px;
    height: 32px;
    display: grid;
    place-items: center;
    font-size: 13px;
    font-weight: 600;
    color: var(--el-color-primary);
    background: var(--el-color-primary-light-9);
    border: 1px solid var(--el-color-primary-light-5);
    border-radius: 50%;
}
.fd-attr-step.is-empty .fd-attr-step__no {
    color: var(--el-text-color-secondary);
    background: var(--el-fill-color-light);
    border-color: var(--el-border-color-lighter);
}
.fd-attr-step__main {
    flex: 1;
    min-width: 0;
}
.fd-attr-step__label {
    display: block;
    margin-bottom: 8px;
    font-size: 13px;
    font-weight: 600;
    color: var(--el-text-color-regular);
}
.fd-attr-step__hint {
    margin: 6px 0 0;
    font-size: 12px;
    line-height: 1.5;
    color: var(--el-text-color-secondary);
}
.fd-attr-preview {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 14px;
    padding: 11px 14px;
    background: linear-gradient(135deg, var(--el-color-primary-light-9), var(--el-fill-color-lighter));
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 10px;
}
.fd-attr-preview__label {
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-attr-preview__value {
    font-size: 13px;
    font-weight: 600;
    color: var(--el-color-primary);
    word-break: break-all;
}
.fd-attr-preview__value b {
    margin: 0 7px;
    font-weight: 400;
    color: var(--el-text-color-placeholder);
}
.fd-attr-tip {
    margin: 10px 0 0;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
@media (max-width: 640px) {
    .fd-attr-head__title {
        font-size: 15px;
    }
    .fd-attr-step {
        gap: 10px;
    }
}
</style>

<!-- el-dialog 会被 teleport 到 body，根节点拿不到 scoped 属性，弹窗外壳样式必须全局写 -->
<style lang="scss">
.fd-attr-dialog {
    max-width: min(94vw, 540px);
    .el-dialog__header {
        padding: 20px 24px 6px;
        margin-right: 0;
    }
    .el-dialog__body {
        padding: 6px 24px 0;
    }
    .el-dialog__footer {
        padding: 14px 24px 22px;
    }
    .el-select {
        width: 100%;
    }
}
@media (max-width: 640px) {
    .fd-attr-dialog {
        max-width: 94vw;
        .el-dialog__header {
            padding: 16px 16px 4px;
        }
        .el-dialog__body {
            padding: 4px 16px 0;
        }
        .el-dialog__footer {
            padding: 12px 16px 16px;
        }
    }
}
</style>
