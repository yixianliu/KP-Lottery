export default {
    batch: {
        status: {
            v: {
                opt: 'Enable',
                label: 'Status'
            }
        }
    },
    filter: {
        status: {
            v: {
                opt: 'Enable',
                label: 'Status'
            }
        }
    },
    guide: '前台会员账号管理。初始密码仅在新增时填写；如需改密请选中会员点「重置密码」。',
    action: {
        resetPassword: {
            v: {
                prompt: '请输入新密码（至少 6 位）',
                label: '重置密码'
            }
        }
    },
    col: {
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
        last_login_time: {
            v: {
                label: '最后登录'
            }
        },
        email: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Email'
            }
        },
        mobile: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '手机号'
            }
        },
        nickname: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Nickname'
            }
        },
        username: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '用户名'
            }
        },
        id: {
            v: {
                label: 'ID'
            }
        }
    },
    quickSearch: '用户名 / 昵称 / 手机号',
    title: '前台会员',
    field: {
        status: {
            v: {
                '0': 'Disable',
                '1': 'Enable',
                label: 'Status'
            }
        },
        email: {
            v: {
                label: 'Email'
            }
        },
        mobile: {
            v: {
                label: '手机号'
            }
        },
        nickname: {
            v: {
                label: 'Nickname'
            }
        },
        password: {
            v: {
                label: '初始密码（至少6位）'
            }
        },
        username: {
            v: {
                label: '用户名'
            }
        }
    }
}
