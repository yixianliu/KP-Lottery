export default {
    batch: {
        weigh: {
            v: {
                label: '权重'
            }
        },
        lottery_id: {
            v: {
                label: '彩种'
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
        lottery_id: {
            v: {
                label: '彩种'
            }
        },
        status: {
            v: {
                opt: '启用',
                label: '状态'
            }
        }
    },
    guide: '开奖记录按「彩种 + 期号」唯一。可先用彩种筛选再核对期号，支持选中多行批量启停。',
    col: {
        status: {
            v: {
                '0': '禁用',
                '1': '启用',
                label: '状态'
            }
        },
        weekday: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '星期'
            }
        },
        draw_date: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '开奖日期'
            }
        },
        span_value: {
            v: {
                label: '跨度'
            }
        },
        sum_value: {
            v: {
                label: '和值'
            }
        },
        prize: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '奖号'
            }
        },
        kaiji: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '开机号'
            }
        },
        trial: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '试机号'
            }
        },
        numbers: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '开奖号码'
            }
        },
        issue: {
            v: {
                operatorPlaceholder: '模糊搜索',
                label: '期号'
            }
        },
        lottery_id: {
            v: {
                label: '彩种ID'
            }
        }
    },
    quickSearch: '期号 / 开奖号码',
    title: '开奖记录',
    numbersHelp: '用英文逗号分隔，例如 1,2,3；和值、跨度、星期会自动计算',
    machineHelp: '开机号为投注站出票机开机打出的第一注机选号，与试机号不同；留空表示暂未采集到',
    derivePreview: '自动计算：和值 {sum} · 跨度 {span} · 星期{weekday}',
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
        detail: {
            v: {
                label: '详情'
            }
        },
        weekday: {
            v: {
                label: '星期'
            }
        },
        draw_date: {
            v: {
                label: '开奖日期'
            }
        },
        span_value: {
            v: {
                label: '跨度'
            }
        },
        sum_value: {
            v: {
                label: '和值'
            }
        },
        prize: {
            v: {
                label: '奖号（无分隔）'
            }
        },
        kaiji: {
            v: {
                label: '开机号'
            }
        },
        trial: {
            v: {
                label: '试机号'
            }
        },
        numbers: {
            v: {
                label: '开奖号码（逗号分隔）'
            }
        },
        issue: {
            v: {
                label: '期号'
            }
        },
        lottery_id: {
            v: {
                label: '所属彩种'
            }
        }
    }
}
