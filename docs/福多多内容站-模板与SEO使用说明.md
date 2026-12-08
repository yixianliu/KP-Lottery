# 福多多内容站 · 模板管理 / SEO 管理 使用说明

> 适用版本：2026-11-10 升级版（ThinkPHP8 + BuildAdmin 2.3.8 / Vue3 + Element Plus）
> 面向：后台运营与管理人员。全部操作在后台点选即可，不需要改代码、不需要手动清缓存。

---

## 一、一分钟上手

| 我想做的事 | 去哪个菜单 | 怎么操作 |
| --- | --- | --- |
| 换整站配色 | 福多多内容站 → 站点与统计 → **模板管理** | 在「模板画廊」点某个方案的「设为全站默认」 |
| 只给某个页面换模板 | 模板管理 | 表格点「添加」→ 选应用范围 + 填页面标识 → 选方案 → 保存 |
| 改全站默认标题/关键词/描述 | **SEO 管理** | 顶部「全局 SEO」面板填写 → 点「保存全局配置」 |
| 给某一个页面单独设置 SEO | SEO 管理 | 「生效预览」里从下拉选页面 → 点「为当前页面新增配置」→ 填写 → 保存 |
| 批量上线/下线内容 | 任意内容列表页 | 勾选多行 → 出现批量条 → 点「批量启用 / 批量禁用」 |
| 快速找数据 | 任意内容列表页 | 顶部「快捷筛选」选择条件；复杂条件点右上角搜索图标 |

> 后台首页「数据概览」新增了「新手上路 · 常用操作」四张引导卡，可直接跳转到以上页面。

---

## 二、部署 / 升级步骤（一次性，由技术人员执行）

```bash
# 1. 建表 + 补索引（幂等，可重复执行）
php think migrate:run

# 2. 安装/更新菜单权限节点 + 初始化默认模板与全局 SEO 配置（幂等）
php think fd:install --menu-only

# 3. 重新构建后台前端并发布
cd web && npm run build
# 把 web/dist/index.html 与 web/dist/assets/* 覆盖复制到 public/
# （见下方 PowerShell 示例）

# 4. 全流程自检
php think fd:test
```

PowerShell 发布示例（在项目根目录执行）：

```powershell
Copy-Item 'web\dist\index.html' 'public\index.html' -Force
if (!(Test-Path 'public\assets')) { New-Item -ItemType Directory 'public\assets' | Out-Null }
Copy-Item 'web\dist\assets\*' 'public\assets\' -Recurse -Force
```

### 访问地址（本机 phpstudy 已部署站点）

| 入口 | 地址 |
| --- | --- |
| 前台内容站 | `http://fc.zcc.com:9222/` |
| 后台管理 | `http://fc.zcc.com:9222/index.html#/admin` |

> **入口分流（2026-11-10 部署已修复）**：`config/app.php` 的 `default_app=front`，`public/index.php` 统一承担多应用分发（`/`、`/3d.html` 等走 front，`/admin/*` 走 admin，`/api/*` 走 api）。原 BuildAdmin 逻辑会在 `public/index.html` 存在时把所有请求 302 到后台 SPA，已移除该跳转；后台 SPA 直接访问 `/index.html`（Vue Router 为 hash 模式）。原文件备份在 `runtime/deploy_backup_20261110/index.php`。
> 独立入口 `public/front.php` / `admin.php` / `api.php` 仍保留，供 `php -S` 等非标准部署使用：`php -S 127.0.0.1:8899 -t public public/front.php`。

---

## 三、模板管理

### 3.1 内置模板方案

| 方案 | 说明 |
| --- | --- |
| 经典紫 | 与参考站一致的紫色主视觉，系统默认 |
| 清新蓝绿 | 清爽青绿色系，适合资讯/开奖数据页 |
| 暖阳橙 | 暖色高对比，适合活动运营期 |
| 夜间护眼 | 深色背景 + 柔和蓝，降低夜间阅读疲劳 |

另外可单独设置**布局密度**（舒适 / 紧凑）、**是否显示首页图标导航**、**是否显示页脚链接区**、**附加样式类**。

### 3.2 三步完成配置

