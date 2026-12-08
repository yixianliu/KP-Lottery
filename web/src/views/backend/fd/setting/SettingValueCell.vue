<template>
    <div class="fd-setting-value" :class="'is-' + kind">
        <!-- Logo 模式：一眼看清当前用图还是用字，点「切换」直达 Logo 面板 -->
        <template v-if="kind === 'logoMode'">
            <el-tag size="small" :type="value === 'image' ? 'success' : 'primary'" effect="light">
                {{ value === 'image' ? t('fd.setting.logo.mode.image') : t('fd.setting.logo.mode.text') }}
            </el-tag>
            <el-button v-if="canQuick" link type="primary" size="small" @click="openEdit">
                {{ t('fd.setting.quick.switch') }}
            </el-button>
        </template>

        <!-- 开关型配置：列表内直接拨动，无需进弹窗 -->
        <template v-else-if="kind === 'boolean'">
            <el-switch
                :model-value="value"
                active-value="1"
                inactive-value="0"
                :loading="saving"
                :disabled="!canQuick"
                size="small"
                @change="toggleBoolean"
            />
            <span class="fd-setting-value__bool">{{ value === '1' ? t('fd.setting.col.status.v.1') : t('fd.setting.col.status.v.0') }}</span>
        </template>

        <!-- 图片型配置：缩略图 + 上传入口 -->
        <template v-else-if="kind === 'image'">
            <el-image v-if="value" class="fd-setting-value__thumb" :src="fullUrl(value)" fit="contain" :preview-src-list="[fullUrl(value)]" preview-teleported />
            <span v-else class="fd-setting-value__empty">{{ t('fd.setting.quick.noValue') }}</span>
            <el-button v-if="canQuick" link type="primary" size="small" @click="openEdit">
                {{ t('fd.setting.quick.upload') }}
            </el-button>
        </template>

        <!-- 普通文本：截断展示，点「改值」进一键设置 -->
        <template v-else>
            <span class="fd-setting-value__text" :title="value">{{ display }}</span>
            <el-button v-if="canQuick" link type="primary" size="small" @click="openEdit">
                {{ isLong ? t('fd.setting.quick.full') : t('fd.setting.quick.edit') }}
            </el-button>
        </template>
    </div>
</template>

<script setup lang="ts">
import { computed, inject, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { auth, fullUrl } from '/@/utils/common'
import type baTableClass from '/@/utils/baTable'

defineOptions({ name: 'fd/setting/valueCell' })

const props = defineProps<{ renderRow: TableRow; renderValue: any }>()
const { t } = useI18n()
const baTable = inject('baTable') as baTableClass
const openQuickEdit = inject<(row: TableRow) => void>('openSettingQuickEdit', () => {})
const saving = ref(false)

const name = computed(() => String(props.renderRow?.name ?? ''))
const value = computed(() => String(props.renderValue ?? ''))
const canQuick = computed(() => auth('quickset'))

const kind = computed(() => {
    if (name.value === 'site_logo_mode') return 'logoMode'
    if (/^(0|1)$/.test(value.value) && /enabled|hidden|ssl|guard|publish|switch/i.test(name.value)) return 'boolean'
    if (/logo|image|picture|pic|cover|banner|thumb|avatar/i.test(name.value) || /\.(png|jpe?g|gif|webp|svg)(\?|$)/i.test(value.value)) return 'image'
    return 'text'
})
const isLong = computed(() => value.value.length > 42)
const display = computed(() => (isLong.value ? value.value.slice(0, 42) + '…' : value.value || t('fd.setting.quick.noValue')))

const openEdit = () => openQuickEdit(props.renderRow)

const toggleBoolean = async (next: string | number | boolean) => {
    saving.value = true
    try {
        await baTable.api.postData('quickSet', { id: props.renderRow.id, field: 'value', value: String(next) })
        baTable.onTableAction('field-change', { value: next, row: props.renderRow, field: { prop: 'value' } })
        baTable.getData()
    } catch (e) {
        /* postData 统一提示错误 */
    } finally {
        saving.value = false
    }
}
</script>

<style scoped lang="scss">
.fd-setting-value {
    display: flex;
    align-items: center;
    gap: 8px;
    min-height: 24px;
}
.fd-setting-value__text {
    overflow: hidden;
    flex: 1 1 auto;
    min-width: 0;
    font-size: 12px;
    color: var(--el-text-color-regular);
    text-overflow: ellipsis;
    white-space: nowrap;
}
.fd-setting-value__bool {
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-setting-value__empty {
    font-size: 12px;
    color: var(--el-text-color-placeholder);
}
.fd-setting-value__thumb {
    width: 46px;
    height: 30px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 4px;
    background: var(--el-fill-color-lighter);
}
</style>
