<template>
    <div class="default-main ba-table-box ba-dashboard">
        <!-- L1 身份与核心动作：首屏零依赖，只展示身份、日期与今日业务摘要 -->
        <div class="bd-hero">
            <div class="bd-hero-text">
                <span class="bd-hero-eyebrow"><Icon name="fa fa-database" /> 福多多内容站 · 运营工作台</span>
                <h1>{{ greetText }}，{{ displayName }}</h1>
                <p>
                    {{ todayText }} · {{ site.name || '内容站后台' }} · 今日已发布
                    <b>{{ formatNumber(stats.article_today) }}</b> 篇内容
                </p>
            </div>
            <div class="bd-hero-actions">
                <el-button :loading="coreLoading || extraLoading" @click="refreshAll">
                    <Icon name="fa fa-refresh" /> 刷新数据
                </el-button>
                <el-button v-if="primaryEntry" type="primary" @click="go('fd/article')">
                    <Icon name="fa fa-plus" /> 发布内容
                </el-button>
            </div>
        </div>

        <!-- L2 待办与安装指引：仅在确有事项时出现，点击直达，不占核心数据版面 -->
        <template v-if="coreLoaded">
            <el-alert v-if="todos.length" class="bd-alert" type="warning" show-icon :closable="false">
                <template #title>有 {{ todoCount }} 项内容待处理</template>
                <template #default>
                    <div class="bd-todos">
                        <el-button
                            v-for="todo in todos"
                            :key="todo.key"
                            size="small"
                            plain
                            :type="todo.level === 'danger' ? 'danger' : todo.level === 'warning' ? 'warning' : 'info'"
                            :disabled="!todo.enabled"
                            @click="go(todo.path)"
                        >
                            {{ todo.label }} <b>{{ todo.count }}</b>
                        </el-button>
                    </div>
                </template>
            </el-alert>
            <el-alert v-else class="bd-alert" type="success" show-icon :closable="false" title="暂无待办事项，站点运行状态正常" />

            <el-alert
                v-if="!site.menu_ready"
                class="bd-alert"
                type="info"
                show-icon
                :closable="false"
                title="尚未检测到「福多多内容站」菜单"
                description="全新安装请先执行数据库迁移，再运行 php think fd:install --menu-only；已有菜单请检查当前管理员所属权限分组。"
            />
        </template>
        <el-skeleton v-else-if="coreLoading" class="bd-alert" :rows="1" animated />

        <!-- L3 核心指标：关键业务数据（今日发布）主色突出，其余为辅助层级 -->
        <div class="bd-section-head">
            <h2>核心指标</h2>
            <span>实时统计 · {{ updatedAt || '加载中' }}</span>
        </div>
        <el-row :gutter="12">
            <el-col v-for="card in kpiCards" :key="card.key" :xs="12" :sm="8" :md="8" :lg="4">
                <el-skeleton v-if="!coreLoaded" class="bd-kpi-skeleton" :rows="2" animated />
                <el-card
                    v-else
                    class="bd-kpi"
                    :class="{ 'is-primary': card.key === 'article_today', 'is-link': isAllowed(card.path) }"
                    shadow="never"
                    :role="isAllowed(card.path) ? 'button' : undefined"
                    :tabindex="isAllowed(card.path) ? 0 : undefined"
                    @click="onKpi(card)"
                    @keyup.enter="onKpi(card)"
                >
                    <div class="bd-kpi-top">
                        <span class="bd-kpi-icon"><Icon :name="card.icon" /></span>
                        <span class="bd-kpi-label">{{ card.label }}</span>
                    </div>
                    <div class="bd-kpi-value">{{ formatNumber(stats[card.key]) }}</div>
                    <div class="bd-kpi-foot">
                        <template v-if="card.key === 'article_today' && todayDelta">
                            <span class="bd-kpi-delta" :class="todayDelta.up ? 'is-up' : 'is-down'">
                                <Icon :name="todayDelta.up ? 'fa fa-caret-up' : 'fa fa-caret-down'" />{{ todayDelta.up ? '+' : '' }}{{ todayDelta.diff }}
                            </span>
                            较昨日
                        </template>
                        <template v-else>{{ card.hint }}</template>
                    </div>
                </el-card>
            </el-col>
        </el-row>

        <!-- L4 常用操作：后端按权限裁剪，最短操作路径 -->
        <div class="bd-section-head">
            <h2>常用操作</h2>
            <span>仅显示当前账号有权访问的板块</span>
        </div>
        <el-skeleton v-if="!coreLoaded" :rows="2" animated />
        <div v-else class="bd-quick-grid">
            <button
                v-for="item in quick"
                :key="item.path"
                type="button"
                class="bd-quick"
                :class="{ 'is-disabled': !item.enabled }"
                :disabled="!item.enabled"
                :title="item.enabled ? item.desc : '当前账号无权访问该板块'"
                @click="go(item.path)"
            >
                <span class="bd-quick-icon"><Icon :name="item.icon" /></span>
                <span class="bd-quick-body">
                    <b>{{ item.title }}</b>
                    <small>{{ item.desc }}</small>
                </span>
                <Icon class="bd-quick-arrow" name="fa fa-angle-right" />
            </button>
        </div>

        <!-- L5/L6 非核心区：进入视口 / 浏览器空闲时才请求 extras，首屏只发 1 个接口 -->
        <div ref="lazyAnchor" class="bd-lazy">
            <div class="bd-section-head">
                <h2>运营分析</h2>
                <div class="bd-section-tools">
                    <el-radio-group :model-value="trendDays" size="small" @update:model-value="onDaysChange">
                        <el-radio-button :value="7">近 7 天</el-radio-button>
                        <el-radio-button :value="14">近 14 天</el-radio-button>
                        <el-radio-button :value="30">近 30 天</el-radio-button>
                    </el-radio-group>
                    <span class="bd-section-hint">{{ extraLoaded ? (extraDays + ' 天趋势 · ' + updatedAt) : '滚动到此处或空闲时自动加载' }}</span>
                </div>
            </div>
            <el-skeleton v-if="!extraLoaded" :rows="8" animated />
            <template v-else>
                <el-row :gutter="12" class="bd-row">
                    <!-- 发布趋势：ECharts 平滑面积图 -->
                    <el-col :xs="24" :lg="14">
                        <el-card class="bd-panel" shadow="never">
                            <template #header>
                                <div class="bd-panel-head">
                                    <b>内容发布趋势</b>
                                    <span>按文章发布时间统计 · 累计浏览 {{ formatNumber(siteViews) }}</span>
                                </div>
                            </template>
                            <div ref="trendChartRef" class="bd-chart"></div>
                        </el-card>
                    </el-col>

                    <!-- 栏目内容分布：ECharts 环形图 -->
                    <el-col :xs="24" :lg="10">
                        <el-card class="bd-panel" shadow="never">
                            <template #header>
                                <div class="bd-panel-head">
                                    <b>栏目内容分布</b>
                                    <span>Top {{ categoryDist.length || 8 }} 栏目</span>
                                </div>
                            </template>
                            <div ref="categoryChartRef" class="bd-chart"></div>
                        </el-card>
                    </el-col>
                </el-row>

                <el-row :gutter="12" class="bd-row">
                    <!-- 会员增长：ECharts 面积图 -->
                    <el-col :xs="24" :lg="12">
                        <el-card class="bd-panel" shadow="never">
                            <template #header>
                                <div class="bd-panel-head">
                                    <b>会员增长趋势</b>
                                    <span>按注册时间统计</span>
                                </div>
                            </template>
                            <div ref="memberChartRef" class="bd-chart"></div>
                        </el-card>
                    </el-col>

                    <!-- 内容状态：ECharts 环形图 + 累计浏览量 -->
                    <el-col :xs="24" :lg="12">
                        <el-card class="bd-panel" shadow="never">
                            <template #header>
                                <div class="bd-panel-head">
                                    <b>内容状态</b>
                                    <span>已发布 / 未启用</span>
                                </div>
                            </template>
                            <div ref="statusChartRef" class="bd-chart bd-chart--sm"></div>
                        </el-card>
                    </el-col>
                </el-row>

                <el-row :gutter="12" class="bd-row">
                    <!-- 最近发布 -->
                    <el-col :xs="24" :lg="14">
                        <el-card class="bd-panel" shadow="never">
                            <template #header>
                                <div class="bd-panel-head">
                                    <b>最近发布的内容</b>
                                    <el-button v-if="isAllowed('fd/article')" size="small" text type="primary" @click="go('fd/article')">
                                        前往文章管理 <Icon name="fa fa-angle-right" />
                                    </el-button>
                                </div>
                            </template>
                            <el-table v-if="recent.length" :data="recent" size="small" class="bd-table" @row-click="onRecentRow">
                                <el-table-column prop="title" label="标题" min-width="220" show-overflow-tooltip />
                                <el-table-column prop="url" label="伪静态地址" min-width="180" show-overflow-tooltip />
                                <el-table-column label="状态" width="96" align="center">
                                    <template #default="{ row }">
                                        <el-tag size="small" effect="plain" :type="Number(row.status) === 1 ? 'success' : 'info'">
                                            {{ Number(row.status) === 1 ? '已发布' : '未启用' }}
                                        </el-tag>
                                    </template>
                                </el-table-column>
                                <el-table-column prop="publish_time" label="发布时间" width="170" align="center" show-overflow-tooltip />
                                <el-table-column label="操作" width="90" align="center">
                                    <template #default="{ row }">
                                        <el-button size="small" text type="primary" @click.stop="openFront(row)">前台预览</el-button>
                                    </template>
                                </el-table-column>
                            </el-table>
                            <el-empty v-else description="暂无内容，先去发布一篇文章吧" :image-size="64" />
                        </el-card>
                    </el-col>

                    <!-- 热门内容 Top5 -->
                    <el-col :xs="24" :lg="10">
                        <el-card class="bd-panel" shadow="never">
                            <template #header>
                                <div class="bd-panel-head">
                                    <b>热门内容 Top 5</b>
                                    <span>按浏览量排序</span>
                                </div>
                            </template>
                            <ul v-if="topViewed.length" class="bd-top">
                                <li
                                    v-for="(item, idx) in topViewed"
                                    :key="item.id"
                                    class="bd-top-item"
                                    :class="{ 'is-disabled': !item.url }"
                                    @click="openFront(item)"
                                >
                                    <span class="bd-top-no" :class="{ 'is-top': idx < 3 }">{{ idx + 1 }}</span>
                                    <span class="bd-top-title" :title="item.title">{{ item.title || '(未命名)' }}</span>
                                    <span class="bd-top-views"><Icon name="fa fa-eye" /> {{ formatNumber(item.views) }}</span>
                                </li>
                            </ul>
                            <el-empty v-else description="暂无浏览数据" :image-size="64" />
                        </el-card>
                    </el-col>
                </el-row>

                <!-- 热门搜索（保留原有运营价值指标） -->
                <el-card class="bd-panel" shadow="never">
                    <template #header>
                        <div class="bd-panel-head">
                            <b>热门搜索 Top 8</b>
                            <span>前台检索词</span>
                        </div>
                    </template>
                    <div v-if="topSearch.length" class="bd-rank">
                        <div v-for="(item, idx) in topSearch" :key="item.keyword" class="bd-rank-item">
                            <span class="bd-rank-no" :class="{ 'is-top': idx < 3 }">{{ idx + 1 }}</span>
                            <span class="bd-rank-word" :title="item.keyword">{{ item.keyword }}</span>
                            <div class="bd-rank-track">
                                <div :style="{ width: rankWidth(item.total) + '%' }"></div>
                            </div>
                            <span class="bd-rank-count">{{ item.total }}</span>
                        </div>
                    </div>
                    <el-empty v-else description="暂无搜索记录" :image-size="64" />
                </el-card>
            </template>

            <!-- L6 站点状态：辅助信息默认折叠，展开时按需补齐非核心数据 -->
            <el-collapse v-model="siteOpen" class="bd-status-collapse" @change="onSiteToggle">
                <el-collapse-item name="site">
                    <template #title>
                        <span class="bd-status-title">站点状态 <small>配置与权限 · 辅助信息</small></span>
                    </template>
                    <el-skeleton v-if="!extraLoaded" :rows="1" animated />
                    <template v-else>
                        <div class="bd-status-grid">
                            <div class="bd-status-item"><span>当前模板方案</span><b>{{ site.theme_name || '经典紫（默认）' }}</b></div>
                            <div class="bd-status-item"><span>SEO 配置</span><b>{{ formatNumber(site.seo) }} 条</b></div>
                            <div class="bd-status-item"><span>内容站权限节点</span><b>{{ formatNumber(site.menu_nodes) }} 个</b></div>
                            <div class="bd-status-item"><span>系统版本</span><b>{{ site.version || '—' }}</b></div>
                        </div>
                        <el-alert
                            v-if="site.missing_nodes && site.missing_nodes.length"
                            class="bd-status-alert"
                            type="warning"
                            show-icon
                            :closable="false"
                            title="存在缺失的权限节点"
                            :description="site.missing_nodes.join('、')"
                        />
                    </template>
                </el-collapse-item>
            </el-collapse>
        </div>
    </div>
