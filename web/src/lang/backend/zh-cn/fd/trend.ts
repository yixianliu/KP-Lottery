export default {
    batch: {
        weigh: {
            v: {
                label: '权重',
            },
        },
        group_name: {
            v: {
                label: '分组',
            },
        },
        status: {
            v: {
                opt: '启用',
                label: '状态',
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
                opt: '启用',
                label: '状态',
            },
        },
    },
    guide: '走势图入口控制前台「走势」页的分组与链接，配置方式与工具入口一致。',
    col: {
        status: {
            v: {
                '0': '禁用',
                '1': '启用',
                label: '状态',
            },
        },
        weigh: {
            v: {
                label: '权重',
            },
        },
        url: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '链接',
            },
        },
        group_name: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '分组',
            },
        },
        name: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '名称',
            },
        },
        code: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '代码',
            },
        },
        lottery_id: {
            v: {
                label: '彩种名称',
            },
        },
    },
    quickSearch: '走势图名称 / 代码 / 分组',
    title: '走势图入口',
    preview: '前台预览',
    tip: {
        url: '对应前台走势图详情页 URL，如 /zoushi-chart/3d/hmfb；前台详情页标题会与本入口的「名称」联动。',
    },
    field: {
        status: {
            v: {
                '0': '禁用',
                '1': '启用',
                label: '状态',
            },
        },
        weigh: {
            v: {
                label: '权重',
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
        total: '入口总数',
        totalHint: '覆盖全部彩种',
        enabled: '已启用',
        disabled: '条已停用',
        groups: '分组数',
        groupsHint: '前台列表的展示分组',
        byLottery: '各彩种入口（点击筛选）',
        none: '暂无数据',
        quick: '快捷筛选',
        allLotteries: '全部彩种',
        groupPlaceholder: '按分组快速定位',
        clear: '清除筛选',
    },
    form: {
        sectionEntry: '入口归属',
        sectionDisplay: '前台展示（与前台列表一致）',
        sectionPublish: '排序与发布',
        nameTip: '此名称会同步到前台列表、主推卡与详情页标题',
        groupTip: '此分组会同步到前台走势图列表的分组标题',
        previewTitle: '前台展示预览',
        previewEmpty: '尚未填写链接地址',
        urlInvalid: '链接格式应为 /zoushi-chart/彩种/图表，如 /zoushi-chart/kl8/hmfb',
    },
}
