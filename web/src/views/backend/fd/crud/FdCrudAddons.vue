<template>
    <!-- 页面头 + 操作引导（页面用自定义标签布局时可由外层统一渲染并关闭此处） -->
    <FdPageHead
        v-if="showHead"
        :title="pageTitle"
        :headline="headline"
        :guide="guide"
        :icon="meta.icon"
        :storage-key="pageKey"
    />

    <!-- 专属面板：仍为独立 Vue 组件，通过 props 拿 baTable，非配置驱动渲染 -->
    <TemplateGallery v-if="meta.panel === 'gallery'" :ba-table="baTable" />
    <SeoGlobalPanel v-else-if="meta.panel === 'seo'" :ba-table="baTable" />
    <CollectSwitch v-else-if="meta.panel === 'collect'" />

    <!-- 快捷筛选条（关联选项来自各实体标准 CRUD 接口） -->
    <FdFilterBar
        :ba-table="baTable"
        :filters="meta.filters"
        :quick-views="meta.quickViews || []"
        :lookups="fdLookupOptions"
        :page-key="pageKey"
    />
</template>

<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import type baTableClass from '/@/utils/baTable'
import FdPageHead from './FdPageHead.vue'
import FdFilterBar from './FdFilterBar.vue'
import TemplateGallery from './TemplateGallery.vue'
import SeoGlobalPanel from './SeoGlobalPanel.vue'
import CollectSwitch from './CollectSwitch.vue'
import { ensureFdLookups, fdLookupOptions } from './fdLookups'
import type { FdFeatureMeta } from './fdFeatures'

defineOptions({ name: 'fd/crudAddons' })

const props = withDefaults(
    defineProps<{
        baTable: baTableClass
        meta: FdFeatureMeta
        pageKey: string
        showHead?: boolean
    }>(),
    { showHead: true }
)

const { t } = useI18n()

const pageTitle = computed(() => {
    const key = `fd.${props.pageKey}.title`
    const translated = t(key)
    return translated === key ? props.meta.title : translated
})
const headline = computed(() => (props.meta.headline ? t(props.meta.headline) : ''))
const guide = computed(() => (props.meta.guide ? t(props.meta.guide) : ''))

/** 只有用到关联下拉的页面才拉字典；失败不阻断 CRUD */
const needsLookups = () => props.meta.filters.some((f) => !!f.optionKey)
onMounted(() => {
    if (needsLookups()) {
        ensureFdLookups().catch(() => {
            /* 关联字典不可用时筛选条回退为手输，不阻断 CRUD */
        })
    }
})
</script>