</template>

<script setup lang="ts">
import { computed, nextTick, onActivated, onBeforeUnmount, onMounted, ref } from 'vue'
import { useTemplateRef } from 'vue'
import { useEventListener } from '@vueuse/core'
import * as echarts from 'echarts'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import { index } from '/@/api/backend/dashboard'
import { useAdminInfo } from '/@/stores/adminInfo'
import { getGreet } from '/@/utils/common'

defineOptions({ name: 'dashboard' })

interface QuickItem {
    path: string
    title: string
    desc: string
    icon: string
    enabled: boolean
}

interface KpiCard {
    key: string
    label: string
    hint: string
    icon: string
    path: string
}

const router = useRouter()
const adminInfo = useAdminInfo()

/* 首屏数据与懒加载数据分开存放，互不阻塞 */
const coreData = ref<Record<string, any>>({})
const extraData = ref<Record<string, any>>({})
const coreLoading = ref(false)
const extraLoading = ref(false)
const coreLoaded = ref(false)
const extraLoaded = ref(false)
const lazyAnchor = ref<HTMLElement | null>(null)
const siteOpen = ref<string[]>([])

/* 趋势窗口（天）：驱动发布趋势与会员增长两张图 */
const trendDays = ref(7)
const extraDays = ref(7)

const stats = computed<Record<string, any>>(() => ({ ...(coreData.value.stats || {}), ...(extraData.value.stats || {}) }))
const site = computed<Record<string, any>>(() => ({ ...(coreData.value.site || {}), ...(extraData.value.site || {}) }))
const todos = computed<any[]>(() => coreData.value.todos || [])
const quick = computed<QuickItem[]>(() => coreData.value.quick || [])
const trend = computed<any[]>(() => extraData.value.trend || [])
const topSearch = computed<any[]>(() => extraData.value.top_search || [])
const recent = computed<any[]>(() => extraData.value.recent || [])
const categoryDist = computed<any[]>(() => extraData.value.category_dist || [])
const memberGrowth = computed<any[]>(() => extraData.value.member_growth || [])
const statusDist = computed<any>(() => extraData.value.status_dist || {})
const topViewed = computed<any[]>(() => extraData.value.top_viewed || [])
const updatedAt = computed(() => coreData.value.updated_at || '')
const siteViews = computed(() => Number(stats.value.views_total || stats.value.article_views || 0))

