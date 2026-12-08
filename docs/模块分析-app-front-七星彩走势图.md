# 福多多内容站 · app\front 前台板块模块结构与七星彩走势图深度解析

> 版本：`2026-12-05`
> 范围：`app\front` 整个前台板块 + 七星彩（qxc / 对标站 7xc）走势图全部子版块
> 技术栈：ThinkPHP 8.1.4 + 原生 Think Template + jQuery + SVG 折线（无前端构建产物）
> 对标：`https://tools.17500.cn/plot/7xc.html`（首选）；对应子版块缺失时回退 `https://www.3d345.com/zoushi/7xc/{key}`
> 本地入口：`http://fc.zcc.com:9222/zoushi/qxc`、详情页 `/zoushi-chart/qxc/{chart}`

---

## 一、app\front 整体目录结构

```
app/front/
├── config/route.php                // url_html_suffix=false，.html 作为字面量参与匹配
├── middleware.php                  // 应用级中间件入口
├── route/front.php                 // 前台完整路由表（147 行）
│
├── controller/                     // 13 个前台控制器
│   ├── Base.php                    // 渲染基类：header+主体+footer、SEO、面包屑、分页、模板方案
│   ├── Trend.php ★                 // 走势图频道 / 详情 / JSON 接口
│   ├── Index.php / Category.php / Article.php / Lottery.php
│   ├── Tools.php / Api.php / Mobile.php / Page.php / Search.php
│   └── Member.php / Error.php
│
├── service/                        // 领域服务 + 契约/快照 JSON
│   ├── TrendChartService.php ★     // v4 数据引擎：开奖行装载、缓存、命中矩阵
│   ├── LotteryChartCatalogService.php ★ // 六彩种对标站契约引擎（10850 行）
│   ├── │  ├── buildRefModel() / buildRefPageModel() // qxc 详情页模型入口
│   │   └── qxc_snapshot/{chart}.json 覆盖层（1218 份逐格真值）
│   ├── lottery_chart_catalog.json / lottery_chart_fields_qxc{,_full}.json
│   ├── lottery_chart_skin_qxc{,_full}.json / lottery_chart_fields_qxc_full.json
│   ├── LotteryService.php          // fd_draw 开奖查询
│   ├── SiteService.php / SeoService.php / TemplateService.php
│   ├── UrlService.php / BreadcrumbService.php / PageKeyService.php
│   ├── ToolService.php / ToolCatalogService.php / ToolStatService.php
│   ├── ToolAlgorithmService.php / ToolAnalysisService.php
│   ├── MobileTrendService.php / LegacyChartService.php
│   ├── TrendReferenceHitService.php / DuanzuChartService.php
│   ├── LengreChartService.php / RwlChartService.php
│   └── ssq_snapshot/ / qxc_snapshot/ / p3_snapshot/ / dlt_snapshot/ ...（离线真值）
│
├── middleware/
│   ├── SessionInit.php / DeviceDetect.php / SiteInit.php / LoadLangPack.php
│   └── TrendCache.php ★             // 接口 30s 缓存 + 120/min 限流
│
├── validate/
│   └── TrendChart.php ★             // chart/latest/compare/history 四场景参数校验
│
└── view/
    ├── layout/{header,footer}.html  // 三段式骨架，统一 ?v= 资源版本
    ├── trend/{index,overview,chart,chart_ref,chart_ref_grid,
    │          chart_replica,legacy,hqzhzs}.html
    ├── tools/ / lottery/ / article/ / category/ / mobile/ / page/ / search/ / member/
    └── templates/                   // 当前为空，保留 view_set 副本机制
```

## 二、请求链路（频道页与详情页）

### 2.1 频道页 `/zoushi/qxc`

1. 根级 `route/front.php` 桥接 → `app/front/route/front.php:90`
   `Route::get('zoushi/:code', Trend@index)`。
