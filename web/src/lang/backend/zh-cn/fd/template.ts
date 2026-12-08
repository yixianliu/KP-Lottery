export default {
    batch: {
        weigh: {
            v: {
                label: '权重',
            },
        },
        show_index_nav: {
            v: {
                opt: '显示',
                label: '图标导航',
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
                home: '首页',
                global: '全站（兜底）',
                label: '应用范围',
            },
        },
        status: {
            v: {
                opt: '启用',
                label: '状态',
            },
        },
    },
    guide: '先在模板工作台选一套独立模板（或在页面内新建），点击「设为全站默认」即可全站生效；需要按彩种/栏目细分时，再用下方绑定表指定页面。',
    col: {
        create_time: {
            v: {
                label: '创建时间',
            },
        },
        weigh: {
            v: {
                label: '权重',
            },
        },
        status: {
            v: {
                '0': '禁用',
                '1': '启用',
                label: '状态',
            },
        },
        density: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '布局密度',
            },
        },
        theme: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '模板方案',
            },
        },
        target: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '页面标识',
            },
        },
        scene: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '应用范围',
            },
        },
        code: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '配置标识',
            },
        },
        name: {
            v: {
                operatorPlaceholder: '模糊搜索',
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
    title: '模板管理',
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
        remark: {
            v: {
                group: '高级选项',
                label: '备注',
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
                night: '夜间护眼',
                sunset: '暖阳橙',
                fresh: '清新蓝绿',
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
                home: '首页',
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
        new: '新建独立模板',
        edit: '编辑独立模板',
        search: '搜索模板名称 / 代号 / 说明',
        all: '全部状态',
        enabled: '已启用',
        disabled: '已停用',
        noDesc: '暂无说明',
        empty: '没有匹配的模板，换个关键词试试',
        priority: '生效优先级：',
        preview: '预览命中',
        form: {
            name: '模板名称',
            namePlaceholder: '例如：春日青绿',
            nameRequired: '请输入模板名称',
            code: '模板代号',
            codeRule: '以小写字母开头，仅含小写字母、数字、下划线，长度 2-32',
            accent: '品牌主色',
            mode: '底色模式',
            description: '方案说明',
            weigh: '排序权重',
            status: '启用',
            viewSet: '独立前台视图',
            viewSetTip: '复制当前默认前台模板为专属副本，后期可单独修改其 HTML，不影响其它模板',
            tip: '保存后自动生成独立 CSS 文件并按需复制前台视图副本；前台无需发布即可生效。',
        },
    },
}