const displayName = computed(() => adminInfo.nickname || adminInfo.username || '管理员')
const greetText = computed(() => getGreet())
const todayText = ref(
    new Intl.DateTimeFormat('zh-CN', { year: 'numeric', month: 'long', day: 'numeric', weekday: 'long' }).format(new Date())
)

const kpiCards: KpiCard[] = [
    { key: 'article', label: '文章总数', hint: '内容主体', icon: 'fa fa-file-text', path: 'fd/article' },
    { key: 'article_today', label: '今日发布', hint: '今日新增内容', icon: 'fa fa-pencil', path: 'fd/article' },
    { key: 'category', label: '栏目', hint: '决定 URL 与导航', icon: 'fa fa-sitemap', path: 'fd/category' },
    { key: 'tag', label: '标签', hint: '文章聚合维度', icon: 'fa fa-tags', path: 'fd/tag' },
    { key: 'draw', label: '开奖记录', hint: '彩种开奖数据', icon: 'fa fa-trophy', path: 'fd/draw' },
    { key: 'member', label: '前台会员', hint: '注册用户', icon: 'fa fa-users', path: 'fd/member' },
]

const primaryEntry = computed(() => quick.value.find((item) => item.path === 'fd/article' && item.enabled) || null)
const todoCount = computed(() => todos.value.reduce((sum, item) => sum + Number(item.count || 0), 0))
const allowedPaths = computed<Set<string>>(() => new Set<string>(site.value.allowed_paths || []))
/** 控制台首页是每位管理员登录后都能访问的页面，无需 fd/* 权限裁剪 */
const isAllowed = (path: string) => path === 'dashboard' || allowedPaths.value.has(path)

