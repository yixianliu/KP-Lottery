export default {
    batch: {
        weigh: {
            v: {
                label: '权重'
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
        title: {
            v: {
                label: '标签名称'
            }
        },
        status: {
            v: {
                opt: '启用',
                label: '状态'
            }
        }
    },
    guide: '常用：点「新增标签」填写名称、代码与权重；标签在文章表单里直接填写（多个用英文逗号分隔），无需在本页逐条维护关联。点击标签名称直达前台聚合页，点操作列「查看文章」可查看该标签下文章。',
    addLabel: '新增标签',
    headline: '标签用于前台文章聚合页，名称与代码填好即可使用。',
    openFront: '在新窗口打开对应前台页面',
    action: {
        articles: {
            v: {
                label: '查看文章'
            }
        }
    },
    articleDialog: {
        titlePrefix: '标签文章',
        title: '文章标题',
        category: '所属栏目',
        publishTime: '发布时间',
        views: '浏览',
        visit: '访问',
        empty: '该标签下暂无文章',
        loadFailed: '文章列表加载失败，请稍后重试'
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
        code: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '标签代码'
            }
        },
        title: {
            v: {
                operatorPlaceholder: '模糊搜索',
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
                '0': '禁用',
                '1': '启用',
                group: '展示设置',
                label: '状态'
            }
        },
        weigh: {
            v: {
                help: '数值越小越靠前',
                group: '展示设置',
                label: '权重'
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
