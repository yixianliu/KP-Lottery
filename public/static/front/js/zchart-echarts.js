/**
 * 福多多前台走势图 ECharts 图表层（v4）
 *
 * 把 TrendChartService 下发的 chart 数据契约渲染为专业走势图图表。
 * 依赖 ECharts（public/static/front/js/echarts.min.js，页面级按需加载）；
 * ECharts 缺失时静默降级，不影响表格主体。
 */
(function (window, document) {
    'use strict';

    var E = window.echarts;
    var registry = [];
    var PALETTE = ['#9856d9', '#2a82e4', '#e08a2e', '#12a37a', '#e2457d',
                   '#0891b2', '#c2410c', '#7c3aed', '#b45309', '#0f766e'];

    function hasEcharts() {
        return !!(E && typeof E.init === 'function');
    }

    function esc(t) {
        return String(t === undefined || t === null ? '' : t)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    function payloadOf(el) {
        var raw = el.getAttribute('data-zc-chart');
        if (!raw) { return null; }
        try { return JSON.parse(raw); } catch (e) { return null; }
    }

    function ax(payload, key) {
        return (payload && payload.xAxis && payload.xAxis[key]) || [];
    }

    /* ------------------------------------------------------------------ *
     *  公共配置
     * ------------------------------------------------------------------ */

    function baseOption() {
        return {
            animation: true,
            animationDuration: 420,
            animationEasing: 'cubicOut',
            color: PALETTE,
            textStyle: {
                fontFamily: 'PingFang SC,Microsoft YaHei,-apple-system,sans-serif',
                fontSize: 12
            },
            grid: { left: 46, right: 24, top: 44, bottom: 58, containLabel: true },
            tooltip: {
                trigger: 'axis',
                backgroundColor: 'rgba(28,24,42,.94)',
                borderWidth: 0,
                padding: [9, 12],
                textStyle: { color: '#fff', fontSize: 12 },
                axisPointer: {
                    type: 'cross',
                    crossStyle: { color: 'rgba(152,86,217,.35)' },
                    lineStyle: { color: 'rgba(152,86,217,.45)' },
                    label: { backgroundColor: '#3a3352' }
                }
            },
            legend: {
                type: 'scroll',
                top: 4,
                left: 6,
                right: 6,
                itemWidth: 14,
                itemHeight: 8,
                itemGap: 12,
                textStyle: { color: '#5b5470', fontSize: 12 }
            },
            dataZoom: [
                {
                    type: 'inside',
                    throttle: 60,
                    zoomOnMouseWheel: true,
                    moveOnMouseMove: true,
                    moveOnMouseWheel: false
                },
                {
                    type: 'slider',
                    height: 18,
                    bottom: 10,
                    borderColor: 'transparent',
                    backgroundColor: 'rgba(152,86,217,.06)',
                    fillerColor: 'rgba(152,86,217,.16)',
                    handleStyle: { color: '#9856d9' },
                    moveHandleStyle: { color: '#c9b6e8' },
                    textStyle: { color: '#8b86a0', fontSize: 10 }
                }
            ]
        };
    }

    function categoryAxis(payload, opts) {
        opts = opts || {};
        return {
            type: 'category',
            data: opts.data || ax(payload, 'issues'),
            boundaryGap: opts.boundaryGap === undefined ? false : opts.boundaryGap,
            axisLine: { lineStyle: { color: '#ded8ea' } },
            axisTick: { show: false },
            axisLabel: {
                color: '#8b86a0',
                fontSize: 11,
                hideOverlap: true,
                showMaxLabel: true,
                formatter: opts.formatter
            },
            splitLine: { show: false }
        };
    }

    function valueAxis(opts) {
        opts = opts || {};
        return {
            type: 'value',
            name: opts.name || '',
            nameTextStyle: { color: '#8b86a0', fontSize: 11 },
            min: opts.min === undefined ? null : opts.min,
            max: opts.max === undefined ? null : opts.max,
            position: opts.position || 'left',
            axisLine: { show: false },
            axisTick: { show: false },
            axisLabel: { color: '#8b86a0', fontSize: 11, formatter: opts.formatter },
            splitLine: { show: opts.splitLine !== false, lineStyle: { color: '#f1edf7' } }
        };
    }

    function tipRow(label, value, color) {
        var dot = color ? '<i style=background:' + color + '></i>' : '';
        return '<div class=zc-tip-row>' + dot + '<span>' + esc(label) + '</span><b>' + esc(value) + '</b></div>';
    }

    function tooltipFormatter(payload, extra) {
        return function (params) {
            if (!params || !params.length) { return ''; }
            var idx = params[0].dataIndex;
            var labels = ax(payload, 'labels');
            var issues = ax(payload, 'issues');
            var dates = ax(payload, 'dates');
            var title = labels[idx] || (issues[idx] ? issues[idx] + '期' : '第' + (idx + 1) + '期');
            var html = '<div class=zc-tip-title>' + esc(title) + '</div>';
            if (dates[idx]) { html += '<div class=zc-tip-sub>' + esc(dates[idx]) + '</div>'; }
            params.forEach(function (p) {
                var v = p.value;
                if (v && typeof v === 'object' && !Array.isArray(v)) { v = v.value; }
                if (Array.isArray(v)) { v = v[1]; }
                html += tipRow(p.seriesName, v, p.color);
            });
            if (extra) { html += extra(payload, idx, params); }
            return html;
        };
    }

    /** 面积渐变 */
    function areaGradient(color) {
        return {
            type: 'linear',
            x: 0, y: 0, x2: 0, y2: 1,
            colorStops: [
                { offset: 0, color: color + '42' },
                { offset: 1, color: color + '04' }
            ]
        };
    }

    /* ------------------------------------------------------------------ *
     *  kind = line：数值走势（和值 / 和尾 / 跨度，可多轴）
     * ------------------------------------------------------------------ */

    function buildLine(payload) {
        var series = payload.series || [];
        var hasRight = series.some(function (s) { return s.axis === 'right'; });
        var option = baseOption();

        option.grid = { left: 40, right: hasRight ? 44 : 20, top: 42, bottom: 62, containLabel: true };
        option.tooltip.formatter = tooltipFormatter(payload);
        option.xAxis = categoryAxis(payload);
        option.yAxis = [];
        option.series = [];

        var leftCount = 0;
        var rightCount = 0;
        series.forEach(function (s) {
            var isRight = s.axis === 'right';
            var yIndex = isRight ? rightCount : leftCount;
            if (isRight) { rightCount++; } else { leftCount++; }

            option.yAxis.push(valueAxis({
                name: s.label,
                min: s.min,
                max: s.max,
                position: isRight ? 'right' : 'left',
                splitLine: isRight ? false : true
            }));

            option.series.push({
                name: s.label,
                type: 'line',
                yAxisIndex: yIndex,
                data: s.vals,
                smooth: true,
                smoothMonotone: 'x',
                showSymbol: true,
                symbol: 'circle',
                symbolSize: function (value) {
                    var v = Array.isArray(value) ? value[1] : value;
                    if (typeof s.hot !== 'undefined' && v >= s.hot) { return 9; }
                    if (typeof s.cold !== 'undefined' && v <= s.cold) { return 7; }
                    return 4.5;
                },
                lineStyle: { width: 2, color: s.color, shadowBlur: 6, shadowColor: s.color + '33' },
                itemStyle: { color: s.color, borderColor: '#fff', borderWidth: 1, opacity: 0.95 },
                areaStyle: { color: areaGradient(s.color) },
                emphasis: { focus: 'series', scale: 1.8, itemStyle: { borderWidth: 2, borderColor: '#fff' } },
                animationDuration: 500
            });
        });

        if (option.series.length) {
            option.series[0].markLine = {
                silent: true,
                symbol: 'none',
                lineStyle: { color: '#b9b1cc', type: 'dashed', width: 1 },
                label: { formatter: '均值', color: '#8b86a0', fontSize: 10, position: 'insideEndTop' },
                data: [{ type: 'average' }]
            };
            option.series[0].markPoint = {
                silent: true,
                symbol: 'pin',
                symbolSize: 28,
                itemStyle: { color: 'rgba(152,86,217,.9)' },
                label: { color: '#fff', fontSize: 10 },
                data: [{ type: 'max', name: '最大' }, { type: 'min', name: '最小' }]
            };
        }

        return option;
    }

    /* ------------------------------------------------------------------ *
     *  kind = omitTrend：遗漏走势（多序列，图例可开关）
     * ------------------------------------------------------------------ */

    function buildOmitTrend(payload) {
        var series = payload.series || [];
        var option = baseOption();

        option.grid = { left: 40, right: 20, top: 42, bottom: 62, containLabel: true };
        option.tooltip.formatter = tooltipFormatter(payload);
        option.xAxis = categoryAxis(payload);
        option.yAxis = [valueAxis({ name: '遗漏期数', min: 0 })];
        option.series = series.map(function (s, i) {
            var color = s.color || PALETTE[i % PALETTE.length];
            return {
                name: s.label,
                type: 'line',
                data: s.vals,
                step: 'end',
                showSymbol: false,
                symbol: 'circle',
                symbolSize: 5,
                lineStyle: { width: 1.6, color: color },
                itemStyle: { color: color },
                areaStyle: series.length <= 3 ? { color: areaGradient(color) } : null,
                emphasis: { focus: 'series', scale: 1.6 },
                markPoint: i === 0 ? {
                    silent: true,
                    symbol: 'pin',
                    symbolSize: 26,
                    itemStyle: { color: 'rgba(232,89,140,.9)' },
                    label: { color: '#fff', fontSize: 10 },
                    data: [{ type: 'max', name: '最大遗漏' }]
                } : null
            };
        });

        return option;
    }

    /* ------------------------------------------------------------------ *
     *  kind = omit：遗漏图（上：遗漏排行柱状；下：遗漏趋势折线）
     * ------------------------------------------------------------------ */

    function buildOmit(payload) {
        var bars = payload.bars || [];
        var picked = bars.filter(function (b) { return b.group === 'all'; });
        if (!picked.length) { picked = bars; }
        var trend = payload.trend || [];
        var option = baseOption();

        option.grid = [
            { left: 44, right: 24, top: 42, height: '46%', containLabel: true },
            { left: 44, right: 24, top: '68%', bottom: 62, containLabel: true }
        ];
        option.tooltip.formatter = tooltipFormatter(payload, function (p, idx) {
            var row = picked[idx];
            if (!row) { return ''; }
            return tipRow((row.groupLabel || '') + row.label, '出现 ' + row.count + ' 次')
                + tipRow('当前 / 平均 / 最大遗漏', row.curOmit + ' / ' + row.avgOmit + ' / ' + row.maxOmit);
        });
        option.legend = {
            type: 'scroll', top: 4, left: 6, right: 6,
            itemWidth: 14, itemHeight: 8, itemGap: 12,
            textStyle: { color: '#5b5470', fontSize: 12 },
            data: ['当前遗漏', '平均遗漏', '最大遗漏']
        };
        option.xAxis = [
            {
                type: 'category',
                gridIndex: 0,
                data: picked.map(function (b) { return b.label; }),
                axisLine: { lineStyle: { color: '#ded8ea' } },
                axisTick: { show: false },
                axisLabel: { color: '#8b86a0', fontSize: 11, hideOverlap: true },
                splitLine: { show: false }
            },
            categoryAxis(payload)
        ];
        option.yAxis = [
            valueAxis({ name: '遗漏期数', min: 0, gridIndex: 0 }),
            valueAxis({ name: '遗漏期数', min: 0, gridIndex: 1 })
        ];
        option.dataZoom = [
            { type: 'inside', xAxisIndex: 1, throttle: 60 },
            { type: 'slider', xAxisIndex: 1, height: 18, bottom: 10, borderColor: 'transparent',
              backgroundColor: 'rgba(152,86,217,.06)', fillerColor: 'rgba(152,86,217,.16)',
              handleStyle: { color: '#9856d9' }, textStyle: { color: '#8b86a0', fontSize: 10 } }
        ];

        var barSeries = [
            { key: 'curOmit', label: '当前遗漏', color: '#e2457d' },
            { key: 'avgOmit', label: '平均遗漏', color: '#9856d9' },
            { key: 'maxOmit', label: '最大遗漏', color: '#c9c2da' }
        ];
        option.series = barSeries.map(function (s) {
            return {
                name: s.label,
                type: 'bar',
                xAxisIndex: 0,
                yAxisIndex: 0,
                barMaxWidth: 16,
                barGap: '20%',
                data: picked.map(function (b) { return b[s.key]; }),
                itemStyle: { color: s.color, borderRadius: [3, 3, 0, 0] },
                emphasis: { focus: 'series', itemStyle: { opacity: 0.85 } }
            };
        });

        trend.forEach(function (s, i) {
            var color = s.color || PALETTE[i % PALETTE.length];
            option.series.push({
                name: s.label,
                type: 'line',
                xAxisIndex: 1,
                yAxisIndex: 1,
                data: s.vals,
                step: 'end',
                showSymbol: false,
                symbol: 'circle',
                symbolSize: 5,
                lineStyle: { width: 1.6, color: color },
                itemStyle: { color: color },
                emphasis: { focus: 'series', scale: 1.6 }
            });
        });

        return option;
    }

    /* ------------------------------------------------------------------ *
     *  kind = hot：冷热图（冷热指数柱状 + 当前遗漏副轴）
     * ------------------------------------------------------------------ */

    function buildHot(payload) {
        var bars = payload.bars || [];
        var option = baseOption();

        option.grid = { left: 44, right: 48, top: 42, bottom: 52, containLabel: true };
        option.tooltip.formatter = tooltipFormatter(payload, function (p, idx) {
            var row = bars[idx];
            if (!row) { return ''; }
            return tipRow('近段 / 远段出现', row.recent + ' / ' + row.older)
                + tipRow('期望值 / 偏差', row.expected + ' / ' + row.diff)
                + tipRow('当前遗漏 / 平均遗漏', row.curOmit + ' / ' + row.avgOmit);
        });
        option.legend = {
            type: 'scroll', top: 4, left: 6, right: 6,
            itemWidth: 14, itemHeight: 8, itemGap: 12,
            textStyle: { color: '#5b5470', fontSize: 12 }
        };
        option.xAxis = {
            type: 'category',
            data: bars.map(function (b) { return b.label; }),
            axisLine: { lineStyle: { color: '#ded8ea' } },
            axisTick: { show: false },
            axisLabel: { color: '#8b86a0', fontSize: 11, hideOverlap: true },
            splitLine: { show: false }
        };
        option.yAxis = [
            valueAxis({ name: '冷热指数', min: 0, max: 100 }),
            valueAxis({ name: '当前遗漏', min: 0, position: 'right', splitLine: false })
        ];
        option.dataZoom = [];

        option.series = [
            {
                name: '冷热指数',
                type: 'bar',
                barMaxWidth: 26,
                data: bars.map(function (b) {
                    return {
                        value: b.heat,
                        itemStyle: {
                            color: b.level === 'hot' ? '#e2457d' : (b.level === 'cold' ? '#2a82e4' : '#f0a020'),
                            borderRadius: [4, 4, 0, 0]
                        }
                    };
                }),
                label: {
                    show: true, position: 'top', color: '#6b6480', fontSize: 10,
                    formatter: function (p) { return p.value; }
                },
                emphasis: { focus: 'series', itemStyle: { opacity: 0.86 } },
                markLine: {
                    silent: true,
                    symbol: 'none',
                    lineStyle: { color: '#b9b1cc', type: 'dashed' },
                    label: { formatter: '冷热分界 50', color: '#8b86a0', fontSize: 10 },
                    data: [{ yAxis: 50 }]
                }
            },
            {
                name: '当前遗漏',
                type: 'bar',
                yAxisIndex: 1,
                barMaxWidth: 26,
                barGap: '-100%',
                data: bars.map(function (b) { return b.curOmit; }),
                itemStyle: { color: 'rgba(42,130,228,.32)', borderRadius: [4, 4, 0, 0] },
                emphasis: { focus: 'series' }
            }
        ];

        return option;
    }

    /* ------------------------------------------------------------------ *
     *  kind = attribute：属性走势（奇偶 / 质合 / 大小 …）
     * ------------------------------------------------------------------ */

    function buildAttribute(payload) {
        var categories = payload.categories || [];
        var codes = payload.codes || [];
        var option = baseOption();

        option.grid = { left: 40, right: 24, top: 42, bottom: 62, containLabel: true };
        option.tooltip.formatter = tooltipFormatter(payload, function (p, idx) {
            var name = categories[codes[idx]] !== undefined ? categories[codes[idx]] : '';
            return tipRow('属性', name);
        });
        option.xAxis = categoryAxis(payload);
        option.yAxis = [valueAxis({
            name: '属性', min: 0, max: Math.max(0, categories.length - 1),
            interval: 1,
            formatter: function (v) { return categories[v] !== undefined ? categories[v] : v; }
        })];
        option.series = [{
            name: payload.title || '属性',
            type: 'line',
            data: codes,
            step: 'middle',
            showSymbol: true,
            symbol: 'circle',
            symbolSize: 6,
            lineStyle: { width: 2, color: '#12a37a' },
            itemStyle: { color: '#12a37a', borderColor: '#fff', borderWidth: 1 },
            areaStyle: { color: areaGradient('#12a37a') },
            emphasis: { focus: 'series', scale: 1.7 }
        }];

        return option;
    }

    /* ------------------------------------------------------------------ *
     *  kind = bars：分布统计条形图（类型 / 形态 / 奇偶比 / 大小 / 属性）
     * ------------------------------------------------------------------ */

    function buildBars(payload) {
        var cats = payload.categories || [];
        var vals = payload.values || [];
        var option = baseOption();

        option.grid = { left: 20, right: 46, top: 16, bottom: 16, containLabel: true };
        option.tooltip.trigger = 'item';
        option.tooltip.formatter = function (p) {
            var pct = payload.pcts && payload.pcts[p.dataIndex] !== undefined ? payload.pcts[p.dataIndex] : 0;
            return '<div class=zc-tip-title>' + esc(p.name) + '</div>'
                + tipRow('出现次数', p.value)
                + tipRow('占比', pct + '%');
        };
        option.legend = { show: false };
        option.dataZoom = [];
        option.xAxis = { type: 'value', show: false, max: 'dataMax' };
        option.yAxis = {
            type: 'category',
            inverse: true,
            data: cats,
            axisLine: { show: false },
            axisTick: { show: false },
            axisLabel: { color: '#5b5470', fontSize: 11 }
        };
        option.series = [{
            type: 'bar',
            data: vals,
            barMaxWidth: 14,
            itemStyle: {
                color: function (p) { return PALETTE[p.dataIndex % PALETTE.length]; },
                borderRadius: [0, 7, 7, 0]
            },
            label: { show: true, position: 'right', color: '#6b6480', fontSize: 10 }
        }];

        return option;
    }

    /* ------------------------------------------------------------------ *
     *  渲染调度
     * ------------------------------------------------------------------ */

    var BUILDERS = {
        line: buildLine,
        omitTrend: buildOmitTrend,
        omit: buildOmit,
        hot: buildHot,
        attribute: buildAttribute,
        bars: buildBars
    };

    function optionOf(payload) {
        var builder = BUILDERS[payload && payload.kind];
        return builder ? builder(payload) : null;
    }

    function mount(el) {
        if (!hasEcharts()) { return null; }
        var payload = payloadOf(el);
        if (!payload || !payload.kind || payload.kind === 'none') { return null; }
        var option = optionOf(payload);
        if (!option) { return null; }
        var chart = E.init(el, null, { renderer: 'canvas' });
        chart.setOption(option, true);
        var entry = { el: el, chart: chart, payload: payload };
        registry.push(entry);
        return entry;
    }

    /** 页面级初始化：扫描所有图表容器 */
    function init(root) {
        if (!hasEcharts()) { return; }
        var scope = root || document;
        var nodes = scope.querySelectorAll('[data-role="echarts"]');
        Array.prototype.forEach.call(nodes, function (el) {
            if (el.getAttribute('data-zc-mounted') === '1') { return; }
            el.setAttribute('data-zc-mounted', '1');
            mount(el);
        });
        bindResize();
    }

    function find(el) {
        for (var i = 0; i < registry.length; i++) {
            if (registry[i].el === el) { return registry[i]; }
        }
        return null;
    }

    /** 实时更新：替换数据并保持当前缩放区间 */
    function update(el, payload) {
        var entry = find(el);
        if (!entry) { return; }
        var option = optionOf(payload);
        if (!option) { return; }
        var zoom = entry.chart.getOption();
        var dz = zoom && zoom.dataZoom && zoom.dataZoom[0];
        if (dz && typeof dz.start === 'number' && option.dataZoom) {
            option.dataZoom.forEach(function (z) {
                z.start = dz.start;
                z.end = dz.end;
            });
        }
        entry.payload = payload;
        el.setAttribute('data-zc-chart', JSON.stringify(payload));
        entry.chart.setOption(option, true);
    }

    /** 维度切换：显示 / 隐藏某条序列 */
    function toggleSeries(el, name, on) {
        var entry = find(el);
        if (!entry) { return false; }
        entry.chart.dispatchAction({
            type: 'legendToggleSelect',
            name: name,
            selected: on
        });
        return true;
    }

    /** 重置区间缩放到默认窗口 */
    function resetZoom(el) {
        var entry = find(el);
        if (!entry) { return false; }
        var total = ax(entry.payload, 'issues').length;
        if (!total) { return false; }
        var range = entry.payload && entry.payload.defaultRange ? entry.payload.defaultRange : 0;
        var start = range > 0 && range < total ? Math.max(0, (total - range) / total * 100) : 0;
        entry.chart.dispatchAction({ type: 'dataZoom', start: start, end: 100 });
        return true;
    }

    /* ------------------------------------------------------------------ *
     *  响应式
     * ------------------------------------------------------------------ */

    var resizeTimer = null;
    function doResize() {
        for (var i = 0; i < registry.length; i++) {
            try { registry[i].chart.resize(); } catch (e) { /* 容器已卸载时忽略 */ }
        }
    }

    function bindResize() {
        if (bindResize.done) { return; }
        bindResize.done = true;
        window.addEventListener('resize', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(doResize, 120);
        });
        window.addEventListener('orientationchange', function () {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(doResize, 260);
        });
        if (window.ResizeObserver) {
            var ro = new window.ResizeObserver(function () {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(doResize, 120);
            });
            for (var i = 0; i < registry.length; i++) { ro.observe(registry[i].el); }
            window.zcResizeObserver = ro;
        }
    }

    window.ZCECharts = {
        init: init,
        update: update,
        toggleSeries: toggleSeries,
        resetZoom: resetZoom,
        resize: doResize,
        available: hasEcharts,
        version: '20261112d'
    };
})(window, document);
