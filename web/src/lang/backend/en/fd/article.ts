export default {
    batch: {
        weigh: {
            v: {
                label: 'Weight',
            },
        },
        hot_rank: {
            v: {
                label: '热点排序',
            },
        },
        lottery_category: {
            v: {
                label: 'Lottery & Category',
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
                opt: 'Enable',
                label: 'Status',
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
                opt: 'Enable',
                label: 'Status',
            },
        },
    },
    guide: 'Tip: use "Add" to create articles; the quick views above the table switch between enabled, disabled and Markdown articles in one click. Select multiple rows to apply bulk actions from the toolbar. Changes take effect immediately.',
    addLabel: 'Add Article',
    headline: 'Manage all articles. Bulk publishing, status changes and URL sync are grouped in the table toolbar.',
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
                '0': 'Disable',
                '1': 'Enable',
                label: 'Status',
            },
        },
        publish_time: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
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
                operatorPlaceholder: 'Fuzzy Search',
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
                operatorPlaceholder: 'Fuzzy Search',
                label: '短标题',
            },
        },
        title: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Title',
            },
        },
    },
    quickSearch: '标题 / 短标题 / 关键词 / 作者',
    openFront: 'Open article page in a new tab',
    title: 'Article Management',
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
                label: 'Source',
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
                tip: 'Separate multiple tags with commas; use the toolbar to bulk-edit status and ownership',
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
                label: 'Keyword',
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
                '0': 'Disable',
                '1': 'Enable',
                group: '内容归属',
                label: 'Status',
            },
        },
        url: {
            v: {
                help: 'Leave empty to generate from category code + article ID; set manually only to keep an old external link',
                placeholder: 'Auto-generated if empty',
                group: '内容归属',
                label: '伪静态地址',
            },
        },
        short_title: {
            v: {
                help: 'Leave empty to use the first 30 characters of the title',
                placeholder: 'Auto from title if empty',
                group: '内容归属',
                label: '短标题',
            },
        },
        title: {
            v: {
                placeholder: '请输入文章标题',
                group: '内容归属',
                label: 'Title',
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