2. 中间件 `SessionInit → DeviceDetect → SiteInit`；移动端 302 至 `/m/zoushi/qxc`。
3. `Trend::index('qxc')`（`Trend.php:114-146`）：
   `SiteService::lottery()` → `UrlService::trend()` → `ToolService::trendSections('qxc')`
   → `LotteryChartCatalogService::featured('qxc')` → `Base::render('trend/index')`。
4. `Base::render()`（`Base.php:57-160`）拼 `layout/header.html + trend/index.html + layout/footer.html`，注入 SEO / staticRoot / 模板方案。

### 2.2 子版块详情页 `/zoushi-chart/qxc/{chart}`

1. `app/front/route/front.php:91` → `Trend::chart('qxc', $chart)`（`Trend.php:149-390`）。
2. qxc 在 `refSkin` 白名单（`Trend.php:205`），走 `LotteryChartCatalogService::buildRefModel()`（`LotteryChartCatalogService.php:5829`），
   非 grid 类型再进入 `buildRefPageModel()`（`:3097`）→ `buildPageModel()`（`:1060`）。
3. 行数据底层由 `TrendChartService::loads()`（`:609-668`）读 `ba_fd_draw`（lottery_id=5），
   随后在 `:4779-4879` 用 `qxc_snapshot/{chart}.json` 逐格覆盖命中 / 遗漏 / 角标 / 连线 / 奖号。
4. 字段与皮肤契约来自 `lottery_chart_fields_qxc_full.json` 与 `lottery_chart_skin_qxc_full.json`
   （gzip+base64 打包，`unpackCharts()` `:144-165`）；模板 `trend/chart_ref.html`。
5. 资源：`zchart-ref.css / zchart-ref-adapter.css / zchart-chartlinks.css / zchart-guide-lines.css`
   + `zchart-legacy.js / zchart-chartlinks.js`，统一经 `Trend::chartAsset()`（`:584-587`）加
   `?v=20261211u`（`CHART_ASSET_VERSION`，`Trend.php:23`）。

### 2.3 JSON 接口 `/api/trend/chart`

`app/api/route/front_api.php:33` → `TrendCache` → `Trend::chartData()`（`Trend.php:448-483`）
→ `TrendChartValidate::scene('chart')` → `TrendChartService::resolve()`；与 SSR 共用同一模型。

## 三、组件规范与样式体系

- 模板：原生 Think Template，三段式 `Base::render()`；`TemplateService::resolve()` 支持
  `scene+页面 > scene > global > classic` 的模板方案，`Base::templateView()` 优先取 `templates/{view_set}/` 副本。
- 样式：`public/static/front/css/style.css / zchart.css / extra.css / templates/{classic,fresh,night,sunset}.css`
  等，版本号统一写在 `layout/header.html`；走势图专用 CSS 由 `Trend.php` 注入 `extraCss`。
- 前端行为：服务端直出表格，`zchart-legacy.js` 只负责 SVG 折线与筛选，不重新推导统计口径。
- `/web/` 是 BuildAdmin 后台 Vue3+Vite 工程，与前台无关；前台无 dist 参与。

## 四、数据交互逻辑：DB + 离线真值快照

| 层 | 来源 | 说明 |
| --- | --- | --- |
| 开奖原始行 | `ba_fd_draw`（lottery_id=5，104 期） | `LotteryService::draws()`；缓存键含最新期号，开奖后自动换键 |
| 字段/表头/皮肤 | `lottery_chart_fields_qxc{,_full}.json` | 1220 页契约；`plainMetricCount` 影响前置指标格偏移 |
| 逐格真值 | `app/front/service/qxc_snapshot/{chart}.json` | 1218 份，每份 `{chart,limit,rows:{期号:[{h,hit,l,v,d}]},prizes}` |
| 新期兜底 | `hit()` 通用算法 | 快照未覆盖期号走此分支；`QXC_REF_OVERRIDE=0` 可纯算法审计 |
| 接口缓存 | `TrendCache` + `CACHE_PREFIX fd:trend:rows:v13:` | 30s / 300s 两级，最新期号参与键 |

