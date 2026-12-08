/* 侧滑导航抽屉交互（PC 站 .index-nav-toggle / 移动站 .m-nav-toggle 共用）
   零依赖，不修改业务 DOM，仅切换 is-open / aria 属性与 body 滚动锁。 */
(function () {
    function ready(fn) {
        if (document.readyState !== 'loading') fn();
        else document.addEventListener('DOMContentLoaded', fn);
    }

    ready(function () {
        var drawer = document.getElementById('fd-nav-drawer');
        if (!drawer) return;

        var toggles = document.querySelectorAll('.index-nav-toggle, .m-nav-toggle');
        if (!toggles.length) return;

        function open() {
            drawer.classList.add('is-open');
            drawer.setAttribute('aria-hidden', 'false');
            document.body.classList.add('fd-nav-drawer-open');
            Array.prototype.forEach.call(toggles, function (btn) {
                btn.setAttribute('aria-expanded', 'true');
            });
            var first = drawer.querySelector('.fd-nav-drawer-close');
            if (first) first.focus();
        }

        function close() {
            drawer.classList.remove('is-open');
            drawer.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('fd-nav-drawer-open');
            Array.prototype.forEach.call(toggles, function (btn) {
                btn.setAttribute('aria-expanded', 'false');
            });
        }

        function isOpen() {
            return drawer.classList.contains('is-open');
        }

        Array.prototype.forEach.call(toggles, function (btn) {
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                if (isOpen()) close();
                else open();
            });
        });

        Array.prototype.forEach.call(document.querySelectorAll('[data-fd-nav-close]'), function (el) {
            el.addEventListener('click', function (e) {
                e.preventDefault();
                close();
            });
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' || e.keyCode === 27) {
                if (isOpen()) close();
            }
        });
    });
})();
