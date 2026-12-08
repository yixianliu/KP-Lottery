export default {
    batch: {
        page_type: {
            v: {
                global: '全局',
                scene: '场景',
                page: '单页',
                label: '配置类型',
            },
        },
        priority: {
            v: {
                label: '优先级',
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
        page_type: {
            v: {
                global: '全局配置',
                scene: '场景配置',
                page: '单页配置',
                label: '配置类型',
            },
        },
        status: {
            v: {
                opt: '启用',
                label: '状态',
            },
        },
    },
    guide: 'SEO 管理：先用「全局 SEO」面板保存全站默认值，再对重点页面添加单页配置。优先级 单页 > 场景 > 全局 > 内容字段 > 站点配置。',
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
        priority: {
            v: {
                label: '优先级',
            },
        },
        keywords: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '关键词',
            },
        },
        seo_title: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: 'SEO 标题',
            },
        },
        page_type: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '配置类型',
            },
        },
        page_name: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '页面名称',
            },
        },
        page_key: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '页面标识',
            },
        },
        id: {
            v: {
                label: 'ID',
            },
        },
    },
    quickSearch: '页面标识 / 页面名称 / SEO 标题',
    title: 'SEO 管理',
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
        priority: {
            v: {
                tip: '同级别多条配置时数值大的优先',
                group: '高级选项',
                label: '优先级',
            },
        },
        robots: {
            v: {
                'noindex,nofollow': '不索引、不跟踪链接',
                'noindex,follow': '不索引、跟踪链接',
                'index,nofollow': '可索引、不跟踪链接',
                'index,follow': '可索引、跟踪链接（默认）',
                group: 'SEO 元数据',
                label: 'robots 指令',
            },
        },
        canonical: {
            v: {
                placeholder: '留空自动取当前页面 URL',
                group: 'SEO 元数据',
                label: '规范链接',
            },
        },
        description: {
            v: {
                tip: '建议 60~120 字，会输出为 description 与 og:description',
                group: 'SEO 元数据',
                label: 'SEO 描述',
            },
        },
        keywords: {
            v: {
                placeholder: '多个关键词用英文逗号分隔',
                group: 'SEO 元数据',
                label: 'SEO 关键词',
            },
        },
        seo_title: {
            v: {
                placeholder: '支持变量，例如：{title}-{site_name}',
                tip: '支持 {title}（页面标题）与 {site_name}（站点名称，自动跟随「站点配置」变化），例如：{title}-{site_name}；留空的字段会自动回退到下一优先级',
                group: 'SEO 元数据',
                label: 'SEO 标题',
            },
        },
        page_type: {
            v: {
                tip: '优先级：单页 > 场景 > 全局',
                global: '全局配置（兜底）',
                scene: '场景配置（一类页面）',
                page: '单页配置（最高优先级）',
                group: '基础信息',
                label: '配置类型',
            },
        },
        page_name: {
            v: {
                group: '基础信息',
                label: '页面名称',
            },
        },
        page_key: {
            v: {
                placeholder: '例：global / scene:article / channel:3d / url:/3d.html',
                tip: '建议直接用「从现有页面选择」生成，避免手输格式错误',
                group: '基础信息',
                label: '页面标识',
            },
        },
        sitemap_enable: {
            v: {
                label: '纳入 Sitemap',
                '0': '不纳入',
                '1': '纳入',
                tip: '仅「纳入 + 已启用」的单页配置会进入 sitemap.xml',
            },
        },
        changefreq: {
            v: {
                label: '更新频率',
            },
        },
        sitemap_priority: {
            v: {
                label: 'Sitemap 权重',
            },
        },
    },
    stats: {
        total: '配置总数',
        totalHint: '覆盖全局 / 场景 / 单页',
        enabled: '已启用',
        disabled: '条已停用',
        sitemap: '纳入 Sitemap',
        sitemapHint: '已启用的单页配置',
        byType: '配置类型（点击筛选）',
    },
    preview: {
        title: 'SEO 生效预览',
        text: '预览',
        fail: '预览失败',
        edit: '去编辑',
        titleHint: '最终输出到 <title> 与 og:title',
        cardTitle: 'SEO 元数据预览',
        refresh: '刷新',
        footHint: '{title} 取前台页面真实标题，{site_name} 取当前站点名称',
        finalTitle: '最终标题',
        keywordsLabel: '关键词',
        descriptionLabel: '描述',
        chainLabel: '命中链',
        chainEmpty: '无自定义配置，全部回退到内容/站点配置',
        segments: '标题结构',
        segmentHint: '第一部分可点击进入对应彩种级配置，后两部分为动态变量',
        loading: '加载中…',
        fallback: '（回退到下一优先级）',
        autoCanonical: '（自动取当前页面 URL）',
    },
}
