# 福多多内容站 · app\front 前台板块模块结构与排列三走势图深度解析

> 版本：`2026-11-12`
> 范围：`app\front` 整个前台板块 + 排列三走势图全部子模块
> 技术栈：ThinkPHP 8.1.4 + 原生 Think Template + jQuery 3.7 + ECharts 6.1
> 对标：`https://www.3d345.com/zoushi/pl3`

---

## 一、app\front 整体目录结构

```
app/front/
├── config/route.php                // 前台子应用独立路由配置（think-multi-app 自动加载）
├── middleware.php                  // 前台子应用默认中间件入口
├── route/front.php                 // 前台完整路由表（全部页面 + 走势图入口）
│
├── controller/                     // 10 个前台控制器
│   ├── Base.php                    // 前台控制器基类（渲染 / SEO / staticRoot）
│   ├── Index.php                   // 首页、sitemap、robots
│   ├── Article.php                 // 文章详情
│   ├── Category.php                // 频道 / 栏目 / 子栏目
│   ├── Lottery.php                 // 开奖公告列表与详情
│   ├── Trend.php ★                 // 走势图入口（4 个页面 + 4 个 JSON 接口）
│   ├── Tools.php                   // 工具页（计划）
│   ├── Search.php                  // 搜索
│   ├── Page.php                    // 单页（about / 404 / tag）
│   ├── Member.php                  // 前台会员（达人入驻）
│   ├── Api.php                     // 前台公开 JSON 接口（views / sjh / lottery）
│   └── Error.php                   // 404 / 500 兜底
│
├── service/                        // 10 个领域服务类
│   ├── TrendChartService.php ★    // 走势图数据引擎 v4（核心，1700+ 行）
│   ├── LotteryService.php         // 开奖查询（draws / history / latest）
│   ├── SiteService.php             // 站点级元信息（lottery / tableExists）
│   ├── ToolService.php             // 工具页与走势图入口导航
│   ├── ContentService.php          // 内容聚合
│   ├── SeoService.php              // SEO 元标签
│   ├── UrlService.php              // URL 生成（publicCode 支持 p3↔pl3 兼容）
│   ├── TemplateService.php         // 模板加载
│   ├── MemberService.php           // 前台会员
│   └── PageKeyService.php          // 页面键 / 缓存
│
├── validate/                       // 3 个验证器
│   ├── TrendChart.php ★           // 走势图接口 4 场景参数校验
│   ├── Member.php
│   └── Expert.php
│
├── middleware/                     // 2 个中间件
│   ├── SiteInit.php                // 站点初始化（读取彩种 / 设置 / SEO）
│   └── TrendCache.php ★           // 走势接口响应缓存 30s + 单 IP 限流 + X-Trend-Cache 头
│
└── view/                           // 19 个原生 Think Template 模板
    ├── layout/{header,footer}.html // 全局头尾（zchart.css?v=20261112d 统一版本号）
    ├── index/index.html
    ├── article/index.html
    ├── category/{channel,list}.html
    ├── lottery/{index,list,detail}.html
    ├── trend/{index,chart}.html ★   // 走势图入口页 + 具体图表页
    ├── search/index.html
    ├── member/index.html
    ├── tools/{index,detail}.html
    └── page/{404,about}.html
```

## 二、走势图模块架构（Trend 子系统）

### 2.1 分层数据流

