/* 走势图详情页 · 导航补充交互（原生 DOM，无第三方依赖）
   同级图表列表本身是普通 <a>，跳转完全交给浏览器默认行为。
   本脚本只做：当前项滚入可视区 + 缺少 zchart-legacy.js 时的工具栏兜底。 */
(function () {
    'use strict';

    var page = document.querySelector('.zc-page--legacy');
    if (!page) { return; }

    var nav = page.querySelector('.zc-chart-nav');
    var active = nav ? nav.querySelector('.zc-chart-nav-link.is-on') : null;
    if (nav && active) {
        var left = active.offsetLeft - nav.offsetLeft - 24;
        nav.scrollLeft = left > 0 ? left : 0;
    }

    /* 正常复刻页由 zchart-legacy.js 接管工具栏；这里只在它未初始化时兜底，
       避免「清空筛选 / 期号日期 / 全屏」因单个脚本异常而整体失效。 */
    if (window.ZCLegacyChart) { return; }

    var chart = page.querySelector('.zc-legacy-chart');
    var wrap = chart ? chart.querySelector('.table-wrap') : null;
    var meta = chart ? chart.querySelector('[data-role="meta"]') : null;
    var rows = chart ? Array.prototype.slice.call(chart.querySelectorAll('tbody tr.data-row')) : [];
    var state = { weekday: '', keyword: '' };

    function applyLocalFilter() {
        var shown = 0;
        rows.forEach(function (tr) {
            var weekday = tr.getAttribute('data-weekday') || '';
            var issue = tr.getAttribute('data-issue') || '';
            var visible = (!state.weekday || weekday === state.weekday)
                && (!state.keyword || issue.indexOf(state.keyword) >= 0);
            tr.classList.toggle('is-filtered', !visible);
            if (visible) { shown++; }
        });
        if (meta) { meta.textContent = '显示 ' + shown + ' / ' + rows.length + ' 期'; }
    }

    page.addEventListener('click', function (ev) {
        var target = ev.target.closest('[data-act]');
        if (!target) { return; }
        var act = target.getAttribute('data-act');

        if (act === 'fullscreen' && wrap) {
            var on = !wrap.classList.contains('zc-full');
            wrap.classList.toggle('zc-full', on);
            document.body.classList.toggle('zc-full-on', on);
            return;
        }

        if (act === 'clear-mark') {
            state.weekday = '';
            state.keyword = '';
            var search = page.querySelector('[data-ctrl="search"]');
            if (search) { search.value = ''; }
            Array.prototype.forEach.call(page.querySelectorAll('[data-weekday]'), function (btn) {
                btn.classList.toggle('on', btn.getAttribute('data-weekday') === '');
            });
            if (chart) { chart.classList.remove('hide-omit', 'hide-lines'); }
            Array.prototype.forEach.call(page.querySelectorAll('[data-ctrl="omit"], [data-ctrl="lines"]'), function (box) {
                box.checked = true;
            });
            applyLocalFilter();
            if (meta) { meta.textContent = '已清空筛选 · ' + meta.textContent; }
            return;
        }

        if (act === 'issue' && chart) {
            chart.classList.toggle('show-date');
        }
    });

    page.addEventListener('input', function (ev) {
        if (ev.target.getAttribute && ev.target.getAttribute('data-ctrl') === 'search') {
            state.keyword = String(ev.target.value || '').trim();
            applyLocalFilter();
        }
    });

    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape' && wrap && wrap.classList.contains('zc-full')) {
            wrap.classList.remove('zc-full');
            document.body.classList.remove('zc-full-on');
        }
    });
})();
