export default {
    batch: {
        weigh: {
            v: {
                label: '权重'
            }
        },
        is_nav: {
            v: {
                opt: '是',
                label: '显示导航'
            }
        },
        status: {
            v: {
                opt: '启用',
                label: '状态'
            }
        }
    },
    filter: {
        is_nav: {
            v: {
                opt: '是',
                label: '显示导航'
            }
        },
        lottery_id: {
            v: {
                label: '按彩种'
            }
        },
        status: {
            v: {
                opt: '启用',
                label: '状态'
            }
        }
    },
    guide: '常用：点「新增栏目」填写名称与代码即可；代码修改后系统会自动重建该栏目下全部文章地址。列表按「彩种 → 一级栏目 → 二级栏目」分层展示，彩种带品牌色标识、下级右移缩进；点击名称直达前台页面，点操作列「查看文章」可查看该栏目下文章。',
    addLabel: '新增栏目',
    headline: '栏目决定前台导航结构与文章伪静态地址，按「彩种 → 栏目」组织。',
    action: {
        tree: {
            v: {
                label: '查看栏目树'
            }
        },
        articles: {
            v: {
                label: '查看文章'
            }
        }
    },
    articleDialog: {
        titlePrefix: '栏目文章',
        title: '文章标题',
        category: '所属栏目',
        publishTime: '发布时间',
        views: '浏览',
        visit: '访问',
        empty: '该栏目下暂无文章',
        loadFailed: '文章列表加载失败，请稍后重试'
    },
    structure: {
        tabOverview: '归类总览',
        tabTable: '数据表格',
        statLottery: '彩种频道',
        statArticle: '文章栏目',
        statTool: '工具入口',
        statTrend: '走势图',
        tip: '按「彩种 → 一级栏目 → 二级栏目」归类展示。文章栏目来自栏目管理，工具与走势图为功能入口（只读）；点「编辑」可修改栏目，点外链可直达前台页面。',
        kindArticle: '文章栏目',
        kindTool: '工具',
        kindTrend: '走势图',
        kindFunction: '功能入口',
        channel: '访问频道',
        visit: '访问',
        articleHint: '一级 / 二级层级',
        functionHint: '前台功能页入口，来自工具与走势图配置',
        noArticle: '该彩种暂无文章栏目',
        noTool: '暂无工具入口',
        noTrend: '暂无走势图入口'
    },
    level: {
        lottery: '彩种',
        first: '一级',
        second: '二级',
        category: '栏目',
        lotteryTip: '彩种分组（虚拟节点，非真实栏目）',
        firstTip: '一级栏目：直接挂在彩种下',
        secondTip: '二级栏目：挂在一级栏目下',
        categoryTip: '栏目节点'
    },
    col: {
        article_count: {
            v: {
                label: '文章数'
            }
        },
        create_time: {
            v: {
                label: '创建时间'
            }
        },
        status: {
            v: {
                '0': '禁用',
                '1': '启用',
                label: '状态'
            }
        },
        weigh: {
            v: {
                label: '权重'
            }
        },
        is_nav: {
            v: {
                '0': '隐藏',
                '1': '显示',
                label: '导航显示'
            }
        },
        pid: {
            v: {
                label: '上级栏目'
            }
        },
        lottery_id: {
            v: {
                label: '所属彩种'
            }
        },
        code: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '栏目代码'
            }
        },
        name: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '栏目名称',
                visitTip: '在新窗口打开对应前台页面',
                noLinkTip: '该节点暂无前台链接'
            }
        },
        id: {
            v: {
                label: 'ID'
            }
        }
    },
    quickSearch: '栏目名称 / 代码',
    title: '栏目管理',
    field: {
        description: {
            v: {
                group: 'SEO 设置',
                label: 'SEO 描述'
            }
        },
        keywords: {
            v: {
                group: 'SEO 设置',
                label: 'SEO 关键词'
            }
        },
        seo_title: {
            v: {
                group: 'SEO 设置',
                label: 'SEO 标题'
            }
        },
        icon: {
            v: {
                placeholder: 'FontAwesome 类名，可留空',
                group: '展示设置',
                label: '图标类'
            }
        },
        weigh: {
            v: {
                help: '数值越小越靠前',
                group: '展示设置',
                label: '权重'
            }
        },
        is_nav: {
            v: {
                '0': '否',
                '1': '是',
                group: '展示设置',
                label: '显示在子导航'
            }
        },
        status: {
            v: {
                '0': '禁用',
                '1': '启用',
                group: '基础信息',
                label: '状态'
            }
        },
        pid: {
            v: {
                help: '选择「顶级栏目」不设父级；选择具体栏目即形成二级导航',
                pickerTip: '，可直接搜索选择',
                none: '顶级栏目',
                group: '基础信息',
                label: '上级栏目'
            }
        },
        code: {
            v: {
                help: '用于拼接文章伪静态 URL；修改后系统会自动重建该栏目下的文章地址',
                placeholder: '如 kjgg',
                group: '基础信息',
                label: '栏目代码'
            }
        },
        name: {
            v: {
                placeholder: '如 开奖公告',
                group: '基础信息',
                label: '栏目名称'
            }
        },
        lottery_id: {
            v: {
                help: '栏目归属的彩种频道，决定前台导航分组',
                group: '基础信息',
                label: '所属彩种'
            }
        }
    }
}
