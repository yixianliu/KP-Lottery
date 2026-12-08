/* 试机号工具：按彩种 / 期数 / 期号区间查询 /api/tools/sjh 并渲染 16 列数据表 */
(function () {
    'use strict';
    var page = document.querySelector('.sjh-page[data-code]');
    if (!page || !window.fetch) return;

    var code = page.getAttribute('data-code') || '3d';
    var tbody = document.getElementById('sjhTbody');
    var latest = document.getElementById('sjhLatest');
    var limitEl = document.getElementById('sjhLimit');
    var sissueEl = document.getElementById('sjhSissue');
    var eissueEl = document.getElementById('sjhEissue');
    var submitEl = document.getElementById('sjhSub');
    if (!tbody) return;

    function mark(ok) { return ok ? '<em class="sjh-yes">√</em>' : '<span class="sjh-no">-</span>'; }

    function render(list) {
        if (!list || !list.length) {
            tbody.innerHTML = '<tr><td colspan="16" class="sjh-empty">暂无数据</td></tr>';
            return;
        }
        var html = '';
        for (var i = 0; i < list.length; i++) {
            var d = list[i];
            html += '<tr>'
                + '<td>' + d.issue + '</td>'
                + '<td>' + (d.date || '-') + '</td>'
                + '<td>' + (d.weekday || '-') + '</td>'
                + '<td class="sjh-trial">' + d.trial + '</td><td>' + d.trial_sum + '</td><td>' + d.trial_span + '</td>'
                + '<td class="sjh-prize">' + d.prize + '</td><td>' + d.prize_sum + '</td><td>' + d.prize_span + '</td>'
                + '<td>' + mark(d.same[0]) + '</td><td>' + mark(d.same[1]) + '</td><td>' + mark(d.same[2]) + '</td>'
                + '<td>' + mark(d.group >= 1) + '</td><td>' + mark(d.group >= 2) + '</td><td>' + mark(d.group >= 3) + '</td>'
                + '</tr>';
        }
        tbody.innerHTML = html;
    }

    function load() {
        var params = new URLSearchParams();
        params.set('code', code);
        params.set('limit', limitEl ? limitEl.value : '30');
        if (sissueEl && /^\d+$/.test(sissueEl.value.trim())) params.set('sissue', sissueEl.value.trim());
        if (eissueEl && /^\d+$/.test(eissueEl.value.trim())) params.set('eissue', eissueEl.value.trim());
        tbody.innerHTML = '<tr><td colspan="16" class="sjh-empty">加载中…</td></tr>';
        fetch('/api/tools/sjh?' + params.toString(), { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (latest) latest.textContent = res.latest_issue || '-';
                if (res && res.status === 1) render(res.list);
                else tbody.innerHTML = '<tr><td colspan="16" class="sjh-empty">' + (res.msg || '暂无数据') + '</td></tr>';
            })
            .catch(function () {
                tbody.innerHTML = '<tr><td colspan="16" class="sjh-empty">数据加载失败，请稍后重试</td></tr>';
            });
    }

    if (submitEl) submitEl.addEventListener('click', function (e) { e.preventDefault(); load(); });
    if (limitEl) limitEl.addEventListener('change', load);
    load();
})();