const formatNumber = (value: any) => Number(value || 0).toLocaleString('zh-CN')
const searchMax = computed(() => Math.max(1, ...topSearch.value.map((item) => Number(item.total || 0))))
const rankWidth = (total: any) => Math.max(4, Math.round((Number(total || 0) / searchMax.value) * 100))

/* 今日发布环比：与昨日发布量对比 */
const todayDelta = computed(() => {
    const t = Number(stats.value.article_today || 0)
    const y = Number(stats.value.article_yesterday || 0)
    if (y <= 0) return null
    const diff = t - y
    return { diff, pct: Math.round((diff / y) * 100), up: diff >= 0 }
})

const go = (path: string) => {
    if (!path || !isAllowed(path)) return
    router.push('/admin/' + path)
}
const onKpi = (card: KpiCard) => go(card.path)
const onRecentRow = () => go('fd/article')
const openFront = (row: Record<string, any>) => {
    if (!row?.url) return
    window.open(String(row.url), '_blank', 'noopener,noreferrer')
}

/* ---------------- 分段加载 ---------------- */

let lastCoreAt = 0

const loadCore = async (fresh = false) => {
    if (coreLoading.value) return
    coreLoading.value = true
    try {
        const res: any = await index('core', fresh)
        coreData.value = res?.data || {}
        coreLoaded.value = true
        lastCoreAt = Date.now()
        todayText.value = new Intl.DateTimeFormat('zh-CN', {
            year: 'numeric', month: 'long', day: 'numeric', weekday: 'long',
        }).format(new Date())
    } catch (e: any) {
        ElMessage.error(e?.message || '首页核心数据加载失败')
    } finally {
        coreLoading.value = false
    }
}

