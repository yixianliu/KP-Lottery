<template>
    <div class="default-main ba-table-box fd-setting-page">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="setting" />

        <!-- Logo 管理：文字/图片双模式切换，图片走 BaUpload、文字直接改站点名称。
             读写接口为 /admin/fd.Setting/logo 与 /admin/fd.Setting/saveLogo（模式键 site_logo_mode）。 -->
        <LogoPanel ref="logoPanel" :ba-table="baTable" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.setting.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="setting" />
            </template>
        </TableHeader>

        <!-- 表格：状态一键启停、配置值分类渲染并支持一键改值 -->
        <Table />

        <!-- 表单 -->
        <PopupForm />

        <!-- 列表一键设置：不进完整表单即可改值 / 上传图片 / 切换状态 -->
        <el-dialog v-model="quickEdit.visible" :title="t('fd.setting.quick.title')" width="620px" top="10vh" destroy-on-close>
            <div class="fd-setting-quick__meta">
                <span class="fd-setting-quick__key">{{ quickEdit.name }}</span>
                <span class="fd-setting-quick__title">{{ quickEdit.title }}</span>
            </div>
            <el-form label-position="top" @submit.prevent>
                <el-form-item :label="t('fd.setting.quick.value')">
                    <el-radio-group v-if="quickEdit.kind === 'logoMode'" v-model="quickEdit.value">
                        <el-radio-button value="image">{{ t('fd.setting.logo.mode.image') }}</el-radio-button>
                        <el-radio-button value="text">{{ t('fd.setting.logo.mode.text') }}</el-radio-button>
                    </el-radio-group>
                    <el-radio-group v-else-if="quickEdit.kind === 'boolean'" v-model="quickEdit.value">
                        <el-radio-button value="1">{{ t('fd.setting.col.status.v.1') }}</el-radio-button>
                        <el-radio-button value="0">{{ t('fd.setting.col.status.v.0') }}</el-radio-button>
                    </el-radio-group>
                    <FormItem
                        v-else-if="quickEdit.kind === 'image'"
                        type="image"
                        v-model="quickEdit.value"
                        :input-attr="{ maxlength: 500 }"
                    />
                    <el-input v-else type="textarea" :rows="5" v-model="quickEdit.value" :maxlength="2000" show-word-limit />
                    <div class="fd-setting-quick__hint">
                        {{ quickEdit.kind === 'logoMode' ? t('fd.setting.quick.logoTip') : t('fd.setting.quick.tip') }}
                    </div>
                </el-form-item>
                <div class="fd-setting-quick__grid">
                    <el-form-item :label="t('fd.setting.quick.status')">
                        <el-switch v-model="quickEdit.status" active-value="1" inactive-value="0" />
                    </el-form-item>
                    <el-form-item :label="t('fd.setting.quick.group')">
                        <el-select v-model="quickEdit.group_code">
                            <el-option v-for="g in ['base', 'seo', 'collect']" :key="g" :label="t('fd.setting.groups.' + g)" :value="g" />
                        </el-select>
                    </el-form-item>
                    <el-form-item :label="t('fd.setting.quick.weigh')">
                        <el-input-number v-model="quickEdit.weigh" :min="0" :max="9999" controls-position="right" />
                    </el-form-item>
                </div>
            </el-form>
            <template #footer>
                <el-button @click="quickEdit.visible = false">{{ t('Cancel') }}</el-button>
                <el-button v-if="auth('quickset')" type="primary" :loading="quickEdit.saving" @click="saveQuickEdit">
                    {{ t('fd.setting.quick.save') }}
                </el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { provide, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ElMessage } from 'element-plus'
import baTableClass from '/@/utils/baTable'
import { baTableApi } from '/@/api/common'
import { auth } from '/@/utils/common'
import { defaultOptButtons } from '/@/components/table'
import FormItem from '/@/components/formItem/index.vue'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import PopupForm from './popupForm.vue'
import LogoPanel from './LogoPanel.vue'
import SettingValueCell from './SettingValueCell.vue'
import FdCrudAddons from '../crud/FdCrudAddons.vue'
import FdActionBar from '../crud/FdActionBar.vue'
import { fdFeatureMeta } from '../crud/fdFeatures'