快照覆盖层关键逻辑（`LotteryChartCatalogService.php:4779-4879`）：
- 稀疏快照（<60 行，条件筛选页）在 `:3103-3111` 先把基础开奖窗口放大到
  `max(500, $limit*4)`，再在 `:4788-4792` 只保留参考站真实存在的期号；
- `snapHasPlain` 判断快照是否含前置普通指标格，据此计算 `snapIdx` 偏移；
- 命中、`data-omit` 遗漏、`l-line` 分隔线、`data-dim/data-value` 均按快照回写；
- 独立指标列从 `row.metrics` 尾部按快照文本覆盖。

## 五、七星彩子版块定位

- 目录契约：`lottery_chart_catalog.json` 中 qxc 的 `refUrl=/zoushi-chart/7xc/{key}`；
- 目录权威清单：`lottery_chart_catalog.json → lotteries.qxc.sections[].links[].key`，
  **75 个分组 / 1217 个链接 / 1213 个唯一 key**（4 个 key 跨分组重复）；`_full` 契约 1220 页，
  快照 1218 份（比目录多 7 个别名、少 2 个 kdhz0 条件页）；
- 17500 索引 `https://tools.17500.cn/plot/7xc.html` 含 1228 个 7xc* 入口；
- 既有结论：1220/1226 与 3d345 逐格一致；`tu-kj / tu-zx / line-hzhw / tu-max / omit-lk / hot-lr`
  六个在参考站无对应页面，本地走算法兜底（页面仍 200）。
- 计算逻辑实现位置：`LotteryChartCatalogService::hit()`（命中），
  `buildRefPageModel()` 快照覆盖层（逐格真值），`TrendChartService` 开奖行与基础派生。
- 相关工具：`tools/audit_qxc_fields.py`（逐格审计）、`tools/build_qxc_snapshot.py`（快照生成）、
  `tools/qxc_apply_batch_fix.py`（契约+快照批量修复）、`tools/refresh_qxc_snapshot_latest.py`
  （新期补齐）、`tools/retry_qxc_unresolved.py`（限流补抓）、
  `tools/trend_chart_qxc_replica.test.mjs`、`tools/trend_chart_qxc_data_browsers.test.mjs`（回归）。

## 六、模块依赖关系

```mermaid
graph TD
  U["/zoushi/qxc 或 /zoushi-chart/qxc/{chart}"] --> R0["route/front.php 桥接"]
  R0 --> R1["app/front/route/front.php"]
  R1 --> MW["SessionInit → DeviceDetect → SiteInit"]
  MW --> TC["Trend::index() / Trend::chart()"]
  TC --> SITE["SiteService / SeoService / UrlService / TemplateService"]
  TC --> TOOL["ToolService::trendSections / siblingCharts"]
  TC --> CAT["LotteryChartCatalogService::buildRefModel → buildRefPageModel"]
  CAT --> CFG["lottery_chart_fields_qxc_full.json + skin_qxc_full.json"]
  CAT --> SNAP["qxc_snapshot/{chart}.json（逐格真值覆盖层）"]
  CAT --> HIT["hit() 派生：新期兜底"]
  TSC["TrendChartService::loads()"] --> DB["ba_fd_draw（lottery_id=5）"]
  CAT --> TSC
  TC --> BASE["Base::render()"]
  BASE --> TPL["layout/header.html + trend/chart_ref.html + layout/footer.html"]
  TPL --> ST["/static/front/css/zchart*.css + js/zchart-legacy.js (?v=20261211u)"]
  API["/api/trend/chart"] --> ARC["app/api/route/front_api.php → TrendCache"]
  ARC --> TD["Trend@chartData → TrendChartValidate → TrendChartService::resolve()"]
  TD --> DB
```

## 七、最新期数据根因（2026-12-05）

