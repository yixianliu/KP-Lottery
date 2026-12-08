# 后台首页提质 + 内容管理 Markdown 编辑器升级 · 变更记录

- 版本：`2026-11-11a`
- 范围：`app/admin` 后台首页、`福多多内容站 > 内容管理 > 文章管理` 编辑器、前台文章详情渲染
- 原则：**未修改任何 BuildAdmin / ThinkPHP 系统核心文件**（`traits/Backend.php`、`baInput/*`、`editor.vue`、`md-v3.vue`、`app/common.php`、`app/Request.php` 均零改动）。所有自定义逻辑通过新增服务类、自有控制器/验证器/服务层改写、模板与独立 CSS 扩展实现。
- 回滚备份：`releases/20261111_dashboard_markdown/`（21 个原文件，含被删除的两个 SVG，目录结构与项目根一致）

---

## 一、改动清单

### 1. 新增文件

| 文件 | 作用 |
| --- | --- |
| `app/common/service/MarkdownService.php` | 扩展层正文服务。零第三方依赖，负责格式归一化、入库净化、Markdown→HTML 安全渲染、历史 HTML AntiXSS 净化、纯文本摘要、格式列探测 |
| `database/migrations/20261111000001_fd_article_markdown.php` | 为 `ba_fd_article` 增加 `content_format varchar(16) default 'html'`，幂等且可逆 |
| `public/static/front/css/markdown.css` | 前台 Markdown 排版样式，仅作用于 `.content.fd-markdown`，历史 HTML 文章零影响 |
| `docs/福多多内容站-后台首页与Markdown编辑器升级-变更记录.md` | 本记录 |

### 2. 修改文件（后端）

| 文件 | 改动 |
| --- | --- |
| `app/admin/controller/fd/Article.php` | 按 BuildAdmin 官方约定「复制 Trait 方法到自有控制器改写」重写 `add()` / `edit()`：用 `post('content','',null)` 绕过全局 `filter()` 取 Markdown 原始值，交 `MarkdownService` 净化并写入格式标记；`indexField` 纳入 `content_format`；缺列时自动降级 |
| `app/admin/validate/fd/Article.php` | 新增 `content_format => in:markdown,html`，纳入 add/edit 场景，补充字段与错误文案 |
| `app/admin/service/fd/SeedService.php` | 采集种子显式标记 `content_format=html` |
| `app/front/service/ContentService.php` | `article()` 统一渲染：`content` 返回**已净化的 HTML**，`content_source/content_format/content_class` 供模板与排查使用 |
| `app/front/view/article/index.html` | 正文容器附加 `{$article.content_class}` |
| `app/front/view/layout/header.html` | 引入 `markdown.css?v=20261111a` |
| `app/admin/service/DashboardService.php` | 拆分为 `core()` / `extras()` / `overview()`，引入缓存标签 `fd_dashboard`（60s / 120s）、`flushCache()`、首屏仅 5 表计数、待办跳转统一 |
| `app/admin/controller/Dashboard.php` | `index()` 按 `scope=core|extras` 分段返回，**不新增权限节点**，复用 `dashboard/index` |
| `app/admin/service/fd/StatsService.php` | 第二套「数据概览」统计委托 `DashboardService`，消除双份 SQL 与无降级查询，返回结构保持兼容 |
| `app/admin/service/fd/SiteCacheService.php` | 内容写操作后同步 `DashboardService::flushCache()` |
| `app/admin/command/FdTest.php` | 新增 I 组 16 项自检（静态契约 / 渲染安全 / 历史兼容 / 新增·编辑·前台全流程 / 分段缓存 / 权限） |

### 3. 修改文件（前端 `web/src`）

