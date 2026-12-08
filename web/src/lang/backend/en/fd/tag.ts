export default {
    batch: {
        weigh: {
            v: {
                label: 'Weight'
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
        title: {
            v: {
                label: '标签名称'
            }
        },
        status: {
            v: {
                opt: 'Enable',
                label: 'Status'
            }
        }
    },
    guide: 'Tip: use "Add" to create a tag with its name, code and weight. Tags are entered directly in the article form (comma separated); click a tag name to open its front-end page, or "View Articles" to list the articles under it.',
    addLabel: '新增标签',
    headline: '标签用于前台文章聚合页，名称与代码填好即可使用。',
    openFront: 'Open the front-end page in a new window',
    action: {
        articles: {
            v: {
                label: 'View Articles'
            }
        }
    },
    articleDialog: {
        titlePrefix: 'Tag Articles',
        title: 'Title',
        category: 'Category',
        publishTime: 'Published',
        views: 'Views',
        visit: 'Visit',
        empty: 'No articles under this tag yet',
        loadFailed: 'Failed to load articles, please retry later'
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
        code: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '标签代码'
            }
        },
        title: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '标签名称'
            }
        },
        id: {
            v: {
                label: 'ID'
            }
        }
    },
    quickSearch: '标签名称 / 代码',
    title: '标签管理',
    field: {
        status: {
            v: {
                '0': 'Disable',
                '1': 'Enable',
                group: '展示设置',
                label: 'Status'
            }
        },
        weigh: {
            v: {
                help: '数值越小越靠前',
                group: '展示设置',
                label: 'Weight'
            }
        },
        code: {
            v: {
                help: '用于前台标签聚合页地址，建议使用小写英文',
                placeholder: '如 zodiac',
                group: '基础信息',
                label: '标签代码'
            }
        },
        title: {
            v: {
                placeholder: '如 福彩3D字谜',
                group: '基础信息',
                label: '标签名称'
            }
        }
    }
}
