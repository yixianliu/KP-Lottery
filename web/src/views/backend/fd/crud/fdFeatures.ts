/**
 * fd 模块各页面的「附加业务功能」元数据。
 *
 * 注意：这里只放动作 / 快捷筛选 / 批量改字段的**数据**，不含列定义与表单字段。
 * 每个页面仍是独立、显式的标准 BuildAdmin CRUD（column / FormItem 直接写在各自的
 * index.vue 与 popupForm.vue 中），本文件的数据通过 props 传给共享功能组件，
 * 不参与整页渲染，因此不是旧的「通用 CrudPage 配置驱动壳」。
 *
 * 动作参数与 app/admin/controller/fd/* 及 FdCrud::batch() 的契约一一对应；
 * auth 值为权限节点后缀（全小写），前端 auth() 会按当前路由自动补全。
 */
import type { FdAction, FdBatchField, FdFilter, FdQuickView } from '../entities'

export interface FdFeatureMeta {
    /** 页面标题（面板 / 页面头展示用） */
    title: string
    /** 页面头一句话说明的 i18n key */
    headline?: string
    /** 操作引导的 i18n key */
    guide?: string
    icon?: string
    filters: FdFilter[]
    /** 一键套用的常用筛选组合，降低重复选择成本 */
    quickViews?: FdQuickView[]
    batchFields: FdBatchField[]
    actions: FdAction[]
    /** 挂载的专属面板 */
    panel?: 'gallery' | 'seo' | 'collect'
}

const ids = (rows: Record<string, any>[]) => rows.map((row) => row.id)
const statusOptions = [
    { value: 1, label: '启用' },
    { value: 0, label: '禁用' },
]
const statusFilter: FdFilter = { prop: 'status', label: '状态', type: 'select', options: statusOptions, width: 130 }
const statusBatch: FdBatchField = { field: 'status', label: '状态', type: 'enum', options: statusOptions }
const weighBatch: FdBatchField = { field: 'weigh', label: '权重', type: 'number' }

