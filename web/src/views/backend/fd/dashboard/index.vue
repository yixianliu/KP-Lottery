<template>
    <div class="default-main ba-table-box fd-dashboard">
        <div class="fd-dashboard-head">
            <div>
                <h2>福多多内容站 · 数据概览</h2>
                <p>前台 app\front 与后台 app\admin\fd 的运行数据</p>
            </div>
            <el-button v-blur type="primary" :loading="loading" @click="load">刷新</el-button>
        </div>

        <el-alert
            v-if="stats.missing_nodes && stats.missing_nodes.length"
            class="fd-dashboard-alert"
            type="warning"
            show-icon
            title="存在缺失的权限节点"
            :description="stats.missing_nodes.join('、')"
        />
        <el-alert v-else class="fd-dashboard-alert" type="success" show-icon title="权限节点完整，前后台联动正常" />

        <el-card class="fd-dashboard-block fd-quick-card" shadow="never">
            <template #header>新手上路 · 常用操作</template>
            <div class="fd-quick-grid">
                <div class="fd-quick-item">
                    <b>改前台长什么样</b>
                    <span>模板管理：一键切换全站配色，或给单个页面指定专属模板</span>
                    <el-button type="primary" plain size="small" @click="go('/admin/fd/template')">前往模板管理</el-button>
                </div>
                <div class="fd-quick-item">
                    <b>改搜索结果标题与描述</b>
                    <span>SEO 管理：先配全局默认值，再为重点页面单独设置，优先级自动处理</span>
                    <el-button type="primary" plain size="small" @click="go('/admin/fd/seo')">前往 SEO 管理</el-button>
                </div>
                <div class="fd-quick-item">
                    <b>发布内容</b>
                    <span>文章管理：选彩种与栏目、填标题正文、保存即可，URL 自动生成</span>
                    <el-button plain size="small" @click="go('/admin/fd/article')">前往文章管理</el-button>
                </div>
                <div class="fd-quick-item">
                    <b>当前生效</b>
                    <span>
                        模板方案：<el-tag size="small" effect="plain">{{ themeName(stats.active_theme) }}</el-tag>
                        ｜ SEO 配置 {{ stats.seo ?? 0 }} 条
                    </span>
                    <el-button plain size="small" :loading="loading" @click="load">刷新状态</el-button>
                </div>
            </div>
        </el-card>

        <el-row :gutter="16">
            <el-col v-for="card in cards" :key="card.key" :xs="12" :sm="8" :md="6">
                <el-card shadow="hover" class="fd-stat-card">
                    <div class="fd-stat-label">{{ card.label }}</div>
                    <div class="fd-stat-value">{{ stats[card.key] ?? 0 }}</div>
                </el-card>
            </el-col>
        </el-row>

        <el-card class="fd-dashboard-block" shadow="never">
            <template #header>热门搜索 Top 10</template>
            <el-table :data="stats.top_search || []" size="small" stripe>
                <el-table-column type="index" label="#" width="60" align="center" />
                <el-table-column prop="keyword" label="搜索词" />
                <el-table-column prop="total" label="搜索次数" width="120" align="center" />
            </el-table>
        </el-card>
    </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import createAxios from '/@/utils/axios'
import { themeContent } from '../entities'
const { t } = useI18n()

defineOptions({ name: 'fd/dashboard' })

const router = useRouter()
const go = (path: string) => router.push(path)
const themeName = (code?: string) => (code ? themeContent[code] || code : '经典紫（默认）')

const cards = [
    { key: 'article', label: '文章' },
    { key: 'category', label: '栏目' },
    { key: 'lottery', label: '彩种' },
    { key: 'draw', label: '开奖记录' },
    { key: 'tag', label: '标签' },
    { key: 'tool', label: '工具入口' },
    { key: 'trend', label: '走势图入口' },
    { key: 'block', label: '首页板块' },
    { key: 'link', label: '链接' },
    { key: 'member', label: '前台会员' },

    { key: 'article_views', label: '文章总浏览' },
    { key: 'article_today', label: '今日发布' },
    { key: 'search_log', label: '搜索日志' },
    { key: 'menu_nodes', label: '权限节点' },
    { key: 'template', label: '模板配置' },
    { key: 'seo', label: 'SEO 配置' },
]

const loading = ref(false)
const stats = ref<Record<string, any>>({})

const load = async () => {
    loading.value = true
    try {
        const res: any = await createAxios({ url: '/admin/fd.Dashboard/index', method: 'get' })
        stats.value = res.data?.stats || {}
    } finally {
        loading.value = false
    }
}

onMounted(load)

</script>

<style scoped lang="scss">
.fd-dashboard-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 16px;
    h2 {
        margin: 0 0 4px;
        font-size: 18px;
    }
    p {
        margin: 0;
        color: var(--el-text-color-secondary);
        font-size: 12px;
    }
}
.fd-dashboard-alert {
    margin-bottom: 16px;
}
.fd-stat-card {
    margin-bottom: 16px;
}
.fd-stat-label {
    color: var(--el-text-color-secondary);
    font-size: 13px;
}
.fd-stat-value {
    margin-top: 8px;
    font-size: 26px;
    font-weight: 600;
    line-height: 1.2;
}
.fd-dashboard-block {
    margin-top: 4px;
}
.fd-quick-card {
    margin-bottom: 12px;
}
.fd-quick-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
    gap: 14px;
}
.fd-quick-item {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 12px 14px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--el-border-radius-base);
    b {
        font-size: 13px;
        color: var(--el-text-color-primary);
    }
    span {
        flex: 1;
        min-height: 38px;
        font-size: 12px;
        line-height: 1.6;
        color: var(--el-text-color-secondary);
    }
    .el-button {
        align-self: flex-start;
    }
}
</style>
