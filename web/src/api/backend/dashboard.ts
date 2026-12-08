import createAxios from '/@/utils/axios'

export const url = '/admin/Dashboard/'

/** 首页数据分段：core 首屏必需，extras 进入视口后懒加载 */
export type DashboardScope = 'core' | 'extras'

/**
 * 保持原有 dashboard/index 权限节点不变，通过 scope 区分两段数据。
 * fresh=true 用于「刷新数据」按钮，服务端跳过读缓存并重算。
 * days 仅对 extras 生效，控制趋势类图表的统计窗口（7/14/30）。
 */
export function index(scope: DashboardScope = 'core', fresh = false, days = 7) {
    return createAxios({
        url: url + 'index',
        method: 'get',
        params: { scope, fresh: fresh ? 1 : 0, days },
    })
}
