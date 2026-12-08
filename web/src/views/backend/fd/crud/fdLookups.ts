/**
 * fd 模块「关联名称字典」：把列表中的裸外键 ID 显示成业务名称。
 *
 * 数据来源全部是各实体自带的 BuildAdmin 标准 index 接口（baTable 分页），
 * 不依赖任何专用后端端点，也不新增权限节点；接口无权限或失败时静默回退成 `ID n`，
 * 绝不阻断表格本身的 CRUD。
 *
 * 字典为模块级共享 + 单飞请求：多个页面/多标签同时挂载最多发一轮请求，
 * 并带 5 分钟有效期，避免菜单来回切换产生重复请求。
 */
import { ref } from 'vue'
import createAxios from '/@/utils/axios'

export interface FdLookupOption {
    value: string | number
    label: string
}

/** key -> 标准 CRUD 接口 + 名称候选字段（不同实体名称列不统一） */
const SOURCES: Record<string, { url: string; fields: string[] }> = {
    lotteries: { url: '/admin/fd.Lottery/index', fields: ['name', 'short_name', 'title', 'code'] },
    categories: { url: '/admin/fd.Category/index', fields: ['name', 'title', 'code'] },
    tags: { url: '/admin/fd.Tag/index', fields: ['title', 'name', 'code'] },
    blocks: { url: '/admin/fd.Block/index', fields: ['title', 'name', 'code'] },
}

const lookupMaps: Record<string, Record<string, string>> = {}

/** 筛选条下拉选项（响应式，字典加载完成后自动刷新） */
export const fdLookupOptions = ref<Record<string, FdLookupOption[]>>({})

/** 写入一组字典，同时更新名称映射与下拉选项 */
export const setFdLookups = (key: string, rows: Record<string, any>[]): void => {
    const map: Record<string, string> = {}
    const options: FdLookupOption[] = []
    const fields = SOURCES[key]?.fields ?? ['name', 'title', 'code']
    for (const item of rows) {
        const value = item?.id ?? item?.value
        if (value === undefined || value === null) continue
        let label = ''
        for (const field of fields) {
            if (item?.[field] !== undefined && item?.[field] !== null && String(item[field]) !== '') {
                label = String(item[field])
                break
            }
        }
        if (!label) label = String(value)
        map[String(value)] = label
        options.push({ value: typeof value === 'number' ? value : String(value), label })
    }
    lookupMaps[key] = map
    fdLookupOptions.value = { ...fdLookupOptions.value, [key]: options }
}

/** 关联列显示：0/空值显示占位符，字典未加载时回退成 ID n（不丢信息） */
export const lookupLabel = (key: string, value: any, empty = '—'): string => {
    if (value === 0 || value === '' || value === null || value === undefined) return empty
    return lookupMaps[key]?.[String(value)] || `ID ${value}`
}

/** 生成符合 baTable column.formatter 签名 (row, column, cellValue, index) => string 的格式化器 */
export const relationFormatter = (key: string, empty?: string) => (_row: any, _column: any, value: any) =>
    lookupLabel(key, value, empty)

const TTL = 300
let loadedAt = 0
let inflight: Promise<void> | null = null

const requestAll = async (): Promise<void> => {
    const keys = Object.keys(SOURCES)
    const results = await Promise.all(
        keys.map(async (key) => {
            try {
                const res: any = await createAxios(
                    { url: SOURCES[key].url, method: 'get', params: { limit: 100 } },
                    { cancelDuplicateRequest: false }
                )
                const list = res?.data?.list
                return [key, Array.isArray(list) ? list : []] as const
            } catch {
                // 单个实体无查看权限 / 表未安装：保持该字典为空，不拖累其它页面
                return [key, [] as Record<string, any>[]] as const
            }
        })
    )
    for (const [key, rows] of results) {
        if (rows.length) setFdLookups(key, rows)
    }
    loadedAt = Math.floor(Date.now() / 1000)
}

/** 页面 setup 中调用：有效期内复用缓存、并发期间复用同一个 Promise */
export const ensureFdLookups = (force = false): Promise<void> => {
    if (inflight) return inflight
    if (!force && loadedAt && Math.floor(Date.now() / 1000) - loadedAt < TTL) return Promise.resolve()
    inflight = requestAll().finally(() => {
        inflight = null
    })
    return inflight
}

/** 数据新增/编辑后主动刷新字典 */
export const reloadFdLookups = (): Promise<void> => {
    loadedAt = 0
    return ensureFdLookups(true)
}