defineOptions({
    name: 'fd/setting',
})

const { t } = useI18n()
const meta = fdFeatureMeta.setting
const logoPanel = ref<InstanceType<typeof LogoPanel>>()

const escapeHtml = (value: unknown): string =>
    String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')

const groupClass = (value: unknown): string => {
    const code = String(value ?? '')
    return ['base', 'seo', 'collect'].includes(code) ? code : 'other'
}

type QuickKind = 'logoMode' | 'image' | 'boolean' | 'text'
const kindOf = (row: any): QuickKind => {
    const name = String(row?.name ?? '')
    const value = String(row?.value ?? '')
    if (name === 'site_logo_mode') return 'logoMode'
    if (/^(0|1)$/.test(value) && /enabled|hidden|ssl|guard|publish|switch/i.test(name)) return 'boolean'
    if (/logo|image|picture|pic|cover|banner|thumb|avatar/i.test(name) || /\.(png|jpe?g|gif|webp|svg)(\?|$)/i.test(value)) return 'image'
    return 'text'
}

const quickEdit = reactive({
    visible: false,
    saving: false,
    id: 0,
    name: '',
    title: '',
    kind: 'text' as QuickKind,
    value: '',
    status: '1',
    group_code: 'base',
    weigh: 0,
    initial: { value: '', status: '1', group_code: 'base', weigh: 0 },
})

const openQuickEdit = (row: TableRow) => {
    const r = row as anyObj
    quickEdit.id = Number(r?.id ?? 0)
    quickEdit.name = String(r?.name ?? '')
    quickEdit.title = String(r?.title ?? '')
    quickEdit.kind = kindOf(r)
    quickEdit.value = String(r?.value ?? '')
    quickEdit.status = String(r?.status ?? '1')
    quickEdit.group_code = String(r?.group_code ?? 'base')
    quickEdit.weigh = Number(r?.weigh ?? 0)
    quickEdit.initial = {
        value: quickEdit.value,
        status: quickEdit.status,
        group_code: quickEdit.group_code,
        weigh: quickEdit.weigh,
    }
    quickEdit.visible = true
}
provide('openSettingQuickEdit', openQuickEdit)

const saveQuickEdit = async () => {
    if (quickEdit.kind === 'image' && !quickEdit.value) {
        ElMessage.warning(t('fd.setting.quick.needValue'))
        return
    }
    const tasks: anyObj[] = []
    if (quickEdit.value !== quickEdit.initial.value) tasks.push({ field: 'value', value: quickEdit.value })
    if (quickEdit.status !== quickEdit.initial.status) tasks.push({ field: 'status', value: quickEdit.status })
    if (quickEdit.group_code !== quickEdit.initial.group_code) tasks.push({ field: 'group_code', value: quickEdit.group_code })
    if (quickEdit.weigh !== quickEdit.initial.weigh) tasks.push({ field: 'weigh', value: quickEdit.weigh })
    if (!tasks.length) {
        quickEdit.visible = false
        return
    }
    quickEdit.saving = true
    try {
        for (const task of tasks) {
            await baTable.api.postData('quickSet', { id: quickEdit.id, ...task })
        }
        ElMessage.success(t('fd.setting.quick.saved'))
        quickEdit.visible = false
        baTable.getData()
        if (quickEdit.name === 'site_logo_mode') logoPanel.value?.reload()
    } catch (e) {
        /* postData 统一提示错误 */
    } finally {
        quickEdit.saving = false
    }
}