1. 打开「模板管理」，在「模板画廊」点「设为全站默认」——整站立即生效（最省事）。
2. 若只想改某类/某个页面：点表格「添加」，按提示填写：
   - **配置名称 / 配置标识**：自定义，标识只支持字母数字下划线中划线且不能重复；
   - **应用范围**：全站、首页、彩种频道页、栏目列表页、文章详情页、开奖公告页、走势图页、工具页、搜索页、标签页、静态页等；
   - **页面标识**：留空 = 该类全部页面；填彩种/栏目代码（如 `3d`、`3dyc`）或文章地址（如 `/3dtm/205441.html`）则精确到单页；
   - **模板方案 / 布局密度 / 渲染开关**；
   - 保存。
3. 用「预览生效模板」输入页面地址（如 `/3d.html`），确认命中的方案与优先级是否符合预期。

### 3.3 优先级与实时生效

```
精确页面绑定（场景 + 页面标识）  >  场景绑定（页面标识留空）  >  全站默认(global_default)  >  系统内置 classic
```

- 同一级别有多条时，**权重**大者优先；状态「禁用」的配置自动跳过。
- 后台一保存，前台**下一次请求**立即生效，无需发布、无需手动清缓存（模型事件会自动清理前台模板编译缓存与解析缓存）。
- 列表里勾选多条后，可在画廊点「应用到所选」批量切换方案。

---

## 四、SEO 管理

### 4.1 全局 SEO（推荐先配）

顶部「全局 SEO」面板填写以下字段后点「保存全局配置」：

| 字段 | 说明 |
| --- | --- |
| SEO 标题 | 完整标题，输出到 `<title>` 与 `og:title`；留空则用「页面原标题 + 站点名」 |
| SEO 关键词 | 输出到 `<meta name="keywords">`，多个用英文逗号分隔 |
| SEO 描述 | 输出到 `<meta name="description">` 与 `og:description`，建议 60~120 字 |
| 规范链接 | 输出到 `<link rel="canonical">`；留空自动取当前页面 URL |
| robots | `index,follow` / `index,nofollow` / `noindex,follow` / `noindex,nofollow` |

> **留空是安全的**：留空的字段会自动回退到下一优先级，不会把已有内容刷成空白。

### 4.2 单页 / 场景配置（最省事的做法）

1. 在「生效预览」的「从现有页面选择」下拉里选中目标页面（列表自动从彩种、栏目、最新文章生成，不用记格式）。
2. 点「为当前页面新增配置」——系统自动回填页面标识、页面名称与配置类型。
3. 只填需要覆盖的字段（例如只改标题），保存即可。
4. 点「查看最终结果」可看到最终标题、关键词、描述、robots 以及**命中链**，方便核对优先级。

### 4.3 优先级规则（逐字段独立回退）

```
1. 单页配置     page_type=page   （url:/xxx.html、article:123、channel:3d、category:3dyc ...）
2. 场景配置     page_type=scene  （scene:article、scene:channel ...）
3. 全局配置     page_key=global
4. 内容自带字段  文章/栏目/彩种自带的标题、关键词、描述
5. 站点配置     fd_setting 的 site_title / site_keywords / site_description
6. 控制器默认值 / 系统兜底
```

- **逐字段独立回退**：单页配置只填了标题时，关键词与描述会继续向下取值，不会变空。
- 同级别多条按 `priority` 大者优先。
- 页面标识由系统统一解析（`app\front\service\PageKeyService`），覆盖首页 / 频道 / 栏目 / 文章 / 开奖 / 走势 / 工具 / 搜索 / 标签 / 静态 / 会员等全部页面类型；也支持按 `url:/相对地址.html` 精确配置。
- 前台统一输出 `title / keywords / description / canonical / robots / og:*`，并做 HTML 转义，避免元数据注入。

### 4.4 常见页面标识示例

| 页面 | 标识 |
| --- | --- |
| 全站 | `global` |
| 首页 | `home` 或 `url:/index.html` |
| 关于我们 | `about` |
| 3D 频道页 | `channel:3d` |
| 某栏目页 | `category:3dyc` |
| 某篇文章 | `url:/3dtm/205441.html` |
| 3D 开奖历史 | `lottery:3d` |
| 3D 走势图 | `trend:3d` |
| 全部文章页 | `scene:article` |

---

## 五、全站后台通用优化（16 个 CRUD 页面统一生效，数据概览提供引导）