| 文件 | 改动 |
| --- | --- |
| `views/backend/fd/entities.ts` | `content` 由 `textarea`（正文 HTML）改为 `type: 'editor'` + `editorType:'md-v3'` + 实时预览；新增 `content_format` 单选与列表列；`defaultItems` 默认 Markdown |
| `views/backend/fd/crud/popupForm.vue` | 含编辑器时弹窗加宽至 1080px；`resolvedType()` 在历史 HTML 文章上保留纯文本源码编辑口，避免旧标签被当 Markdown 源码破坏 |
| `views/backend/dashboard.vue` | 信息层级重排（欢迎 → 待办 → 核心指标 → 常用操作 → 运营分析 → 折叠站点状态）、Element Plus 视觉令牌统一、关键数据主色突出、分区骨架屏、首屏单请求 + `IntersectionObserver`/`requestIdleCallback` 懒加载、keepalive `onActivated` 静默刷新 |
| `api/backend/dashboard.ts` | `index(scope, fresh)` 支持分段与强制刷新 |

### 4. 删除文件

| 文件 | 原因 |
| --- | --- |
| `web/src/assets/dashboard/coffee.svg` | BuildAdmin 官方 welcome 示例插画，全项目零引用 |
| `web/src/assets/dashboard/header-1.svg` | 同上 |

### 5. 构建产物（已同步）

`web/dist/index.html` + `web/dist/assets/*` → `public/index.html` + `public/assets/`（`Copy-Item`，**未使用 `robocopy /MIR`**）。当前 `public/index.html` 入口 chunk：`index-BLUJ734V.js`。

> `composer.json` / `composer.lock` / `vendor/` **未改动**：`league/commonmark` 稳定版被 composer 安全公告拦截，故改为零依赖自研渲染服务，避免引入已知漏洞依赖与生产 `composer install` 风险。

---

## 二、关键设计契约（后续维护必读）

1. **Markdown 源码原样入库，转义只发生在渲染侧**。ThinkPHP 全局 `Request::$filter = 'filter'` 会 `strip_tags + htmlspecialchars`，故正文必须通过 `post('content','',null)` 取原始值；其它字段仍走全局过滤，安全边界不变。
2. **渲染安全**：先抽 token → 全量 `htmlspecialchars` → 再解析语法 → 回填，原始 HTML 只会变成实体文本；`href/src` 强制协议白名单（http/https/mailto/tel/相对路径），拒绝 `javascript:/data:/vbscript:`。
3. **历史 HTML 兼容**：迁移默认值 `html` 覆盖全部存量文章；`sanitize`/`render` 的 html 分支走 BuildAdmin 内置 `clean_xss()`（保留排版、剔除脚本与事件属性），模板只给 Markdown 文章套 `fd-markdown` 样式。
4. **Markdown 渲染结果不做二次 AntiXSS**，否则会误伤代码块中的 HTML 示例（实测会把 `&lt;script&gt;` 替换成 `cleanXss` 文本）。
5. **权限零扩张**：首页分段沿用 `dashboard/index` 节点；文章 `add/edit` 仍是既有动作；未新增任何后端动作或 `admin_rule` 记录。
6. **旧库降级**：`MarkdownService::hasFormatColumn()` 探测列是否存在，未跑迁移时自动按内容特征推断格式并跳过写格式列，文章列表不会因缺列 500。
7. 改 `web/src` 下任何文件后必须 `cd web && npm run build`，再 `Copy-Item web\dist\index.html public\index.html -Force` + `Copy-Item web\dist\assets\* public\assets\ -Recurse -Force`。
8. 改 `public/static/front/css/markdown.css` 后需 bump `app/front/view/layout/header.html` 的 `?v=`。

---

## 三、部署步骤（生产）

```powershell
cd d:\phpstudy_pro\WWW\FC_Patterns
php think migrate:run                 # 执行 20261111000001（幂等）
# 前端源码与构建产物已随本次变更落地，若需重新构建：
# cd web && npm run build
# Copy-Item 'web\dist\index.html' 'public\index.html' -Force
# Copy-Item 'web\dist\assets\*' 'public\assets\' -Recurse -Force
php think fd:test                     # 预期 PASS=87 FAIL=0
```