const loadExtras = async (fresh = false, days = trendDays.value) => {
    if (extraLoading.value || (!fresh && extraLoaded.value && days === extraDays.value)) return
    extraLoading.value = true
    try {
        const res: any = await index('extras', fresh, days)
        extraData.value = res?.data || {}
        extraLoaded.value = true
        extraDays.value = days
        await nextTick()
        renderCharts()
    } catch (e: any) {
        ElMessage.error(e?.message || '运营分析数据加载失败')
    } finally {
        extraLoading.value = false
    }
}

const refreshAll = async () => {
    await loadCore(true)
    await loadExtras(true, trendDays.value)
}

/** 切换趋势窗口：重新拉取 extras 并重绘图表 */
const onDaysChange = async (val: number) => {
    trendDays.value = val
    await loadExtras(true, val)
}

/** el-collapse 在非数组模式下也可能回传单值，统一归一化后判断是否展开 */
const onSiteToggle = (active: unknown) => {
    const list = Array.isArray(active) ? active.map(String) : active == null ? [] : [String(active)]
    if (list.includes('site')) loadExtras()
}

/* ---------------- ECharts 图表 ---------------- */

const trendChartRef = useTemplateRef<HTMLDivElement>('trendChartRef')
const categoryChartRef = useTemplateRef<HTMLDivElement>('categoryChartRef')
const memberChartRef = useTemplateRef<HTMLDivElement>('memberChartRef')
const statusChartRef = useTemplateRef<HTMLDivElement>('statusChartRef')

const charts: Record<string, any> = {}
const CATEGORY_COLORS = ['#5b8ff9', '#61ddaa', '#f6bd16', '#7262fd', '#78d3f8', '#9661bc', '#f6903d', '#008685', '#f08bb4', '#65789b']
const reduceMotion = typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches

const cssVar = (name: string, fallback: string): string => {
    if (typeof document === 'undefined') return fallback
    const v = getComputedStyle(document.documentElement).getPropertyValue(name).trim()
    return v || fallback
}
const primaryColor = () => cssVar('--el-color-primary', '#409eff')
const axisColor = () => cssVar('--el-border-color', '#dcdfe6')
const splitColor = () => cssVar('--el-border-color-lighter', '#ebeef5')
const textColor = () => cssVar('--el-text-color-secondary', '#909399')

const hexToRgba = (hex: string, alpha: number): string => {
    const m = hex.replace('#', '')
    const r = parseInt(m.substring(0, 2), 16)
    const g = parseInt(m.substring(2, 4), 16)
    const b = parseInt(m.substring(4, 6), 16)
    return `rgba(${r}, ${g}, ${b}, ${alpha})`
}

const buildAreaOption = (data: any[], name: string) => {
    const primary = primaryColor()
    return {
        animation: !reduceMotion,
        grid: { top: 24, right: 14, bottom: 22, left: 6, containLabel: true },
        tooltip: { trigger: 'axis', axisPointer: { type: 'line', lineStyle: { color: primary, opacity: 0.4 } } },
        xAxis: {
            type: 'category',
            boundaryGap: false,
            data: data.map((d) => d.day),
            axisTick: { show: false },
            axisLine: { lineStyle: { color: axisColor() } },
            axisLabel: { color: textColor(), hideOverlap: true },
        },
        yAxis: {
            type: 'value',
            axisLabel: { color: textColor() },
            splitLine: { lineStyle: { type: 'dashed', color: splitColor() } },
        },
        series: [
            {
                name,
                type: 'line',
                smooth: true,
                showSymbol: false,
                data: data.map((d) => Number(d.total || 0)),
                lineStyle: { width: 2, color: primary },
                itemStyle: { color: primary },
                areaStyle: {
                    color: new echarts.graphic.LinearGradient(0, 0, 0, 1, [
                        { offset: 0, color: hexToRgba(primary, 0.32) },
                        { offset: 1, color: hexToRgba(primary, 0.02) },
                    ]),
                },
                emphasis: { focus: 'series' },
            },
        ],
    }
}