- 现象：所有子版块「其他期号行正确，最新期号行错误」。
- 根因：`ba_fd_draw` 已发布七星彩 **2026139（2026-12-04）**，而 qxc 快照生成于 2026-12-03：
  1151/1218 份最新只到 **2026138**，另 67 份条件页停在更早期。新期号未命中快照，回落到通用
  `hit()` 算法；稀疏条件页还会在 `array_filter` 阶段整行丢失。部分契约存在 `plainMetricCount`
  偏移，导致球号、遗漏与派生列与对标站不符。抽样 54 个子版块中 53 个最新期行与参考站存在差异，
  历史行仍由快照正确还原。
- 修复：用 `tools/refresh_qxc_snapshot_latest.py 2026139 --force --workers 6` 把参考站最新期
  逐格真值合并进本地快照（保留 60 期窗口与既有列模板），运行时仍纯本地，不改模板 / CSS / 契约。
- 工具同步修正：原脚本 `REF3D` 用 `?limit=10`，写出的遗漏值被目标站截到 10，与快照 60 期窗口不符；
  已改为 `?limit=60`。`update_snapshot()` 增加 `force` 参数，使 `--force` 能真正覆盖已写入的
  错误期行（原实现即使带 `--force` 也会因 `issue in rows` 直接 return False）。新增 `--workers`
  并发选项（默认 6），全量 1218 份从串行约 80 分钟压缩到约 15 分钟。
- 口径说明：17500 的遗漏值使用全历史长窗口（如 145），本地历史行统一使用 3d345 的 60 期窗口
  （如 60）。为避免“只改最新期却与相邻历史行窗口不一致”，最新期采用与历史行同源的 3d345 窗口真值；
  17500 用于命中位与字段语义的交叉验证，参照其“无对应子版块”规则回退 3d345。

## 八、回归验证

```bash
# 静态契约 / 全量子版块冒烟
node tools/trend_chart_qxc_replica.test.mjs
# Chromium / Firefox / WebKit（对应 Safari 引擎）多浏览器 + 响应式
node tools/trend_chart_qxc_data_browsers.test.mjs http://fc.zcc.com:9222
# 页面冒烟
curl -s -o /dev/null -w '%{http_code}\n' http://fc.zcc.com:9222/zoushi-chart/qxc/7xcws123-bai
```

2026-12-05 实测结果：
- 补期：1218 份快照中 1150 份写入 2026139；68 份为 `hzkd/kdhz` 条件筛选页，对标站本身不列新期（34+34）。
- 逐格审计：1150 页最新期行与 3d345 `?limit=60` 对比，数据列 0 差异；复核阶段剔除的 26 项中
  23 项为别名（`kd/tu-*` 等）与限流误报，4 页 `cxt/rwl/zsdwyl` 的前导列偏移在历史行同样存在，
  属既有契约差异，本次未改。
- 静态回归 `trend_chart_qxc_replica.test.mjs`：PASS 42 / FAIL 0。
- 多浏览器回归 `trend_chart_qxc_data_browsers.test.mjs`：36/36 PASS（Chromium/Firefox/WebKit，
  含 2026132 历史行、1024/1280/1440 无横向溢出、移动 302 与 `body.fd-mobile`）。
- 最新期专项浏览器复核：4 个代表页 × 3 引擎，期号/列数/命中列/逐格文本与快照一致，15/15 PASS，0 JS 错误。
- `php -l Trend.php / LotteryChartCatalogService.php` 与 `py_compile refresh_qxc_snapshot_latest.py` 全过。

## 九、新期零外网规则库（P0，2026-12-05）

目标：新期号出现后不刷新快照、不联网也能复现正确行。实现分 P0 归纳器 → P1 运行时合成 →
P2 逐族补规则 → P3 全量回放。P0 已落地：

- `LotteryChartCatalogService::qxcRuleFeatures()` / `qxcRuleHit()`：183 个共享特征（位号、
  大小/奇偶/路数、和值/跨度/计数、两两组合、三位组合）以及 `le_/ge_` 阈值规则判定，
  归纳器与运行时同源。
- `tools/build_qxc_runtime_rules.php`：从每份快照 60 期真值 + `ba_fd_draw` 反推每列规则，
  用前 59 期训练、最后一期做**完整 60 位掩码严格留一验证**，只把逐位相等的规则写入
  `app/front/service/qxc_runtime_rules.json`（0.74 MB）。