- **操作引导**：每页顶部一句话说明用途与推荐操作顺序；表单内有必填说明、字段名问号提示与输入指引。
- **表单分组与折叠**：按「基础信息 / 外观设置 / SEO 元数据 / 高级选项」分组，低频字段默认收进「高级选项」，主屏只保留必填与常用项。
- **快捷筛选**：文章、栏目、开奖、工具、达人、链接、站点配置、模板、SEO 等页面提供高频条件下拉/输入框，与右上角「通用搜索」可叠加使用。
- **批量操作**：勾选多行后出现批量条，支持批量启用/禁用、批量改字段（白名单字段）、批量删除；单次最多 500 条，分页上限 100 条。
- **服务端排序**：表格列支持点击排序，排序字段经过白名单清洗，杜绝注入。
- **性能优化**：列表只查询轻量列（文章排除正文与摘要、会员排除密码与盐、开奖排除详情文本等），并为高频筛选字段补充组合索引；`fd_template` / `fd_seo` 增加唯一键与组合索引。

---

## 六、权限节点

由 `php think fd:install --menu-only` 幂等写入 `ba_admin_rule`，可在「权限管理」按角色勾选分配：

- `fd/template/*`：`index / add / edit / del / sortable / batch / catalog / apply / applyglobal / preview / initdefaults`
- `fd/seo/*`：`index / add / edit / del / sortable / batch / pages / preview / saveglobal / initdefaults`
- 其余 15 个控制器统一新增 `batch` 节点（数据概览、搜索日志为只读页不开放）。

所有控制器最终继承 `app\common\controller\Backend`（经自有基类 `fd\FdCrud`），未关闭任何鉴权；`fd\` 模块写操作仍由 `FdGuard` 强制校验 Token。只读页面显式封死了继承来的批量接口。

---

## 七、自检与排错

```bash
php think fd:test          # 53 项静态/业务/权限/联动自检，应输出 PASS=53 FAIL=0
```

| 现象 | 排查 |
| --- | --- |
| 菜单里看不到新页面 | 执行 `php think fd:install --menu-only`，然后退出重新登录（前端路由有缓存） |
| 页面打开 404 / 旧界面 | 重新 `npm run build` 并把 `web/dist` 覆盖到 `public/`，强刷浏览器 |
| 提示缺表 `fd_template` / `fd_seo` | 执行 `php think migrate:run` |
| 改了模板前台没变化 | 确认改的是 status=1 的配置；用「预览生效模板」看命中来源；确认前台走 `front.php` |
| 改了 SEO 但标题没变 | 用「查看最终结果」看命中链；确认该字段是否被更高优先级配置覆盖；检查 `status` 是否为启用 |
| 数据概览报缺失节点 | 按提示执行 `php think fd:install --menu-only` |
| 前台页面整体异常 | 检查 `runtime/front/log`，确认 `app/front/view/layout/header.html` 已重新编译 |

前台联动冒烟（对已部署站点直接执行）：

```bash
curl -H "Host: fc.zcc.com" http://127.0.0.1:9222/
# 应含 data-fd-tpl、data-seo-source、name="robots"、og:title、fd-template.css
curl -H "Host: fc.zcc.com" http://127.0.0.1:9222/3d.html
curl -H "Host: fc.zcc.com" http://127.0.0.1:9222/index.html
curl -H "Host: fc.zcc.com" -H "server: true" http://127.0.0.1:9222/admin/fd.Dashboard/index
# 未登录应返回 {"code":303,...} 而非 HTML/404
```

---

## 八、代码分层速览（开发维护用）

| 层 | 位置 |
| --- | --- |
| 迁移 | `database/migrations/20261110000002_fd_template_seo.php` |
| 模型 / 验证器 | `app/admin/model/fd/{Template,Seo}.php`、`app/admin/validate/fd/{Template,Seo}.php` |
| 后台控制器 | `app/admin/controller/fd/{Template,Seo,FdCrud}.php` |
| 后台服务 | `app/admin/service/fd/{TemplateCatalog,SeoCatalog,MenuService,SiteCacheService}.php` |
| 前台解析（读侧权威） | `app/front/service/{PageKeyService,TemplateService,SeoService}.php` |
| 前台渲染 | `app/front/controller/Base.php`、`app/front/view/layout/{header,footer}.html`、`public/static/front/css/fd-template.css` |
| 后台前端 | `web/src/views/backend/fd/{entities.ts,crud/*,template/*,seo/*,dashboard/*}` |
| 自检 | `app/admin/command/FdTest.php`（A/B/C/D/E/F 六组） |

> 铁律：**页面标识（page_key）与模板方案代号只能由 `PageKeyService` / `TemplateCatalog` 定义**，后台下拉与前台解析共用同一套字典；新增方案必须同步 `fd-template.css`，否则会出现「后台选得到、前台认不出」。
