export default {
    batch: {
        weigh: {
            v: {
                label: 'Weight',
            },
        },
        show_index_nav: {
            v: {
                opt: 'Display',
                label: '图标导航',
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
        scene: {
            v: {
                other: '其它页面',
                member: '会员页',
                about: '静态页',
                tag: '标签聚合页',
                search: '搜索结果页',
                tool: '工具页',
                trend: '走势图页',
                lottery: '开奖公告页',
                article: '文章详情页',
                category: '栏目列表页',
                channel: '彩种频道页',
                home: 'Home',
                global: '全站（兜底）',
                label: '应用范围',
            },
        },
        status: {
            v: {
                opt: 'Enable',
                label: 'Status',
            },
        },
    },
    guide: 'Pick a standalone template in the studio (or create one), then click "Set as site default". Use the binding table below only when a lottery/category page needs its own template.',
    col: {
        create_time: {
            v: {
                label: '创建时间',
            },
        },
        weigh: {
            v: {
                label: 'Weight',
            },
        },
        status: {
            v: {
                '0': 'Disable',
                '1': 'Enable',
                label: 'Status',
            },
        },
        density: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '布局密度',
            },
        },
        theme: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '模板方案',
            },
        },
        target: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '页面标识',
            },
        },
        scene: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '应用范围',
            },
        },
        code: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '配置标识',
            },
        },
        name: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '配置名称',
            },
        },
        id: {
            v: {
                label: 'ID',
            },
        },
    },
    quickSearch: '配置名称 / 标识 / 页面标识',
    title: 'Template Management',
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
        remark: {
            v: {
                group: '高级选项',
                label: 'Remark',
            },
        },
        extra_class: {
            v: {
                tip: '供二次开发挂载自定义 CSS class，仅允许字母数字下划线中划线与空格',
                group: '高级选项',
                label: '附加样式类',
            },
        },
        show_footer_links: {
            v: {
                '0': '否',
                '1': '是',
                group: '外观设置',
                label: '显示页脚链接',
            },
        },
        show_index_nav: {
            v: {
                '0': '否',
                '1': '是',
                group: '外观设置',
                label: '显示图标导航',
            },
        },
        density: {
            v: {
                compact: '紧凑（同屏更多信息）',
                comfortable: '舒适（默认）',
                group: '外观设置',
                label: '布局密度',
            },
        },
        theme: {
            v: {
                tip: '切换后前台对应页面立即生效，无需发布或清缓存',
                night: 'Night Mode',
                sunset: 'Warm Orange',
                fresh: 'Fresh Teal',
                classic: '经典紫（默认）',
                group: '外观设置',
                label: '模板方案',
            },
        },
        target: {
            v: {
                placeholder: '留空 = 该类全部页面；例：3d / 3dyc / /3dtm/205441.html',
                tip: '留空表示该场景全部页面；填写彩种/栏目代码或文章地址可精确到单页',
                group: '基础信息',
                label: '页面标识',
            },
        },
        scene: {
            v: {
                tip: '选择这套模板作用于哪一类页面',
                other: '其它页面',
                member: '会员页',
                about: '静态页',
                tag: '标签聚合页',
                search: '搜索结果页',
                tool: '工具页',
                trend: '走势图页',
                lottery: '开奖公告页',
                article: '文章详情页',
                category: '栏目列表页',
                channel: '彩种频道页',
                home: 'Home',
                global: '全站（兜底）',
                group: '基础信息',
                label: '应用范围',
            },
        },
        code: {
            v: {
                tip: '唯一英文标识，只能含字母、数字、下划线与中划线',
                group: '基础信息',
                label: '配置标识',
            },
        },
        name: {
            v: {
                tip: '给自己看的称呼，例如「3D 频道 · 夜间模式」',
                group: '基础信息',
                label: '配置名称',
            },
        },
    },
    studio: {
        new: 'New template',
        edit: 'Edit template',
        search: 'Search name / code / description',
        all: 'All statuses',
        enabled: 'Enabled',
        disabled: 'Disabled',
        noDesc: 'No description yet',
        empty: 'No matching template, try another keyword',
        priority: 'Priority: ',
        preview: 'Check match',
        form: {
            name: 'Template name',
            namePlaceholder: 'e.g. Spring Teal',
            nameRequired: 'Please enter a template name',
            code: 'Template code',
            codeRule: 'Starts with a lowercase letter; lowercase letters, digits and underscores only (2-32)',
            accent: 'Brand color',
            mode: 'Background mode',
            description: 'Description',
            weigh: 'Sort weight',
            status: 'Enabled',
            viewSet: 'Independent front-end views',
            viewSetTip: 'Copy the default front-end views into a private set so its HTML can evolve without affecting other templates',
            tip: 'Saving generates a dedicated CSS file and optionally copies the front-end views; changes take effect immediately.',
        },
    },
}
