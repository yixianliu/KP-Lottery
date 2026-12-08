export default {
    batch: {
        weigh: {
            v: {
                label: 'Weight'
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
                opt: 'Enable',
                label: 'Status'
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
                opt: 'Enable',
                label: 'Status'
            }
        }
    },
    guide: 'Click "Add Category" and fill in the name and code; changing the code rebuilds all article URLs under it. The list is grouped as "Lottery → Level-1 → Level-2" with brand-colored lottery nodes and indented children. Click a name to open its front-end page, or "View Articles" to list the articles under it.',
    addLabel: '新增栏目',
    headline: '栏目决定前台导航结构与文章伪静态地址，按「彩种 → 栏目」组织。',
    action: {
        tree: {
            v: {
                label: 'View category tree'
            }
        },
        articles: {
            v: {
                label: 'View Articles'
            }
        }
    },
    articleDialog: {
        titlePrefix: 'Articles of',
        title: 'Title',
        category: 'Category',
        publishTime: 'Published',
        views: 'Views',
        visit: 'Visit',
        empty: 'No articles under this category',
        loadFailed: 'Failed to load articles, please retry later'
    },
    structure: {
        tabOverview: 'Grouped Overview',
        tabTable: 'Data Table',
        statLottery: 'Lotteries',
        statArticle: 'Article categories',
        statTool: 'Tool entries',
        statTrend: 'Trend charts',
        tip: 'Grouped by "Lottery \u2192 Level-1 category \u2192 Level-2 category". Article categories come from Category Management; tools and trends are read-only function entries. Click Edit to modify a category, or the external link to open the front-end page.',
        kindArticle: 'Article category',
        kindTool: 'Tools',
        kindTrend: 'Trends',
        kindFunction: 'Function entries',
        channel: 'Open channel',
        visit: 'Visit',
        articleHint: 'Level-1 / Level-2 hierarchy',
        functionHint: 'Front-end function pages from tool and trend settings',
        noArticle: 'No article categories for this lottery',
        noTool: 'No tool entries',
        noTrend: 'No trend entries'
    },
    level: {
        lottery: 'Lottery',
        first: 'L1',
        second: 'L2',
        category: 'Category',
        lotteryTip: 'Lottery group (virtual node, not a real category)',
        firstTip: 'Level-1 category: directly under a lottery',
        secondTip: 'Level-2 category: under a level-1 category',
        categoryTip: 'Category node'
    },
    col: {
        article_count: {
            v: {
                label: 'Articles'
            }
        },
        create_time: {
            v: {
                label: '创建时间'
            }
        },
        status: {
            v: {
                '0': 'Disable',
                '1': 'Enable',
                label: 'Status'
            }
        },
        weigh: {
            v: {
                label: 'Weight'
            }
        },
        is_nav: {
            v: {
                '0': 'Hide',
                '1': 'Display',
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
                operatorPlaceholder: 'Fuzzy Search',
                label: '栏目代码'
            }
        },
        name: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Category Name',
                visitTip: 'Open the matching front-end page in a new tab',
                noLinkTip: 'No front-end link for this node'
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
                label: 'Weight'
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
                '0': 'Disable',
                '1': 'Enable',
                group: '基础信息',
                label: 'Status'
            }
        },
        pid: {
            v: {
                help: 'Select "Top level" for no parent, or choose a category to create a second level',
                pickerTip: ', searchable',
                none: 'Top level',
                group: '基础信息',
                label: 'Parent category'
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