export const fdFeatureMeta: Record<string, FdFeatureMeta> = {
    article: {
        title: '文章管理',
        headline: 'fd.article.headline',
        guide: 'fd.article.guide',
        icon: 'fa fa-file-text',
        filters: [
            statusFilter,
            { prop: 'lottery_id', label: '按彩种', type: 'select', optionKey: 'lotteries', width: 160 },
            { prop: 'category_id', label: '按栏目', type: 'select', optionKey: 'categories', width: 170 },
            {
                prop: 'content_format',
                label: '正文格式',
                type: 'select',
                width: 140,
                options: [
                    { value: 'markdown', label: 'Markdown' },
                    { value: 'html', label: '历史 HTML' },
                ],
            },
            { prop: 'title', label: '标题关键词', type: 'input', width: 170, advanced: true },
        ],
        quickViews: [
            { label: '全部', values: {}, icon: 'fa fa-list' },
            { label: '已启用', values: { status: 1 }, icon: 'fa fa-check-circle' },
            { label: '已禁用', values: { status: 0 }, icon: 'fa fa-ban' },
            { label: 'Markdown', values: { content_format: 'markdown' }, icon: 'fa fa-file-code-o' },
        ],
        batchFields: [
            statusBatch,
            // 彩种 / 栏目原本是两个手输 ID 的独立入口，合并为一次联动选择（后端虚拟字段 lottery_category）
            { field: 'lottery_category', label: '彩种与栏目', type: 'attribution' },
            { field: 'hot_rank', label: '热点排序', type: 'number' },
            weighBatch,
        ],
        actions: [
            {
                key: 'publish',
                label: '批量上线',
                auth: 'publish',
                needSelection: true,
                confirm: '确定将选中文章设为已发布？',
                payload: (rows) => ({ ids: ids(rows), action: 'publish' }),
            },
            {
                key: 'publish',
                label: '批量下线',
                auth: 'publish',
                needSelection: true,
                confirm: '确定将选中文章下线？',
                payload: (rows) => ({ ids: ids(rows), action: 'unpublish' }),
            },
            {
                key: 'sync',
                label: '同步URL与首页标记',
                auth: 'sync',
                confirm: '将按栏目代码重建全部文章URL并回填首页标记，是否继续？',
                payload: () => ({}),
                showResult: true,
            },
        ],
    },
    category: {
        title: '栏目管理',
        headline: 'fd.category.headline',
        guide: 'fd.category.guide',
        icon: 'fa fa-sitemap',
        filters: [
            statusFilter,
            { prop: 'lottery_id', label: '按彩种', type: 'select', optionKey: 'lotteries', width: 160 },
            {
                prop: 'is_nav',
                label: '显示导航',
                type: 'select',
                options: [
                    { value: 1, label: '是' },
                    { value: 0, label: '否' },
                ],
                width: 130,
            },
            { prop: 'code', label: '栏目代码', type: 'input', width: 150, advanced: true },
        ],
        quickViews: [
            { label: '全部', values: {}, icon: 'fa fa-list' },
            { label: '导航显示', values: { is_nav: 1 }, icon: 'fa fa-eye' },
            { label: '顶级栏目', values: { pid: 0 }, icon: 'fa fa-sitemap' },
            { label: '已禁用', values: { status: 0 }, icon: 'fa fa-ban' },
        ],
        batchFields: [
            statusBatch,
            {
                field: 'is_nav',
                label: '显示导航',
                type: 'enum',
                options: [
                    { value: 1, label: '是' },
                    { value: 0, label: '否' },
                ],
            },
            weighBatch,
        ],
        actions: [
            { key: 'tree', label: '查看栏目树', auth: 'tree', payload: () => ({}), showResult: true },
            { key: 'stats', label: '栏目数据概览', auth: 'stats', payload: () => ({}), showResult: true },
        ],
    },
    tag: {
        title: '标签管理',
        headline: 'fd.tag.headline',
        guide: 'fd.tag.guide',
        icon: 'fa fa-tags',
        filters: [
            statusFilter,
            { prop: 'title', label: '标签名称', type: 'input', width: 160 },
            { prop: 'code', label: '标签代码', type: 'input', width: 160, advanced: true },
        ],
        quickViews: [
            { label: '全部', values: {}, icon: 'fa fa-list' },
            { label: '已启用', values: { status: 1 }, icon: 'fa fa-check-circle' },
            { label: '已禁用', values: { status: 0 }, icon: 'fa fa-ban' },
        ],
        batchFields: [statusBatch, weighBatch],
        actions: [{ key: 'stats', label: '标签使用概览', auth: 'stats', payload: () => ({}), showResult: true }],
    },
    block: {
        title: '首页板块',
        guide: 'fd.block.guide',
        icon: 'fa fa-th-large',
        filters: [
            statusFilter,
            {
                prop: 'data_source',
                label: '数据来源',
                type: 'select',
                width: 150,
                options: [
                    { value: 'today', label: '今日更新' },
                    { value: 'recommend', label: '推荐阅读' },
                    { value: 'hot', label: '本月热点' },
                    { value: 'lottery', label: '彩种板块' },
                ],
            },
        ],
        batchFields: [
            statusBatch,
            { field: 'data_source', label: '数据来源', type: 'text' },
            { field: 'limit_num', label: '展示条数', type: 'number' },
            weighBatch,
        ],
        actions: [],
    },
    lottery: {
        title: '彩种管理',
        guide: 'fd.lottery.guide',
        icon: 'fa fa-diamond',
        filters: [statusFilter],
        batchFields: [statusBatch, weighBatch],
        actions: [],
    },
    draw: {
        title: '开奖记录',
        guide: 'fd.draw.guide',
        icon: 'fa fa-trophy',
        filters: [
            statusFilter,
            { prop: 'lottery_id', label: '按彩种', type: 'select', optionKey: 'lotteries', width: 160 },
            { prop: 'issue', label: '期号', type: 'input', width: 140 },
            { prop: 'draw_date', label: '开奖日期', type: 'input', width: 150, advanced: true },
        ],
        quickViews: [
            { label: '全部', values: {}, icon: 'fa fa-list' },
            { label: '已启用', values: { status: 1 }, icon: 'fa fa-check-circle' },
            { label: '已禁用', values: { status: 0 }, icon: 'fa fa-ban' },
        ],
        batchFields: [statusBatch, { field: 'lottery_id', label: '按彩种', type: 'number' }, weighBatch],
        actions: [{ key: 'stats', label: '开奖数据概览', auth: 'stats', payload: () => ({}), showResult: true }],
    },
    tool: {
        title: '工具入口',
        guide: 'fd.tool.guide',
        icon: 'fa fa-wrench',
        filters: [statusFilter, { prop: 'group_name', label: '分组', type: 'input', width: 150 }],
        batchFields: [statusBatch, { field: 'group_name', label: '分组', type: 'text' }, weighBatch],
        actions: [],
    },
    trend: {
        title: '走势图入口',
        guide: 'fd.trend.guide',
        icon: 'fa fa-line-chart',
        filters: [
            statusFilter,
            { prop: 'lottery_id', label: '按彩种', type: 'select', optionKey: 'lotteries', width: 160 },
            { prop: 'group_name', label: '分组', type: 'input', width: 150 },
        ],
        quickViews: [
            { label: '全部', values: {}, icon: 'fa fa-list' },
            { label: '已启用', values: { status: 1 }, icon: 'fa fa-check-circle' },
            { label: '已禁用', values: { status: 0 }, icon: 'fa fa-ban' },
        ],
        batchFields: [statusBatch, { field: 'group_name', label: '分组', type: 'text' }, weighBatch],
        actions: [],
    },
    member: {
        title: '前台会员',
        guide: 'fd.member.guide',
        icon: 'fa fa-users',
        filters: [statusFilter],
        batchFields: [statusBatch],
        actions: [
            {
                key: 'resetPassword',
                label: '重置密码',
                auth: 'resetpassword',
                needSelection: true,
                prompt: { message: '请输入新密码（至少 6 位）' },
                payload: (rows, _all, input) => ({ id: rows[0].id, password: input ?? '' }),
            },
        ],
    },
    searchlog: {
        title: '搜索日志',
        guide: 'fd.searchlog.guide',
        icon: 'fa fa-search',
        filters: [],
        batchFields: [],
        actions: [],
    },
    setting: {
        title: '站点配置',
        guide: 'fd.setting.guide',
        icon: 'fa fa-cog',
        panel: 'collect',
        filters: [statusFilter, { prop: 'group_code', label: '分组', type: 'input', width: 140 }],
        batchFields: [statusBatch, { field: 'group_code', label: '分组', type: 'text' }, weighBatch],
        actions: [
            {
                key: 'batchSave',
                label: '批量保存并刷新前台',
                auth: 'batchsave',
                confirm: '将当前列表中所有配置值保存并刷新前台缓存，是否继续？',
                payload: (_rows, all) => ({
                    items: all.reduce((acc: Record<string, string>, row) => {
                        if (row.name) acc[row.name] = row.value ?? ''
                        return acc
                    }, {}),
                }),
                showResult: true,
            },
        ],
    },
    template: {
        title: '模板管理',
        guide: 'fd.template.guide',
        icon: 'fa fa-paint-brush',
        panel: 'gallery',
        filters: [
            statusFilter,
            {
                prop: 'scene',
                label: '应用范围',
                type: 'select',
                width: 150,
                options: [
                    { value: 'global', label: '全站（兜底）' },
                    { value: 'home', label: '首页' },
                    { value: 'channel', label: '彩种频道页' },
                    { value: 'category', label: '栏目列表页' },
                    { value: 'article', label: '文章详情页' },
                    { value: 'lottery', label: '开奖公告页' },
                    { value: 'trend', label: '走势图页' },
                    { value: 'tool', label: '工具页' },
                    { value: 'search', label: '搜索结果页' },
                    { value: 'tag', label: '标签聚合页' },
                    { value: 'about', label: '静态页' },
                    { value: 'member', label: '会员页' },
                    { value: 'other', label: '其它页面' },
                ],
            },
        ],
        batchFields: [
            statusBatch,
            {
                field: 'show_index_nav',
                label: '图标导航',
                type: 'enum',
                options: [
                    { value: 1, label: '显示' },
                    { value: 0, label: '隐藏' },
                ],
            },
            weighBatch,
        ],
        actions: [],
    },
    seo: {
        title: 'SEO 管理',
        guide: 'fd.seo.guide',
        icon: 'fa fa-globe',
        panel: 'seo',
        filters: [
            statusFilter,
            {
                prop: 'page_type',
                label: '配置类型',
                type: 'select',
                width: 150,
                options: [
                    { value: 'page', label: '单页配置' },
                    { value: 'scene', label: '场景配置' },
                    { value: 'global', label: '全局配置' },
                ],
            },
        ],
        quickViews: [
            { label: '全部', values: {}, icon: 'fa fa-list' },
            { label: '已启用', values: { status: 1 }, icon: 'fa fa-check-circle' },
            { label: '已禁用', values: { status: 0 }, icon: 'fa fa-ban' },
            { label: '单页配置', values: { page_type: 'page' }, icon: 'fa fa-file' },
            { label: '全局配置', values: { page_type: 'global' }, icon: 'fa fa-globe' },
        ],
        batchFields: [
            statusBatch,
            { field: 'priority', label: '优先级', type: 'number' },
            {
                field: 'page_type',
                label: '配置类型',
                type: 'enum',
                options: [
                    { value: 'page', label: '单页' },
                    { value: 'scene', label: '场景' },
                    { value: 'global', label: '全局' },
                ],
            },
        ],
        actions: [],
    },
    seoengine: {
        title: '搜索引擎接入',
        guide: 'fd.seoengine.guide',
        icon: 'fa fa-search',
        filters: [
            statusFilter,
            {
                prop: 'filing_required',
                label: '备案要求',
                type: 'select',
                width: 140,
                options: [
                    { value: 0, label: '无需备案' },
                    { value: 1, label: '需要备案' },
                ],
            },
            {
                prop: 'enabled',
                label: '启用状态',
                type: 'select',
                width: 130,
                options: [
                    { value: 1, label: '已启用' },
                    { value: 0, label: '未启用' },
                ],
            },
        ],
        batchFields: [
            statusBatch,
            {
                field: 'enabled',
                label: '启用',
                type: 'enum',
                options: [
                    { value: 1, label: '启用' },
                    { value: 0, label: '停用' },
                ],
            },
            {
                field: 'filing_required',
                label: '备案要求',
                type: 'enum',
                options: [
                    { value: 0, label: '无需' },
                    { value: 1, label: '需要' },
                ],
            },
        ],
        actions: [],
    },
    seosubmit: {
        title: 'SEO 提交记录',
        guide: 'fd.seosubmit.guide',
        icon: 'fa fa-send',
        filters: [
            statusFilter,
            {
                prop: 'submit_type',
                label: '提交类型',
                type: 'select',
                width: 140,
                options: [
                    { value: 'url', label: '网址清单' },
                    { value: 'sitemap', label: '站点地图' },
                ],
            },
            { prop: 'engine', label: '引擎代码', type: 'input', width: 130 },
        ],
        batchFields: [statusBatch],
        actions: [],
    },
}

