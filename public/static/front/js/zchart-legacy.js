/* 遗留走势图交互层：仅依赖原生 DOM，配合 zchart-legacy.css 的 StatTable 复刻表格 */
(function () {
    'use strict';

    var page = document.querySelector('.zc-page--legacy');
    if (!page) { return; }

    var chart = page.querySelector('.zc-legacy-chart');
    var table = page.querySelector('table[data-zoushi-chart-table]');
    if (!chart || !table) { return; }

    var wrap = chart.querySelector('.table-wrap');
    var svg = chart.querySelector('svg.trend-lines');
    var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr.data-row'));
    var meta = chart.querySelector('[data-role="meta"]');
    var state = { weekday: '', keyword: '' };

    var COLORS = {
        red: '#e74c3c', blue: '#3498db', green: '#27ae60', purple: '#8e44ad',
        yellow: '#f1c40f', orange: '#e67e22', gray: '#95a5a6'
    };
    // 目标站 3d345 StatTable 的 computeLines 对所有分组统一「按有命中的行顺序连点，
    // 中间未命中的期不切段」——即跨空位连接成一条连续折线。实测 pl3/hz 与 3d/hz 的
    // 宫数（shape）分组在部分期无命中，目标站红线仍跨空行直连（row0→row4→…→row28），
    // 而本地此前只在 omit-zx/ssq 开启，导致宫数折线在空位处错误截断成多段。
    // 现按目标引擎统一开启：凡有空位的分组（宫数等）都跨空位连接，无空位分组行为不变。
    var connectThroughGaps = true;

    function applyFilter() {
        var shown = 0;
        rows.forEach(function (tr) {
            var matchWeek = !state.weekday || tr.getAttribute('data-weekday') === state.weekday;
            var matchIssue = !state.keyword || (tr.getAttribute('data-issue') || '').indexOf(state.keyword) >= 0;
            var visible = matchWeek && matchIssue;
            tr.classList.toggle('is-filtered', !visible);
            if (visible) { shown++; }
        });
        if (meta) {
            meta.textContent = '显示 ' + shown + ' / ' + rows.length + ' 期';
        }
        refreshGuideLines();
        drawLines();
    }

    /** 每 5 条可见数字数据行补一条横线（第 6 / 11 / 16 … 行顶部）。
        纯 CSS :nth-child(5n+1) 会连同 is-filtered / is-period-hidden 隐藏行一起计数，
        星期 / 期数窗口筛选后横线间距漂移（与 hmfb 修复前的 bug 同源）。这里按
        zchart.js 的 zc-guide-split 通道同款口径重打标，仅用于大小奇偶/质合组合统计页
        （dxjozs / dxzhzs），其它遗留子版块仍走 CSS :nth-child 通道，零改动。 */
    function refreshGuideLines() {
        var useGuideSplit = page.getAttribute('data-chart') === 'dxjozs'
            || page.getAttribute('data-chart') === 'dxzhzs'
            || page.getAttribute('data-chart') === 'fwkdzs';
        rows.forEach(function (tr) { tr.classList.remove('zc-guide-split'); });
        if (!useGuideSplit) { return; }
        var vis = [];
        rows.forEach(function (tr) {
            if (!tr.classList.contains('is-filtered') && !tr.classList.contains('is-period-hidden')) {
                vis.push(tr);
            }
        });
        for (var v = 5; v < vis.length; v += 5) {
            vis[v].classList.add('zc-guide-split');
        }
    }

    /**
     * 绘制对标站 <svg class="trend-lines"> 折线：
     * 按 data-line-groups 的分区列范围，把每期命中格中心连成折线，无命中处断开。
     * 坐标使用「内容坐标」（相对 .table-wrap 加 scroll 偏移），横向滚动时线与表格同步。
     */
    function drawLines() {
        if (!svg || !wrap) { return; }
        while (svg.firstChild) { svg.removeChild(svg.firstChild); }

        var groups = [];
        try {
            groups = JSON.parse(svg.getAttribute('data-line-groups') || '[]');
        } catch (e) { groups = []; }
        if (!groups.length) { return; }

        svg.setAttribute('width', String(table.scrollWidth || table.offsetWidth));
        svg.setAttribute('height', String(table.scrollHeight || table.offsetHeight));

        var baseRect = wrap.getBoundingClientRect();
        var svgNS = 'http://www.w3.org/2000/svg';

        function center(td) {
            var r = td.getBoundingClientRect();
            return [
                Math.round(r.left - baseRect.left + wrap.scrollLeft + r.width / 2),
                Math.round(r.top - baseRect.top + wrap.scrollTop + r.height / 2)
            ];
        }

        groups.forEach(function (group) {
            var parts = group.parts || [];
            var leading = Number(group.leadingCols || 2);
            var stroke = COLORS[group.color] || '#3498db';
            var segments = [];
            var current = [];
            // 同一个 lineGroup 的多个 parts 属于同一条连续折线（如 3d/hzkj 的
            // 和值 0~6 / 7~13 / 14~20 / 21~27 四段红线），必须跨 part 串联命中格，
            // 不能在每个 part 结束时截断，否则分区交界处会少画一段线。
            rows.forEach(function (tr) {
                if (tr.classList.contains('is-filtered') || tr.classList.contains('is-period-hidden')) { return; }
                var tds = tr.querySelectorAll('td');
                var hit = null;
                for (var p = 0; p < parts.length && !hit; p++) {
                    var offset = Number(parts[p].offset || 0);
                    var cols = Number(parts[p].cols || 0);
                    for (var i = 0; i < cols; i++) {
                        var td = tds[leading + offset + i];
                        if (td && td.getAttribute('data-hit') === '1') { hit = td; break; }
                    }
                }
                if (hit) {
                    current.push(center(hit));
                } else if (current.length && !connectThroughGaps) {
                    segments.push(current);
                    current = [];
                }
            });
            if (current.length) { segments.push(current); }

            // 目标站 StatTable 折线由一段段 <line> 组成（style="stroke:<color>"、
            // stroke-width=1.5），而不是一条 polyline；这里按同构 DOM 输出，
            // 命中格中心与段序保持一致，仅元素形态/线宽/颜色口径对齐。
            segments.forEach(function (segment) {
                for (var si = 1; si < segment.length; si++) {
                    var line = document.createElementNS(svgNS, 'line');
                    line.setAttribute('x1', String(segment[si - 1][0]));
                    line.setAttribute('y1', String(segment[si - 1][1]));
                    line.setAttribute('x2', String(segment[si][0]));
                    line.setAttribute('y2', String(segment[si][1]));
                    line.setAttribute('style', 'stroke:' + (group.color || 'blue'));
                    line.setAttribute('stroke-width', '1.5');
                    svg.appendChild(line);
                }
            });
        });
    }

    function setSwitch(mode) {
        var onDate = mode === 'date';
        chart.classList.toggle('show-date', onDate);
        Array.prototype.forEach.call(chart.querySelectorAll('.switch-btn'), function (btn) {
            btn.classList.toggle('active', btn.getAttribute('data-mode') === (onDate ? 'date' : 'issue'));
        });
    }

    function setClipboard(text) {
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text)['catch'](function () { fallbackCopy(text); });
        } else {
            fallbackCopy(text);
        }
    }

    function fallbackCopy(text) {
        var ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { document.execCommand('copy'); } catch (e) { /* 忽略：无剪贴板权限 */ }
        document.body.removeChild(ta);
    }

    function copyTable() {
        var lines = [];
        Array.prototype.forEach.call(table.querySelectorAll('thead tr, tbody tr'), function (tr) {
            if (tr.classList.contains('is-filtered')) { return; }
            var cells = Array.prototype.map.call(tr.querySelectorAll('th, td'), function (td) {
                return (td.textContent || '').replace(/\s+/g, ' ').trim();
            });
            lines.push(cells.join('\t'));
        });
        setClipboard(lines.join('\n'));
        if (meta) { meta.textContent = '已复制 ' + lines.length + ' 行数据'; }
    }

    function toggleFullscreen(forceOff) {
        if (!wrap) { return; }
        var on = forceOff ? false : !wrap.classList.contains('zc-full');
        wrap.classList.toggle('zc-full', on);
        document.body.classList.toggle('zc-full-on', on);
        setTimeout(drawLines, 0);
    }

    page.addEventListener('click', function (ev) {
        /* 【2026-11-16 按钮可用性修复】原选择器只认 button/.switch-btn/.info-title/[data-period]，
           漏掉了复刻页头里的 <span class="zc-fullscreen" data-act="fullscreen">全屏</span>
           等 data-act 控件，导致这些按钮点击无反应。统一纳入 [data-act] 委派。 */
        var target = ev.target.closest('button, .switch-btn, .info-title, .zc-fullscreen, [data-period], [data-act]');
        if (!target) { return; }

        var act = target.getAttribute('data-act') || '';

        if (target.hasAttribute('data-period')) {
            /* 【2026-12-01】走势图详情页禁用点击刷新：期数按钮只更新高亮状态，不再跳转
               ?limit= 触发整页重载；避免点击表格上方控制栏/图表时页面闪回顶部。 */
            var buttons = page.querySelectorAll('[data-period]');
            Array.prototype.forEach.call(buttons, function (btn) {
                if (btn.classList && btn.classList.contains('on')) { btn.classList.remove('on'); }
            });
            if (target.classList) { target.classList.add('on'); }
            // 客户端按「取最近 N 期」裁剪可见行，保持期数按钮原有语义且绝不导航。
            var period = parseInt(target.getAttribute('data-period'), 10);
            if (!isNaN(period) && period > 0 && rows.length > period) {
                var firstVisible = rows.length - period;
                rows.forEach(function (tr, i) {
                    tr.classList.toggle('is-period-hidden', i < firstVisible);
                });
                applyFilter();
            } else {
                rows.forEach(function (tr) { tr.classList.remove('is-period-hidden'); });
                applyFilter();
            }
            return;
        }

        if (target.classList.contains('switch-btn')) {
            setSwitch(target.getAttribute('data-mode'));
            return;
        }

        // 排列三使用说明区沿用目标站 Alpine DOM，本地以 data-open 等价驱动开合。
        var alpineInfo = target.classList.contains('info-title') ? target.closest('.info-box[x-data]') : null;
        if (alpineInfo) {
            alpineInfo.toggleAttribute('data-open');
            var alpineArrow = target.querySelector('.arrow');
            if (alpineArrow) { alpineArrow.classList.toggle('down', alpineInfo.hasAttribute('data-open')); }
            return;
        }

        if (target.hasAttribute('data-weekday')) {
            state.weekday = target.getAttribute('data-weekday');
            Array.prototype.forEach.call(page.querySelectorAll('[data-weekday]'), function (btn) {
                btn.classList.toggle('on', btn === target);
            });
            applyFilter();
            return;
        }

        switch (act) {
            case 'help':
                var help = page.querySelector('#zc-help');
                if (help) {
                    help.hidden = !help.hidden;
                    target.setAttribute('aria-expanded', help.hidden ? 'false' : 'true');
                }
                break;
            case 'copy':
                copyTable();
                break;
            case 'fullscreen':
                toggleFullscreen(false);
                break;
            case 'issue':
                setSwitch(chart.classList.contains('show-date') ? 'issue' : 'date');
                break;
            case 'clear-mark':
                state.weekday = '';
                state.keyword = '';
                var search = page.querySelector('[data-ctrl="search"]');
                if (search) { search.value = ''; }
                Array.prototype.forEach.call(page.querySelectorAll('[data-weekday]'), function (btn) {
                    btn.classList.toggle('on', btn.getAttribute('data-weekday') === '');
                });
                chart.classList.remove('hide-omit', 'hide-lines');
                Array.prototype.forEach.call(page.querySelectorAll('[data-ctrl="omit"], [data-ctrl="lines"]'), function (box) {
                    box.checked = true;
                });
                applyFilter();
                if (meta) { meta.textContent = '已清空筛选 · ' + meta.textContent; }
                break;
            case 'info':
                var content = chart.querySelector('[data-role="info-content"]');
                var arrow = target.querySelector('.arrow');
                if (content) { content.hidden = !content.hidden; }
                if (arrow) { arrow.classList.toggle('down', content && !content.hidden); }
                break;
            default:
                break;
        }
    });

    page.addEventListener('change', function (ev) {
        var box = ev.target;
        if (!(box instanceof HTMLInputElement)) { return; }
        if (box.getAttribute('data-ctrl') === 'omit') {
            chart.classList.toggle('hide-omit', !box.checked);
        } else if (box.getAttribute('data-ctrl') === 'lines') {
            chart.classList.toggle('hide-lines', !box.checked);
        }
    });

    page.addEventListener('input', function (ev) {
        if (ev.target.getAttribute && ev.target.getAttribute('data-ctrl') === 'search') {
            state.keyword = String(ev.target.value || '').trim();
            applyFilter();
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') { toggleFullscreen(true); }
    });

    var resizeTimer = null;
    window.addEventListener('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(drawLines, 120);
    });

    applyFilter();
    setSwitch('issue');

    window.ZCLegacyChart = {
        applyFilter: applyFilter,
        setSwitch: setSwitch,
        copyTable: copyTable,
        drawLines: drawLines,
        metaText: function () { return meta ? meta.textContent : ''; }
    };
})();
