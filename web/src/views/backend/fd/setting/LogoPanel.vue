<template>
    <el-card class="fd-setting-logo" shadow="never">
        <template #header>
            <div class="fd-setting-logo__head">
                <div class="fd-setting-logo__heading">
                    <div class="fd-setting-logo__title">
                        <Icon name="fa fa-picture-o" />
                        {{ t('fd.setting.logo.title') }}
                    </div>
                    <div class="fd-setting-logo__sub">{{ t('fd.setting.logo.desc') }}</div>
                </div>
                <el-tag size="small" :type="form.mode === 'image' ? 'success' : 'primary'" effect="light">
                    {{ form.mode === 'image' ? t('fd.setting.logo.mode.image') : t('fd.setting.logo.mode.text') }}
                </el-tag>
            </div>
        </template>

        <div class="fd-setting-logo__body">
            <el-radio-group v-model="form.mode" size="default" class="fd-setting-logo__modes">
                <el-radio-button value="image">{{ t('fd.setting.logo.mode.image') }}</el-radio-button>
                <el-radio-button value="text">{{ t('fd.setting.logo.mode.text') }}</el-radio-button>
            </el-radio-group>

            <div v-if="form.mode === 'image'" class="fd-setting-logo__image">
                <div class="fd-setting-logo__preview" :class="{ 'is-empty': !form.logo }">
                    <el-image v-if="form.logo" :src="fullUrl(form.logo)" fit="contain" :preview-src-list="[fullUrl(form.logo)]" preview-teleported>
                        <template #error>
                            <div class="fd-setting-logo__preview-error"><Icon name="fa fa-exclamation-triangle" /> {{ t('fd.setting.logo.previewError') }}</div>
                        </template>
                    </el-image>
                    <div v-else class="fd-setting-logo__preview-empty">
                        <Icon name="fa fa-picture-o" />
                        <span>{{ t('fd.setting.logo.noImage') }}</span>
                    </div>
                </div>
                <div class="fd-setting-logo__upload">
                    <el-form label-position="top" @submit.prevent>
                        <FormItem :label="t('fd.setting.logo.uploadLabel')" type="image" v-model="form.logo" />
                    </el-form>
                    <div class="fd-setting-logo__tip">{{ t('fd.setting.logo.uploadTip') }}</div>
                </div>
            </div>

            <div v-else class="fd-setting-logo__text">
                <el-form label-position="top" @submit.prevent>
                    <FormItem
                        :label="t('fd.setting.logo.textLabel')"
                        type="string"
                        v-model="form.siteName"
                        :input-attr="{ maxlength: 60, clearable: true }"
                        :placeholder="t('fd.setting.logo.textPlaceholder')"
                    />
                </el-form>
                <div class="fd-setting-logo__tip">{{ t('fd.setting.logo.textTip') }}</div>
            </div>
        </div>

        <template #footer>
            <span class="fd-setting-logo__foot-tip">{{ t('fd.setting.logo.footTip') }}</span>
            <el-button v-if="auth('savelogo')" type="primary" :loading="saving" @click="save">
                {{ t('fd.setting.logo.save') }}
            </el-button>
        </template>
    </el-card>
</template>

<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ElMessage } from 'element-plus'
import { auth, fullUrl } from '/@/utils/common'
import { useSiteConfig } from '/@/stores/siteConfig'
import FormItem from '/@/components/formItem/index.vue'
import Icon from '/@/components/icon/index.vue'
import type baTableClass from '/@/utils/baTable'
import { fdApi } from '../crud/fdApi'

defineOptions({ name: 'fd/setting/logoPanel' })

const props = defineProps<{ baTable: baTableClass }>()
const { t } = useI18n()
const siteConfig = useSiteConfig()

const saving = ref(false)
const form = reactive({ mode: 'image' as 'image' | 'text', logo: '', siteName: '' })

