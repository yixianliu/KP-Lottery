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
                opt: 'Enable',
                label: 'Status',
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
                opt: 'Enable',
                label: 'Status',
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
        priority: {
            v: {
                label: '优先级',
            },
        },
        keywords: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Keyword',
            },
        },
        seo_title: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'SEO 标题',
            },
        },
        page_type: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '配置类型',
            },
        },
        page_name: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '页面名称',
            },
        },
        page_key: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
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
                placeholder: 'Supports variables, e.g. {title}-{site_name}',
                tip: 'Supports {title} (page title) and {site_name} (site name, follows Site Settings automatically), e.g. {title}-{site_name}; empty fields fall back to the next priority',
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
                placeholder: 'e.g. global / scene:article / channel:3d / url:/3d.html',
                tip: 'Recommend using "Select from existing pages" to avoid manual format errors',
                group: 'Basic Info',
                label: 'Page Key',
            },
        },
        sitemap_enable: {
            v: {
                label: 'Include in Sitemap',
                '0': 'Exclude',
                '1': 'Include',
                tip: 'Only enabled "page" configs marked Include enter sitemap.xml',
            },
        },
        changefreq: {
            v: {
                label: 'Change Frequency',
            },
        },
        sitemap_priority: {
            v: {
                label: 'Sitemap Priority',
            },
        },
    },
    stats: {
        total: 'Total configs',
        totalHint: 'Global / scene / page',
        enabled: 'Enabled',
        disabled: 'disabled',
        sitemap: 'In Sitemap',
        sitemapHint: 'Enabled page configs',
        byType: 'By type (click to filter)',
    },
    preview: {
        title: 'SEO Effect Preview',
        text: 'Preview',
        fail: 'Preview failed',
        edit: 'Edit',
        titleHint: 'Finally output to <title> and og:title',
        cardTitle: 'SEO Metadata Preview',
        refresh: 'Refresh',
        footHint: '{title} = actual page title, {site_name} = current site name',
        finalTitle: 'Final title',
        keywordsLabel: 'Keywords',
        descriptionLabel: 'Description',
        chainLabel: 'Fallback chain',
        chainEmpty: 'No custom config; all fields fall back to content/site settings',
        segments: 'Title structure',
        segmentHint: 'Click the first part to edit its lottery-level config; the rest are variables',
        loading: 'Loading…',
        fallback: '(fallback to lower priority)',
        autoCanonical: '(auto: current page URL)',
    },
}
