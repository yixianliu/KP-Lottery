<template>
    <div v-if="title || headline || guide" class="fd-page-head">
        <div class="fd-page-head-main">
            <div class="fd-page-head-title">
                <Icon v-if="icon" :name="icon" />
                <span>{{ title }}</span>
            </div>
            <div v-if="headline" class="fd-page-head-headline">{{ headline }}</div>
        </div>
        <div class="fd-page-head-extra">
            <slot></slot>
        </div>
    </div>
    <el-alert
        v-if="guide && !dismissed"
        class="fd-page-guide"
        type="info"
        show-icon
        :closable="true"
        :title="guide"
        @close="dismiss"
    />
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { Local } from '/@/utils/storage'

defineOptions({ name: 'fd/pageHead' })

const props = defineProps<{
    title: string
    headline?: string
    guide?: string
    icon?: string
    /** 折叠记忆键，按页面区分 */
    storageKey: string
}>()

const DISMISS_PREFIX = 'FD_GUIDE_DISMISSED_'
const dismissed = ref(Local.get(DISMISS_PREFIX + props.storageKey) === true)
const dismiss = () => {
    dismissed.value = true
    Local.set(DISMISS_PREFIX + props.storageKey, true)
}
</script>

<style scoped lang="scss">
.fd-page-head {
    display: flex;
    flex-wrap: wrap;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 10px;
}
.fd-page-head-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 16px;
    font-weight: 600;
    color: var(--el-text-color-primary);
    .icon {
        color: var(--el-color-primary);
    }
}
.fd-page-head-headline {
    margin-top: 4px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-page-head-extra {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.fd-page-guide {
    margin-bottom: 12px;
}
</style>