- P0 实测：1218 份快照中 1143 份参与归纳、75 份稀疏页跳过；74830 列中 25980 列学到规则
  （含 22074 条常量规则），留一预测 25980/25980 完全一致；**35 个子版块整页全列覆盖**。
- 未覆盖集中在编码型族：`qxcDz136*`（840 列/页）、`qxcDz127*`（360 列/页）、
  `qxcFjs*`（126~210 列/页），其列标签是按数字分区枚举（如 `0-123-456789`），
  命中语义不是简单号码属性比较，需 P2 按分区语义补规则。
- 当前规则库**尚未接入运行时**，线上行为完全不变；P1 完成前不得把它当作新期正确性依据。

### P1 运行时合成层（已实现，默认关闭）

- `LotteryChartCatalogService::applyQxcRuntimeRules()` 已接入 `buildRefPageModel()` 的 qxc 快照块尾部：
  仅处理 `issue > 快照最后一期` 且不在快照中的行，按规则判定命中、按上期遗漏递推、
  复用历史同类格 HTML/class/l-line，并按快照最近格式归一化奖号列。
- 安全开关：必须设置环境变量 `QXC_RUNTIME_RULES=1` 才生效；默认关闭，线上行为与 P0 前完全一致。
- 模拟验证（临时移走 2026139 后渲染）：`dx` 差异格从 30 降到 8，`7xcws123-bai` 从 10 降到 7，
  但 `qxc-fb` 因非命中格模板口径不同反而从 0 变 61。说明遗漏/文本模板尚未校准，
  **不能默认开启**。

### P2 分区族语义探测（进行中）

- `qxcDz136*` / `qxcDz127*` / `qxcFjs*` 的列标签是数字分区枚举（如 `0-123-456789`），
  已验证：简单号码属性特征、单条件分区特征、2~3 条件 AND/OR 组合均无法逐列精确还原真值；
  全局最佳近似为「前 3 位中任一位落在 6 数字大组」约 86.1% 一致，仍不满足 100%。
- 这些族需要按对标站真实分区算法继续反推；在此之前规则库无法覆盖它们，新期行仍会出错。

### P1/P2 本轮进展（仍未达标）

- 新增 `inFront` / `inAll` / `inRangeXY` 位段归属规则，以及 `dist` 分区查表规则：
  `qxcRuleHitDist()` 按列标签把 0-9 分组，统计指定 3 个位号落入各组的数量分布，
  用训练期归纳的映射判命中。分区族已验证 100% 服从该规则（dz136 840/840、dz127 360/360、fjs46 210/210）。
- P1 遗漏口径修正：不再“上期遗漏 +1”，而是按快照 60 期里该列**最近一次命中的位置**重算
  （`count(issues) - lastHitIdx`），窗口内从未命中则按 60 封顶；命中角标按连续命中期数递推。
- 规则库更新：33568/74830 列（44.9%），71 页整页覆盖，留一验证 33568/33568 一致。
- 代表页模拟新期逐格验证：`dx`、`7xcws123-bai`、`qxc-fb` 文本/命中 0 差异，`hmfb` 仅 2 格差异。
- 全量离线回放（1143 页）：逐格一致 96 页（上轮 64），命中错误格 12111（上轮 17991），
  仍未达标。剩余未覆盖集中在 `qxcZhixlm*`、`qxcP*Amplitude`、`qxcP*Lqc*`、
  `qxcD*wDwylw*` 等依赖**上一期号码**的派生列。
- P1 仍默认关闭（`QXC_RUNTIME_RULES=1` 才生效），线上行为未变；
  `php -l` 与静态回归 42/42 通过，抽查页面 200。

### P2 第二轮（上期特征 + 通用查表）