/**
 * 后端 FdCrud::batch() 的字段白名单镜像（$batchFields）。
 * 未单独声明的控制器的白名单是 ['status']；声明过的控制器按下表。
 * 这里按白名单收口一次，避免下拉里出现「该字段不允许批量修改」的死选项。
 * 后端调整白名单时，请同步本表。lottery_category 是 Article::batch() 处理的虚拟字段，
 * 同样受 fd/article/batch 权限节点保护，故在此一并保留。
 */
const backendBatchFields: Record<string, string[]> = {
    article: ['status', 'weigh', 'lottery_id', 'category_id', 'lottery_category', 'hot_rank', 'is_top', 'is_recommend', 'is_hot'],
    category: ['status', 'is_nav', 'weigh'],
    tag: ['status', 'weigh'],
    draw: ['status', 'weigh', 'lottery_id'],
    trend: ['status', 'group_name', 'weigh'],
    seo: ['status', 'weigh', 'priority', 'page_type'],
    seoengine: ['status', 'enabled', 'filing_required', 'weigh'],
    seosubmit: ['status'],
    template: ['status', 'weigh', 'show_index_nav', 'show_footer_links'],
    searchlog: [],
    setting: ['status', 'group_code', 'weigh'],
}

for (const [key, meta] of Object.entries(fdFeatureMeta)) {
    const allowed = backendBatchFields[key] ?? ['status']
    meta.batchFields = meta.batchFields.filter((field) => allowed.includes(field.field))
}