```
用户访问 /zoushi-chart/pl3/hmfb
       │
       ▼
┌── ThinkPHP Router ──┐
│  front.php 路由表    │  注册 'zoushi-chart/:code/:chart' 到 Trend@chart
└─────────┬───────────┘
          ▼
┌── Trend Controller ──┐
│  ① 参数规整          │  pl3 → p3（库内彩种代码）
│  ② 期数标准化        │  normalizeLimit(1-500)
│  ③ 调用 Service      │  TrendChartService::resolve($code,$chart,$limit)
│  ④ 注入视图变量      │  seo / headerMode / chartModel / rows / 资源版本号
│  ⑤ SSR 渲染          │  render('trend/chart', [...])
└─────────┬───────────┘
          ▼
┌── TrendChartService ─────────────────────────────────────────┐
│  ★ 唯一数据源（SSR 与 JSON 接口共用同一份模型）              │
│                                                               │
│  ① resolve() 总入口   → registry 查配置 + 数据装载           │
│  ② loads()          → 开奖原始行（Cache + 字段裁剪）          │
│  ③ rowize()         → 单行标准化（nums/sum/span/parityForm…）│
│  ④ enrichForms()    → 补充 typeOf / shapeOf / lxTypeOf        │
│  ⑤ applyGroups()    → 趋势列分组 + 遗漏回溯 + 纵向连线标记    │
│  ⑥ columnStats()    → 单遍计算底部 6 行统计                   │
│  ⑦ buildXxx()       → 6 种 family 各走独立装配分支            │
│  ⑧ omitTrendChart() → 附加 ECharts 数据契约                   │
│  ⑨ baseModel()      → 公共模型字段 + chartAttr 转义字符串     │
└─────────┬─────────────────────────────────────────────────────┘
          ▼
┌── Think Template ──┐
│  chart.html         │  期数/连线/遗漏/星期/搜索控制栏
│                     │  走势数据网格（thead/tbody/tfoot）
│                     │  ECharts 面板（data-zc-chart 载荷）
│                     │  类型/形态 chip + 分析面板
└─────────┬───────────┘
          ▼
┌── 前端静态资源 ──────────────────────────────┐
│  加载顺序：jQuery → ECharts → zchart-echarts → zchart │
│                                                      │
│  zchart-echarts.js  图表层（buildLine/buildOmit/buildHot…）
│  zchart.js          交互层（initGrid/initCharts/initAutoRefresh）
│  zchart.css         设计令牌 + 响应式 + ECharts 样式   │
└──────────────────────────────────────────────────────┘
```

### 2.2 数据引擎 v4 核心改造点

| 维度 | v3（旧版） | v4（当前版） | 效果 |
| --- | --- | --- | --- |
| 列分组 | 5 个入口同 40 列 | 按 family+groups 独立分组 | D1 修复 |
| 遗漏值 | 窗口内从 1 起算 | 90 期回溯链 | D2 修复 |
| 列统计 | 每列单独遍历 | 单遍同时累计 6 项 | 4800→120 次迭代 |
| 缓存层 | 无 | 四层缓存 + 字段裁剪 | IO 大幅降低 |
| 图表渲染 | 手写 SVG 折线 | ECharts 6.1（tooltip/zoom/legend） | C1 修复 |
| 自动同步 | 手动刷新 | latest 轮询 + delta 增量 | C3 修复 |
| 接口层 | 无验证器 | TrendChart 4 场景 + TrendCache | P3 修复 |

### 2.3 图表注册表（$registry）

当前 **21 个子模块**，分 6 种 family：

| family | 图表代码 | 实际列数 | 说明 |
| --- | --- | --- | --- |
| distribution（分布） | hmfb / tu-fb / tu-fb2 / tu-zx / tu-hz / tu-kj / tu-lh | 10-40 | 遗漏格 + 纵向连线 |
| line（连线） | kjfb / line-hmfb | 30-40 | 号码小球 + 强调连线 |
| value（数值） | line-hzhw / line-hzkj / hz / hzfx / kd | 10-38 | 双 Y 轴折线 + 遗漏网格 |
| omit（遗漏图）★ | omit-lk | 40 | 柱状排行 + 遗漏趋势 |
| hot（冷热图）★ | hot-lr | 10 | 冷热指数 + 当前遗漏副轴 |
| attribute（属性） | jo / zh / p-yy / wx / dwzs1 | — | 类目轴 step 折线 |

**与对标站差距**（对标站排列三走势图有约 35+ 入口）：

| 缺失图表 | 功能 | 所属 family | 实现方案 |
| --- | --- | --- | --- |
| tu-cd 成对 | 三个数字中有重复的（组三+豹子） | attribute | 新 attr=pair |
| dx 大小走势 | 和值大小（和值≥14 大 / 和值≤13 小） | attribute | 新 attr=sumSize |
| dzx 大中小 | 和值区间（0-6 小 / 7-13 中 / 14-27 大） | attribute | 新 attr=dzx |
| dzx2 大中小排列 | 按数字本身的大中小（4-6 中 / 0-3 小 / 7-9 大）排序 | attribute | 新 attr=dzxNums |
| tu-jo 奇偶分布 | 和值奇偶 | distribution | 新 groups=['parity'] |
| tu-dx 大小分布 | 和值大小 | distribution | 新 groups=['size'] |
| ys3 012路 | 和值 012 路 | attribute | 新 attr=mod3 |
| yy-t 阴阳走势 | 和值大小（p-yy 已有，可能是展示口径差异） | attribute | 复用 size 或新 attr |

