<template>
    <div class="layout-title-bar" :class="config.layout.menuTopBarCenter ? 'layout-title-bar-center' : ''">
        <!-- 后台顶部 Logo：image 模式使用系统配置中上传的全局 Logo -->
        <img
            v-if="useCustomLogo"
            :class="config.layout.menuCollapse ? 'collapse' : ''"
            :src="siteConfig.siteLogo"
            class="logo-img logo-img-custom"
            :alt="siteConfig.siteName"
        />
        <!-- 未配置自定义 Logo 时，保留框架默认图标（折叠态 / 顶栏开关） -->
        <img
            v-else-if="config.layout.menuCollapse || config.layout.menuTopBarLogo"
            :class="config.layout.menuCollapse ? 'collapse' : ''"
            src="~assets/logo.png"
            class="logo-img"
            alt="logo"
        />
        <div v-if="!config.layout.menuCollapse && !useCustomLogo" class="website-name">
            {{ siteConfig.siteName }}
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed } from 'vue'
import { useConfig } from '/@/stores/config'
import { useSiteConfig } from '/@/stores/siteConfig'

const config = useConfig()
const siteConfig = useSiteConfig()

// 图片模式且已上传全局 Logo 时展示图片，否则展示系统名称文字。
// siteConfig 为 Pinia 响应式，系统配置保存后即时重算，无需刷新页面。
const useCustomLogo = computed(() => siteConfig.adminLogoMode === 'image' && !!siteConfig.siteLogo)
</script>

<style scoped lang="scss">
.layout-title-bar {
    width: 100%;
    display: flex;
    align-items: center;
    box-sizing: border-box;
    padding: 10px 20px;
    height: v-bind('config.layout.layoutMode == "Double" ?  "60px":"50px"');
    background: v-bind('config.layout.layoutMode == "Streamline" ?  "transparent":config.getColorVal("menuTopBarBackground")');
}
.layout-title-bar-center {
    justify-content: center;
}
.logo-img {
    width: 28px;
    &.collapse {
        margin: 0 auto;
    }
    &.logo-img-custom {
        width: auto;
        height: 28px;
        max-width: 180px;
        object-fit: contain;
    }
}
.website-name {
    display: block;
    padding: 0 2px;
    font-size: var(--el-font-size-extra-large);
    font-weight: 600;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    color: v-bind('config.getColorVal("menuTopBarColor")');
}
</style>
