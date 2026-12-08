export default {
    batch: {
        weigh: {
            v: {
                label: 'Weight',
            },
        },
        group_name: {
            v: {
                label: '分组',
            },
        },
        status: {
            v: {
                opt: 'Enable',
                label: 'Status',
            },
        },
    },
    filter: {
        group_name: {
            v: {
                label: '分组',
            },
        },
        status: {
            v: {
                opt: 'Enable',
                label: 'Status',
            },
        },
    },
    guide: '走势图入口控制前台「走势」页的分组与链接，配置方式与工具入口一致。',
    col: {
        status: {
            v: {
                '0': 'Disable',
                '1': 'Enable',
                label: 'Status',
            },
        },
        weigh: {
            v: {
                label: 'Weight',
            },
        },
        url: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Link',
            },
        },
        group_name: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '分组',
            },
        },
        name: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Name',
            },
        },
        code: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Code',
            },
        },
        lottery_id: {
            v: {
                label: 'Lottery Name',
            },
        },
    },
    quickSearch: '走势图名称 / 代码 / 分组',
    title: '走势图入口',
    preview: 'Frontend Preview',
    tip: {
        url: 'Frontend trend chart detail page URL, e.g. /zoushi-chart/3d/hmfb; the detail page title is linked to this entry\'s "Name".',
    },
    field: {
        status: {
            v: {
                '0': 'Disable',
                '1': 'Enable',
                label: 'Status',
            },
        },
        weigh: {
            v: {
                label: 'Weight',
            },
        },
        url: {
            v: {
                label: '链接地址',
            },
        },
        group_name: {
            v: {
                label: '分组名称',
            },
        },
        name: {
            v: {
                label: '走势图名称',
            },
        },
        code: {
            v: {
                label: '走势图代码',
            },
        },
        lottery_id: {
            v: {
                label: '所属彩种',
            },
        },
    },
    stats: {
        total: 'Total entries',
        totalHint: 'Across all lotteries',
        enabled: 'Enabled',
        disabled: 'disabled',
        groups: 'Groups',
        groupsHint: 'Groups shown on the front list',
        byLottery: 'Entries by lottery (click to filter)',
        none: 'No data',
        quick: 'Quick filter',
        allLotteries: 'All lotteries',
        groupPlaceholder: 'Filter by group',
        clear: 'Clear filter',
    },
    form: {
        sectionEntry: 'Entry identity',
        sectionDisplay: 'Frontend display (synced to front list)',
        sectionPublish: 'Order & publishing',
        nameTip: 'This name syncs to the front list, featured card and detail title',
        groupTip: 'This group syncs to the front trend list section title',
        previewTitle: 'Frontend preview',
        previewEmpty: 'No URL entered yet',
        urlInvalid: 'Use /zoushi-chart/lottery/chart, e.g. /zoushi-chart/kl8/hmfb',
    },
}