## 三、TrendChartService 数据引擎内部结构

### 3.1 关键常量

```php
MAX_PERIOD      = 500       // 最大期数档位
PAGE_PERIOD_CAP = 120       // DOM 直出上限
DEFAULT_PERIOD  = 60        // 默认期数
PERIODS         = [30,50,60,100,200,300,500]
BACKTRACK_PERIOD = 90       // 遗漏回溯期数
CACHE_TTL       = 300       // 开奖数据缓存秒数
STAMP_TTL       = 30        // 最新期号缓存秒数
CACHE_PREFIX    = 'fd:trend:'
TYPE_DICT       = ['豹子','组三','全顺','半顺','杂六']
SHAPE_DICT      = ['平行','上升','下降','凸起','凹下']
DIGIT3          = ['3d','p3','pl3']
METRICS         = ['sum','sumtail','span']            // 数值维度
CATEGORY_METRICS = ['parity','size','prime','type','shape','lx']  // 类别维度
```

### 3.2 分组定义（groupDefs）

```php
all     → 10 列（0-9 全部数字，不分位置）
b       → 10 列（百位走势）
s       → 10 列（十位走势）
g       → 10 列（个位走势）
zx      → 10 列（组选分布，去重升序）
sum     → 28 列（和值 0-27）
sumtail → 10 列（和尾 0-9）
span    → 10 列（跨度 0-9）
lh      →  3 列（无连号/二连号/三连号）
parity  →  2 列（奇偶，待补）
size    →  2 列（大小，待补）
dzx     →  3 列（大中小，待补）
mod3    →  3 列（012路，待补）
```

### 3.3 四层缓存体系

```
L1 开奖原始行    Cache::get("fd:trend:rows:{lotteryId}:{stamp}:{limit}")   // 300s
L2 最新期号戳    Cache::get("fd:trend:stamp:{lotteryId}")                   // 30s
L3 接口响应缓存  TrendCache 中间件写入                                       // 30s
L4 全局节流      think-throttle CounterFixed GET 120/min
```

缓存失效：开奖数据发布后 `fd_draw` 有新记录 → `latestIssue()` 返回新期号 → L1 键自动切换 → 下次请求自然拉新数据。

## 四、前端交互层

### 4.1 zchart.js（交互层，617 行）

| 模块 | 能力 |
| --- | --- |
| initGrid | DOM 扫描 → cellCache 缓存 → 期数/筛选/统计实时重算 |
| initCharts | ZCECharts.init + 维度切换 + 重置区间 |
| initAutoRefresh | 60s 轮询 latest → delta 增量 → appendRows |
| renderRow | 与模板结构一致的 HTML 生成函数 |
| saveState | 筛选条件持久化到 sessionStorage |
| toast | 轻提示（复制成功 / 同步成功） |

优化点：
- cellCache 避免反复遍历 DOM
- applyPeriod 窗口内即时切换（无刷新）
- scope=delta 增量刷新（表格 + ECharts 同时更新）

### 4.2 zchart-echarts.js（图表层，664 行）

| kind | 构建函数 | 图形构成 |
| --- | --- | --- |
| line | buildLine | 双 Y 轴折线 + 渐变面积 + max/min markPoint |
| omitTrend | buildOmitTrend | 多序列遗漏 step 折线 |
| omit | buildOmit | 上：遗漏排行 bar×3；下：遗漏趋势 line×N |
| hot | buildHot | 冷热指数 bar + 当前遗漏副轴 bar |
| attribute | buildAttribute | step 折线（类目轴） |
| bars | buildBars | 横向条形图（统计面板） |

公共特性：
- dataZoom（inside + slider）区间缩放
- tooltip 自定义 formatter（期号/日期/序列值）
- legendToggleSelect 维度切换
- ResizeObserver + resize + orientationchange 三重自适应