> 迁移只新增一列并给存量行填默认值 `html`，**不修改、不删除任何既有业务数据**。

---

## 四、完整回滚步骤

### 4.1 回滚数据库

```powershell
php think migrate:rollback -t 20261111000001    # 或手动：
# ALTER TABLE `ba_fd_article` DROP COLUMN `content_format`;
```

回滚后所有调用方自动降级（`hasFormatColumn()=false`），按内容特征推断格式，业务不中断。

### 4.2 回滚代码与静态资源

```powershell
$root = 'd:\phpstudy_pro\WWW\FC_Patterns'
$bak  = Join-Path $root 'releases\20261111_dashboard_markdown'
Get-ChildItem $bak -Recurse -File | ForEach-Object {
    $rel = $_.FullName.Substring($bak.Length + 1)
    Copy-Item $_.FullName (Join-Path $root $rel) -Force
}
# 删除本次新增文件
@(
  'app\common\service\MarkdownService.php',
  'database\migrations\20261111000001_fd_article_markdown.php',
  'public\static\front\css\markdown.css',
  'docs\福多多内容站-后台首页与Markdown编辑器升级-变更记录.md'
) | ForEach-Object { Remove-Item (Join-Path $root $_) -Force -ErrorAction SilentlyContinue }
```

### 4.3 回滚前端产物

备份中不含构建产物。重新部署旧版前端的方式：从版本库/发布包取回上一版 `public/index.html` 与 `public/assets/` 覆盖，或用备份的 `web/src` 源码重新 `npm run build` 后按 4.2 的同步命令覆盖。旧的散列 chunk 未删除，因此 `public/index.html` 回退即可生效。

### 4.4 回滚后验证

```powershell
php think fd:test     # 回到 PASS=71 FAIL=0（I 组用例随 FdTest.php 回滚一起消失）
```

---

## 五、验证结果（2026-11-11）

| 验证项 | 命令 / 方式 | 结果 |
| --- | --- | --- |
| PHP 语法 | `php -l` 全部改动 PHP 文件 | 全部通过 |
| Vue/TS 类型 | `cd web && npm run typecheck` | 0 error |
| 前端构建 | `cd web && npm run build` | ✓ built in 6.66s |
| 全量自检 | `php think fd:test` | **PASS=87 FAIL=0**（71 基线 + 16 新增） |
| 首页分段服务 | `runtime/dashboard_smoke.php` | 23 项全绿 |
| Markdown 服务 | `runtime/md_smoke.php` | 31 项全绿 |
| 后台 SPA / CSS | HTTP 冒烟（临时 `php -S`） | `/index.html` 200、`markdown.css?v=20261111a` 200 |
| 前台 Markdown 文章 | HTTP 冒烟 | 200；含 `content fd-markdown`、`<h1>`、`language-php`、安全链接、`<table>`、样式引用；无可执行脚本 |
| 前台历史 HTML 文章 | HTTP 冒烟 | 200；含 `content fd-html`、无 `fd-markdown` class、无脚本，展示未改变 |
| 数据完整性 | 迁移后查询 | 101 篇存量文章全部 `content_format=html`；冒烟夹具已精确还原 |

### 限制说明

- 本机 Edge 无头不可用，后台首页/编辑器的视觉与交互（编辑器实时预览、Dialog 宽度、悬停反馈）未做浏览器截图回归；已通过 `vue-tsc`、`vite build`、CSS 级联分析与 HTTP 冒烟覆盖。
- 后台接口需管理员登录态，`dashboard/index` 的真实 HTTP 鉴权链路通过 `fd:test` 的权限节点断言（I16）与服务层冒烟覆盖，未做带 Cookie 的端到端请求。
- 临时冒烟脚本位于 `runtime/`，属运行期缓存目录，交付前已清理；等价断言已全部固化进 `FdTest.php` 的 I 组。