const load = async () => {
    try {
        const res = await fdApi.settingLogo()
        form.mode = res?.site_logo_mode === 'text' ? 'text' : 'image'
        form.logo = String(res?.site_logo ?? '')
        form.siteName = String(res?.site_name ?? '')
    } catch (e) {
        /* Logo 面板读失败不阻断列表，用户点保存仍可重试 */
    }
}

const save = async () => {
    if (form.mode === 'image' && !form.logo) {
        ElMessage.warning(t('fd.setting.logo.needImage'))
        return
    }
    saving.value = true
    try {
        // 图片地址与展示模式走专用接口（同时写 ba_config + fd_setting 并清缓存）
        await props.baTable.api.postData('saveLogo', {
            site_logo_mode: form.mode,
            // 文字模式仍保留已上传的图片地址，切回图片模式无需重新上传
            site_logo: form.logo,
        })
        // 文字 Logo 的文案就是站点名称（fd_setting.site_name），走一键改值即时生效
        if (form.mode === 'text') {
            const row = (props.baTable.table.data || []).find((r: any) => r?.name === 'site_name')
            if (row && auth('quickset')) {
                await props.baTable.api.postData('quickSet', { id: row.id, field: 'value', value: form.siteName })
            }
        }
        if (form.mode === 'image') {
            siteConfig.siteLogo = form.logo
        }
        ElMessage.success(t('fd.setting.logo.saved'))
        props.baTable.getData()
    } catch (e) {
        /* postData 已统一弹出后端错误 */
    } finally {
        saving.value = false
    }
}

onMounted(load)
defineExpose({ reload: load })
</script>

<style scoped lang="scss">
.fd-setting-logo {
    margin-bottom: 14px;
    border: 1px solid var(--el-border-color-light);
    border-radius: 10px;

    :deep(.el-card__header) {
        padding: 14px 18px;
        border-bottom-color: var(--el-border-color-lighter);
    }
    :deep(.el-card__body) {
        padding: 16px 18px;
    }
    :deep(.el-card__footer) {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 14px;
        padding: 12px 18px;
        border-top: 1px solid var(--el-border-color-lighter);
    }
}
.fd-setting-logo__head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
.fd-setting-logo__title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 15px;
    font-weight: 700;
    color: var(--el-text-color-primary);

    .fa {
        color: var(--el-color-primary);
        font-size: 17px;
    }
}
.fd-setting-logo__sub {
    margin-top: 4px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-setting-logo__body {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.fd-setting-logo__image {
    display: flex;
    align-items: center;
    gap: 22px;
}
.fd-setting-logo__preview {
    display: flex;
    align-items: center;
    justify-content: center;
    flex: 0 0 210px;
    width: 210px;
    height: 74px;
    overflow: hidden;
    border: 1px dashed var(--el-border-color);
    border-radius: 8px;
    background: var(--el-fill-color-lighter);

    :deep(.el-image) {
        max-width: 100%;
        max-height: 100%;
    }
}
.fd-setting-logo__preview-empty,
.fd-setting-logo__preview-error {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: var(--el-text-color-secondary);

    .fa {
        font-size: 24px;
        color: var(--el-text-color-placeholder);
    }
}
.fd-setting-logo__upload {
    flex: 1 1 auto;
    min-width: 0;

    :deep(.el-form-item) {
        margin-bottom: 4px;
    }
}
.fd-setting-logo__text {
    max-width: 560px;

    :deep(.el-form-item) {
        margin-bottom: 4px;
    }
}
.fd-setting-logo__tip,
.fd-setting-logo__foot-tip {
    font-size: 12px;
    line-height: 1.5;
    color: var(--el-text-color-secondary);
}
.fd-setting-logo__foot-tip {
    margin-right: auto;
}
@media (max-width: 768px) {
    .fd-setting-logo__image {
        flex-direction: column;
        align-items: stretch;
        gap: 12px;
    }
    .fd-setting-logo__preview {
        flex-basis: auto;
        width: 100%;
    }
}
</style>
