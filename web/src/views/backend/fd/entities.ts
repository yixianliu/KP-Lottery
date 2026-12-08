/**
 * 福多多内容站（fd 模块）后台共享类型与字典。
 *
 * 每个实体都是独立、显式的标准 BuildAdmin CRUD 页面（列 / 字段 / 筛选 / 动作均直接
 * 写在各自的 index.vue 与 popupForm.vue 中）。本文件只保留共享组件需要的类型接口
 * 与面板 / 仪表盘用到的主题字典，不参与整页渲染。
 */

export interface FdFilter {
    prop: string
    label: string
    /** select=下拉精确筛选，input=文本模糊筛选 */
    type: 'select' | 'input'
    options?: { value: string | number; label: string }[]
    /** 动态选项来源：fdLookups 从对应实体的标准 index 接口读取，避免手输数字 ID */
    optionKey?: string
    operator?: string
    width?: number
    /** 是否默认隐藏到「更多筛选」，低频条件不占用首屏 */
    advanced?: boolean
}

/** 一键套用一组常用条件，省去逐个下拉选择的重复操作 */
export interface FdQuickView {
    label: string
    values: Record<string, any>
    /** 指定字段的比较符（默认与 FdFilter.operator 一致） */
    operator?: Record<string, string>
    icon?: string
}

export interface FdBatchField {
    field: string
    label: string
    type: 'enum' | 'number' | 'text' | 'attribution'
    options?: { value: string | number; label: string }[]
}

export interface FdAction {
    /** 控制器动作名 */
    key: string
    label: string
    /** 权限节点后缀，如 publish */
    auth: string
    needSelection?: boolean
    confirm?: string
    prompt?: { message: string; defaultValue?: string }
    /** 组装 POST 数据 */
    payload?: (rows: Record<string, any>[], all: Record<string, any>[], input?: string) => Record<string, any>
    /** 是否弹窗展示接口返回数据 */
    showResult?: boolean
    /** 动作图标（FontAwesome 类名） */
    icon?: string
    /** 是否提升到工具栏的一级按钮（高频动作不再藏在下拉里） */
    primary?: boolean
}

/* ==================== 下拉字典（与 PHP 服务层代号严格一致） ==================== */
export const themeContent: Record<string, string> = {
    classic: '经典紫（默认）',
    fresh: '清新蓝绿',
    sunset: '暖阳橙',
    night: '夜间护眼',
}
export const themeOptions = [
    { value: 'classic', label: '经典紫', desc: '与参考站一致的紫色主视觉，稳妥通用', color: 'linear-gradient(135deg,#9856d9,#c58af0)' },
    { value: 'fresh', label: '清新蓝绿', desc: '清爽青绿色系，适合资讯与开奖数据页', color: 'linear-gradient(135deg,#0e9f8a,#5dd6bd)' },
    { value: 'sunset', label: '暖阳橙', desc: '暖色高对比，适合活动运营期', color: 'linear-gradient(135deg,#e2761b,#ffb35c)' },
    { value: 'night', label: '夜间护眼', desc: '深色背景 + 柔和蓝，降低夜间阅读疲劳', color: 'linear-gradient(135deg,#1d2433,#5b8def)' },
]
