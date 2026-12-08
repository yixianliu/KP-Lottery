export default {
    batch: {
        weigh: {
            v: {
                label: 'Weight'
            }
        },
        lottery_id: {
            v: {
                label: 'Lottery'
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
        lottery_id: {
            v: {
                label: 'Lottery'
            }
        },
        status: {
            v: {
                opt: 'Enable',
                label: 'Status'
            }
        }
    },
    guide: '开奖记录按「彩种 + 期号」唯一。可先用彩种筛选再核对期号，支持选中多行批量启停。',
    col: {
        status: {
            v: {
                '0': 'Disable',
                '1': 'Enable',
                label: 'Status'
            }
        },
        weekday: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '星期'
            }
        },
        draw_date: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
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
                operatorPlaceholder: 'Fuzzy Search',
                label: '奖号'
            }
        },
        kaiji: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '开机号'
            }
        },
        trial: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '试机号'
            }
        },
        numbers: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: '开奖号码'
            }
        },
        issue: {
            v: {
                operatorPlaceholder: 'Fuzzy Search',
                label: 'Issue'
            }
        },
        lottery_id: {
            v: {
                label: '彩种ID'
            }
        }
    },
    quickSearch: '期号 / 开奖号码',
    title: 'Draw Record',
    numbersHelp: 'Separate numbers with commas, e.g. 1,2,3; sum, span and weekday are calculated automatically',
    machineHelp: '开机号 is the first machine-picked number when the ticket terminal starts; different from trial number. Empty means not collected yet',
    derivePreview: 'Auto: sum {sum} · span {span} · weekday {weekday}',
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
                label: 'Issue'
            }
        },
        lottery_id: {
            v: {
                label: '所属彩种'
            }
        }
    }
}
