export default {
    batch: {
        weigh: {
            v: {
                label: '权重',
            },
        },
        hot_rank: {
            v: {
                label: '热点排序',
            },
        },
        lottery_category: {
            v: {
                label: '彩种与栏目',
            },
        },
        category_id: {
            v: {
                label: '栏目 ID',
            },
        },
        lottery_id: {
            v: {
                label: '彩种 ID',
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
        title: {
            v: {
                label: '标题关键词',
            },
        },
        category_id: {
            v: {
                label: '按栏目',
            },
        },
        lottery_id: {
            v: {
                label: '按彩种',
            },
        },
        status: {
            v: {
                opt: '启用',
                label: '状态',
            },
        },
    },
    guide: '常用：点「新增」逐条录入；列表上方「快捷视图」一键切换已启用 / 已禁用 / Markdown 文章；勾选多行后用工具栏的「快捷操作」集中处理。保存后前台即时生效。',
    addLabel: '新增文章',
    headline: '维护全站文章；批量发布、状态切换与同步 URL 都集中在表格工具栏完成。',
    action: {
        sync: {
            v: {
                confirm: '将按栏目代码重建全部文章URL并回填首页标记，是否继续？',
                label: '同步URL与首页标记',
            },
        },
        publish: {
            v: {
                confirm: '确定将选中文章设为已发布？',
                label: '批量上线',
            },
        },
    },
    col: {
        create_time: {
            v: {
                label: '创建时间',
            },
        },
        status: {
            v: {
                '0': '禁用',
                '1': '启用',
                label: '状态',
            },
        },
        publish_time: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '发布时间',
            },
        },
        digg: {
            v: {
                label: '点赞',
            },
        },
        views: {
            v: {
                label: '浏览量',
            },
        },
        content_format: {
            v: {
                html: '历史 HTML',
                markdown: 'Markdown',
                label: '正文格式',
            },
        },
        url: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '伪静态地址',
            },
        },
        category_id: {
            v: {
                label: '所属栏目',
            },
        },
        lottery_id: {
            v: {
                label: '所属彩种',
            },
        },
        short_title: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '短标题',
            },
        },
        title: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '标题',
            },
        },
    },
    quickSearch: '标题 / 短标题 / 关键词 / 作者',
    openFront: '在新窗口打开文章前台页面',
    title: '文章管理',
    field: {
        hot_rank: {
            v: {
                group: '高级选项',
                label: '热点排序',
            },
        },
        digg: {
            v: {
                group: '高级选项',
                label: '点赞数',
            },
        },
        views: {
            v: {
                group: '高级选项',
                label: '浏览量',
            },
        },
        source: {
            v: {
                group: '高级选项',
                label: '来源',
            },
        },
        author: {
            v: {
                group: '高级选项',
                label: '作者',
            },
        },
        tags: {
            v: {
                tip: '多个标签用英文逗号分隔；勾选多行可用工具栏批量修改状态与归属',
                group: 'SEO 与展示',
                label: '标签（逗号分隔）',
            },
        },
        badge: {
            v: {
                group: 'SEO 与展示',
                label: '栏目标签',
            },
        },
        image: {
            v: {
                group: 'SEO 与展示',
                label: '封面图 URL',
            },
        },
        description: {
            v: {
                group: 'SEO 与展示',
                label: 'SEO 描述',
            },
        },
        keywords: {
            v: {
                group: 'SEO 与展示',
                label: '关键词',
            },
        },
        content: {
            v: {
                help: '支持标题、列表、代码块、链接、图片、表格等 Markdown 语法；编辑区右侧实时预览，保存后前台自动渲染',
                group: '正文信息',
                label: '正文（Markdown）',
            },
        },
        content_format: {
            v: {
                help: '切换格式不会自动转换已有正文，请按所选格式书写内容',
                tip: '新内容默认 Markdown；只有历史文章才需要保留 HTML 格式',
                html: '历史 HTML',
                markdown: 'Markdown（推荐）',
                group: '正文信息',
                label: '正文格式',
            },
        },
        summary: {
            v: {
                group: '正文信息',
                label: '摘要',
            },
        },
        publish_time: {
            v: {
                help: '留空使用当前时间',
                group: '内容归属',
                label: '发布时间',
            },
        },
        status: {
            v: {
                '0': '禁用',
                '1': '启用',
                group: '内容归属',
                label: '状态',
            },
        },
        url: {
            v: {
                help: '留空由系统按「栏目代码 / 文章 ID」自动生成；如需保留旧外链可手动指定',
                placeholder: '留空自动生成',
                group: '内容归属',
                label: '伪静态地址',
            },
        },
        short_title: {
            v: {
                help: '留空自动取标题前 30 字',
                placeholder: '留空自动取标题前 30 字',
                group: '内容归属',
                label: '短标题',
            },
        },
        title: {
            v: {
                placeholder: '请输入文章标题',
                group: '内容归属',
                label: '标题',
            },
        },
        category_id: {
            v: {
                help: '先选所属彩种，栏目自动只显示该彩种；决定文章伪静态 URL 与前台导航位置',
                group: '内容归属',
                label: '所属栏目',
            },
        },
        lottery_id: {
            v: {
                help: '决定文章归入哪个彩种频道',
                group: '内容归属',
                label: '所属彩种',
            },
        },
    },
}