const quickButton: OptButton = {
    render: 'tipButton',
    name: 'quickSet',
    title: t('fd.setting.quick.edit'),
    type: 'primary',
    icon: 'fa fa-sliders',
    click: (row: TableRow) => openQuickEdit(row),
}
const optButtons: OptButton[] = auth('quickset')
    ? [quickButton, ...defaultOptButtons(['edit', 'delete'])]
    : defaultOptButtons(['edit', 'delete'])

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Setting/'),
    {
        filter: {
            limit: 50,
        },
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.setting.col.name.v.label'),
                prop: 'name',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.setting.col.name.v.operatorPlaceholder'),
                sortable: 'custom',
                width: 200,
                render: 'customTemplate',
                customTemplate: (row: any) => `<span class="fd-setting-key">${escapeHtml(row?.name ?? '')}</span>`,
            },
            {
                label: t('fd.setting.col.title.v.label'),
                prop: 'title',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.setting.col.title.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 170,
            },
            {
                label: t('fd.setting.col.value.v.label'),
                prop: 'value',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.setting.col.value.v.operatorPlaceholder'),
                sortable: 'custom',
                minWidth: 320,
                render: 'customRender',
                customRender: SettingValueCell,
            },
            {
                label: t('fd.setting.col.group_code.v.label'),
                prop: 'group_code',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.setting.col.group_code.v.operatorPlaceholder'),
                sortable: 'custom',
                width: 110,
                render: 'customTemplate',
                customTemplate: (row: any) => {
                    const code = String(row?.group_code ?? 'base')
                    return `<span class="fd-setting-group is-${groupClass(code)}">${escapeHtml(t('fd.setting.groups.' + code) === 'fd.setting.groups.' + code ? code : t('fd.setting.groups.' + code))}</span>`
                },
            },
            {
                label: t('fd.setting.col.weigh.v.label'),
                prop: 'weigh',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 80,
            },
            {
                label: t('fd.setting.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'switch',
                operator: '=',
                sortable: 'custom',
            },
            {
                label: t('Operate'),
                align: 'center',
                width: '190',
                render: 'buttons',
                buttons: optButtons,
                operator: false,
                fixed: 'right',
            },
        ],
        dblClickNotEditColumn: [undefined, 'status'],
    },
    {
        defaultItems: {
            status: 1,
            group_code: 'base',
            weigh: 0,
        },
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)
</script>

<style scoped lang="scss">
.fd-setting-page {
    :deep(.el-table__row) {
        transition: background-color 0.15s ease;
    }
}
.fd-setting-quick__meta {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 14px;
    padding: 10px 12px;
    border-radius: 6px;
    background: var(--el-fill-color-lighter);
}
.fd-setting-quick__key {
    font-family: var(--el-font-family-monospace, monospace);
    font-size: 12px;
    font-weight: 700;
    color: var(--el-color-primary);
}
.fd-setting-quick__title {
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-setting-quick__grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;

    :deep(.el-input-number) {
        width: 100%;
    }
}
.fd-setting-quick__hint {
    margin-top: 4px;
    font-size: 12px;
    line-height: 1.5;
    color: var(--el-text-color-secondary);
}
:deep(.fd-setting-key) {
    font-family: var(--el-font-family-monospace, monospace);
    font-size: 12px;
    font-weight: 600;
    color: var(--el-text-color-regular);
}
:deep(.fd-setting-group) {
    display: inline-block;
    padding: 2px 9px;
    border: 1px solid transparent;
    border-radius: 10px;
    font-size: 12px;
    line-height: 18px;

    &.is-base {
        color: var(--el-color-primary);
        border-color: var(--el-color-primary-light-5);
        background: var(--el-color-primary-light-9);
    }
    &.is-seo {
        color: var(--el-color-success);
        border-color: var(--el-color-success-light-5);
        background: var(--el-color-success-light-9);
    }
    &.is-collect {
        color: var(--el-color-warning);
        border-color: var(--el-color-warning-light-5);
        background: var(--el-color-warning-light-9);
    }
    &.is-other {
        color: var(--el-text-color-regular);
        border-color: var(--el-border-color);
        background: var(--el-fill-color-light);
    }
}
@media (max-width: 768px) {
    .fd-setting-quick__grid {
        grid-template-columns: 1fr;
    }
}
</style>