const buildPieOption = (data: any[], centerText?: string) => ({
    animation: !reduceMotion,
    tooltip: { trigger: 'item', formatter: '{b}: {c} ({d}%)' },
    legend: { bottom: 0, type: 'scroll', textStyle: { color: textColor() } },
    graphic: centerText
        ? [
              {
                  type: 'text',
                  left: 'center',
                  top: '40%',
                  style: { text: centerText, fill: cssVar('--el-text-color-primary', '#303133'), fontSize: 13, fontWeight: 600, textAlign: 'center' },
              },
          ]
        : [],
    series: [
        {
            type: 'pie',
            radius: ['46%', '70%'],
            center: ['50%', '44%'],
            avoidLabelOverlap: true,
            itemStyle: { borderColor: cssVar('--ba-bg-color-overlay', '#fff'), borderWidth: 2 },
            label: { show: false },
            labelLine: { show: false },
            data: data.map((d, i) => ({
                name: d.name,
                value: Number(d.value || 0),
                itemStyle: { color: CATEGORY_COLORS[i % CATEGORY_COLORS.length] },
            })),
        },
    ],
})

const ensureChart = (key: string, el: HTMLDivElement | null) => {
    if (!el) return null
    if (!charts[key]) charts[key] = echarts.init(el)
    return charts[key]
}

const renderCharts = () => {
    const trendChart = ensureChart('trend', trendChartRef.value)
    if (trendChart) trendChart.setOption(buildAreaOption(trend.value, '发布文章'), true)

    const categoryChart = ensureChart('category', categoryChartRef.value)
    if (categoryChart) {
        categoryChart.setOption(
            buildPieOption(categoryDist.value.length ? categoryDist.value : [{ name: '暂无数据', value: 1 }]),
            true
        )
    }

    const memberChart = ensureChart('member', memberChartRef.value)
    if (memberChart) memberChart.setOption(buildAreaOption(memberGrowth.value, '新增会员'), true)

    const statusChart = ensureChart('status', statusChartRef.value)
    if (statusChart) {
        const sd = statusDist.value || {}
        const total = Number(sd.total || 0)
        statusChart.setOption(
            buildPieOption(
                total
                    ? [
                          { name: '已发布', value: Number(sd.published || 0) },
                          { name: '未启用', value: Number(sd.disabled || 0) },
                      ]
                    : [{ name: '暂无数据', value: 1 }],
                total ? `${total}\n篇` : undefined
            ),
            true
        )
    }
}

const resizeCharts = () => {
    nextTick(() => {
        Object.values(charts).forEach((c) => c && c.resize())
    })
}

const disposeCharts = () => {
    Object.values(charts).forEach((c) => c && c.dispose())
    for (const k of Object.keys(charts)) delete charts[k]
}

/* 非核心区懒加载：进入视口优先，浏览器空闲兜底（不占用首屏请求预算） */
let observer: IntersectionObserver | null = null
let idleTimer: number | null = null
let idleCallbackId: number | null = null

const clearLazyHandles = () => {
    observer?.disconnect()
    observer = null
    if (idleTimer !== null) window.clearTimeout(idleTimer)
    idleTimer = null
    const w = window as any
    if (idleCallbackId !== null && typeof w.cancelIdleCallback === 'function') w.cancelIdleCallback(idleCallbackId)
    idleCallbackId = null
}

const setupLazyExtras = () => {
    if ('IntersectionObserver' in window && lazyAnchor.value) {
        observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    loadExtras()
                    clearLazyHandles()
                }
            },
            { rootMargin: '160px' }
        )
        observer.observe(lazyAnchor.value)
    }
    const w = window as any
    if (typeof w.requestIdleCallback === 'function') {
        idleCallbackId = w.requestIdleCallback(() => {
            if (!extraLoaded.value) loadExtras()
        }, { timeout: 5000 })
    } else {
        idleTimer = window.setTimeout(() => {
            if (!extraLoaded.value) loadExtras()
        }, 2500)
    }
}

onMounted(async () => {
    await loadCore()
    setupLazyExtras()
    useEventListener(window, 'resize', resizeCharts)
})

/** 首页 keepalive=1：切回标签页且数据超过 60s 时静默刷新，避免展示过期统计 */
onActivated(() => {
    if (Date.now() - lastCoreAt > 60_000) loadCore()
    resizeCharts()
})

onBeforeUnmount(() => {
    clearLazyHandles()
    disposeCharts()
})
</script>

<style scoped lang="scss">
.ba-dashboard {
    --bd-gap: 12px;
    --bd-gap-lg: 16px;
    --bd-radius: var(--el-border-radius-base);
    --bd-line: var(--el-border-color-lighter);

    min-height: 100%;
    /* Icon 组件默认带内联黑色，统一按 Element Plus 按钮语义着色 */
    :deep(.el-button--primary .icon) {
        color: var(--el-color-white) !important;
    }
    :deep(.el-button:not(.el-button--primary) .icon) {
        color: var(--el-color-primary) !important;
    }
    :deep(.bd-hero-eyebrow .icon),
    :deep(.bd-kpi-icon .icon),
    :deep(.bd-quick-icon .icon) {
        color: var(--el-color-primary) !important;
    }
    :deep(.bd-quick-arrow) {
        color: var(--el-text-color-placeholder) !important;
    }
    :deep(.bd-top-views .icon) {
        color: var(--el-text-color-placeholder) !important;
    }
}

