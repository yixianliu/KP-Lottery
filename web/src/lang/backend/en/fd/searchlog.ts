export default {
    guide: '搜索日志为只读数据，用于分析用户检索需求。可用通用搜索按时间范围筛选，支持批量删除。',
    col: {
        create_time: {
            v: {
                label: '创建时间'
            }
        },
        user_agent: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'User-Agent'
            }
        },
        ip: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'IP'
            }
        },
        result_count: {
            v: {
                label: '结果数'
            }
        },
        keyword: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Search Term'
            }
        },
        id: {
            v: {
                label: 'ID'
            }
        }
    },
    quickSearch: '搜索词 / IP',
    title: '搜索日志'
}
