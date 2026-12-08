export default {
    batch: {
        weigh: {
            v: {
                label: '权重'
            }
        },
        group_code: {
            v: {
                label: '分组'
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
        group_code: {
            v: {
                label: '分组'
            }
        },
        status: {
            v: {
                opt: '启用',
                label: '状态'
            }
        }
    },
    guide: '站点配置修改后点「批量保存并刷新前台」即可全站生效；站点开关可一键关闭前台。',
    action: {
        batchSave: {
            v: {
                confirm: '将当前列表中所有配置值保存并刷新前台缓存，是否继续？',
                label: '批量保存并刷新前台'
            }
        }
    },
    logo: {
        title: 'Logo 管理',
        desc: '图片 Logo 上传后前后台共用一份地址；文字 Logo 直接取站点名称。切换后前台即时生效。',
        mode: {
            image: '图片 Logo',
            text: '文字 Logo'
        },
        uploadLabel: '站点 Logo 图片',
        uploadTip: '建议透明底 PNG，宽度 200px 以内；留空时前台自动回退为站点名称文字。',
        textLabel: '站点名称（文字 Logo）',
        textPlaceholder: '请输入前台顶栏展示的站点名称',
        textTip: '文字模式不使用图片，顶栏与页脚均展示此处填写的站点名称。',
        footTip: '图片地址保存在系统配置中，展示模式保存在站点配置中，两端始终联动。',
        save: '保存 Logo 设置',
        saved: 'Logo 设置已保存，前台即时生效',
        needImage: '图片模式下请先上传 Logo 图片',
        noImage: '暂未上传 Logo 图片',
        previewError: '图片加载失败，请重新上传'
    },
    quick: {
        title: '一键设置',
        value: '配置值',
        status: '状态',
        group: '分组',
        weigh: '权重',
        edit: '改值',
        full: '全文',
        switch: '切换',
        upload: '上传图片',
        noValue: '未配置',
        tip: '保存后立即刷新前台缓存，无需额外操作。',
        logoTip: '此处切换展示模式；Logo 图片请在上方「Logo 管理」中上传。',
        needValue: '图片型配置请先上传图片',
        saved: '已保存并刷新前台'
    },
    col: {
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
        group_code: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '分组'
            }
        },
        value: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '配置值'
            }
        },
        title: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '名称'
            }
        },
        name: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '配置键'
            }
        },
        id: {
            v: {
                label: 'ID'
            }
        }
    },
    groups: {
        base: '基础配置',
        seo: 'SEO 配置',
        collect: '采集配置',
    },
    cards: {
        site_name: '站点名称',
        site_title: '站点标题',
        site_keywords: '站点关键词',
        site_description: '站点描述',
        search_placeholder: '首页搜索占位符',
        site_enabled: '站点开关',
        home_search_hidden: '首页搜索板块',
    },
    linkage: {
        title: '前台首页搜索板块联动',
        desc: '前台首页搜索框的占位文字由「搜索占位符」配置项（search_placeholder）控制，修改后点「批量保存并刷新前台」即全站生效。',
    },
    validate: {
        nameAlphaDash: '配置键只能由字母、数字和下划线组成',
        nameMax: '配置键不能超过 60 个字符',
        titleMax: '配置名称不能超过 120 个字符',
        valueMax: '配置值不能超过 2000 字符',
        weighRange: '权重范围为 0 ~ 9999',
    },
    footer: {
        searchLinkage: '修改「搜索占位符」后，请点击列表「批量保存并刷新前台」，新值即在前台首页搜索框生效。',
    },
    desc: {
        home_search_hidden: '开启后，前台首页将不再显示搜索内容板块；关闭后恢复显示。修改后点「批量保存并刷前台」即全站生效。',
    },
    quickSearch: '配置键 / 名称',
    title: '站点配置',
    field: {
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
        group_code: {
            v: {
                label: '分组'
            }
        },
        value: {
            v: {
                label: '配置值'
            }
        },
        title: {
            v: {
                label: '配置名称'
            }
        },
        name: {
            v: {
                label: '配置键'
            }
        }
    }
}