.bd-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: var(--bd-gap-lg);
    padding: 16px 20px;
    margin-bottom: var(--bd-gap);
    background: linear-gradient(120deg, var(--el-color-primary-light-9), var(--ba-bg-color-overlay) 72%);
    border: 1px solid var(--bd-line);
    border-radius: var(--bd-radius);
}
.bd-hero-text { min-width: 0; }
.bd-hero-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 10px;
    font-size: 12px;
    color: var(--el-color-primary);
    background: var(--ba-bg-color-overlay);
    border: 1px solid var(--el-color-primary-light-7);
    border-radius: 999px;
}
.bd-hero h1 {
    margin: 10px 0 4px;
    font-size: 22px;
    font-weight: 600;
    line-height: 1.35;
    color: var(--el-text-color-primary);
}
.bd-hero p {
    margin: 0;
    font-size: 13px;
    color: var(--el-text-color-secondary);
    b { color: var(--el-color-primary); font-weight: 700; }
}
.bd-hero-actions { display: flex; flex-wrap: wrap; gap: 8px; }

.bd-alert { margin-bottom: var(--bd-gap); }
.bd-todos {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding: 4px 0 2px;
    b { margin-left: 4px; font-weight: 700; }
}

.bd-section-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 8px;
    margin: 18px 0 10px;
    h2 { margin: 0; font-size: 15px; font-weight: 600; color: var(--el-text-color-primary); }
    span { font-size: 12px; color: var(--el-text-color-secondary); }
}
.bd-section-tools {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}
.bd-section-hint { font-size: 12px; color: var(--el-text-color-secondary); }

.bd-kpi,
.bd-kpi-skeleton {
    margin-bottom: var(--bd-gap);
    border: 1px solid var(--bd-line);
    border-radius: var(--bd-radius);
}
.bd-kpi-skeleton { padding: 14px 16px; }
.bd-kpi {
    background: var(--ba-bg-color-overlay);
    transition: border-color 0.2s, box-shadow 0.2s, transform 0.2s;
    :deep(.el-card__body) { padding: 14px 16px; }
    &.is-link {
        cursor: pointer;
        &:hover,
        &:focus-visible {
            border-color: var(--el-color-primary-light-5);
            box-shadow: 0 6px 18px var(--el-color-primary-light-9);
            transform: translateY(-2px);
        }
        &:focus-visible { outline: 2px solid var(--el-color-primary); outline-offset: 2px; }
    }
    /* 关键业务数据：今日发布用品牌色与主色淡底突出 */
    &.is-primary {
        border-color: var(--el-color-primary-light-7);
        background: var(--el-color-primary-light-9);
        .bd-kpi-icon { background: var(--ba-bg-color-overlay); }
        .bd-kpi-value { color: var(--el-color-primary); }
    }
}
.bd-kpi-top { display: flex; align-items: center; gap: 8px; }
.bd-kpi-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    font-size: 13px;
    color: var(--el-color-primary);
    background: var(--el-color-primary-light-9);
    border-radius: 6px;
}
.bd-kpi-label { font-size: 13px; color: var(--el-text-color-regular); }
.bd-kpi-value {
    margin: 10px 0 2px;
    font-size: 26px;
    font-weight: 600;
    line-height: 1.2;
    color: var(--el-text-color-primary);
    font-variant-numeric: tabular-nums;
}
.bd-kpi.is-primary .bd-kpi-value { font-size: 30px; }
.bd-kpi-foot { font-size: 12px; color: var(--el-text-color-secondary); }
.bd-kpi-delta {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    font-weight: 700;
    &.is-up { color: var(--el-color-success); }
    &.is-down { color: var(--el-color-danger); }
}

