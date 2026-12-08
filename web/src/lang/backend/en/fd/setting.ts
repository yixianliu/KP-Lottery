export default {
    batch: {
        weigh: {
            v: {
                label: 'Weight'
            }
        },
        group_code: {
            v: {
                label: '分组'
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
        group_code: {
            v: {
                label: '分组'
            }
        },
        status: {
            v: {
                opt: 'Enable',
                label: 'Status'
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
        title: 'Logo Manager',
        desc: 'One image is shared by the frontend and backend. Text mode uses the site name directly. Changes apply immediately.',
        mode: {
            image: 'Image Logo',
            text: 'Text Logo'
        },
        uploadLabel: 'Site Logo Image',
        uploadTip: 'Transparent PNG recommended, up to 200px wide. Leave empty to fall back to the site name.',
        textLabel: 'Site Name (Text Logo)',
        textPlaceholder: 'Enter the name shown in the frontend header',
        textTip: 'Text mode ignores the image; header and footer show the site name entered here.',
        footTip: 'The image lives in system config while the mode lives in site config; both stay in sync.',
        save: 'Save Logo Settings',
        saved: 'Logo settings saved and applied immediately',
        needImage: 'Upload a Logo image first in image mode',
        noImage: 'No Logo image uploaded yet',
        previewError: 'Image failed to load, please upload again'
    },
    quick: {
        title: 'Quick Settings',
        value: 'Value',
        status: 'Status',
        group: 'Group',
        weigh: 'Weight',
        edit: 'Edit value',
        full: 'Full text',
        switch: 'Switch',
        upload: 'Upload image',
        noValue: 'Not configured',
        tip: 'Saving immediately refreshes the frontend cache.',
        logoTip: 'Switch the display mode here; upload the image in the Logo Manager above.',
        needValue: 'Upload an image for this image config first',
        saved: 'Saved and frontend cache refreshed'
    },
    col: {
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
        group_code: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '分组'
            }
        },
        value: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '配置值'
            }
        },
        title: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Name'
            }
        },
        name: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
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
        base: 'Basic Config',
        seo: 'SEO Config',
        collect: 'Collection Config',
    },
    cards: {
        site_name: 'Site Name',
        site_title: 'Site Title',
        site_keywords: 'Keywords',
        site_description: 'Description',
        search_placeholder: 'Homepage Search Placeholder',
        site_enabled: 'Site Status',
        home_search_hidden: 'Homepage Search Block',
    },
    linkage: {
        title: 'Homepage Search Block Linkage',
        desc: 'The placeholder text of the homepage search box is controlled by the "Search Placeholder" config (search_placeholder). After modification, click "Batch Save and Refresh Frontend" to take effect site-wide.',
    },
    validate: {
        nameAlphaDash: 'Config key must consist of letters, digits and underscores only',
        nameMax: 'Config key must not exceed 60 characters',
        titleMax: 'Config title must not exceed 120 characters',
        valueMax: 'Config value must not exceed 2000 characters',
        weighRange: 'Weight range is 0 ~ 9999',
    },
    footer: {
        searchLinkage: 'After modifying "Search Placeholder", click "Batch Save and Refresh Frontend" in the list; the new value will take effect in the homepage search box.',
    },
    desc: {
        home_search_hidden: 'When enabled, the homepage search block will not be shown on the frontend; when disabled it will reappear. After modification, click "Batch Save and Refresh Frontend" to take effect site-wide.',
    },
    quickSearch: '配置键 / 名称',
    title: 'Site Config',
    field: {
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
