export default {
    batch: {
        status: {
            v: {
                opt: '启用',
                label: '状态'
            }
        }
    },
    filter: {
        status: {
            v: {
                opt: '启用',
                label: '状态'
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
                '0': '禁用',
                '1': '启用',
                label: '状态'
            }
        },
        last_login_time: {
            v: {
                label: '最后登录'
            }
        },
        email: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '邮箱'
            }
        },
        mobile: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '手机号'
            }
        },
        nickname: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '昵称'
            }
        },
        username: {
            v: {
                operatorPlaceholder: '模糊搜索',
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
                '0': '禁用',
                '1': '启用',
                label: '状态'
            }
        },
        email: {
            v: {
                label: '邮箱'
            }
        },
        mobile: {
            v: {
                label: '手机号'
            }
        },
        nickname: {
            v: {
                label: '昵称'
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