.bd-quick-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
    gap: 10px;
}
.bd-quick {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px 14px;
    text-align: left;
    background: var(--ba-bg-color-overlay);
    border: 1px solid var(--bd-line);
    border-radius: var(--bd-radius);
    cursor: pointer;
    transition: border-color 0.2s, box-shadow 0.2s, transform 0.2s;
    &:hover:not(.is-disabled) {
        border-color: var(--el-color-primary-light-5);
        box-shadow: 0 6px 18px var(--el-color-primary-light-9);
        transform: translateY(-2px);
    }
    &:focus-visible { outline: 2px solid var(--el-color-primary); outline-offset: 2px; }
    &.is-disabled { opacity: 0.5; cursor: not-allowed; }
}
.bd-quick-icon {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    font-size: 15px;
    color: var(--el-color-primary);
    background: var(--el-color-primary-light-9);
    border-radius: 8px;
}
.bd-quick-body {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
    b { font-size: 13px; font-weight: 600; color: var(--el-text-color-primary); }
    small {
        overflow: hidden;
        font-size: 12px;
        color: var(--el-text-color-secondary);
        text-overflow: ellipsis;
        white-space: nowrap;
    }
}
.bd-quick-arrow { flex: 0 0 auto; font-size: 14px; color: var(--el-text-color-placeholder); }

.bd-lazy { min-height: 200px; }
.bd-row { :deep(.el-col) { margin-bottom: var(--bd-gap); } }
.bd-panel {
    margin-bottom: var(--bd-gap);
    border: 1px solid var(--bd-line);
    border-radius: var(--bd-radius);
    :deep(.el-card__header) { padding: 12px 16px; }
    :deep(.el-card__body) { padding: 14px 16px; }
}
.bd-panel-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    b { font-size: 14px; font-weight: 600; color: var(--el-text-color-primary); }
    span { font-size: 12px; color: var(--el-text-color-secondary); }
}
.bd-table { :deep(.el-table__row) { cursor: pointer; } }

.bd-chart { width: 100%; height: 248px; }
.bd-chart--sm { height: 248px; }

.bd-top { list-style: none; margin: 0; padding: 0; }
.bd-top-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 6px;
    border-bottom: 1px solid var(--bd-line);
    cursor: pointer;
    transition: background-color 0.15s;
    &:last-child { border-bottom: none; }
    &:hover:not(.is-disabled) { background: var(--el-color-primary-light-9); }
    &.is-disabled { cursor: not-allowed; opacity: 0.6; }
}
.bd-top-no {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    width: 22px;
    height: 22px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
    background: var(--el-color-info-light-9);
    border-radius: 6px;
    &.is-top { color: var(--ba-bg-color-overlay); background: var(--el-color-primary); }
}
.bd-top-title {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    font-size: 13px;
    color: var(--el-text-color-regular);
    text-overflow: ellipsis;
    white-space: nowrap;
}
.bd-top-views {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
    font-variant-numeric: tabular-nums;
}

.bd-rank { display: flex; flex-direction: column; gap: 9px; }
.bd-rank-item { display: flex; align-items: center; gap: 10px; min-width: 0; font-size: 12px; }
.bd-rank-no {
    display: inline-flex;
    flex: 0 0 auto;
    align-items: center;
    justify-content: center;
    width: 20px;
    height: 20px;
    font-size: 11px;
    color: var(--el-text-color-secondary);
    background: var(--el-color-info-light-9);
    border-radius: 5px;
    &.is-top { color: var(--ba-bg-color-overlay); background: var(--el-color-primary); }
}
.bd-rank-word {
    flex: 0 0 88px;
    overflow: hidden;
    color: var(--el-text-color-regular);
    text-overflow: ellipsis;
    white-space: nowrap;
}
.bd-rank-track {
    flex: 1;
    height: 7px;
    background: var(--el-color-info-light-9);
    border-radius: 999px;
    overflow: hidden;
    div { height: 100%; background: var(--el-color-primary-light-5); border-radius: 999px; }
}
.bd-rank-count {
    flex: 0 0 auto;
    width: 34px;
    text-align: right;
    color: var(--el-text-color-secondary);
    font-variant-numeric: tabular-nums;
}

.bd-status-collapse { margin-top: var(--bd-gap-lg); border: 1px solid var(--bd-line); border-radius: var(--bd-radius); }
.bd-status-title { font-size: 14px; font-weight: 600; color: var(--el-text-color-primary); small { margin-left: 8px; font-size: 12px; font-weight: 400; color: var(--el-text-color-secondary); } }
.bd-status-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 10px; }
.bd-status-item {
    display: flex;
    flex-direction: column;
    gap: 5px;
    padding: 11px 13px;
    background: var(--el-color-info-light-9);
    border-radius: var(--bd-radius);
    span { font-size: 12px; color: var(--el-text-color-secondary); }
    b { font-size: 14px; font-weight: 600; color: var(--el-text-color-primary); }
}
.bd-status-alert { margin-top: var(--bd-gap); }

@media screen and (max-width: 768px) {
    .bd-hero h1 { font-size: 19px; }
    .bd-chart { height: 220px; }
}

@media (prefers-reduced-motion: reduce) {
    .bd-kpi,
    .bd-quick { transition: none; }
}
</style>