### 4.3 zchart.css（970 行）

设计令牌（Design Tokens）：
```css
--zc-issue-w: 84px;     --zc-prize-w: 64px;
--zc-hit: #9856d9;      --zc-hit-ink: #7b3fc4;      --zc-hit-soft: #f3ecfc;
--zc-hot: #e60012;      --zc-cold: #2a82e4;
--zc-line: #f2edf9;     --zc-line-strong: #e7ddf5;
```

响应式断点：991px / 767px / 480px；无障碍：prefers-reduced-motion。

## 五、接口契约

### 5.1 路由表（app/api/route/front_api.php）

```php
Route::get('trend/chart',  Trend@chartData);   // ?code=p3&chart=hmfb&limit=60&scope=full|delta&since=2026297
Route::get('trend/latest', Trend@latest);      // ?code=p3
Route::get('trend/compare', Trend@compare);    // ?code=p3&chart=hmfb&periods=30,60,100
Route::get('trend/history', Trend@history);     // ?code=p3&chart=hmfb&from=2026200&to=2026297
```

### 5.2 验证器场景（app/front/validate/TrendChart.php）

| 场景 | 校验规则 |
| --- | --- |
| chart | code(alphaDash,≤20) + chart(alphaDash,≤30) + limit(between:1,500) + scope(in:full,delta) + since(alphaDash,≤32) |
| latest | code(alphaDash,≤20) |
| compare | periods(正则 ^\d{1,3}(,\d{1,3}){0,5}$ + 每档 1-500) |
| history | from/to(alphaDash,≤32) + limit(between:1,500) |

非法 → HTTP 422 + `{"code":0,"msg":"...","data":null}`

### 5.3 返回数据核心结构

```jsonc
{
  "code": 1, "msg": "ok",
  "data": {
    "ok": true,
    "family": "distribution",      // 渲染形态
    "chartCode": "hmfb",          // 图表代码
    "title": "号码分布",
    "limit": 60, "available": 3800, "window": 120,
    "periods": [{"value": 30, "enabled": true, "inline": true}, ...],
    "chart": {                     // ECharts 数据契约
      "kind": "omitTrend",
      "xAxis": {"issues": [], "dates": [], "labels": []},
      "series": [{"key": "0", "label": "数字0", "color": "...", "vals": []}],
      "defaultRange": 60
    },
    "rows": [                      // 走势行
      {
        "issue": "2026297", "date": "11/11", "weekday": "三",
        "balls": [{"number": 1}],
        "sum": 6, "sumtail": 6, "span": 2,
        "parity": "偶", "size": "小", "prime": "质", "mod3": 0,
        "groupType": "全顺", "catShape": "上升",
        "cells": [{"hit": true, "text": "1", "omit": 0, "count": 1, "connUp": false, "connDown": true}]
      }
    ],
    "footStats": [                 // 底部 6 行统计
      {"count": 12, "curOmit": 3, "lastOmit": 5, "avgOmit": 7, "maxOmit": 19, "maxRun": 2}
    ],
    "meta": {"latestIssue": "2026297"}
  }
}
```

## 六、与对标站 3d345.com 的差距与补齐清单

### 6.1 缺失图表（需补齐）

| 图表 | 对标站 URL | 功能 | 实现 family |
| --- | --- | --- | --- |
| **tu-cd** | `/zoushi-chart/pl3/tu-cd` | 成对（组三+豹子）分布 | attribute（attr=pair） |
| **dzx** | `/zoushi-chart/pl3/dzx` | 和值大中小分布 | attribute（attr=dzxSum） |
| **dzx2** | `/zoushi-chart/pl3/dzx2` | 大中小排列（按数字本身大中小） | attribute（attr=dzxNums） |
| **ys3** | `/zoushi-chart/pl3/ys3` | 012 路分布 | attribute（attr=mod3） |
| **tu-jo** | `/zoushi-chart/pl3/tu-jo` | 和值奇偶分布 | distribution（groups=[parity]） |
| **tu-dx** | `/zoushi-chart/pl3/tu-dx` | 和值大小分布 | distribution（groups=[size]） |
| **dx** | `/zoushi-chart/pl3/dx` | 和值大小走势 | attribute（attr=sumSize） |
| **yy-t** | `/zoushi-chart/pl3/yy-t` | 阴阳走势（与 p-yy 相近，待确认） | attribute 复用 |

