<template>
    <div class="fd-form-group" :class="{ 'is-collapsed': collapsed }" role="button" tabindex="0" @click="toggle" @keyup.enter="toggle" @keyup.space.prevent="toggle">
        <span class="fd-form-group-index">{{ index }}</span>
        <span class="fd-form-group-title">{{ title }}</span>
        <span class="fd-form-group-count">{{ t('fd.shell.groupItemCount', { n: count }) }}</span>
        <span class="fd-form-group-toggle">
            <Icon :name="collapsed ? 'fa fa-angle-down' : 'fa fa-angle-up'" />
            <span>{{ collapsed ? t('fd.shell.expandGroup') : t('fd.shell.collapseGroup') }}</span>
        </span>
    </div>
    <div v-show="!collapsed" class="fd-form-grid">
        <slot />
    </div>
</template>

<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

defineOptions({ name: 'fd/formGroup' })

defineProps<{ title: string; index: number; count: number }>()

const { t } = useI18n()
const collapsed = ref(false)
const toggle = () => {
    collapsed.value = !collapsed.value
}
</script>

<style lang="scss">
.fd-form-intro {
    display: flex;
    align-items: center;
    gap: 6px;
    margin: 0 0 14px;
    padding: 9px 12px;
    font-size: 12px;
    line-height: 1.7;
    color: var(--el-text-color-regular);
    background: var(--el-color-primary-light-9);
    border-left: 3px solid var(--el-color-primary);
    border-radius: var(--el-border-radius-base);
    .icon {
        color: var(--el-color-primary) !important;
    }
}
.fd-form-group {
    display: flex;
    align-items: center;
    gap: 8px;
    margin: 4px 0 12px;
    padding: 6px 8px;
    border-radius: 6px;
    cursor: pointer;
    user-select: none;
    transition: background-color 0.2s ease;
    &:hover {
        background: var(--el-fill-color-lighter);
    }
    &:focus-visible {
        outline: 2px solid var(--el-color-primary);
        outline-offset: 1px;
    }
    &:not(:first-of-type) {
        margin-top: 18px;
        padding-top: 14px;
        border-top: 1px dashed var(--el-border-color-lighter);
        border-top-left-radius: 0;
        border-top-right-radius: 0;
    }
    &.is-collapsed {
        margin-bottom: 4px;
    }
}
.fd-form-intro + .fd-form-group {
    margin-top: 4px;
    padding-top: 6px;
    border-top: none;
}
.fd-form-group-index {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    flex: 0 0 20px;
    font-size: 11px;
    color: var(--ba-bg-color-overlay);
    background: var(--el-color-primary);
    border-radius: 50%;
}
.fd-form-group-title {
    font-size: 13px;
    font-weight: 600;
    color: var(--el-text-color-primary);
}
.fd-form-group-count {
    font-size: 11px;
    color: var(--el-text-color-secondary);
}
.fd-form-group-toggle {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin-left: auto;
    font-size: 11px;
    color: var(--el-text-color-secondary);
    .icon {
        color: var(--el-color-primary) !important;
    }
}
.fd-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 16px;
    .fd-form-cell.is-wide {
        grid-column: 1 / -1;
    }
    .el-form-item {
        margin-bottom: 18px;
    }
    .block-help {
        font-size: 11px;
        line-height: 1.6;
        color: var(--el-text-color-secondary);
    }
}
.fd-advanced {
    margin-top: 6px;
    .el-collapse-item__header {
        font-size: 13px;
        color: var(--el-text-color-regular);
    }
}
.fd-advanced-title {
    font-weight: 600;
    small {
        font-weight: 400;
        color: var(--el-text-color-secondary);
    }
}
.fd-form-footer {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.fd-form-footer-hint {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    margin-right: auto;
    font-size: 12px;
    color: var(--el-text-color-secondary);
    .icon {
        color: var(--el-color-success) !important;
    }
}

@media screen and (max-width: 767px) {
    .fd-form-grid {
        grid-template-columns: minmax(0, 1fr);
    }
    .fd-form-footer-hint {
        display: none;
    }
}
</style>
