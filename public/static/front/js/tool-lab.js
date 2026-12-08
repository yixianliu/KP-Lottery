/* ==========================================================================
 * FilmCms 前台工具板块交互（2026-11-23 UX 升级）
 * 依赖：jQuery（footer 已加载）
 * 契约：所有计算/分析一律走 /tools-api/{action}，前端不做业务算法，
 *       避免与服务端 ToolAlgorithmService / ToolAnalysisService 产生口径漂移。
 * 2026-11-23：对标 niucai.cz89.com/tool 的操作路径，补齐号码点选 + 机选填入、
 *             过滤结果分页、按钮状态保持、输入校验与条件收纳，均不改变算法口径。
 * ========================================================================== */
(function ($) {
    'use strict';

    var cfg = {};
    try { cfg = JSON.parse($('#tlabConfig').text() || '{}'); } catch (e) { cfg = {}; }
    var tool = cfg.tool || ($('.tool-lab').attr('data-tool') || '');
    var code = cfg.code || ($('.tool-lab').attr('data-code') || '3d');
    var isDigit = !!cfg.isDigit;
    var method = '';
    var conditions = {};
    var selectedPositions = [[], [], []];
    var selectedDigits = {};
    var selectedPeriods = 100;
    var selectedScope = '1';
    var selectedRange = 'all';
    var selectedHead = [];
    var selectedTail = [];
    // 2026-11-23：按钮原文（各工具文案不同，不能统一重置为「开始计算」）
    var runLabel = '';
    // 奖金计算器（对标站个数模式）状态
    var calcPlays = cfg.calcPlays || {};
    var calcPeriods = cfg.calcPeriods || [];
    var calcMethod = '';
    // 跟随分析（对标 niucai.cz89.com/tool：选号 + 范围 + 跟随表 + 下钻详情）
    var followCfg = cfg.followCfg || {};
    var followIssues = cfg.followIssues || [];
    var followPicked = { fore: [], back: [] };
    var followMode = followCfg.digit ? 0 : 1;
    var followOrigin = 0;
    var followRange = 'all';
    var filterPage = 1;
    var FILTER_SIZE = 100;
    var RESULT_CAP = 200;

    var ACTION = {
        filter: 'filter', calculate: 'calculate', 'mock-select': 'random',
        'ac-calculate': 'ac', follow: 'follow', 'top-end': 'headTail',
        'history-same': 'historySame', 'history-award': 'historyAward',
        'no-yet-search': 'noYet', omits: 'omits'
    };

    function api(action, data, done) {
        var payload = $.extend({ code: code, tool: tool }, data || {});
        // 【2026-11-23 AC 缺陷根因】此前为规避空数组 422 打开了 traditional:true，
        // 但 jQuery 传统模式把数组序列化成 numbers=1&numbers=5（无 []），
        // PHP parse_str 后只剩最后一个值 '5'（字符串）→ AC 接口恒报「请至少选择 2 个号码」，
        // 同时 calculate/filter/top-end 的多值参数也全部退化。
        // 正确做法：保持 jQuery 默认的 numbers[]=1&numbers[]=5 序列化，仅在前端剔除空数组。
        $.each(['positions', 'conditions', 'numbers', 'open', 'head', 'tail'], function (i, key) {
            if ($.isArray(payload[key]) && payload[key].length === 0) { delete payload[key]; }
        });
        // positions 三维数组：仅保留非空位；若三位全空则整体删除（走全量号码）
        if ($.isArray(payload.positions)) {
            var anyPicked = false;
            $.each(payload.positions, function (i, arr) { if (arr && arr.length) { anyPicked = true; } });
            if (!anyPicked) { delete payload.positions; }
        }
        $.ajax({
            url: '/tools-api/' + action,
            type: 'POST',
            data: payload,
            dataType: 'json',
            // 绝不开启 traditional：数组必须带 [] 才能被 PHP 还原为数组
            success: function (res) { done(res || { ok: false, msg: '响应为空' }); },
            error: function (xhr) {
                var msg = '请求失败，请稍后重试';
                if (xhr.responseJSON && xhr.responseJSON.msg) { msg = xhr.responseJSON.msg; }
                done({ ok: false, msg: msg });
            }
        });
    }

    function toast(msg, bad) {
        var $el = $('<div class="tlab-toast"></div>').text(msg);
        $el.css({
            position: 'fixed', left: '50%', top: '20%', transform: 'translateX(-50%)',
            padding: '10px 18px', borderRadius: '8px', zIndex: 9999,
            background: bad ? '#dc2626' : '#111827', color: '#fff', fontSize: '14px'
        });
        $('body').append($el);
        setTimeout(function () { $el.remove(); }, 2200);
    }

    /** 统一按钮/结果区状态：保留各工具自己的按钮文案，避免「查询」被改成「计算」 */
    function setLoading(on) {
        var $btn = $('#tlabRun');
        if (!runLabel && $btn.length) { runLabel = $btn.text(); }
        if (on) {
            $btn.prop('disabled', true).text('处理中…');
            $('#tlabResult').html('<div class="tlab-empty tlab-loading">正在处理，请稍候…</div>');
        } else {
            $btn.prop('disabled', false).text(runLabel || '开始计算');
        }
    }

    function invalid(msg) {
        toast(msg, true);
        setLoading(false);
        emptyResult(msg);
    }

    function pad2(n) { return n < 10 ? '0' + n : '' + n; }

    /** AC 计算器：对标站按彩种固定选号数（双色球 6 / 大乐透 5） */
    function acExpected() { return parseInt((cfg.lottery || {}).pick || 0, 10); }

    function updateAcCount(n) {
        var $c = $('#tlabAcCount');
        if (!$c.length) { return; }
        var expected = acExpected();
        $c.text('已选 ' + (n || 0) + ' / ' + expected + ' 个').toggleClass('is-ok', expected > 0 && n === expected);
    }

    function capRows(list) {
        var arr = list || [];
        return { rows: arr.slice(0, RESULT_CAP), more: Math.max(0, arr.length - RESULT_CAP) };
    }

    function moreTip(n) {
        return n > 0 ? '<p class="tlab-tip">仅展示前 ' + RESULT_CAP + ' 条，另有 ' + n + ' 条未显示，请缩小查询范围。</p>' : '';
    }

    /**
     * 球选彩种号码点选器：点击号码即填入输入框，并支持「机选填入 / 清空」。
     * 机选仍走 /tools-api/random，前端不自行生成号码，保证与服务端口径一致。
     */
    function ballPicker($input, max, picked) {
        if (!$input.length || !max || max > 100) { return; }
        var $box = $('<div class="tlab-ball-picker"></div>');
        var current = {};
        $.each(picked, function (i, n) { current[parseInt(n, 10)] = true; });
        for (var n = 1; n <= max; n++) {
            (function (num) {
                $('<button type="button" class="tlab-pick-ball"></button>')
                    .text(pad2(num)).toggleClass('is-on', !!current[num])
                    .on('click', function () {
                        var nums = parseNumbers($input.val());
                        var idx = nums.indexOf(num);
                        if (idx >= 0) { nums.splice(idx, 1); $(this).removeClass('is-on'); }
                        else { nums.push(num); $(this).addClass('is-on'); }
                        syncNumbers($input, nums);
                    }).appendTo($box);
            })(n);
        }
        var $tools = $('<div class="tlab-pick-tools"></div>');
        $('<button type="button" class="tlab-btn tlab-btn-sm">机选填入</button>').on('click', function () {
            api('random', { count: 1 }, function (res) {
                if (!res.ok || !res.list || !res.list[0]) { toast(res.msg || '机选失败，请重试', true); return; }
                var parts = String(res.list[0].number || '').split('+');
                var isSpecial = $input.attr('id') === 'tlabSpecial';
                var nums = parseNumbers(isSpecial && parts.length > 1 ? parts[1] : parts[0]);
                syncNumbers($input, nums);
                $box.find('.tlab-pick-ball').removeClass('is-on');
                $.each(nums, function (i, num) { $box.find('.tlab-pick-ball').eq(num - 1).addClass('is-on'); });
                toast('已填入机选号码，可继续点选调整');
            });
        }).appendTo($tools);
        $('<button type="button" class="tlab-btn tlab-btn-sm">清空</button>').on('click', function () {
            $input.val('');
            $box.find('.tlab-pick-ball').removeClass('is-on');
        }).appendTo($tools);
        $input.on('input', function () {
            var nums = parseNumbers($(this).val());
            $box.find('.tlab-pick-ball').removeClass('is-on');
            $.each(nums, function (i, num) { $box.find('.tlab-pick-ball').eq(num - 1).addClass('is-on'); });
        });
        $input.after($box);
        $box.after($tools);
    }

    function syncNumbers($input, nums) {
        var unique = [];
        $.each(nums, function (i, n) {
            n = parseInt(n, 10);
            if (!isNaN(n) && n > 0 && $.inArray(n, unique) < 0) { unique.push(n); }
        });
        unique.sort(function (a, b) { return a - b; });
        $input.val($.map(unique, pad2).join(' ')).trigger('input');
    }

    /* ---------------- 奖金计算器：对标站「投注个数 / 命中个数」模式 ---------------- */
    function renderCalcPeriod() {
        var $sel = $('#tlabCalcPeriod');
        if (!$sel.length) { return; }
        $sel.empty();
        if (!calcPeriods.length) {
            $sel.append('<option value="">暂无开奖期次</option>');
            $('#tlabCalcOpenNums').empty();
            return;
        }
        $.each(calcPeriods, function (i, row) {
            $('<option></option>').val(row.issue || i).text('第 ' + (row.issue || '') + ' 期').appendTo($sel);
        });
        showCalcOpen(calcPeriods[0].nums || []);
        $sel.on('change', function () {
            var idx = $sel.val();
            var found = null;
            $.each(calcPeriods, function (i, row) { if (String(row.issue || i) === String(idx)) { found = row; return false; } });
            showCalcOpen(found ? (found.nums || []) : []);
        });
    }

    function showCalcOpen(nums) {
        var $box = $('#tlabCalcOpenNums');
        if (!$box.length) { return; }
        $box.empty();
        $.each(nums || [], function (i, n) {
            $('<span class="tlab-num"></span>').text(pad2(parseInt(n, 10))).appendTo($box);
        });
        if (!(nums || []).length) { $box.text('暂无开奖号码'); }
    }

    function renderCalcLottery() {
        var $sel = $('#tlabCalcLottery');
        if (!$sel.length) { return; }
        var lotteries = (cfg.calcLotteries || []);
        if (!lotteries.length) {
            $('<option></option>').val(code).text((cfg.lottery || {}).name || code).appendTo($sel);
            return;
        }
        $.each(lotteries, function (i, item) {
            $('<option></option>').val(item.code).text(item.name)
                .prop('selected', item.code === code).appendTo($sel);
        });
        $sel.on('change', function () {
            if (this.value && this.value !== code) { window.location.href = '/tools/' + this.value + '/calculate'; }
        });
    }

    function renderCalcPlays() {
        var $tabs = $('#tlabCalcPlays');
        if (!$tabs.length) { return; }
        var keys = Object.keys(calcPlays);
        if (!keys.length) { $tabs.text('暂无玩法配置'); return; }
        calcMethod = keys[0];
        $tabs.empty();
        $.each(keys, function (i, key) {
            $('<button type="button" class="tlab-calc-play"></button>')
                .text((calcPlays[key] || {}).name || key)
                .toggleClass('is-on', i === 0)
                .on('click', function () {
                    calcMethod = key;
                    $tabs.find('.tlab-calc-play').removeClass('is-on');
                    $(this).addClass('is-on');
                    renderCalcCounts();
                }).appendTo($tabs);
        });
        renderCalcCounts();
    }

    function renderCalcCounts() {
        var $box = $('#tlabCalcCounts');
        if (!$box.length) { return; }
        var play = calcPlays[calcMethod] || {};
        $box.empty();
        var rows = [['投注个数', 'bet', (play.bet || [])], ['命中个数', 'hit', (play.hit || [])]];
        $.each(rows, function (r, row) {
            var $group = $('<div class="tlab-calc-count-row"></div>');
            $('<span class="tlab-calc-count-label"></span>').text(row[0]).appendTo($group);
            var $fields = $('<div class="tlab-calc-count-fields"></div>');
            $.each(row[2], function (i, f) {
                var label = f[0], min = parseInt(f[1], 10), max = parseInt(f[2], 10);
                var $field = $('<label class="tlab-calc-count-field"></label>');
                $('<span></span>').text(label).appendTo($field);
                var $sel = $('<select class="tlab-select tlab-calc-select"></select>')
                    .attr('data-group', row[1]).attr('data-index', i);
                for (var v = min; v <= max; v++) {
                    $('<option></option>').val(v).text(v)
                        .prop('selected', v === (row[1] === 'bet' ? min : 0)).appendTo($sel);
                }
                $sel.appendTo($field);
                $field.appendTo($fields);
            });
            $fields.appendTo($group);
            $group.appendTo($box);
        });
    }

    function collectCalcCounts(group) {
        return $('#tlabCalcCounts select[data-group="' + group + '"]').map(function () {
            return parseInt($(this).val(), 10);
        }).get();
    }

    function renderMethods() {
        var $box = $('#tlabMethods');
        if (!$box.length) { return; }
        var methods = cfg.methods || {};
        var keys = Object.keys(methods);
        if (!keys.length) { $box.text('暂无玩法配置'); return; }
        method = keys[0];
        $box.empty();
        $.each(keys, function (i, key) {
            $('<button type="button" class="tlab-method"></button>')
                .text(methods[key]).toggleClass('is-on', i === 0)
                .on('click', function () {
                    method = key;
                    $box.find('.tlab-method').removeClass('is-on');
                    $(this).addClass('is-on');
                }).appendTo($box);
        });
    }

    function renderPositions() {
        var $wrap = $('#tlabPositions');
        if (!$wrap.length) { return; }
        $wrap.find('.tlab-balls').each(function () {
            var $row = $(this);
            var pos = parseInt($row.attr('data-pos'), 10);
            for (var d = 0; d <= 9; d++) {
                (function (num) {
                    $('<span class="tlab-ball"></span>').text(num).on('click', function () {
                        $(this).toggleClass('is-on');
                        var arr = selectedPositions[pos];
                        var idx = arr.indexOf(num);
                        if (idx >= 0) { arr.splice(idx, 1); } else { arr.push(num); }
                    }).appendTo($row);
                })(d);
            }
        });
    }

    function digitChoices(key, values) {
        var $box = $('<div class="tlab-choices"></div>');
        selectedDigits[key] = selectedDigits[key] || [];
        $.each(values, function (i, v) {
            $('<span class="tlab-choice"></span>').text(v).on('click', function () {
                $(this).toggleClass('is-on');
                var arr = selectedDigits[key];
                var idx = arr.indexOf(v);
                if (idx >= 0) { arr.splice(idx, 1); } else { arr.push(v); }
            }).appendTo($box);
        });
        return $box;
    }

    function renderFilters() {
        var $box = $('#tlabFilters');
        if (!$box.length) { return; }
        var filters = cfg.filters || {};
        $box.empty();
        $.each(filters, function (key, f) {
            var $item = $('<div class="tlab-filter"></div>');
            $('<h4></h4>').text(f.name).appendTo($item);
            if (f.intro) { $('<p class="tlab-tip"></p>').text(f.intro).appendTo($item); }
            if (f.type === 'range') {
                // 留空=不限（服务端把空值当无此条件）。旧版预填 0~27 等全量范围，
                // 用户误以为已设置筛选，且「只看已设置」永远失效。
                var $range = $('<div class="tlab-range"></div>');
                $('<input type="number" class="tlab-input" placeholder="不限">').attr('data-filter', key).attr('data-bound', 'min').appendTo($range);
                $('<span></span>').text('-').appendTo($range);
                $('<input type="number" class="tlab-input" placeholder="不限">').attr('data-filter', key).attr('data-bound', 'max').appendTo($range);
                $range.appendTo($item);
            } else if (f.type === 'multi' || f.type === 'ratio') {
                digitChoices(key, f.values || [0, 1, 2]).appendTo($item);
            } else if (f.type === 'bool') {
                digitChoices(key, ['排除']).appendTo($item);
            } else if (f.type === 'digits' || f.type === 'balls') {
                if (key === 'kill') {
                    $('<p class="tlab-tip"></p>').text('杀号按百、十、个位分别排除，留空不排除。').appendTo($item);
                    var labels = ['百位', '十位', '个位'];
                    $.each(labels, function (i, label) {
                        var $row = $('<div class="tlab-pos-row"></div>');
                        $('<span></span>').text(label).appendTo($row);
                        $('<input type="text" class="tlab-input tlab-kill-input" placeholder="如 124 排除1、2、4">').appendTo($row);
                        $row.appendTo($item);
                    });
                } else {
                    $('<input type="text" class="tlab-input" data-filter="' + key + '" placeholder="号码用空格或逗号分隔">').appendTo($item);
                }
            }
            $item.appendTo($box);
        });
        // 条件收纳：21 项条件一次铺开对新手门槛过高，提供「只看已设置」快捷开关
        var $bar = $('<div class="tlab-filter-bar"></div>');
        $('<span class="tlab-filter-count"></span>').text('共 ' + Object.keys(filters).length + ' 项条件，留空即不限制').appendTo($bar);
        $('<button type="button" class="tlab-btn tlab-btn-sm"></button>').text('只看已设置').on('click', function () {
            var compact = !$box.hasClass('is-compact');
            $box.toggleClass('is-compact', compact);
            $(this).text(compact ? '展开全部条件' : '只看已设置');
            $box.children('.tlab-filter').each(function () {
                var has = false;
                $(this).find('input[data-filter]').each(function () { if ($.trim($(this).val()) !== '') { has = true; } });
                $(this).find('.tlab-choice.is-on').each(function () { has = true; });
                $(this).toggle(!compact || has);
            });
        }).appendTo($bar);
        $box.before($bar);
    }

    function collectConditions() {
        var out = {};
        $('.tlab-filter input[data-filter]').each(function () {
            var key = $(this).attr('data-filter');
            var bound = $(this).attr('data-bound');
            var val = $(this).val();
            if (val === '' || val === null) { return; }
            if (bound) {
                out[key] = out[key] || {};
                out[key][bound] = val;
            } else {
                out[key] = val;
            }
        });
        $.each(selectedDigits, function (key, arr) {
            if (arr.length) { out[key] = arr.slice(); }
        });
        // 杀号：按百/十/个位收集为二维数组 [[..],[..],[..]]，与服务端 normalizeKill 契约一致
        var kill = [];
        var hasKill = false;
        $('.tlab-kill-input').each(function (idx) {
            var raw = $(this).val() || '';
            var nums = $.map(raw.split(/[,，\s]+/), function (x) { var n = parseInt(x, 10); return isNaN(n) ? null : n; });
            kill.push(nums);
            if (nums.length) { hasKill = true; }
        });
        if (hasKill) { out.kill = kill; }
        return out;
    }

    function renderNums(nums, gray) {
        var $box = $('<div class="tlab-numbers"></div>');
        $.each(nums || [], function (i, n) {
            $('<span class="tlab-num"></span>').toggleClass('is-gray', !!gray).text(n).appendTo($box);
        });
        return $box;
    }

    // 龙头/凤尾号码球选择器：范围 1-33，每种最多选 5 个（对标站口径）
    function renderTopEndBalls() {
        if (tool !== 'top-end') { return; }
        $.each([{ sel: '#tlabHeadBalls', key: 'head' }, { sel: '#tlabTailBalls', key: 'tail' }], function (i, group) {
            var $box = $(group.sel);
            if (!$box.length) { return; }
            $box.empty();
            var picked = group.key === 'head' ? selectedHead : selectedTail;
            for (var n = 1; n <= 33; n++) {
                (function (num) {
                    $('<span class="tlab-ball"></span>').text(num < 10 ? '0' + num : '' + num)
                        .on('click', function () {
                            var arr = group.key === 'head' ? selectedHead : selectedTail;
                            var idx = arr.indexOf(num);
                            if (idx >= 0) {
                                arr.splice(idx, 1);
                                $(this).removeClass('is-on');
                            } else if (arr.length >= 5) {
                                toast('最多选择 5 个号码', true);
                            } else {
                                arr.push(num);
                                $(this).addClass('is-on');
                            }
                        }).appendTo($box);
                })(n);
            }
        });
    }

    function emptyResult(msg) {
        var $box = $('#tlabResult');
        $box.html('<div class="tlab-empty">' + $('<div>').text(msg || '暂无查询结果，请修改选号后再试').html() + '</div>');
    }

    function renderResult(res) {
        var $box = $('#tlabResult');
        $box.empty();
        if (!res.ok && res.msg) { toast(res.msg, true); emptyResult(res.msg); return; }

        if (tool === 'filter' && res.after === 0) {
            emptyResult('无过滤结果，请检查您选择的号码和条件'); return;
        }
        if (['follow','top-end','history-same','history-award','no-yet-search','omits'].indexOf(tool) >= 0) {
            var empty = (tool === 'follow' && (!res.items || !res.items.length)) ||
                        (tool === 'history-same' && (!res.list || !res.list.length)) ||
                        (tool === 'history-award' && (!res.list || !res.list.length)) ||
                        (tool === 'no-yet-search' && res.mode !== 'range' && (!res.missing || !res.missing.length) && (!res.combos || !res.combos.length));
            if (empty) { emptyResult(); return; }
        }

        if (tool === 'filter') {
            var $sum = $('<div class="tlab-summary"></div>');
            $sum.append('<div class="tlab-stat"><span class="tlab-stat-value">' + (res.before || 0) + '</span><span class="tlab-stat-label">过滤前注数</span></div>');
            $sum.append('<div class="tlab-stat"><span class="tlab-stat-value">' + (res.after || 0) + '</span><span class="tlab-stat-label">过滤后注数</span></div>');
            $sum.appendTo($box);
            var $table = $('<table class="tlab-table"><thead><tr><th>序号</th><th>号码</th></tr></thead><tbody></tbody></table>');
            $.each(res.list || [], function (i, row) {
                $('<tr></tr>').append('<td>' + (i + 1) + '</td>').append($('<td></td>').append(renderNums(String(row.number || '').split('')))).appendTo($table.find('tbody'));
            });
            $('<div class="tlab-table-wrap"></div>').append($table).appendTo($box);
            // 服务端已按 page/size 分页（最多 200/页），此处只负责翻页交互
            if ((res.pages || 1) > 1) {
                var $pager = $('<div class="tlab-pager"></div>');
                $('<button type="button" class="tlab-btn tlab-btn-sm">上一页</button>')
                    .prop('disabled', (res.page || 1) <= 1)
                    .on('click', function () { filterPage = (res.page || 1) - 1; run(true); }).appendTo($pager);
                $('<span class="tlab-pager-info"></span>')
                    .text('第 ' + (res.page || 1) + ' / ' + res.pages + ' 页 · 共 ' + (res.after || 0) + ' 注')
                    .appendTo($pager);
                $('<button type="button" class="tlab-btn tlab-btn-sm">下一页</button>')
                    .prop('disabled', (res.page || 1) >= (res.pages || 1))
                    .on('click', function () { filterPage = (res.page || 1) + 1; run(true); }).appendTo($pager);
                $box.append($pager);
            }
            return;
        }

        if (tool === 'calculate') {
            // 对标站结果区：投注金额（注数×元） + 中奖金额，奖项明细 5 列口径
            var $sum = $('<div class="tlab-calc-summary"></div>');
            $('<div class="tlab-calc-sum-item"></div>')
                .html('<span>投注金额：</span><b>' + (res.count || 0) + '</b> 注 <b>' + (res.payOut || ((res.count || 0) * 2 * (res.multiple || 1))) + '</b> 元')
                .appendTo($sum);
            $('<div class="tlab-calc-sum-item is-win"></div>')
                .html('<span>中奖金额：</span><b>' + (res.total || 0) + '</b> 元')
                .appendTo($sum);
            $box.append($sum);
            var $t = $('<table class="tlab-table tlab-calc-table"><thead><tr><th>奖项</th><th>中奖条件</th><th>中奖注数</th><th>单注奖金(元)</th><th>中奖奖金(元)</th></tr></thead><tbody></tbody></table>');
            $.each(res.detail || [], function (i, d) {
                $('<tr></tr>')
                    .append('<td>' + (d.name || '') + '</td>')
                    .append('<td>' + (d.require || '') + (d.hits ? '（' + d.hits + '）' : '') + '</td>')
                    .append('<td>' + (d.count || 0) + '</td>')
                    .append('<td>' + (d.bonus || 0) + (d.floating ? '（浮动）' : '') + '</td>')
                    .append('<td class="tlab-calc-win">' + (d.total || 0) + '</td>')
                    .appendTo($t.find('tbody'));
            });
            $('<div class="tlab-table-wrap"></div>').append($t).appendTo($box);
            if (res.mode === 'combo') {
                $box.append('<p class="tlab-tip tlab-calc-note">按所选投注个数与命中个数做组合计算，浮动奖需以实际开奖公告为准。</p>');
            }
            return;
        }

        if (tool === 'mock-select') {
            var $list = $('<div class="tlab-numbers"></div>');
            $.each(res.list || [], function (i, row) {
                var $row = $('<div class="tlab-pick-row"></div>');
                $('<span class="tlab-pick-num"></span>').text(row.number).appendTo($row);
                $('<button type="button" class="tlab-btn tlab-btn-sm" data-pick="' + $('<div>').text(row.number).html() + '">加入选号单</button>')
                    .on('click', function () { addToCart(row.number); })
                    .appendTo($row);
                $row.appendTo($list);
            });
            $box.append($list);
            var $cartBar = $('<div class="tlab-cart-bar"></div>');
            $('<span class="tlab-cart-count"></span>').text('选号单：' + cartCount() + ' 注').appendTo($cartBar);
            $('<button type="button" class="tlab-btn tlab-btn-sm" id="tlabCartView">查看选号单</button>')
                .on('click', showCart).appendTo($cartBar);
            $('<button type="button" class="tlab-btn tlab-btn-sm" id="tlabCartClear">清空选号</button>')
                .on('click', function () { saveCart([]); emptyResult('选号单已清空'); })
                .appendTo($cartBar);
            $box.append($cartBar);
            return;
        }

        if (tool === 'ac-calculate') {
            $box.append('<div class="tlab-total">AC = ' + (res.ac || 0) + '（号码数 ' + (res.count || 0) + '）</div>');
            $box.append(renderNums(res.numbers || []));
            $box.append('<p class="tlab-tip">不同差值：' + (res.diffs || []).join('、') + '</p>');
            return;
        }

        if (tool === 'follow') {
            var followRows = capRows(res.items || []);
            var $box2 = $('<div class="tlab-summary"></div>');
            $box2.append('<div class="tlab-stat"><span class="tlab-stat-value">' + (res.periods || 0) + '</span><span class="tlab-stat-label">分析期数</span></div>');
            $box2.append('<div class="tlab-stat"><span class="tlab-stat-value">' + (res.items || []).length + '</span><span class="tlab-stat-label">跟随号组数</span></div>');
            $box.append($box2);
            var $t2 = $('<table class="tlab-table tlab-follow-table"><thead><tr><th>跟随号码</th><th>出现次数</th><th>跟随号（次数）</th><th>明细</th></tr></thead><tbody></tbody></table>');
            $.each(followRows.rows, function (i, item) {
                var follows = $.map((item.followers || []).slice(0, 12), function (f) {
                    return f.number + '(' + f.times + ')';
                }).join(' ');
                var zone = item.zone || 'fore';
                var $tr = $('<tr></tr>');
                $tr.append('<td><span class="tlab-num">' + (zone === 'back' ? '特别区 ' : '') + item.number + '</span></td>');
                $tr.append('<td>' + item.appear + '</td>');
                $tr.append('<td>' + follows + '</td>');
                $('<td></td>').append($('<button type="button" class="tlab-btn tlab-btn-sm tlab-follow-detail"></button>')
                    .text('查看明细').attr('data-target', item.number).attr('data-zone', zone)).appendTo($tr);
                $tr.appendTo($t2.find('tbody'));
            });
            $box.append($('<div class="tlab-table-wrap"></div>').append($t2));
            $box.append('<div class="tlab-follow-detail" id="tlabFollowDetail"></div>');
            $box.append(moreTip(followRows.more));
            $box.off('click', '.tlab-follow-detail').on('click', '.tlab-follow-detail', function () {
                var d = followParams();
                d.target = $(this).attr('data-target');
                d.zone = $(this).attr('data-zone') || 'fore';
                d.page = 1; d.size = 50;
                var $detail = $('#tlabFollowDetail').html('<div class="tlab-empty">正在加载明细…</div>');
                api('followDetail', d, function (r) {
                    if (!r.ok || !(r.rows || []).length) { $detail.html('<div class="tlab-empty">暂无跟随明细</div>'); return; }
                    var $dt = $('<table class="tlab-table"><thead><tr><th>基准期号</th><th>当期开奖号</th><th>下一期开奖号</th><th>跟随号</th></tr></thead><tbody></tbody></table>');
                    $.each(r.rows, function (i, x) {
                        $('<tr></tr>')
                            .append('<td>' + x.issue + '</td>')
                            .append('<td>' + (x.currentNums || []).join(' ') + '</td>')
                            .append('<td>' + (x.nextNums || []).join(' ') + '</td>')
                            .append('<td>' + $.map(x.followers || [], function (f) { return f.number; }).join(' ') + '</td>')
                            .appendTo($dt.find('tbody'));
                    });
                    $detail.empty().append('<h4 class="tlab-follow-detail-title">跟随明细（共 ' + r.total + ' 期，展示前 ' + r.rows.length + ' 期）</h4>')
                        .append($('<div class="tlab-table-wrap"></div>').append($dt));
                });
            });
            return;
        }

        if (tool === 'top-end') {
            var $sum = $('<div class="tlab-summary"></div>');
            $sum.append('<div class="tlab-stat"><span class="tlab-stat-value">' + (res.total || 0) + '</span><span class="tlab-stat-label">命中期数</span></div>');
            $sum.append('<div class="tlab-stat"><span class="tlab-stat-value">' + (res.periods || 0) + '</span><span class="tlab-stat-label">查询期数</span></div>');
            $box.append($sum);
            var $headPicked = renderNums(res.headPick || []);
            var $tailPicked = renderNums(res.tailPick || []);
            $box.append($('<div class="tlab-te-picked"></div>')
                .append('<span class="tlab-te-label">龙头：</span>').append($headPicked)
                .append('<span class="tlab-te-label">凤尾：</span>').append($tailPicked));
            var $list = $('<div class="tlab-te-list"></div>');
            var teRows = capRows(res.list);
            $.each(teRows.rows, function (i, row) {
                var $item = $('<div class="tlab-te-item"></div>');
                $item.append('<div class="tlab-te-issue">第 ' + (row.issue || '') + ' 期' +
                    (row.draw_date ? '<span class="tlab-te-date">' + row.draw_date + '</span>' : '') + '</div>');
                var $balls = $('<div class="tlab-numbers tlab-te-balls"></div>');
                $.each(row.result1 || [], function (j, n) {
                    var isHead = (j === 0), isTail = (j === (row.result1 || []).length - 1);
                    $('<span class="tlab-num tlab-num-red"></span>')
                        .toggleClass('is-hit', isHead || isTail)
                        .text(n < 10 ? '0' + n : n).appendTo($balls);
                });
                $balls.append('<span class="tlab-te-plus">+</span>');
                $.each(row.result2 || [], function (j, n) {
                    $('<span class="tlab-num tlab-num-blue"></span>').text(n < 10 ? '0' + n : n).appendTo($balls);
                });
                $item.append($balls);
                $list.append($item);
            });
            if (!(res.list || []).length) {
                $list.append('<div class="tlab-empty">没有符合条件的开奖记录，请调整龙头/凤尾号码或查询范围</div>');
            }
            $box.append($list).append(moreTip(teRows.more));
            return;
        }

        if (tool === 'history-same') {
            // 对标站口径：期号 → 历史同期统计大表（列由服务端 columns 契约驱动）
            if (res.mode === 'period' && res.columns && res.columns.length) {
                $box.append('<h3 class="tlab-result-title">历史同期查询 · ' + (res.period || '') + '期（' + (res.list || []).length + ' 期）</h3>');
                var $t3 = $('<table class="tlab-table tlab-history-table"><thead><tr class="tlab-hist-grow"></tr><tr class="tlab-hist-sub"></tr></thead><tbody></tbody></table>');
                var $grow = $t3.find('.tlab-hist-grow');
                var $sub = $t3.find('.tlab-hist-sub');
                $.each(res.columns, function (i, col) {
                    if (col.group) {
                        // 分组列：仅第一行输出一次，第二行输出子列
                        if (!$.data($grow[0], 'g_' + col.group)) {
                            var span = 0;
                            $.each(res.columns, function (j, c) { if (c.group === col.group) { span++; } });
                            $('<th></th>').attr('colspan', span).text(col.group).appendTo($grow);
                            $.data($grow[0], 'g_' + col.group, 1);
                        }
                        $('<th></th>').text(col.title).appendTo($sub);
                    } else {
                        $('<th></th>').attr('rowspan', '2').text(col.title).appendTo($grow);
                    }
                });
                $.each(res.list || [], function (i, row) {
                    var $tr = $('<tr></tr>');
                    $.each(res.columns, function (j, col) {
                        var cell = row[col.key];
                        $('<td></td>').text(cell === undefined || cell === null ? '-' : cell).appendTo($tr);
                    });
                    $tr.appendTo($t3.find('tbody'));
                });
                $box.append($('<div class="tlab-table-wrap"></div>').append($t3));
                if (res.tips && res.tips.length) {
                    var $tips = $('<div class="tlab-tips"></div>');
                    $.each(res.tips, function (i, t) {
                        $('<p class="tlab-tip"></p>').append('<b>' + t.title + '：</b>').append(document.createTextNode(t.text)).appendTo($tips);
                    });
                    $box.append($tips);
                }
            } else {
                // 旧同月日模式
                var historyRows = capRows(res.list);
                var $tOld = $('<table class="tlab-table"><thead><tr><th>期号</th><th>开奖日期</th><th>开奖号码</th></tr></thead><tbody></tbody></table>');
                $.each(historyRows.rows, function (i, row) {
                    $('<tr></tr>')
                        .append('<td>' + (row.issue || '') + '</td>')
                        .append('<td>' + (row.draw_date || '') + '</td>')
                        .append($('<td></td>').append(renderNums(String(row.numbers || '').replace(/[^\d\s]/g, '').trim().split(/\s+/))))
                        .appendTo($tOld.find('tbody'));
                });
                $box.append($('<div class="tlab-table-wrap"></div>').append($tOld)).append(moreTip(historyRows.more));
            }
            return;
        }

        if (tool === 'history-award') {
            var historyRows = capRows(res.list);
            var $t3 = $('<table class="tlab-table"><thead><tr><th>期号</th><th>开奖日期</th><th>开奖号码</th><th>命中</th></tr></thead><tbody></tbody></table>');
            $.each(historyRows.rows, function (i, row) {
                $('<tr></tr>')
                    .append('<td>' + (row.issue || '') + '</td>')
                    .append('<td>' + (row.draw_date || '') + '</td>')
                    .append($('<td></td>').append(renderNums(String(row.numbers || '').replace(/[^\d\s]/g, '').trim().split(/\s+/))))
                    .append('<td>' + (row.hitCount || 0) + '</td>')
                    .appendTo($t3.find('tbody'));
            });
            $('<div class="tlab-table-wrap"></div>').append($t3).appendTo($box);
            $box.append(moreTip(historyRows.more));
            return;
        }

        if (tool === 'no-yet-search') {
            // 对标站口径：起止期号 → 前端用全集差集得出未开出组合
            if (res.mode === 'range' && res.appearNumbers) {
                var digits = parseInt(res.digits || 3, 10);
                var appeared = {};
                $.each(res.appearNumbers || [], function (i, arr) {
                    appeared[String(arr).replace(/\D/g, '')] = 1;
                });
                var $wrap = $('<div class="tlab-noyet"></div>');
                $wrap.append('<h3 class="tlab-result-title">' + (res.rangeText || '未开出号码') + '（查询 ' + (res.periods || 0) + ' 期）</h3>');
                if (digits === 3) {
                    var combos = [];
                    for (var a = 0; a <= 9; a++) { for (var b = 0; b <= 9; b++) { for (var c = 0; c <= 9; c++) {
                        var key = '' + a + b + c;
                        if (!appeared[key]) { combos.push(key); }
                    } } }
                    $wrap.append('<p class="tlab-tip">未开出组合共 ' + combos.length + ' 注，展示前 ' + Math.min(combos.length, 500) + ' 注：</p>');
                    var $grid = $('<div class="tlab-combo-grid"></div>');
                    $.each(combos.slice(0, 500), function (i, combo) {
                        $('<span class="tlab-combo"></span>').text(combo).appendTo($grid);
                    });
                    $wrap.append($grid);
                } else {
                    var seen = {};
                    $.each(res.appearNumbers || [], function (i, arr) {
                        $.each(arr, function (j, n) { seen[parseInt(n, 10)] = 1; });
                    });
                    var max = digits >= 5 ? 9 : parseInt(res.ballMax || 33, 10);
                    var missing = [];
                    var start = digits >= 5 ? 0 : 1;
                    for (var m = start; m <= max; m++) { if (!seen[m]) { missing.push(m); } }
                    $wrap.append('<h4 class="tlab-tip">未开出号码（' + missing.length + '个）</h4>').append(renderNums(missing, true));
                }

                $wrap.append('<div class="tlab-tips"><p class="tlab-tip"><b>未出号：</b>某个时间段内未开出的号码组合。</p></div>');
                $box.append($wrap);
            } else {
                var $w = $('<div></div>');
                if (res.missing) {
                    $w.append('<h3 class="tlab-tip">未开出号码（' + res.missing.length + '个）</h3>').append(renderNums(res.missing, true));
                }
                if (res.comboTotal) {
                    $w.append('<p class="tlab-tip">三位组合未开出：' + res.comboTotal + ' 注，示例：</p>').append(renderNums((res.combos || []).slice(0, 30), true));
                }
                $box.append($w);
            }
            return;
        }

        if (tool === 'omits') {
            var $w = $('<div></div>');
            if (res.items) {
                var $t4 = $('<table class="tlab-table"><thead><tr><th>号码</th><th>当前遗漏</th></tr></thead><tbody></tbody></table>');
                $.each(res.items || [], function (i, x) {
                    $('<tr></tr>').append('<td>' + x.number + '</td>').append('<td>' + x.omit + '</td>').appendTo($t4.find('tbody'));
                });
                $w.append($('<div class="tlab-table-wrap"></div>').append($t4));
            }
            $box.append($w);
            return;
        }

        $box.append('<pre>' + JSON.stringify(res, null, 2) + '</pre>');
    }

    /* ---------------- 跟随分析：选号 / 范围 / 下钻（沿用本站 tlab-* 视觉） ---------------- */
    function followPositionLabel(i) {
        var n = parseInt(followCfg.digits || 3, 10);
        if (n === 3) { return ['百位', '十位', '个位'][i] || ('第' + (i + 1) + '位'); }
        return '第' + (i + 1) + '位';
    }

    function updateFollowCount() {
        var $c = $('#tlabFollowCount');
        if (!$c.length) { return; }
        var total = followPicked.fore.length + followPicked.back.length;
        $c.text('已选 ' + total + ' 个');
    }

    function renderFollowOrigins() {
        var $o = $('#tlabFollowOrigin');
        if (!$o.length) { return; }
        $o.empty().off('click');
        if (!followCfg.digit || !followMode) { return; }
        var n = parseInt(followCfg.digits || 3, 10);
        $o.append('<span class="tlab-label tlab-follow-origin-label">定位位置</span>');
        var $wrap = $('<div class="tlab-quick-count"></div>');
        for (var i = 0; i < n; i++) {
            (function (idx) {
                $('<button type="button" class="tlab-count"></button>')
                    .text(followPositionLabel(idx))
                    .toggleClass('is-on', idx === followOrigin)
                    .attr('data-origin', idx).appendTo($wrap);
            })(i);
        }
        $o.append($wrap);
        $o.on('click', '.tlab-count', function () {
            followOrigin = parseInt($(this).attr('data-origin'), 10) || 0;
            $o.find('.tlab-count').removeClass('is-on');
            $(this).addClass('is-on');
        });
    }

    function renderFollowBalls() {
        var $z = $('#tlabFollowZones');
        if (!$z.length) { return; }
        $z.empty();
        if (followCfg.digit) {
            var $box = $('<div class="tlab-follow-zone"></div>');
            $('<h4 class="tlab-follow-zone-title"></h4>').text('单号（0-9，选1个）').appendTo($box);
            var $balls = $('<div class="tlab-balls tlab-pick-balls"></div>').attr('data-zone', 'fore');
            for (var d = 0; d <= 9; d++) {
                (function (num) {
                    $('<span class="tlab-ball tlab-pick-ball" role="button" tabindex="0"></span>')
                        .text(num)
                        .toggleClass('is-on', followPicked.fore.indexOf(num) >= 0)
                        .on('click', function () {
                            $(this).toggleClass('is-on');
                            var arr = followPicked.fore;
                            var idx = arr.indexOf(num);
                            if (idx >= 0) { arr.splice(idx, 1); } else { arr.push(num); }
                            updateFollowCount();
                        }).appendTo($balls);
                })(d);
            }
            $box.append($balls).appendTo($z);
            return;
        }
        $.each(followCfg.zones || [], function (i, zone) {
            var $b = $('<div class="tlab-follow-zone"></div>');
            $('<h4 class="tlab-follow-zone-title"></h4>')
                .text(zone.label + '（选 ' + zone.pick + ' 个）').appendTo($b);
            var $balls = $('<div class="tlab-balls tlab-pick-balls"></div>').attr('data-zone', zone.key);
            for (var n = parseInt(zone.min, 10); n <= parseInt(zone.max, 10); n++) {
                (function (num, key) {
                    $('<span class="tlab-ball tlab-pick-ball" role="button" tabindex="0"></span>')
                        .text(num < 10 ? '0' + num : '' + num)
                        .toggleClass('is-on', followPicked[key].indexOf(num) >= 0)
                        .on('click', function () {
                            var arr = followPicked[key];
                            var idx = arr.indexOf(num);
                            if (idx >= 0) {
                                arr.splice(idx, 1);
                                $(this).removeClass('is-on');
                            } else {
                                var pick = 0;
                                $.each(followCfg.zones || [], function (j, z) { if (z.key === key) { pick = parseInt(z.pick, 10); } });
                                if (arr.length >= pick) { toast('最多选择 ' + pick + ' 个' + zone.label, true); return; }
                                arr.push(num);
                                $(this).addClass('is-on');
                            }
                            updateFollowCount();
                        }).appendTo($balls);
                })(n, zone.key);
            }
            $b.append($balls).appendTo($z);
        });
    }

    function setupFollowRange() {
        var $f = $('#tlabFrom').empty(), $t = $('#tlabTo').empty();
        $('<option></option>').val('').text('最早').appendTo($f);
        $('<option></option>').val('').text('最新').appendTo($t);
        $.each(followIssues, function (i, issue) {
            $('<option></option>').val(issue).text(issue).appendTo($f);
            $('<option></option>').val(issue).text(issue).appendTo($t);
        });
        $('#tlabFollowRangeTabs').off('click').on('click', '.tlab-count', function () {
            $('#tlabFollowRangeTabs .tlab-count').removeClass('is-on');
            $(this).addClass('is-on');
            followRange = $(this).attr('data-range') || 'all';
            $('#tlabRangeCustom').toggleClass('is-show', followRange === 'define');
        });
    }

    function renderFollowControls() {
        if (tool !== 'follow' || !$('#tlabFollowZones').length) { return; }
        var $m = $('#tlabFollowMode').empty();
        if (followCfg.digit) {
            var $mode = $('<div class="tlab-quick-count"></div>');
            $('<button type="button" class="tlab-count is-on" data-mode="0">不定位</button>').appendTo($mode);
            $('<button type="button" class="tlab-count" data-mode="1">定位</button>').appendTo($mode);
            $m.append($mode);
            $m.off('click').on('click', '.tlab-count', function () {
                followMode = parseInt($(this).attr('data-mode'), 10) || 0;
                $m.find('.tlab-count').removeClass('is-on');
                $(this).addClass('is-on');
                renderFollowOrigins();
            });
            $('#tlabFollowRangeTabs').hide();
            $('#tlabFollowRangeWrap').show();
            var $sel = $('#tlabFollowRangeSelect').empty();
            $.each(followCfg.rangeList || [], function (i, n) {
                $('<option></option>').val(n).text('最近 ' + n + ' 期')
                    .prop('selected', String(n) === '300').appendTo($sel);
            });
            $sel.off('change').on('change', function () { followRange = $(this).val() || '300'; });
            followRange = $sel.val() || '300';
        } else {
            $('#tlabFollowRangeTabs').show();
            $('#tlabFollowRangeWrap').hide();
            setupFollowRange();
        }
        renderFollowOrigins();
        renderFollowBalls();
        updateFollowCount();
        $('#tlabFollowReset').off('click').on('click', function () {
            followPicked = { fore: [], back: [] };
            followOrigin = 0;
            $('#tlabResult').html('<div class="tlab-empty">请设置条件后点击计算，结果将在此显示</div>');
            renderFollowOrigins();
            renderFollowBalls();
            updateFollowCount();
        });
    }

    function followParams() {
        var data = { fore: followPicked.fore.slice(), back: followPicked.back.slice() };
        if (followCfg.digit) {
            data.pin = followMode ? 1 : 0;
            data.origin = followOrigin;
            data.range = $('#tlabFollowRangeSelect').val() || '300';
        } else if (followRange === 'define') {
            data.from = $('#tlabFrom').val() || '';
            data.to = $('#tlabTo').val() || '';
        } else {
            data.range = followRange;
        }
        return data;
    }

    function run(keepPage) {
        var action = ACTION[tool];
        if (!action) { invalid('未知工具'); return; }
        if (!keepPage) { filterPage = 1; }
        var data = {};
        if (tool === 'filter') {
            data = {
                method: method, conditions: collectConditions(),
                page: filterPage, size: FILTER_SIZE,
                base: $('#tlabBase').val() || ''
            };
            if (isDigit) { data.positions = selectedPositions; }
        } else if (tool === 'calculate') {
            // 对标站口径：按投注个数 / 命中个数计算，开奖期号仅作展示与兑奖依据
            var betCounts = collectCalcCounts('bet');
            var hitCounts = collectCalcCounts('hit');
            if (!betCounts.length || !hitCounts.length) { invalid('请先选择投注个数与命中个数'); return; }
            data = {
                mode: 'combo', method: calcMethod, bet: betCounts, hit: hitCounts,
                multiple: $('#tlabCalcMultiple').val() || 1,
                period: $('#tlabCalcPeriod').val() || ''
            };
        } else if (tool === 'mock-select') {
            data = { count: $('#tlabCounts .tlab-count.is-on').attr('data-count') || 1 };
        } else if (tool === 'ac-calculate') {
            var acNums = parseNumbers($('#tlabNumbers').val());
            updateAcCount(acNums.length);
            var acNeed = acExpected();
            if (acNeed > 0 && acNums.length !== acNeed) {
                invalid('请选择 ' + acNeed + ' 个号码（当前已选 ' + acNums.length + ' 个）');
                return;
            }
            if (acNums.length < 2) { invalid('请至少选择 2 个号码再计算 AC 值'); return; }
            data = { numbers: acNums };
        } else if (tool === 'history-same') {
            var periodVal = $.trim($('#tlabPeriod').val() || '');
            if (!/^\d{5,8}$/.test(periodVal)) { invalid('请输入正确的期号（5-8 位数字）'); return; }
            data = { period: periodVal, month: $('#tlabMonth').val(), day: $('#tlabDay').val(), years: $('#tlabYears').val() };
        } else if (tool === 'history-award') {
            var awardNums = parseNumbers($('#tlabNumbers').val());
            if (!awardNums.length) { invalid('请先选择或输入要对比的号码'); return; }
            data = { numbers: awardNums, periods: $('#tlabPeriods').val() || 30 };
        } else if (tool === 'no-yet-search') {
            var fromVal = $.trim($('#tlabFrom').val() || '');
            var toVal = $.trim($('#tlabTo').val() || '');
            if (!/^\d{5,8}$/.test(fromVal) || !/^\d{5,8}$/.test(toVal)) { invalid('请输入正确的起止期号（5-8 位数字）'); return; }
            if (fromVal > toVal) { invalid('开始期号不能大于结束期号'); return; }
            data = { from: fromVal, to: toVal, periods: $('#tlabPeriods').val() || 30, digits: selectedScope };
        } else if (tool === 'top-end') {
            if (!selectedHead.length && !selectedTail.length) { invalid('请至少选择龙头或凤尾号码'); return; }
            data = {
                periods: selectedRange === '365' ? 365 : 1000,
                head: selectedHead.slice(),
                tail: selectedTail.slice()
            };
            if (selectedRange === 'define') {
                data.from = $.trim($('#tlabFrom').val() || '');
                data.to = $.trim($('#tlabTo').val() || '');
                if (data.from && data.to && data.from > data.to) { invalid('开始期号不能大于结束期号'); return; }
            }
        } else if (tool === 'follow') {
            if (!followPicked.fore.length && !followPicked.back.length) { invalid('请先选择开奖号码'); return; }
            if (!followCfg.digit) {
                var bad = '';
                $.each(followCfg.zones || [], function (i, z) {
                    if (followPicked[z.key].length !== parseInt(z.pick, 10)) { bad = z.label; return false; }
                });
                if (bad) { invalid('请选择 ' + bad + ' 的全部号码'); return; }
            }
            data = followParams();
        } else {
            data = { periods: selectedPeriods };
        }
        setLoading(true);
        api(action, data, function (res) {
            setLoading(false);
            renderResult(res);
            scrollToResult();
        });
    }

    /** 奖金计算器「按具体号码精确计算」：保留原有号码逐注核对逻辑 */
    function runExact() {
        var picked = parseNumbers($('#tlabNumbers').val());
        if (!picked.length) { invalid('请先选择或输入投注号码'); return; }
        var openRaw = $.trim($('#tlabOpen').val() || '');
        var openParts = openRaw.split(/\+/);
        var openNums = parseNumbers(openParts[0]);
        var openList = [];
        if (openParts.length > 1) { openList = parseNumbers(openParts[1]); }
        var bets = $('#tlabCount').val() || 1;
        var data;
        if (isDigit) {
            data = { method: method, numbers: picked, open: openNums, multiple: $('#tlabMultiple').val() || 1, count: bets };
        } else {
            var special = parseNumbers($('#tlabSpecial').val());
            var lotteryCfg = cfg.lottery || {};
            var needSp = parseInt(lotteryCfg.special_pick || 0, 10);
            if (needSp > 0 && special.length !== needSp) {
                toast('未正确填写' + (lotteryCfg.special_name || '特别区') + '（需 ' + needSp + ' 个），将按未命中计算');
            }
            data = {
                method: method,
                numbers: picked.concat(special.length ? ['+'] : [], special),
                open: openList.length ? openNums.concat(['+'], openList) : openNums,
                multiple: $('#tlabMultiple').val() || 1,
                count: bets
            };
        }
        setLoading(true);
        api('calculate', data, function (res) {
            setLoading(false);
            renderResult(res);
            scrollToResult();
        });
    }

    /** 工具执行完成后滚动到结果展示区，方便用户立即查看（仅当结果区不在视口内时滚动） */
    function scrollToResult() {
        var $box = $('#tlabResult');
        if (!$box.length) { return; }
        var top = $box.offset().top;
        // 顶部 sticky 头部约 70px，预留 84px 让标题不被遮挡
        var offset = top - 84;
        var viewTop = $(window).scrollTop();
        var viewH = $(window).height();
        // 结果区顶部已经在视口上半部可见时不打扰用户
        if (top > viewTop + 40 && top < viewTop + viewH - 60) { return; }
        if ('scrollBehavior' in document.documentElement.style) {
            window.scrollTo({ top: Math.max(0, offset), behavior: 'smooth' });
        } else {
            window.scrollTo(0, Math.max(0, offset));
        }
    }

    function parseNumbers(text) {
        var clean = String(text || '').replace(/[+＋]/g, ' ');
        return $.map(clean.split(/[\s,，]+/), function (x) {
            var n = parseInt(x, 10);
            return isNaN(n) ? null : n;
        });
    }

    // 选号单（localStorage，纯前端记录，与「模拟选号不提供购彩功能」口径一致）
    var CART_KEY = 'fd_tool_cart_' + code;
    function loadCart() { try { return JSON.parse(localStorage.getItem(CART_KEY) || '[]'); } catch (e) { return []; } }
    function saveCart(list) { try { localStorage.setItem(CART_KEY, JSON.stringify(list.slice(0, 500))); } catch (e) {} }
    function cartCount() { return loadCart().length; }
    function addToCart(num) {
        var list = loadCart();
        if (list.indexOf(num) < 0) { list.push(num); saveCart(list); toast('已加入选号单'); }
        else { toast('该号码已在选号单中'); }
    }
    function showCart() {
        var list = loadCart();
        var $box = $('#tlabResult'); $box.empty();
        if (!list.length) { emptyResult('选号单为空，请先加入号码'); return; }
        $box.append('<div class="tlab-total">选号单（' + list.length + ' 注，最多500注）</div>');
        $.each(list, function (i, num) {
            var $row = $('<div class="tlab-pick-row"></div>');
            $('<span class="tlab-pick-num"></span>').text(num).appendTo($row);
            $('<button type="button" class="tlab-btn tlab-btn-sm" data-del="' + num + '">删除</button>')
                .on('click', function () { saveCart(loadCart().filter(function (x) { return x !== num; })); showCart(); })
                .appendTo($row);
            $row.appendTo($box);
        });
    }

    $(function () {
        if (!$('.tool-lab').length) { return; }
        runLabel = $('#tlabRun').text();
        renderMethods();
        renderPositions();
        renderFilters();
        renderTopEndBalls();
        renderFollowControls();
        if (tool === 'calculate') {
            renderCalcLottery();
            renderCalcPeriod();
            renderCalcPlays();
            $('#tlabRunExact').on('click', function () { runExact(); });
        }

        // 球选工具：号码球点选 + 机选填入（双色球/大乐透含特别区）
        if (!isDigit && cfg.lottery && cfg.lottery.max) {
            if ($('#tlabNumbers').length) {
                ballPicker($('#tlabNumbers'), parseInt(cfg.lottery.max, 10), parseNumbers($('#tlabNumbers').val()));
            }
            if ($('#tlabSpecial').length && parseInt(cfg.lottery.special_max || 0, 10) > 0) {
                ballPicker($('#tlabSpecial'), parseInt(cfg.lottery.special_max, 10), []);
            }
        }
        if (tool === 'ac-calculate') {
            $('#tlabNumbers').on('input', function () { updateAcCount(parseNumbers($(this).val()).length); });
            updateAcCount(parseNumbers($('#tlabNumbers').val()).length);
        }

        $('#tlabRun').on('click', function () { run(false); });
        $('#tlabReset').on('click', function () {
            filterPage = 1;
            $('#tlabBase, #tlabNumbers, #tlabSpecial, #tlabOpen').val('');
            $('.tlab-ball, .tlab-pick-ball').removeClass('is-on');
            selectedPositions = [[], [], []];
            $('.tlab-filter input').val('');
            selectedDigits = {};
            $('.tlab-choice').removeClass('is-on');
            conditions = {};
            selectedHead = [];
            selectedTail = [];
            $('#tlabRangeTabs .tlab-count').removeClass('is-on').first().addClass('is-on');
            selectedRange = 'all';
            $('#tlabRangeCustom').removeClass('is-show');
            $('#tlabFrom, #tlabTo').val('');
            $('#tlabResult').html('<div class="tlab-empty">请设置条件后点击计算，结果将在此显示</div>');
        });
        $('#tlabCounts').on('click', '.tlab-count', function () {
            $('#tlabCounts .tlab-count').removeClass('is-on');
            $(this).addClass('is-on');
        });
        $('#tlabDigitScopes').on('click', '.tlab-count', function () {
            $('#tlabDigitScopes .tlab-count').removeClass('is-on');
            $(this).addClass('is-on');
            selectedScope = $(this).attr('data-digits');
        });
        $('#tlabPeriodOptions').on('click', '.tlab-count', function () {
            $('#tlabPeriodOptions .tlab-count').removeClass('is-on');
            $(this).addClass('is-on');
            selectedPeriods = parseInt($(this).attr('data-periods'), 10);
        });
        $('#tlabRangeTabs').on('click', '.tlab-count', function () {
            $('#tlabRangeTabs .tlab-count').removeClass('is-on');
            $(this).addClass('is-on');
            selectedRange = $(this).attr('data-range') || 'all';
            $('#tlabRangeCustom').toggleClass('is-show', selectedRange === 'define');
        });
    });
})(jQuery);