### 6.2 视觉与交互细节

| 对标站特性 | 当前状态 | 优化方向 |
| --- | --- | --- |
| 走势表格背景色交替 | 未实现 | 斑马纹条纹（odd/even） |
| 表头粘性固定 | 已实现（sticky top） | ✓ |
| 期号列粘性 | 已实现（sticky left） | ✓ |
| 悬浮高亮整行 | 已实现 | ✓ |
| 命中小球 hover 放大 | 已实现（box-shadow） | ✓ |
| 底部统计 6 行 | 已实现 | ✓ |
| 和值区间标签 0~6/7~13/14~20/21~27 | 已在 SUM_ZONES 常量 | ✓ |
| 豹子/组三/全顺/半顺/杂六 chip | 已实现 | ✓ |
| 平行/上升/下降/凸起/凹下 chip | 已实现 | ✓ |
| 自动同步状态指示 | 已实现（zc-live 绿色点） | ✓ |
| 期数档位快速切换 | 已实现（7 档 seg） | ✓ |
| 星期筛选 | 已实现 | ✓ |
| 期号检索 | 已实现 | ✓ |
| 复制数据 | 已实现（navigator.clipboard + TSV） | ✓ |
| 全屏 | 已实现 | ✓ |
| 使用说明面板 | 已实现 | ✓ |
| ECharts 双 Y 轴折线 | 已实现 | ✓ |
| 遗漏图/冷热图 | 已实现 | ✓ |
| 历史回溯 compare/history | 已实现 | ✓ |

### 6.3 性能优化点

| 维度 | 当前 | 可优化方向 |
| --- | --- | --- |
| 500 期 × 40 列 DOM | 20,000 单元格（SSR 直出） | 虚拟滚动 + 懒渲染（v3 版本已考虑但未实施） |
| 表格 sticky 性能 | 多 sticky 层叠 | 用 IntersectionObserver 替代 CSS sticky（兼容低版本浏览器） |
| 缓存命中观测 | 中间件写 X-Trend-Cache | 增加 Prometheus-style 计数（应用层埋点） |
| 自动同步轮询间隔 | 固定 60s | 开奖后短间隔 + 夜间长间隔的自适应轮询 |
| 图片/字体资源 | 无额外依赖 | ✓ 已做到零新增依赖 |

## 七、安全与权限

- **菜单权限**：`fd_trend` 表存走势图入口，BuildAdmin 后台 CRUD 管理，`admin_rule` 控制后台操作权限
- **接口公开性**：4 个走势接口全部为只读公开数据，不涉及用户隐私
- **参数边界**：验证器白名单约束（alphaDash / between），422 拒绝非法输入
- **限流纵深**：TrendCache 中间件 + think-throttle CounterFixed 双保险
- **缓存键安全**：键含彩种代码与最新期号，无用户输入拼接风险

## 八、扩展指引

新增一个走势子模块的 4 步：

1. **注册图表**：`TrendChartService::$registry` 增一项，声明 family/groups/metrics/title/desc
2. **补列分组**：若引入新分组，`groupDefs()` 增新组的数字集合
3. **补图形契约**：若新 kind，`zchart-echarts.js BUILDERS` 增构建函数
4. **补入口菜单**：`fd_trend` 表增对应 URL（建议走迁移，幂等）

## 九、文件版本号管理

| 版本号位置 | 当前值 | bump 时机 |
| --- | --- | --- |
| `Trend::CHART_ASSET_VERSION` | `20261112d` | 改 zchart.js / zchart.css / zchart-echarts.js |
| `layout/header.html` 中 `zchart.css?v=` | `20261112d` | 改 zchart.css |

**铁律**：两个位置必须同步 bump，否则浏览器会缓存旧资源导致线上问题。

---

> 本模块分析文档覆盖目录结构、架构分层、数据引擎、前端交互、接口契约、对标差距、安全与扩展指引，可作为后续迭代与新人 onboarding 的唯一参考。
