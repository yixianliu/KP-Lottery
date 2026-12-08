/**
 * 福多多前台走势图 4.0 交互层
 *
 * 设计约束
 *  - 依赖 jQuery（由 layout/footer.html 在本脚本之前加载）与 zchart-echarts.js（可选）
 *  - 只做视图层的事：期数窗口、连线/遗漏开关、星期筛选、期号检索、
 *    底部遗漏统计实时重算、维度切换、开奖后自动同步
 *  - 数据一律来自服务端模型（TrendChartService），前端不自行推导统计口径
 *  - ECharts 不可用时静默降级：表格与筛选仍然完全可用
 *  - 无障碍：可点击控件均为原生 button/input，支持键盘聚焦
 */
(function ($) {
    'use strict';

    if (typeof $ === 'undefined') {
        return;
    }

    var ZC = {
        period: 0,        // 当前期数窗口
        window: 0,        // 服务端直出的最大期数
        available: 0,     // 彩种可用总期数
        weekday: '',      // 星期筛选
        keyword: '',      // 期号检索
        hidden: {},       // seriesKey => 是否隐藏
        code: '3d',       // 彩种代码
        chart: 'hmfb',    // 图表代码
        lastIssue: '',    // 页面内最新期号（自动同步比对基准）
        autoTimer: null,  // 自动同步定时器
        autoDelay: 60000  // 自动同步间隔（毫秒）
    };

    /** 期数切换跨页时保留筛选状态 */
    var STATE_KEY = 'fc:zc:state';

    /* 表尾柱状图可用高度（px）——与 zchart-3d-tufb-ref.css 的 .zc-stat-bar 高度、
       以及服务层 TrendFieldContractService::BAR_AREA 三方保持一致。
       对标站 3d345.com：60px 单元格内容高 - 数字块 17px = 43px 柱区。 */
    var BAR_AREA = 43;

    function num(value, fallback) {
        var n = parseInt(value, 10);
        return isNaN(n) ? (fallback || 0) : n;
    }

    function esc(text) {
        return String(text === undefined || text === null ? '' : text)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/\x22/g, '&quot;');
    }

    /** 统一的轻提示 */
    function toast(page, message) {
        var box = page.find('.zc-toast');
        if (!box.length) {
            box = $('<div class="zc-toast" role="status" aria-live="polite"></div>');
            page.append(box);
        }
        box.text(message).addClass('is-on');
        clearTimeout(box.data('timer'));
        box.data('timer', setTimeout(function () {
            box.removeClass('is-on');
        }, 2400));
    }

    /** 记住 / 恢复筛选状态（跨页期数切换不丢条件） */
    function saveState(page) {
        try {
            window.sessionStorage.setItem(STATE_KEY, JSON.stringify({
                weekday: ZC.weekday,
                keyword: ZC.keyword,
                lines: page.find('[data-ctrl="lines"]').prop('checked'),
                omit: page.find('[data-ctrl="omit"]').prop('checked'),
                chart: ZC.chart
            }));
        } catch (e) {
            // 隐私模式下 sessionStorage 不可用，忽略
        }
    }

    function restoreState(page) {
        var raw = null;
        try {
            raw = window.sessionStorage.getItem(STATE_KEY);
            window.sessionStorage.removeItem(STATE_KEY);
        } catch (e) {
            raw = null;
        }
        if (!raw) {
            return;
        }
        try {
            var s = JSON.parse(raw);
            if (!s || s.chart !== ZC.chart) {
                return;
            }
            ZC.weekday = s.weekday || '';
            ZC.keyword = s.keyword || '';
            if (s.weekday) {
                page.find('[data-ctrl="weekday"] button').each(function () {
                    var on = ($(this).attr('data-weekday') || '') === s.weekday;
                    $(this).toggleClass('on', on);
                });
            }
            if (s.keyword) {
                page.find('[data-ctrl="search"]').val(s.keyword);
            }
            if (s.lines === false) {
                page.find('[data-ctrl="lines"]').prop('checked', false);
            }
            if (s.omit === false) {
                page.find('[data-ctrl="omit"]').prop('checked', false);
            }
        } catch (e) {
            // 忽略损坏的状态
        }
    }

    /* ------------------------------------------------------------------ *
     *  走势数据网格（号码分布 / 遗漏分布）
     * ------------------------------------------------------------------ */
    function initGrid(page) {
        var table = page.find('.zc-table').first();
        if (!table.length) {
            return;
        }
        // 号码分布（hmfb）对标 3d345.com：号码分布不连线，其余 5 组连线；不显示遗漏数字
        var isHmfb = page.attr('data-chart') === 'hmfb';
        // 分布图（tu-fb）对标 3d345.com data-line-groups：组选号码(zx)不连线，
        // 连接 bai/shi/ge/oddCount/bigCount 5 组，线色 red/red/red/gray/gray。
        var isTufb = page.attr('data-code') === '3d' && page.attr('data-chart') === 'tu-fb';
        // 【2026-11-24】常用分布图 5 子版块：连线口径逐页对齐对标站 data-line-groups
        // tu-zx=[]（不连线）；tu-hz=sum/sumTail/sumJo/sumDx 4 组（红/红/蓝/红）；
        // tu-kj=span/spanJo/spanDx 3 组（红/蓝/红）；tu-lh=connect 3 组（红/蓝/红）。
        var distChart = page.attr('data-code') === '3d'
            ? (page.attr('data-chart') || '') : '';
        var isDistNoLine = distChart === 'tu-zx';
        var isDistHz = distChart === 'tu-hz';
        var isDistKj = distChart === 'tu-kj';
        var isDistLh = distChart === 'tu-lh';
        var isDistGroup = isDistHz || isDistKj || isDistLh;
        // 开奖走势（kjfb）对标 3d345.com data-line-groups：8 组连线
        //   bai / shi / ge / sum / span / joRatio / type（红）+ shape（蓝），
        //   0-9分布(dist) 不连线（与对标站一致）。
        var isKjfb = page.attr('data-code') === '3d' && page.attr('data-chart') === 'kjfb';
        // 遗漏折线图开奖数据（line-hmfb）对标 3d345.com data-line-groups：
        //   bai(红) / shi(蓝) / ge(红) / zxSame(蓝) 四组连线，
        //   组选号码(dist) / 奇数(oddCount) / 大数(bigCount) / 定位相同(dwSame) 不连线。
        var isLineHmfb = page.attr('data-code') === '3d' && page.attr('data-chart') === 'line-hmfb';

        // ---- 固定列偏移自适应（对标 3d345.com updateStickyOffsets） ----
        // 从第一个数据行测量真实宽度：期号恒 left:0，奖号 left = 期号列实际宽度。
        // 避免横向滚动时两列之间出现缝隙、重叠或相互遮挡。
        var updateStickyOffsets = function () {
            // 必须取可见行：被星期/期号区间筛掉的行是 display:none，offsetWidth 为 0，
            // 用它会把奖号列的粘滞偏移算成 0，反而压到期号列上。
            var firstRow = table.find('tbody tr.zc-row:not(.is-hidden)').first();
            if (!firstRow.length) { firstRow = table.find('tbody tr.zc-row').first(); }
            if (!firstRow.length || !page[0]) { return; }
            var acc = 0;
            var offsets = [];
            firstRow.find('td.zc-sticky').each(function () {
                offsets.push(acc);
                acc += this.offsetWidth || 0;
            });
            // 量不到真实宽度时撤掉变量，让 CSS 的 var(--zc-issue-w) 兜底生效
            if (offsets.length > 1 && offsets[1] > 0) {
                page[0].style.setProperty('--zc-sticky-prize-left', offsets[1] + 'px');
            } else {
                page[0].style.removeProperty('--zc-sticky-prize-left');
            }
            // 第 3 个固定列（3d/tu-fb 的「和值」）：left = 期号 + 奖号实际宽度
            if (offsets.length > 2 && offsets[2] > 0) {
                page[0].style.setProperty('--zc-sticky-metric-left', offsets[2] + 'px');
            } else {
                page[0].style.removeProperty('--zc-sticky-metric-left');
            }

            /* 表头双行粘滞：实测「分组行」高度写入 --zc-head-row-h，
               数字标签行（tr.zc-th-digit）以该值作为 sticky top，
               贴在分组行正下方，两行表头互不遮挡（对标站只做横向粘滞，
               此处为可用性补齐）。取不带 rowspan 的分组行表头测量，
               避免把跨两行的期号/奖号/和值表头高度算进来。 */
            var headH = 0;
            var headCells = table.find('thead tr.zc-th-group th:not([rowspan])');
            if (!headCells.length && (isKjfb || isLineHmfb)) {
                // kjfb / line-hmfb 是 3 行表头，分组行 th 全部带 rowspan=1/2，
                // 上面的选择器量不到；只取 rowspan=1 的分区表头（跨 2 行的量出来是双倍高）。
                headCells = table.find('thead tr.zc-th-group th[data-section][rowspan="1"]');
            }
            headCells.each(function () {
                var h = this.offsetHeight || 0;
                if (h > headH) { headH = h; }
            });
            if (headH > 0) {
                page[0].style.setProperty('--zc-head-row-h', headH + 'px');
            }
        };

        // ---- 分组列区间（对标 3d345.com data-line-groups） ----
        // hmfb 照抄对标站 5 组：bai / shi / ge / type / shape（offset 10/20/30/40/45），
        // 明确排除第一组「号码分布」(dist)：该字段命中球不连线。
        // 非 hmfb 保持原逻辑：只连数字走势分组，跳过衍生指标 / 类型 / 形态。
        var groupRanges = function (t) {
            var ranges = [];
            /* 对标站 data-line-groups 为空的页面不画折线（热温冷 / 邻孤传等） */
            if (t.attr('data-no-lines') === '1') { return []; }
            /* 大乐透字段契约页：服务端带来自对标站 data-line-groups 的分区名单，
               只连这些分区；通用分区逻辑会把派生属性列也画上线，与目标站不符。 */
            var lineDims = (t.attr('data-line-dims') || '').split(',').filter(Boolean);
            if (lineDims.length) {
                var labelDims = [];
                t.find('thead tr').each(function () {
                    var rowDims = [];
                    $(this).find('th[data-dim]').each(function () { rowDims.push($(this).attr('data-dim') || ''); });
                    if (rowDims.length > labelDims.length) { labelDims = rowDims; }
                });
                var rr = [], k0 = 0;
                while (k0 < labelDims.length) {
                    var d0 = labelDims[k0], k1 = k0;
                    while (k1 < labelDims.length && labelDims[k1] === d0) { k1++; }
                    if (d0 && lineDims.indexOf(d0) >= 0) { rr.push([k0, k1]); }
                    k0 = k1;
                }
                if (rr.length) { return rr; }
            }
            /* kjfb（对标站开奖走势）：连线分组按【列标签行的 data-dim】切分，
               而不是按分区 colspan：奖号走势 30 列要拆成 百位/十位/个位 3 组，
               指标区 3 列要拆成 和值/跨度/奇偶比 3 组，0-9分布(dist) 不连线。 */
            if (isKjfb) {
                var dims = [];
                t.find('thead tr').eq(2).find('th[data-dim]').each(function () {
                    dims.push($(this).attr('data-dim') || '');
                });
                var i = 0;
                while (i < dims.length) {
                    var d = dims[i];
                    var j = i;
                    while (j < dims.length && dims[j] === d) { j++; }
                    if (d && d !== 'dist') { ranges.push([i, j]); }
                    i = j;
                }
                if (ranges.length) { return ranges; }
            }
            /* line-hmfb（对标站遗漏折线图开奖数据）只连 data-line-groups 声明的 4 组：
               bai / shi / ge / zxSame；其余维度（dist / oddCount / bigCount / dwSame）
               全部跳过。沿用列标签行 data-dim 连续段切分，自动适配列序调整。 */
            if (isLineHmfb) {
                var lhDims = [];
                t.find('thead tr').eq(2).find('th[data-dim]').each(function () {
                    lhDims.push($(this).attr('data-dim') || '');
                });
                var LH_LINE_DIMS = ['bai', 'shi', 'ge', 'zxSame'];
                var lhRanges = [];
                var li = 0;
                while (li < lhDims.length) {
                    var ld = lhDims[li];
                    var lj = li;
                    while (lj < lhDims.length && lhDims[lj] === ld) { lj++; }
                    if (LH_LINE_DIMS.indexOf(ld) >= 0) { lhRanges.push([li, lj]); }
                    li = lj;
                }
                if (lhRanges.length) { return lhRanges; }
            }
            /* 常用分布图 4 子版块：按列标签行 data-dim 连续段切分，
               与对标站 data-line-groups 的 dim 顺序一致；tu-zx 对标站为空数组。 */
            if (isDistNoLine) { return []; }
            if (isDistGroup) {
                var ddims = [];
                t.find('thead tr').eq(1).find('th[data-dim]').each(function () {
                    ddims.push($(this).attr('data-dim') || '');
                });
                var dr = [];
                var di = 0;
                while (di < ddims.length) {
                    var dd = ddims[di];
                    var dj = di;
                    while (dj < ddims.length && ddims[dj] === dd) { dj++; }
                    if (dd) { dr.push([di, dj]); }
                    di = dj;
                }
                if (dr.length) { return dr; }
            }
            var acc = 0;
            var zoneIdx = 0;
            t.find('thead .zc-th-group th.zc-th-zone').each(function () {
                var th = $(this);
                var span = parseInt(th.attr('colspan'), 10) || 0;
                if (span > 0) {
                    var skip = th.hasClass('zc-th-zone--metric')
                        || (isHmfb && zoneIdx === 0)
                        // tu-fb：组选号码分区（data-section 以 zx 结尾，对标站该组不连线）
                        || (isTufb && /zx$/i.test(th.attr('data-section') || ''))
                        || (!isHmfb && !isTufb && (th.hasClass('zc-th-zone--type') || th.hasClass('zc-th-zone--shape')));
                    if (!skip) {
                        ranges.push([acc, acc + span]);
                    }
                    acc += span;
                    zoneIdx++;
                }
            });
            if (!ranges.length) {
                ranges.push([0, t.find('tbody tr.zc-row').first().find('td.col-digit').length]);
            }
            return ranges;
        };

        // 照抄对标站 data-line-groups 的 color 顺序：
        // hmfb：bai=blue / shi=red / ge=blue / type=red / shape=blue。
        // tu-fb：bai/shi/ge=red / oddCount/bigCount=gray（组选不连，故 5 组）。
        // line-hmfb：bai=red / shi=blue / ge=red / zxSame=blue（对标站 data-line-groups）。
        // 与 CSS 中该组圆球色严格同源，保证线色与圆形框一致。
        var LINE_COLORS = isTufb
            ? ['#e74c3c', '#e74c3c', '#e74c3c', '#95a5a6', '#95a5a6']
            : (isDistHz
                ? ['#e74c3c', '#e74c3c', '#3498db', '#e74c3c']
                : (isDistKj || isDistLh
                    ? ['#e74c3c', '#3498db', '#e74c3c']
                    : (isKjfb
                        ? ['#e74c3c', '#e74c3c', '#e74c3c', '#e74c3c', '#e74c3c', '#e74c3c', '#e74c3c', '#3498db']
                        : (isLineHmfb
                            ? ['#e74c3c', '#3498db', '#e74c3c', '#3498db']
                            : ['#3498db', '#e74c3c', '#3498db', '#e74c3c', '#3498db']))));

        var appendLine = function (svgNode, from, to, groupIdx, colorOverride) {
            var line = document.createElementNS('http://www.w3.org/2000/svg', 'line');
            line.setAttribute('x1', from.x);
            line.setAttribute('y1', from.y);
            line.setAttribute('x2', to.x);
            line.setAttribute('y2', to.y);
            line.style.stroke = (colorOverride && colorOverride[groupIdx])
                ? colorOverride[groupIdx]
                : LINE_COLORS[groupIdx % LINE_COLORS.length];
            svgNode.appendChild(line);
        };

        // ---- SVG 折线连线（对标 3d345.com computeLines） ----
        // 契约：相邻两期（上下行）的命中球必须连线，不要求同列 / 相同数字。
        // 每个分组内，当前行的每个球连到上一行 x 距离最近的球，形成逐期折线；
        // 分组间不交叉连线，线色与该组圆球同色（LINE_COLORS / --red / --blue）。
        var drawLineLayer = function () {
            page.find('[data-role="line-layer"]').each(function () {
                var svg = $(this);
                var tableWrap = svg.parent();
                var t = tableWrap.find('table').first();
                if (!t.hasClass('is-lines')) { svg.empty(); return; }
                setTimeout(function () {
                    /* 必须在延时回调内清空：多次 drawn.zc 会在上一个回调执行前各排一次队，
                       若只在回调外清空，后执行的回调会重复追加整组线段（线与线重叠但 DOM 翻倍）。 */
                    svg.empty();
                    var cssColors = { red: '#e74c3c', blue: '#3498db', green: '#16a34a', gray: '#95a5a6', orange: '#f39c12' };
                    var lineColors = (t.attr('data-line-colors') || '').split(',').filter(Boolean)
                        .map(function (c) { return cssColors[c] || c; });
                    var wrapRect = tableWrap[0].getBoundingClientRect();
                    svg.attr('width', Math.ceil(wrapRect.width));
                    svg.attr('height', Math.ceil(wrapRect.height));
                    var ranges = groupRanges(t);
                    var prev = ranges.map(function () { return []; });
                    t.find('tbody tr.zc-row').each(function () {
                        var tr = $(this);
                        var curr = ranges.map(function () { return []; });
                        var shown = !tr.hasClass('is-hidden') && !tr.hasClass('is-dim');
                        var pushPoint = function (col, el) {
                            if (isNaN(col)) { return; }
                            var gi = -1;
                            for (var g = 0; g < ranges.length; g++) {
                                if (col >= ranges[g][0] && col < ranges[g][1]) { gi = g; break; }
                            }
                            if (gi < 0) { return; }
                            var rect = el.getBoundingClientRect();
                            curr[gi].push({
                                x: rect.left - wrapRect.left + rect.width / 2,
                                y: rect.top - wrapRect.top + rect.height / 2
                            });
                        };
                        if (shown) {
                            /* 数据列起点必须取「第一个数据格在行内的列号」，不能用 zc-sticky 的格数：
                               kjfb 前 3 列 / line-hmfb 前 4 列都只有期号列带 zc-sticky，
                               其余固定列靠 nth-child 粘滞；用类名计数会把连线整体左移 2~3 列。 */
                            var firstDataCell = tr.find('td.col-digit, td.zc-cell').first();
                            var fixedCount = firstDataCell.length
                                ? firstDataCell[0].cellIndex
                                : tr.find('td.zc-sticky').length;
                            /* 命中格类名按页面族分流：
                               字段契约页（tu-fb 等）= col-digit；复刻页 / 升级版子模块 = zc-cell。
                               两种都要收集，否则复刻页（hmfb）的百/十/个位连线会整段丢失
                               （对标站 hmfb 为 bai/shi/ge/type/shape 五组连线）。 */
                            /* 显式 data-line-dims 的页面按 data-hit 收集所有命中格，
                               中文类别列（col-cat）也要参与折线；其余页面沿用旧选择器。 */
                            var dimsAttr = t.attr('data-line-dims') || '';
                            var hitCells = dimsAttr
                                ? tr.find('td[data-hit="1"].is-hit')
                                : tr.find('td.col-digit.is-hit, td.zc-cell.is-hit');
                            hitCells.each(function () {
                                pushPoint($(this).index() - fixedCount, this);
                            });
                            // hmfb：类型 / 形态命中标签也参与连线（对标站 type / shape 组）
                            if (isHmfb) {
                                tr.find('td.zc-cat').each(function (idx) {
                                    if ($(this).find('.zc-chip').length) {
                                        pushPoint(40 + idx, this);
                                    }
                                });
                            }
                        }
                        for (var g = 0; g < ranges.length; g++) {
                            if (!prev[g].length || !curr[g].length) { continue; }
                            for (var k = 0; k < curr[g].length; k++) {
                                var best = null;
                                var bestDist = Infinity;
                                for (var p = 0; p < prev[g].length; p++) {
                                    var d = Math.abs(prev[g][p].x - curr[g][k].x);
                                    if (d < bestDist) { bestDist = d; best = prev[g][p]; }
                                }
                                if (best && Math.abs(curr[g][k].y - best.y) < 80) {
                                    appendLine(svg[0], best, curr[g][k], g, lineColors);
                                }
                            }
                        }
                        prev = curr;
                    });
                }, 30);
            });
        };

        // 统一触发重绘事件
        var triggerRedraw = function () { page.trigger('drawn.zc'); };
        page.on('drawn.zc', function () { drawLineLayer(); });

        var rows = table.find('tbody .zc-row');
        var total = rows.length;

        ZC.window = num(page.attr('data-window'), total);
        ZC.available = num(page.attr('data-available'), total);
        ZC.period = Math.min(num(page.attr('data-period'), 60), ZC.window || total);

        if (num(page.attr('data-lines'), 0) === 1) {
            table.addClass('is-lines');
        }
        // hmfb 只显示圆形命中球，不显示遗漏数字
        if (!isHmfb) {
            table.addClass('is-omit');
        }

        // 初始测量固定列宽度并绘制连线；窗口尺寸变化时重算（对标站 ResizeObserver 语义）
        updateStickyOffsets();
        $(window).on('resize.zc', function () {
            updateStickyOffsets();
            triggerRedraw();
        });
        // 字体加载完成后表头实际高度可能变化（表头双行粘滞依赖实测行高）→ 再测一次
        if (document.fonts && document.fonts.ready && document.fonts.ready.then) {
            document.fonts.ready.then(function () {
                updateStickyOffsets();
            })['catch'](function () {});
        }
        triggerRedraw();

        // 单元格索引缓存，避免统计时反复遍历 DOM
        var cellCache = [];
        rows.each(function () {
            var list = [];
            /* 命中格类名按页面族分流：字段契约页（tu-fb 等）= col-digit，
               复刻页 / 升级版子模块 = zc-cell。两种都要收集，
               否则复刻页的表尾统计（出现次数 / 遗漏）永远算不出值。 */
            /* 3d/hmfb 的「类型 / 形态」10 列同样带 data-hit / data-omit，
               与号码列一起构成对标站 50 列统计矩阵。 */
            $(this).find('.col-digit, .zc-cell, .zc-cat[data-hit]').each(function () {
                list.push({
                    hit: num($(this).attr('data-hit'), 0),
                    omit: num($(this).attr('data-omit'), 0)
                });
            });
            cellCache.push({
                el: $(this),
                cells: list,
                issue: $(this).attr('data-issue') || '',
                weekday: $(this).attr('data-weekday') || ''
            });
        });

        /** 统计单列：出现次数 / 当前遗漏 / 上期遗漏 / 平均遗漏 / 最大遗漏 / 最大连出 */
        function statColumn(index, visible) {
            var count = 0, maxOmit = 0, curOmit = 0, lastOmit = 0;
            var gapSum = 0, streak = 0, maxRun = 0, pending = 0, seen = false;

            for (var i = 0; i < visible.length; i++) {
                var cell = visible[i].cells[index];
                if (!cell) { continue; }
                if (cell.hit === 1) {
                    count++;
                    /* 与服务端 TrendChartService::columnStats 同口径：
                       首个命中的前导遗漏在窗口外已开始累计，属不完整间隔，不进入平均值。 */
                    if (seen) { gapSum += pending; }
                    seen = true;
                    lastOmit = pending;
                    pending = 0;
                    streak++;
                    if (streak > maxRun) { maxRun = streak; }
                    curOmit = 0;
                } else {
                    streak = 0;
                    pending = cell.omit;
                    curOmit = cell.omit;
                    if (cell.omit > maxOmit) { maxOmit = cell.omit; }
                }
            }
            var avgOmit = count > 0 ? Math.round(gapSum / count) : 0;
            return {
                count: count,
                maxOmit: maxOmit,
                curOmit: curOmit,
                lastOmit: lastOmit,
                avgOmit: avgOmit,
                maxRun: maxRun,
                /* 欲出几率 = 当前遗漏 / 平均遗漏（服务层 columnStats 同口径，四舍五入到整数），
                   kjfb 表尾「欲出几率」行随期数窗口实时重算需要该键。 */
                expectedRate: avgOmit > 0 ? Math.round(curOmit / avgOmit) : 0
            };
        }

        /** 当前生效的行（期数窗口 + 星期筛选 + 期号检索） */
        function visibleRows() {
            var out = [];
            for (var i = 0; i < cellCache.length; i++) {
                var row = cellCache[i];
                if (row.el.hasClass('is-hidden')) { continue; }
                if (ZC.weekday && row.weekday !== ZC.weekday) { continue; }
                if (ZC.keyword && row.issue.indexOf(ZC.keyword) === -1) { continue; }
                out.push(row);
            }
            return out;
        }

        /** 重算底部统计（仅统计当前可见窗口） */
        function refreshStats() {
            var visible = visibleRows();
            if (!visible.length) { return; }
            var cols = visible[0].cells.length;
            /* 1:1 复刻对标站 StatRow：出现次数行附 6px 柱状图，
               柱高按当前可见窗口内出现次数最大值归一化，随筛选实时重算。
               适用：dlt 字段契约页 + 福彩3D 号码分布(hmfb) / 分布图(tu-fb)。 */
            var is3d = page.attr('data-code') === '3d';
            var isHmfbTable = is3d && page.attr('data-chart') === 'hmfb';
            var isTufbTable = is3d && page.attr('data-chart') === 'tu-fb';
            var isKjfbTable = is3d && page.attr('data-chart') === 'kjfb';
            var isLineHmfbTable = is3d && page.attr('data-chart') === 'line-hmfb';
            var isDltHmfbTable = page.attr('data-code') === 'dlt' && page.attr('data-chart') === 'hmfb';
            var isDistTable = is3d && /^tu-(fb|zx|hz|kj|lh)$/.test(page.attr('data-chart') || '');
            // 成对 / 大小：目标站同样有单行柱状统计，但不走分布图的其它口径
            var isCompactStatTable = is3d && /^tu-(cd|dx)$/.test(page.attr('data-chart') || '');
            // 单行 StatRow（数字 + 柱图）：3D 号码分布(hmfb)、常用分布图 5 子版块与大乐透号码分布同款结构。
            // 注意：hmfb 必须走此分支，否则 $td.text() 会抹掉模板里的 stat-bar 柱图 DOM。
            var statSingleRow = isHmfbTable || isTufbTable || isDltHmfbTable || isDistTable || isCompactStatTable;
            var replica = (page.attr('data-field-contract') === '1' && page.attr('data-code') === 'dlt') || isHmfbTable || isTufbTable || isKjfbTable || isDistTable || isCompactStatTable;
            var cached = [];
            var maxCount = 0;
            if (replica) {
                for (var c = 0; c < cols; c++) {
                    cached[c] = statColumn(c, visible);
                    if (cached[c].count > maxCount) { maxCount = cached[c].count; }
                }
            }
            table.find('.zc-stat').each(function () {
                var col = num($(this).attr('data-col'), -1);
                var kind = $(this).attr('data-stat');
                if (col < 0 || col >= cols) { return; }
                var stat = replica ? cached[col] : statColumn(col, visible);
                if (!stat) { return; }
                var $td = $(this);
                /* tu-fb 表尾为对标站 StatRow 单行口径，单元格内含嵌套结构：
                     <div class="zc-stat-cell">
                       <p class="zc-stat-count">N</p>
                       <div class="zc-stat-bar"><i class="zz zz-red" style="height:NNpx"></i></div>
                     </div>
                   只能改内部数字与柱高，整体覆盖文本会摧毁柱状图。 */
                if (statSingleRow && kind === 'count') {
                    $td.find('.zc-stat-count').text(stat.count);
                    var $bar = $td.find('.zc-stat-bar i, .zc-stat-bar .zz').first();
                    if ($bar.length) {
                        if ($bar.hasClass('zz')) {
                            /* 3d/hmfb StatRow：对标站按百分比给柱高，柱区 43px 由 CSS 决定 */
                            var barPct = stat.count > 0
                                ? Math.max(1, Math.round(stat.count / (maxCount || 1) * 10000) / 100)
                                : 0;
                            $bar.css('height', barPct + '%');
                        } else {
                            var barH = stat.count > 0
                                ? Math.max(1, Math.round(stat.count / (maxCount || 1) * BAR_AREA))
                                : 0;
                            $bar.css('height', barH + 'px');
                        }
                    }
                    return;
                }
                /* kjfb 表尾「出现次数」行同为对标站 StatRow 单行口径（数字 + 6px 柱图），
                   只能改内部数字与柱高，整体覆盖文本会摧毁柱状图。 */
                if ((isKjfbTable || isLineHmfbTable) && kind === 'count') {
                    $td.find('.zc-stat-count').text(stat.count);
                    var barPct = stat.count > 0
                        ? Math.max(1, Math.round(stat.count / (maxCount || 1) * 100))
                        : 0;
                    $td.find('.zc-stat-bar i').css('height', barPct + '%');
                    return;
                }
                $td.text(typeof stat[kind] === 'undefined' ? '' : stat[kind]);
            });
            /* 表尾标签「共 N 期」随当前可见窗口实时更新（对标站为静态 SSR 值） */
            if (statSingleRow) {
                var lbl = table.find('tr.zc-tfoot-row--count .zc-tfoot-label');
                if (lbl.length) {
                    lbl.html('共 ' + visible.length + ' 期<br>出现次数');
                }
            }
        }

        /** 刷新控制栏右侧的统计摘要 */
        function refreshMeta() {
            var meta = page.find('[data-role="meta"]');
            if (!meta.length) { return; }
            var visible = visibleRows().length;
            var scope = ZC.weekday ? ('星期' + ZC.weekday) : '全周';
            meta.text('共 ' + ZC.available + ' 期 · 当前显示 ' + visible + ' 期（' + scope + '）');
        }

        /** 每 5 条可见数据行补一条灰色横线。
            纯 CSS :nth-child 会把期数窗口隐藏的行一起计数，切换窗口后横线间距漂移，
            因此按当前可见行重新打标（第 6 / 11 / 16 … 行顶部）。 */
        function refreshGuideLines() {
            var vis = visibleRows();
            for (var i = 0; i < cellCache.length; i++) {
                cellCache[i].el.removeClass('zc-guide-split');
            }
            for (var v = 5; v < vis.length; v += 5) {
                vis[v].el.addClass('zc-guide-split');
            }
        }

        /** 应用星期 / 期号筛选 */
        function applyFilters() {
            for (var i = 0; i < cellCache.length; i++) {
                var row = cellCache[i];
                var hit = true;
                if (ZC.weekday && row.weekday !== ZC.weekday) { hit = false; }
                if (ZC.keyword && row.issue.indexOf(ZC.keyword) === -1) { hit = false; }
                row.el.toggleClass('is-dim', !hit);
                row.el.toggleClass('is-match', !!ZC.keyword && hit);
            }
            refreshGuideLines();
            refreshStats();
            refreshMeta();
            triggerRedraw();
        }

        /** 应用期数窗口 */
        function applyPeriod(n) {
            ZC.period = Math.max(1, Math.min(n, ZC.window || total));
            var cutoff = cellCache.length - ZC.period;
            for (var i = 0; i < cellCache.length; i++) {
                cellCache[i].el.toggleClass('is-hidden', i < cutoff);
            }
            applyFilters();
        }

        // ---- 期数切换 ----
        page.find('[data-ctrl="period"]').on('click', 'button:not(.is-off)', function () {
            var target = num($(this).attr('data-period'), ZC.period);
            /* 【2026-12-01】走势图详情页禁用点击刷新：原逻辑在超出直出窗口时通过
               ?limit= 整页跳转，点击控制栏即重载页面；现统一在客户端切换高亮，
               可见期数仍由 applyPeriod 在本地窗口内裁剪，不再导航。 */
            if (target > ZC.window && ZC.window > 0) {
                target = ZC.window;
            }
            page.find('[data-ctrl="period"] button').removeClass('on');
            $(this).addClass('on');
            applyPeriod(target);
            // 图表区间缩放同步到新的期数窗口
            if (window.ZCECharts) {
                page.find('[data-role="echarts"]').each(function () {
                    window.ZCECharts.resetZoom(this);
                });
            }
        });

        // ---- 连线 / 遗漏开关 ----
        page.find('[data-ctrl="lines"]').on('change', function () {
            table.toggleClass('is-lines', !!this.checked);
            triggerRedraw();
        });
        page.find('[data-ctrl="omit"]').on('change', function () {
            table.toggleClass('is-omit', !!this.checked);
        });

        // ---- 星期筛选 ----
        page.find('[data-ctrl="weekday"]').on('click', 'button', function () {
            page.find('[data-ctrl="weekday"] button').removeClass('on');
            $(this).addClass('on');
            ZC.weekday = $(this).attr('data-weekday') || '';
            applyFilters();
        });

        // ---- 期号检索 ----
        var searchTimer = null;
        page.find('[data-ctrl="search"]').on('input', function () {
            var value = $(this).val() || '';
            clearTimeout(searchTimer);
            searchTimer = setTimeout(function () {
                ZC.keyword = value.replace(/\\s+/g, '');
                applyFilters();
            }, 180);
        });

        // ---- 自定义期号范围筛选 ----
        page.find('[data-ctrl="range-apply"]').on('click', function () {
            var scope = $(this).closest('.zc-range');
            var start = (scope.find('[data-ctrl="range-start"]').val() || '').replace(/\s+/g, '');
            var end = (scope.find('[data-ctrl="range-end"]').val() || '').replace(/\s+/g, '');
            for (var i = 0; i < cellCache.length; i++) {
                var issue = cellCache[i].issue;
                var hit = true;
                if (start && issue < start) { hit = false; }
                if (end && issue > end) { hit = false; }
                cellCache[i].el.toggleClass('is-hidden', !hit);
            }
            refreshGuideLines();
            refreshStats();
            refreshMeta();
            triggerRedraw();
        });

        // 回车快速应用
        page.find('[data-ctrl="range-start"], [data-ctrl="range-end"]').on('keypress', function (e) {
            if (e.which === 13) {
                e.preventDefault();
                page.find('[data-ctrl="range-apply"]').click();
            }
        });

        applyPeriod(ZC.period);

        /**
         * 追加新开奖行（开奖后自动同步用）
         *
         * 新行追加到表格末尾（期号升序），随后重新应用期数窗口，
         * 保证可见期数恒定为用户选择值，并同步刷新底部遗漏统计。
         */
        function appendRows(newRows) {
            if (!newRows || !newRows.length) { return 0; }
            var body = table.find('tbody');
            var added = 0;
            /* 列口径守卫：增量行的列数必须与当前表格一致。
               字段契约页（tu-fb 等 48 列契约表格）与 /api/trend/chart 返回的 registry 行
               （30 列）不同源，直接追加会整行列错位；此时退回整页刷新，
               保证表格始终与服务端渲染一致（不破坏 1:1 复刻的列结构）。 */
            var expectCols = cellCache.length ? cellCache[0].cells.length : 0;
            for (var r = 0; r < newRows.length; r++) {
                var rc = (newRows[r].cells || []).length;
                var fc = (newRows[r].fieldCells || []).length;
                if (expectCols && rc !== expectCols && fc !== expectCols) {
                    /* 【2026-12-01】列数不一致时只跳过本次增量追加，禁止整页 reload。 */
                    return 0;
                }
            }
            for (var i = 0; i < newRows.length; i++) {
                var row = newRows[i];
                var el = $(renderRow(page, row, cellCache.length));
                body.append(el);
                var list = [];
                el.find('.col-digit, .zc-cell, .zc-cat[data-hit]').each(function () {
                    list.push({
                        hit: num($(this).attr('data-hit'), 0),
                        omit: num($(this).attr('data-omit'), 0)
                    });
                });
                cellCache.push({
                    el: el,
                    cells: list,
                    issue: row.issue || '',
                    weekday: row.weekday || ''
                });
                added++;
            }
            if (added) {
                applyPeriod(ZC.period);
            }
            return added;
        }

        // 供自动同步模块调用
        page.data('zcGrid', {
            append: appendRows,
            refresh: function () {
                refreshStats();
                refreshMeta();
            }
        });

        // ---- 复制数据（TSV，可直接粘进 Excel）----
        page.find('[data-act="copy"]').on('click', function () {
            var head = [];
            table.find('thead tr').each(function () {
                head.push($(this).children('th').map(function () {
                    return $(this).text().trim();
                }).get().join('\t'));
            });
            var lines = head.slice(0);
            table.find('tbody .zc-row:not(.is-hidden)').each(function () {
                lines.push($(this).children('td').map(function () {
                    return $(this).text().trim().replace(/\\s+/g, '');
                }).get().join('\t'));
            });
            var text = lines.join('\n');
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function () {
                    toast(page, '已复制 ' + (lines.length - head.length) + ' 期数据');
                }, function () {
                    fallbackCopy(page, text);
                });
            } else {
                fallbackCopy(page, text);
            }
        });

        function fallbackCopy(page, text) {
            var area = $('<textarea></textarea>').val(text).css({ position: 'fixed', left: '-9999px' });
            $('body').append(area);
            area[0].select();
            try {
                document.execCommand('copy');
                toast(page, '已复制图表数据');
            } catch (e) {
                toast(page, '复制失败，请手动选择表格内容');
            }
            area.remove();
        }

        // 滚动容器滚动时 SVG 位置同步
        page.find('[data-role="scroll"]').on('scroll', function () {
            triggerRedraw();
        });

        // 初始化绘制一次
        triggerRedraw();
    }

    /** 类型 / 形态单元格（与模板 zc-chip 结构保持一致） */
    function typeShapeCells(page, row) {
        var out = '';
        var types = page.attr('data-type-dict') ? page.attr('data-type-dict').split(',') : [];
        var shapes = page.attr('data-shape-dict') ? page.attr('data-shape-dict').split(',') : [];
        // 与 trend/chart.html 一致：仅 hmfb 在类型/形态首列打分区标记（竖线贯穿）
        var zoneStart = page.attr('data-chart') === 'hmfb';
        var i;
        /* 3d/hmfb 增量行：服务层已下发 typeCells / shapeCells（含逐列真实遗漏），
           必须与 SSR 行同口径输出 data-hit / data-omit，否则表尾统计会错位。 */
        var typeCells = row.typeCells || [];
        var shapeCells = row.shapeCells || [];
        for (i = 0; i < types.length; i++) {
            var tc = typeCells[i] || { label: types[i], hit: row.catType === types[i] ? 1 : 0, omit: 0 };
            out += '<td class="zc-cat' + (zoneStart && i === 0 ? ' st-zone-start' : '') +
                '" data-hit="' + (tc.hit ? 1 : 0) + '" data-omit="' + (tc.omit || 0) +
                '" data-ball-text="' + esc(tc.label) + '">' + (tc.hit
                ? '<span class="zc-chip zc-chip--type">' + esc(tc.label) + '</span>' : '') + '</td>';
        }
        for (i = 0; i < shapes.length; i++) {
            var sc = shapeCells[i] || { label: shapes[i], hit: row.catShape === shapes[i] ? 1 : 0, omit: 0 };
            out += '<td class="zc-cat' + (zoneStart && i === 0 ? ' st-zone-start' : '') +
                '" data-hit="' + (sc.hit ? 1 : 0) + '" data-omit="' + (sc.omit || 0) +
                '" data-ball-text="' + esc(sc.label) + '">' + (sc.hit
                ? '<span class="zc-chip zc-chip--shape">' + esc(sc.label) + '</span>' : '') + '</td>';
        }
        return out;
    }

    /** 生成与模板一致的数据行 HTML（分布类 / 数值类共用） */
    function renderRow(page, row, index) {
        var isHmfb = page.attr('data-chart') === 'hmfb';
        var isTufb = page.attr('data-code') === '3d' && page.attr('data-chart') === 'tu-fb';
        var balls = '';
        var i;
        if (isHmfb || isTufb) {
            // 对标站：奖号列是纯文本，绝不允许球溢出到号码分布列；
            // tu-fb 重复号（组三 / 豹子）整段加红底，与 SSR 的 prizeClass 同源。
            var nums = [];
            for (i = 0; i < (row.balls || []).length; i++) {
                nums.push(esc(row.balls[i].number));
            }
            balls = '<span class="zc-prize-text' + (isTufb ? (row.prizeClass || '') : '') + '">' +
                nums.join(',') + '</span>';
        } else {
            for (i = 0; i < (row.balls || []).length; i++) {
                balls += '<i class="zc-ball">' + esc(row.balls[i].number) + '</i>';
            }
        }
        var cells = '';
        /* 字段契约页（tu-fb 等 48 列契约表格）：行结构完全由服务层 fieldCells 决定
           （class / data-* 属性 / 命中球 HTML 三者一起下发），此处原样透传，
           保证增量行与 SSR 行逐字节一致。 */
        if (page.attr('data-field-contract') === '1' && (row.fieldCells || []).length) {
            // 字段契约页增量行：与 SSR 逐列一致。
            // 先输出 fieldMetrics（和值等指标固定列），再输出 fieldCells（48 列数据格）。
            if ((row.fieldMetrics || []).length) {
                for (var m = 0; m < row.fieldMetrics.length; m++) {
                    var metric = row.fieldMetrics[m];
                    var mcls = 'zc-td-metric zc-sticky zc-sticky--metric';
                    if (metric.label === '和值') { mcls += ' zc-metric--sum'; }
                    cells += '<td class="' + mcls + '">' +
                        (metric.value !== '' ? esc(metric.value) : '—') + '</td>';
                }
            }
            var fc = row.fieldCells;
            for (var f = 0; f < fc.length; f++) {
                cells += '<td class="' + fc[f].class + '" ' + fc[f].attrs + '>' + fc[f].html + '</td>';
            }
        } else if (isHmfb) {
            /* hmfb 复刻页（对标站 StatTable 口径，与 trend/chart.html 旧分支逐类名一致）：
               class="zc-cell[ is-hit][ is-omit][ is-up][ is-down][ is-multi]
                      [ st-dist|st-bai|st-shi|st-ge][ st-zone-start]"
               属性：data-col / data-hit / data-omit / data-ball-text
               命中内容：<span class="zc-hit-ball">N</span>（球色由 CSS nth-child 分区规则决定） */
            for (i = 0; i < (row.cells || []).length; i++) {
                var hcell = row.cells[i];
                var ci1 = i + 1;                       // 模板 volist 的 $ci 从 1 起
                var hcls = 'zc-cell';
                if (hcell.hit) { hcls += ' is-hit'; }
                if (hcell.omit) { hcls += ' is-omit'; }
                if (hcell.connUp) { hcls += ' is-up'; }
                if (hcell.connDown) { hcls += ' is-down'; }
                if (hcell.count > 1) { hcls += ' is-multi'; }
                hcls += (ci1 <= 10) ? ' st-dist'
                    : (ci1 <= 20) ? ' st-bai'
                    : (ci1 <= 30) ? ' st-shi' : ' st-ge';
                if (ci1 === 1 || ci1 === 11 || ci1 === 21 || ci1 === 31) { hcls += ' st-zone-start'; }
                var hbody = hcell.hit
                    ? '<span class="zc-hit-ball">' + esc(hcell.text) + '</span>' : '';
                cells += '<td class="' + hcls + '" data-col="' + i + '" data-hit="' + (hcell.hit ? 1 : 0) +
                    '" data-omit="' + (hcell.omit || 0) + '" data-ball-text="' + esc(hcell.text) + '">' +
                    hbody + '</td>';
            }
        } else if (isTufb) {
            /* 分布图（tu-fb）契约列：class="col-digit[ l-line][ is-hit]"
               属性：data-row / data-dim / data-value / data-hit
               命中内容：<span class="zc-hit-ball {red|blue|gray}-bg ball">N</span> */
            for (i = 0; i < (row.cells || []).length; i++) {
                var tcell = row.cells[i];
                var tcls = 'col-digit';
                if (tcell.first) { tcls += ' l-line'; }
                if (tcell.hit) { tcls += ' is-hit'; }
                var tball = 'zc-hit-ball';
                if (tcell.dim === 'dist') { tball += ' blue-bg ball'; }
                else if (tcell.dim === 'oddCount' || tcell.dim === 'bigCount') { tball += ' gray-bg ball'; }
                else { tball += ' red-bg ball'; }
                var tbody2 = tcell.hit
                    ? '<span class="' + tball + '">' + esc(tcell.text) + '</span>' : '';
                cells += '<td class="' + tcls + '" data-row="' + index + '" data-dim="' + esc(tcell.dim) +
                    '" data-value="' + esc(tcell.value) + '" data-hit="' + (tcell.hit ? 1 : 0) + '">' +
                    tbody2 + '</td>';
            }
        } else {
            /* 升级版子模块（遗漏 / 冷热 / 数值族）：与 trend/chart.html 旧分支一致
               class="zc-cell[ is-hit][ is-omit][ is-up][ is-down][ is-multi]"
               属性：data-col / data-hit / data-omit / data-ball-text
               内容：文本 + 多次命中角标 */
            for (i = 0; i < (row.cells || []).length; i++) {
                var ocell = row.cells[i];
                var ocls = 'zc-cell';
                if (ocell.hit) { ocls += ' is-hit'; }
                if (ocell.omit) { ocls += ' is-omit'; }
                if (ocell.connUp) { ocls += ' is-up'; }
                if (ocell.connDown) { ocls += ' is-down'; }
                if (ocell.count > 1) { ocls += ' is-multi'; }
                var obody = esc(ocell.text) +
                    (ocell.count > 1 ? '<em class="zc-badge">' + ocell.count + '</em>' : '');
                cells += '<td class="' + ocls + '" data-col="' + i + '" data-hit="' + (ocell.hit ? 1 : 0) +
                    '" data-omit="' + (ocell.omit || 0) + '" data-ball-text="' + esc(ocell.text) + '">' +
                    obody + '</td>';
            }
        }
        var head = '<tr class="zc-row" data-idx="' + index + '" data-weekday="' + esc(row.weekday) +
            '" data-issue="' + esc(row.issue) + '">' +
            '<td class="zc-sticky zc-sticky--issue"><span class="zc-issue">' + esc(row.issue) +
            '</span><span class="zc-date">' + esc(row.date) + '</span></td>';

        /* tu-fb 字段契约页：SSR 只有「期号 / 奖号 / 和值 / 48 数据格」，
           fieldCells 已含和值与 48 列，不能再追加升级版 9 个衍生指标列。 */
        if (isTufb && page.attr('data-field-contract') === '1' && (row.fieldCells || []).length) {
            return head +
                '<td class="zc-sticky zc-sticky--prize">' + balls + '</td>' +
                cells + '</tr>';
        }

        if (page.attr('data-family') === 'value') {
            var trial = '';
            for (i = 0; i < (row.trialBalls || []).length; i++) {
                trial += '<i class="zc-ball zc-ball--trial">' + esc(row.trialBalls[i]) + '</i>';
            }
            return head +
                '<td class="zc-trial">' + trial + '</td>' +
                '<td class="zc-prize-cell"><span class="zc-prize">' + balls + '</span></td>' +
                '<td class="zc-metric zc-metric--num">' + esc(row.sum) + '</td>' +
                '<td class="zc-metric">' + esc(row.sumZone) + '</td>' +
                '<td class="zc-metric">' + esc(row.sumSize) + '</td>' +
                '<td class="zc-metric">' + esc(row.sumParity) + '</td>' +
                '<td class="zc-metric zc-metric--num">' + esc(row.sumMod3) + '</td>' +
                '<td class="zc-metric zc-metric--num">' + esc(row.sumtail) + '</td>' +
                cells + '</tr>';
        }

        // hmfb 已删除衍生指标列，增量行只保留：期号 / 奖号 / 40 分布格 / 类型 / 形态
        if (isHmfb) {
            return head +
                '<td class="zc-sticky zc-sticky--prize">' + balls + '</td>' +
                cells + typeShapeCells(page, row) + '</tr>';
        }

        return head +
            '<td class="zc-sticky zc-sticky--prize"><span class="zc-prize">' + balls + '</span></td>' +
            cells +
            '<td class="zc-metric zc-metric--num">' + esc(row.sum) + '</td>' +
            '<td class="zc-metric zc-metric--num">' + esc(row.sumtail) + '</td>' +
            '<td class="zc-metric zc-metric--num">' + esc(row.span) + '</td>' +
            '<td class="zc-metric">' + esc(row.parity) + '</td>' +
            '<td class="zc-metric">' + esc(row.size) + '</td>' +
            '<td class="zc-metric zc-metric--num">' + esc(row.mod3) + '</td>' +
            '<td class="zc-metric">' + esc(row.parityRatio) + '</td>' +
            '<td class="zc-metric zc-metric--form">' + esc(row.sizeForm) + '</td>' +
            '<td class="zc-metric zc-metric--form">' + esc(row.midForm) + '</td>' +
            '<td class="zc-metric zc-metric--form">' + esc(row.primeForm) + '</td>' +
            typeShapeCells(page, row) + '</tr>';
    }

    /* ------------------------------------------------------------------ *
     *  图表层（ECharts）
     * ------------------------------------------------------------------ */
    /**
     * 图表层：ECharts 渲染主图与分布统计图
     *
     * 数据契约来自 TrendChartService 的 chart 字段（data-zc-chart 属性），
     * ECharts 缺失时直接跳过，页面表格与筛选不受影响。
     */
    function initCharts(page) {
        if (!window.ZCECharts || !window.ZCECharts.available()) { return; }
        window.ZCECharts.init(page[0] || document);
        // ECharts 可用：隐藏 CSS 条形降级视图
        page.addClass('zc-has-echarts');

        /* 维度切换：控制折线 / 遗漏曲线的序列显隐 */
        page.find('[data-role="dimension"]').on('change', 'input[type="checkbox"]', function () {
            var name = $(this).attr('data-series');
            var on = !!this.checked;
            ZC.hidden[name] = !on;
            page.find('[data-role="echarts"]').each(function () {
                window.ZCECharts.toggleSeries(this, name, on);
            });
        });

        /* 重置图表区间缩放 */
        page.find('[data-ctrl="reset-zoom"]').on('click', function () {
            page.find('[data-role="echarts"]').each(function () {
                window.ZCECharts.resetZoom(this);
            });
            toast(page, '图表区间已重置');
        });
    }

    /**
     * 开奖后自动同步
     *
     * 轮询 /api/trend/latest 发现新期号后，拉取 scope=delta 增量数据，
     * 追加表格行并更新 ECharts 图表，全程无需刷新页面。
     */
    function initAutoRefresh(page) {
        if (!page.attr('data-auto-refresh')) { return; }
        if (page.attr('data-auto-refresh') === '0') { return; }
        var delay = num(page.attr('data-auto-delay'), ZC.autoDelay) || ZC.autoDelay;

        function tick() {
            var live = page.find('[data-role="live"]');
            live.addClass('is-syncing');
            $.ajax({
                url: '/api/trend/latest',
                data: { code: ZC.code },
                dataType: 'json',
                cache: false,
                timeout: 12000
            }).done(function (res) {
                if (!res || res.code !== 1 || !res.data) { return; }
                var issue = res.data.issue || '';
                if (!issue || issue === ZC.lastIssue) { return; }
                // 字段契约表格的列由对标站表头驱动，与 /api/trend/chart 的增量行
                // 列定义不同；【2026-12-01】为避免详情页自行刷新，这里直接跳过增量，
                // 由访客手动刷新获取新期数据，不再 window.location.reload()。
                if (page.attr('data-field-contract') === '1') {
                    return;
                }
                refreshByDelta(page, issue);
            }).fail(function () {
                // 网络异常静默重试，不打扰用户
            }).always(function () {
                live.removeClass('is-syncing');
            });
        }

        ZC.autoTimer = setInterval(tick, delay);
        $(document).on('visibilitychange', function () {
            if (document.hidden) {
                clearInterval(ZC.autoTimer);
                ZC.autoTimer = null;
            } else if (!ZC.autoTimer) {
                ZC.autoTimer = setInterval(tick, delay);
            }
        });
    }

    /** 增量拉取并局部更新表格与图表 */
    function refreshByDelta(page, issue) {
        var grid = page.data('zcGrid');
        if (!grid) { return; }
        $.ajax({
            url: '/api/trend/chart',
            data: {
                code: ZC.code,
                chart: ZC.chart,
                limit: ZC.period,
                scope: 'delta',
                since: ZC.lastIssue
            },
            dataType: 'json',
            cache: false,
            timeout: 20000
        }).done(function (res) {
            if (!res || res.code !== 1 || !res.data) { return; }
            var data = res.data;
            var rows = data.rows || [];
            if (!rows.length) {
                ZC.lastIssue = issue;
                return;
            }
            grid.append(rows);
            if (data.chart && window.ZCECharts) {
                page.find('[data-role="echarts"]').each(function () {
                    window.ZCECharts.update(this, data.chart);
                });
            }
            ZC.lastIssue = (data.meta && data.meta.latestIssue) || issue;
            toast(page, '已同步最新开奖：' + ZC.lastIssue + ' 期');
        });
    }

    /* ------------------------------------------------------------------ *
     *  页面级交互（使用说明 / 全屏）
     * ------------------------------------------------------------------ */
    function initPageTools(page) {
        /* 【2026-11-16 按钮可用性修复】复刻皮肤（pl3/pl5/ssq 等 1:1 表格页）由
           zchart-legacy.js 以事件委派统一接管 help / copy / fullscreen / weekday
           等页面级按钮；两脚本若同时绑定，同一次点击会触发两次 toggle，表现为
           「使用说明点了没反应」「全屏状态打架」。本脚本在这类页面只保留自动同步
           （initAutoRefresh）与 ECharts 增强，页面级工具按钮一律交给 legacy.js。 */
        if (page.hasClass('zc-page--legacy') || page.attr('data-ref-skin') === '1') { return; }

        var help = page.find('#zc-help');

        /* 对标站 TableHeader.vue：期号 / 日期二选一切换，
           thead 与 tfoot 两处表头按钮、所有数据行同步切换显示。 */
        var switches = page.find('[data-role="issue-date-switch"]');
        switches.find('.zc-switch-btn').on('click', function () {
            var mode = $(this).attr('data-mode') === 'date' ? 'date' : 'issue';
            page.attr('data-issue-date-mode', mode);
            switches.find('.zc-switch-btn').each(function () {
                $(this).toggleClass('is-active', $(this).attr('data-mode') === mode);
            });
        });

        page.find('[data-act="help"]').on('click', function () {
            var btn = $(this);
            var open = help.is(':hidden');
            help.prop('hidden', !open);
            btn.toggleClass('is-on', open).attr('aria-expanded', open ? 'true' : 'false');
        });

        page.find('[data-act="fullscreen"]').on('click', function () {
            var target = page.get(0);
            if (!document.fullscreenElement && target.requestFullscreen) {
                target.requestFullscreen().catch(function () {
                    toast(page, '当前浏览器不支持全屏');
                });
            } else if (document.exitFullscreen) {
                document.exitFullscreen().catch(function () {});
            }
        });

        $(document).on('fullscreenchange', function () {
            page.find('[data-act="fullscreen"]').toggleClass('is-on', !!document.fullscreenElement);
        });
    }

    /* ------------------------------------------------------------------ *
     *  入口
     * ------------------------------------------------------------------ */
    $(function () {
        var page = $('.zc-page');
        if (!page.length) { return; }
        var family = page.attr('data-family');
        ZC.code = page.attr('data-code') || '3d';
        ZC.chart = page.attr('data-chart') || 'hmfb';
        ZC.lastIssue = page.attr('data-latest-issue') || '';
        // 跨页期数切换时保留筛选状态
        restoreState(page);
        if (family === 'distribution' || family === 'line' || family === 'value'
            || family === 'omit' || family === 'hot' || family === 'attribute') {
            initGrid(page);
        }
        initCharts(page);
        initAutoRefresh(page);
        initPageTools(page);

        // 入口页分类折叠展开
        $('.zc-index-group--collapsible').each(function () {
            var group = $(this);
            var h2 = group.find('.zc-group-title');
            h2.on('click', function () {
                group.toggleClass('is-collapsed');
            });
        });
    });
})(jQuery);
