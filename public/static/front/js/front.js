/* 福多多前台交互收口：Tab 轮播、子栏目展开、浏览量上报、目标窗口修正 */
(function () {
    'use strict';

    // <base target="_blank"> 会让 javascript: 占位链接弹出空白新窗口
    document.addEventListener('click', function (e) {
        var el = e.target;
        var a = el && el.closest ? el.closest('a[href^="javascript:"]') : null;
        if (a) a.target = '_self';
    }, true);

    // 兼容达人入驻等页面
    window.showToast = function (message) {
        if (typeof window.ShowAlert === 'function') {
            window.ShowAlert(message);
        } else {
            window.alert(message);
        }
    };

    function initSwiper() {
        var tab = document.querySelector('.swiper-tab');
        if (!tab || typeof window.Swiper === 'undefined') return;
        try {
            window.SetTab = new window.Swiper('.swiper-tab', {
                pagination: '.swiper-tab-title',
                loop: false,
                paginationClickable: true,
                autoplay: 6000,
                autoplayDisableOnInteraction: false,
                paginationBulletRender: function (index, className) {
                    var titles = document.querySelectorAll('.swiper-tab-title span');
                    return '<span class="' + className + '">' + (titles[index] ? titles[index].textContent : '') + '</span>';
                }
            });
        } catch (err) {
            // Swiper 不可用时保留静态三栏，不阻断页面
        }
    }

    function initChildSubnav() {
        var nav = document.getElementById('js-child-subnav');
        if (!nav) return;
        var more = document.getElementById('js-child-more');
        var extras = nav.querySelectorAll('a.extra');
        if (!more || !extras.length) return;
        more.addEventListener('click', function (e) {
            e.preventDefault();
            nav.classList.toggle('expanded');
            more.textContent = nav.classList.contains('expanded') ? '收起' : '更多';
        });
    }

    function initSubnav() {
        var nav = document.getElementById('js-subnav');
        if (!nav) return;
        var scroll = nav.querySelector('.fd-quickbar-scroll');
        var more = document.getElementById('js-subnav-more');
        if (!scroll || !more) return;

        function checkOverflow() {
            if (scroll.scrollHeight > scroll.clientHeight + 1) {
                more.removeAttribute('hidden');
                nav.classList.add('has-overflow');
            } else {
                more.setAttribute('hidden', '');
                nav.classList.remove('has-overflow');
                nav.classList.remove('expanded');
                more.textContent = '更多';
            }
        }

        checkOverflow();
        // 字体 / 图标加载完成后高度可能变化，重新校准一次
        window.addEventListener('load', checkOverflow);
        setTimeout(checkOverflow, 400);

        more.addEventListener('click', function (e) {
            e.preventDefault();
            nav.classList.toggle('expanded');
            more.textContent = nav.classList.contains('expanded') ? '收起' : '更多';
        });
    }

    function initArticleViews() {
        var article = document.querySelector('.article[data-views-url]');
        if (!article || !window.fetch) return;
        var url = article.getAttribute('data-views-url');
        var clicked = document.getElementById('click');
        fetch(url, { method: 'POST', credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                if (res && res.code === 1 && clicked && typeof res.data.views === 'number') {
                    clicked.textContent = res.data.views;
                }
            })
            .catch(function () {});
    }

    function initSearchValidation() {
        var form = document.querySelector('form[name="searchform"]');
        if (!form) return;
        form.addEventListener('submit', function (e) {
            var input = form.querySelector('input[name="q"]');
            if (input && input.value.trim() === '') {
                e.preventDefault();
                window.showToast('请输入搜索关键词');
                input.focus();
            }
        });
    }

    /**
     * 首页导航层级化（2026-11-17）
     *
     * 顶部导航只直显前 8 个栏目，其余归入父级子菜单（开奖大厅 / 走势图）。
     * · 桌面端（>=768px）：CSS 悬停 / 聚焦即展开，点击标题照常跳转；
     * · 移动端（<768px）：首次点击父级磁贴展开子菜单（手风琴），再次点击才跳转；
     * · 点击导航区外自动收起。
     */
    function initNavGroup() {
        var groups = document.querySelectorAll('.index-nav .index-nav-item.is-group');
        if (!groups.length) { return; }
        function isMobile() {
            return !!(window.matchMedia && window.matchMedia('(max-width: 767px)').matches);
        }
        function closeAll(except) {
            Array.prototype.forEach.call(groups, function (g) {
                if (g === except) { return; }
                g.classList.remove('is-open');
                var t = g.querySelector('.index-nav-group-title');
                if (t) { t.setAttribute('aria-expanded', 'false'); }
            });
        }
        Array.prototype.forEach.call(groups, function (group) {
            var title = group.querySelector('.index-nav-group-title');
            if (!title) { return; }
            title.addEventListener('click', function (e) {
                if (!isMobile()) { return; }
                if (group.classList.contains('is-open')) {
                    // 已展开：再次点击放行默认跳转（磁贴 href=/lotteries、/zoushi/3d 可达，
                    // 符合「首次展开、再次跳转」的移动端交互设计，避免磁贴永远无法访问）
                    closeAll(group);
                    return;
                }
                e.preventDefault();
                closeAll(group);
                group.classList.add('is-open');
                title.setAttribute('aria-expanded', 'true');
            });
        });
        document.addEventListener('click', function (e) {
            if (!e.target || !e.target.closest) { return; }
            if (e.target.closest('.index-nav')) { return; }
            closeAll(null);
        });
    }

    /**
     * 走势图详情页「同级走势图」单行条滚动（2026-11-21，PC 专属）
     * · 细滚动条常驻可见；左右箭头按一屏翻页，到达端点自动隐藏并出现渐变遮罩；
     * · 鼠标滚轮在列表内转成横向滚动，到端点立即放行页面纵向滚动；
     * · 当前图表首次进入可视区，滚动区可 Tab 聚焦后用方向键操作。
     */
    function initChartQuickbarScroll() {
        var bar = document.querySelector('.fd-chart-quickbar');
        if (!bar) return;
        var wrap = bar.querySelector('.fd-chart-scroller');
        var scroll = bar.querySelector('.fd-quickbar-scroll');
        var prev = bar.querySelector('.fd-chart-scroll-btn.is-prev');
        var next = bar.querySelector('.fd-chart-scroll-btn.is-next');
        if (!wrap || !scroll || !prev || !next) return;
        if (window.matchMedia && window.matchMedia('(max-width: 1023px)').matches) return;

        var ticking = false;
        function maxLeft() {
            return Math.max(0, scroll.scrollWidth - scroll.clientWidth);
        }
        function paint() {
            ticking = false;
            var x = scroll.scrollLeft;
            var max = maxLeft();
            var canPrev = x > 2;
            var canNext = x < max - 2;
            prev.hidden = !canPrev;
            next.hidden = !canNext;
            wrap.classList.toggle('can-prev', canPrev);
            wrap.classList.toggle('can-next', canNext);
        }
        function schedule() {
            if (ticking) return;
            ticking = true;
            if (window.requestAnimationFrame) window.requestAnimationFrame(paint);
            else setTimeout(paint, 16);
        }
        function step(dir) {
            var amount = Math.max(120, Math.round(scroll.clientWidth * 0.8));
            if (scroll.scrollBy) scroll.scrollBy({ left: dir * amount, behavior: 'smooth' });
            else scroll.scrollLeft += dir * amount;
        }

        prev.addEventListener('click', function () { step(-1); });
        next.addEventListener('click', function () { step(1); });
        scroll.addEventListener('scroll', schedule, { passive: true });
        window.addEventListener('resize', schedule);
        window.addEventListener('load', paint);
        setTimeout(paint, 400);

        // 纵向滚轮在列表内转为横向滚动；到达端点不拦截，页面照常上下滚
        scroll.addEventListener('wheel', function (e) {
            if (!e.deltaY || Math.abs(e.deltaX) >= Math.abs(e.deltaY)) return;
            var dir = e.deltaY > 0 ? 1 : -1;
            var x = scroll.scrollLeft;
            var max = maxLeft();
            if ((dir < 0 && x <= 1) || (dir > 0 && x >= max - 1)) return;
            e.preventDefault();
            scroll.scrollLeft = Math.max(0, Math.min(max, x + dir * Math.max(60, Math.abs(e.deltaY))));
        }, { passive: false });

        function revealCurrent() {
            var on = scroll.querySelector('.fd-chip.is-on, .fd-chip.on');
            if (!on || maxLeft() <= 0) return;
            var a = on.getBoundingClientRect();
            var b = scroll.getBoundingClientRect();
            if (a.left >= b.left + 8 && a.right <= b.right - 8) return;
            scroll.scrollLeft = Math.max(0, a.left - b.left + scroll.scrollLeft - 24);
        }
        revealCurrent();
        window.addEventListener('load', revealCurrent);
    }

    /**
     * 窄屏顶部导航横向滚动增强（2026-11-23）
     * · 触摸横滑由 CSS 的 overflow-x:auto + -webkit-overflow-scrolling:touch 承担，
     *   与独立手机站 /m 的 .m-nav 完全同款，本函数不接管触摸手势；
     * · 只补 PC 窄窗口缺失的两种交互：鼠标滚轮转横滚、当前栏目自动滚入可视区；
     * · 严格限定 ≤1023px 且非移动站布局，>=1024px 桌面导航不溢出，直接跳过。
     */
    function initIndexNavScroll() {
        var nav = document.querySelector('body > .index-nav');
        if (!nav || (document.documentElement.hasAttribute && document.documentElement.hasAttribute('data-fd-mobile'))) { return; }
        function isNarrow() {
            return !!(window.matchMedia && window.matchMedia('(max-width: 1023px)').matches);
        }
        function maxLeft() {
            return Math.max(0, nav.scrollWidth - nav.clientWidth);
        }
        var ticking = false;
        function revealCurrent() {
            if (ticking) { return; }
            ticking = true;
            if (window.requestAnimationFrame) window.requestAnimationFrame(paint);
            else setTimeout(paint, 16);
        }
        function paint() {
            ticking = false;
            if (!isNarrow() || maxLeft() <= 0) { return; }
            var on = nav.querySelector('.index-nav-item > a.active, .index-nav-item > a.is-on');
            if (!on) { return; }
            var a = on.getBoundingClientRect();
            var b = nav.getBoundingClientRect();
            if (a.left >= b.left + 8 && a.right <= b.right - 8) { return; }
            var target = Math.max(0, Math.min(maxLeft(), a.left - b.left + nav.scrollLeft - 24));
            try {
                nav.scrollTo({ left: target, behavior: 'smooth' });
            } catch (err) {
                nav.scrollLeft = target;
            }
        }

        // 纵向滚轮在导航条内转成横向滚动；到达端点不拦截，页面照常上下滚
        nav.addEventListener('wheel', function (e) {
            if (!isNarrow() || !e.deltaY || Math.abs(e.deltaX) >= Math.abs(e.deltaY)) { return; }
            var max = maxLeft();
            if (max <= 0) { return; }
            var dir = e.deltaY > 0 ? 1 : -1;
            var x = nav.scrollLeft;
            if ((dir < 0 && x <= 1) || (dir > 0 && x >= max - 1)) { return; }
            e.preventDefault();
            nav.scrollLeft = Math.max(0, Math.min(max, x + dir * Math.max(60, Math.abs(e.deltaY))));
        }, { passive: false });

        revealCurrent();
        window.addEventListener('load', revealCurrent);
        window.addEventListener('resize', revealCurrent);
    }

    function ready(fn) {
        if (document.readyState !== 'loading') fn();
        else document.addEventListener('DOMContentLoaded', fn);
    }

    ready(function () {
        initSwiper();
        initChildSubnav();
        initSubnav();
        initArticleViews();
        initSearchValidation();
        initNavGroup();
        initChartQuickbarScroll();
        initIndexNavScroll();
    });
})();
