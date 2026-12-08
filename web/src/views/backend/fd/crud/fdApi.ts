/**
 * 福多多内容站后台自定义动作的统一请求出口。
 *
 * 标准 CRUD 仍走 baTableApi('/admin/fd.Xxx/')，本文件只收口跨页面的
 * 业务动作（栏目树 / 数据概览 / 开奖派生预览），避免每个弹窗各写一次 axios。
 */
import createAxios from '/@/utils/axios'

export interface FdCategoryTreeResult {
    list: any[]
    flat: Record<string, string>
}

/** 栏目结构总览：按彩种分组，聚合文章栏目树与工具/走势图功能项 */
export interface FdCategoryStructureResult {
    groups: Array<{
        lottery_id: number
        code: string
        name: string
        short_name: string
        url: string
        articles: Array<{
            id: number
            name: string
            code: string
            level: number
            is_nav: number
            url: string
            children: Array<{ id: number; name: string; code: string; level: number; is_nav: number; url: string }>
        }>
        tools: Array<{ id: number; name: string; code: string; group_name: string; url: string }>
        trends: Array<{ id: number; name: string; code: string; group_name: string; url: string }>
        counts: { article: number; tool: number; trend: number }
    }>
    summary: { lottery: number; article: number; tool: number; trend: number }
}

/** 栏目/彩种节点下文章列表（列表操作列「查看文章」弹窗） */
export interface FdCategoryArticlesResult {
    name: string
    total: number
    page: number
    limit: number
    list: Array<{
        id: number
        category_id: number
        category_name: string
        title: string
        url: string
        status: number
        views: number
        publish_time: string
    }>
}

/** 站点配置 → Logo 双模式读取结果 */
export interface FdSelectOption {
    value: string | number
    label: string
}

/** 批量改「彩种 / 栏目」弹窗：栏目选项来自 /admin/fd.Category/select 的既有契约 */
export interface FdCategorySelectResult {
    options: Array<{ id: string | number; name: string }>
    total: number
}

export interface FdSettingLogoResult {
    site_logo: string
    site_logo_mode: 'image' | 'text'
    site_name: string
    admin_logo_mode: string
}

/** 模板工作台：方案目录 / 模板库 / 概览 */
export interface FdTemplateCatalogResult {
    themes: Array<{ value: string; code: string; name: string; desc: string; accent: string; preview: string; source: string; status: number }>
    files: Record<string, { path: string; exists: boolean; size: number; mtime: string }>
    scenes: Array<{ value: string; label: string; tip: string }>
    scene_map: Record<string, string>
    densities: Array<{ value: string; label: string }>
    defaults: any[]
}

export interface FdTemplateStatsResult {
    total: number
    active: number
    custom: number
    builtin: number
    current: string
    current_name: string
    bindings: number
}

export interface FdDrawDeriveResult {
    numbers: string
    sum_value: number
    span_value: number
    weekday: string
}

async function fdRequest<T>(url: string, method: 'get' | 'post', params: anyObj = {}, dedupe = true): Promise<T> {
    const res: any = await createAxios(
        {
            url,
            method,
            ...(method === 'post' ? { data: params } : { params }),
        },
        { cancelDuplicateRequest: dedupe }
    )
    // createAxios 默认 reductDataFormat:true，响应拦截器已返回完整信封 {code,msg,time,data}，
    // 此处只需取 data 业务载荷；多取一层 .data 会得到 undefined（表现为弹窗「暂无数据」）。
    return res?.data as T
}

export const fdApi = {
    /** 批量弹窗的彩种选项：走标准 index 接口，与筛选条取数口径一致 */
    lotteryOptions(): Promise<FdSelectOption[]> {
        return fdRequest<any>('/admin/fd.Lottery/index', 'get', { limit: 100 }, false).then((res) =>
            (res?.list ?? []).map((row: anyObj) => ({
                value: row.id,
                label: String(row.name ?? row.short_name ?? row.code ?? row.id),
            }))
        )
    },
    /** 彩种 -> 栏目联动选项：沿用文章新增表单的 select 端点，不新增权限节点 */
    categorySelectOptions(lotteryId: string | number): Promise<FdCategorySelectResult> {
        return fdRequest<FdCategorySelectResult>('/admin/fd.Category/select', 'get', { lottery_id: lotteryId }, false)
    },
    categoryTree(selfId = 0): Promise<FdCategoryTreeResult> {
        return fdRequest<FdCategoryTreeResult>('/admin/fd.Category/tree', 'get', { self_id: selfId })
    },
    categoryStructure(): Promise<FdCategoryStructureResult> {
        return fdRequest<FdCategoryStructureResult>('/admin/fd.Category/structure', 'get')
    },
    categoryStats(): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Category/stats', 'get')
    },
    categoryArticles(nodeId: string | number, page = 1, limit = 20): Promise<FdCategoryArticlesResult> {
        return fdRequest<FdCategoryArticlesResult>('/admin/fd.Category/articles', 'get', { id: nodeId, page, limit })
    },
    tagStats(): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Tag/stats', 'get')
    },
    tagArticles(tagId: number | string, page = 1, limit = 20): Promise<FdCategoryArticlesResult> {
        return fdRequest<FdCategoryArticlesResult>('/admin/fd.Tag/articles', 'get', { id: tagId, page, limit })
    },
    settingLogo(): Promise<FdSettingLogoResult> {
        return fdRequest<FdSettingLogoResult>('/admin/fd.Setting/logo', 'get')
    },
    drawStats(): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Draw/stats', 'get')
    },
    trendStats(): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Trend/stats', 'get')
    },
    seoStats(): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Seo/stats', 'get')
    },
    seoPages(limit = 100): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Seo/pages', 'get', { limit })
    },
    seoPreview(key: string): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Seo/preview', 'get', { key })
    },
    /** 模板工作台：目录读取不参与并发去重，避免与弹窗同时请求时被静默取消 */
    templateCatalog(): Promise<FdTemplateCatalogResult> {
        return fdRequest<FdTemplateCatalogResult>('/admin/fd.Template/catalog', 'get', {}, false)
    },
    templateStats(): Promise<FdTemplateStatsResult> {
        return fdRequest<FdTemplateStatsResult>('/admin/fd.Template/stats', 'get')
    },
    templateSchemes(): Promise<{ list: any[]; total: number }> {
        return fdRequest<{ list: any[]; total: number }>('/admin/fd.Template/schemes', 'get')
    },
    templateSchemeSave(data: anyObj): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Template/schemeSave', 'post', data)
    },
    templateSchemeDelete(id: number): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Template/schemeDelete', 'post', { id })
    },
    templateSchemeToggle(id: number, status: number): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Template/schemeToggle', 'post', { id, status })
    },
    templateCloneViewSet(id: number): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Template/cloneViewSet', 'post', { id })
    },
    templatePreview(key: string): Promise<anyObj> {
        return fdRequest<anyObj>('/admin/fd.Template/preview', 'get', { key })
    },
    deriveNumbers(numbers: string, drawDate: string): Promise<FdDrawDeriveResult> {
        return fdRequest<FdDrawDeriveResult>('/admin/fd.Draw/derive', 'post', {
            numbers: numbers ?? '',
            draw_date: drawDate ?? '',
        })
    },
}