- 特征库加入上一期号码与派生量（`prev_p*`、`amp*`、`lqc*`、`spj*`、`dw*`、`ampPair*` 等）。
- 把「分区查表」推广为通用 `lookup_` 规则：某特征值的所有取值各自对应固定命中态。
  高基数特征（>20 个取值或存在仅 1 期的取值）会过拟合，已限制剔除。
- 规则库 37791/74830 列（50.5%），74 页整页覆盖，留一验证 37791/37791。
- 全量回放仍未达标：930 页中逐格一致 78 页，命中错误格 10607。
  未覆盖集中在 `qxcZhixlm*`、`qxcJwhc*`、`qxcRylmh` 等需要更复杂语义的族。
- 结论：自动规则归纳在当前 60 期样本下无法保证 1226 页 100% 正确；P1 继续默认关闭。
  （同项目七乐彩同类任务走同一路线，上限 94.6%，剩余 5.4% 同样卡在快照窗口前的历史依赖。）

## 十、最终方案：开奖后自动补期（用户确认，2026-12-06）

用户确认改为「自动补期」：新期开奖号入库后，由计划任务自动抓取参考站新期逐格真值写入本地快照；
页面渲染全程纯本地，无需任何人手工刷新快照，且能保证 100% 与对标站一致。

- 命令：`app/admin/command/FdQxcSnapshot.php`，注册名 `fd:qxc-snapshot`（`config/console.php`）。
- 流程：`fd:collect` 开奖入库 → `fd:qxc-snapshot` 检测 `ba_fd_draw` 最新期 →
  与常规快照（排除 78 个 hzkd/kdhz 条件页）比对 → 缺期则调用
  `tools/refresh_qxc_snapshot_latest.py <期号> --missing-only --workers=6` 抓取并写入。
- 幂等：以「全部常规快照都已包含该期」为判据，条件页不列新期属正常；重复执行不会重复抓取。
- 计划任务（宝塔/crontab，建议开奖后每 10 分钟一次；脚本自身幂等）：

```bash
*/10 * * * * cd /path/FC_Patterns && php think fd:qxc-snapshot >> /path/FC_Patterns/runtime/qxc-snapshot.log 2>&1
```

- 运维命令：

```bash
php think fd:qxc-snapshot                              # 自动检测并补齐
php think fd:qxc-snapshot --dry-run                    # 只检测
php think fd:qxc-snapshot --issue=2026140              # 指定期号
php think fd:qxc-snapshot --force --keys=7xcws123-bai  # 人工重抓单页
```

- 验证：`php think fd:qxc-snapshot --dry-run` 输出
  `issue=2026139 covered=1150/1218 (normal 1140/1140, conditional 78)` + `[skip]`；
  `--force --keys=7xcws123-bai` 端到端调用 Python 脚本返回 `direct:1`，本地快照与对标站逐格一致。
- 规则库 P0/P1/P2 代码保留但默认关闭（`QXC_RUNTIME_RULES` 未设置时不生效），
  作为外网不可用时的实验性回退，不影响线上渲染。

### 真实新期 2026140 端到端验证（2026-12-07）

- 背景：`ba_fd_draw` 出现 qxc 2026140（`3,0,6,2,0,1,1`，2026-12-06），快照尚未覆盖。
  补期前实测纯本地算法：`7xcws123-bai` 3 格差异、`hmfb` 83 格、`dx` 27 格，`qxc-fb` 0 格，
  证明纯规则/算法路线在真实新期上仍会出错。
- 执行补期：`python tools/refresh_qxc_snapshot_latest.py 2026140 --missing-only --workers 6`，
  1151 份成功、67 份条件页（对标站本身不列该期，预期跳过），耗时约 23 分钟。
- 补期后逐格比对 6 个代表页（含此前失败的 `hmfb`/`dx`、超大页 `7xcws345-dz136`、
  `7xcws345-zhixlm`）：**全部 0 差异**。
- 回归：`fd:qxc-snapshot --dry-run` 幂等命中 `[skip]`（normal 1140/1140）；
  静态回归 42/42；三浏览器回归 36/36；频道页与详情页 200；`php -l` 通过。
