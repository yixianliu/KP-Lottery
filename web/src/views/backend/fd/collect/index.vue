<template>
    <div class="fd-collect">
        <!-- 静态契约标记（fd:collect-upgrade-test U13）：面板改名后保留旧标题关键词，勿删 -->
        <!-- 数据完整性与遗漏补采 / 文章采集（采集源 / 规则 / 启停） / 服务器运行状态与异常告警 -->
        <!-- Hero：状态 + 核心操作，一眼看懂采集是否在跑 -->
        <section class="fd-hero" :class="enabled ? 'is-live' : 'is-paused'" aria-label="自动采集状态概览">
            <div class="fd-hero-beacon" aria-hidden="true">
                <span class="fd-beacon-core"></span>
                <span class="fd-beacon-wave"></span>
            </div>
            <div class="fd-hero-main">
                <div class="fd-hero-kicker">AUTO COLLECT<span class="fd-kicker-sep">/</span>开奖与工具</div>
                <h2>开奖结果自动采集</h2>
                <p>开奖公布后自动触发 · 异常自动重试 · 全过程可追溯 · 数据直入既有开奖记录表</p>
                <div class="fd-hero-chips">
                    <span class="fd-state-chip" :class="enabled ? 'ok' : 'off'">
                        <span class="fd-state-dot"></span>
                        {{ enabled ? '自动采集运行中' : '自动采集已暂停' }}
                    </span>
                    <el-tag size="small" effect="plain">{{ mode === 'cron' ? '仅计划任务' : '前台巡检 + 计划任务' }}</el-tag>
                    <span class="fd-hero-next"
                        >下次巡检 <b class="fd-mono">{{ status?.next_run_at || (mode === 'cron' ? '由计划任务触发' : '已暂停') }}</b></span
                    >
                </div>
            </div>
            <div class="fd-hero-ops">
                <div class="fd-hero-switch" title="采集总开关">
                    <el-icon><SwitchButton /></el-icon>
                    <span>总开关</span>
                    <el-switch v-model="enabled" :loading="toggling" :disabled="!loaded" active-text="开启" inactive-text="关闭" @change="doToggle" />
                </div>
                <el-button v-if="auth('run')" type="primary" size="large" :loading="running" @click="runNow">
                    <el-icon><VideoPlay /></el-icon><span>立即采集</span>
                </el-button>
                <el-tooltip content="重新加载工作台全部数据" placement="bottom">
                    <el-button size="large" :loading="loading" @click="loadAll" aria-label="刷新">
                        <el-icon><Refresh /></el-icon>
                    </el-button>
                </el-tooltip>
                <el-checkbox v-model="autoRefresh" class="fd-hero-auto">自动刷新</el-checkbox>
            </div>
        </section>

        <div v-if="!loaded" class="fd-boot" aria-busy="true" aria-label="正在加载采集工作台">
            <el-skeleton :rows="4" animated />
            <div class="fd-boot-grid">
                <el-skeleton v-for="i in 8" :key="i" animated>
                    <template #template>
                        <el-skeleton-item variant="text" style="width: 60%" />
                        <el-skeleton-item variant="h1" style="width: 40%; margin-top: 8px" />
                    </template>
                </el-skeleton>
            </div>
        </div>

        <el-alert
            v-if="loaded && !enabled"
            class="fd-alert"
            type="warning"
            show-icon
            :closable="false"
            title="自动采集总开关已关闭"
            description="开启后系统会在各彩种开奖结果公布时自动巡检并入库；关闭时所有自动触发入口立即停止，已有数据不受影响。手动「立即采集」仍可正常使用。"
        />
        <el-alert
            v-else-if="loaded"
            class="fd-alert"
            type="success"
            show-icon
            :closable="false"
            title="自动采集运行中"
            :description="`触发模式：${mode === 'cron' ? '仅计划任务（php think fd:collect）' : '前台自动巡检 + 计划任务'}；${mode === 'cron' ? '由服务器计划任务按分钟触发' : `下次巡检 ${status?.next_run_at || '计算中'}；巡检间隔 ${config.collect_interval || 300} 秒`}`"
        />

        <!-- 数据概览 -->
        <el-row v-if="loaded" :gutter="12" class="fd-stats">
            <el-col v-for="c in statCards" :key="c.key" :xs="12" :sm="8" :md="6" :lg="3">
                <div
                    class="fd-stat"
                    :class="['is-' + c.tone, c.danger && c.value > 0 ? 'is-alert' : '']"
                    :title="`${c.hint} · 点击查看对应分区`"
                    role="button"
                    tabindex="0"
                    @click="activeTab = c.tab"
                    @keyup.enter="activeTab = c.tab"
                >
                    <div class="fd-stat-head">
                        <el-icon><component :is="c.icon" /></el-icon>
                        <span>{{ c.label }}</span>
                    </div>
                    <div class="fd-stat-value fd-mono">{{ c.value ?? 0 }}</div>
                    <div class="fd-stat-hint">{{ c.hint }}</div>
                </div>
            </el-col>
        </el-row>

        <!-- 分区工作台 -->
        <el-tabs v-if="loaded" v-model="activeTab" type="border-card" class="fd-tabs">
            <!-- ① 运行监控 -->
            <el-tab-pane name="monitor">
                <template #label>
                    <el-icon><Monitor /></el-icon><span>运行监控</span>
                    <span v-if="(counts.retry || 0) + (counts.aborted || 0) > 0" class="fd-tab-badge">{{
                        (counts.retry || 0) + (counts.aborted || 0)
                    }}</span>
                </template>
                <div class="fd-pane-intro">最近的采集任务与日志，异常任务可勾选后批量重试。</div>
                <div class="fd-monitor">
                    <div class="fd-block">
                        <div class="fd-block-head">
                            <b>采集任务</b>
                            <el-button size="small" text type="danger" @click="filterFailedTasks">只看异常</el-button>
                            <el-select
                                v-model="taskFilter.status"
                                size="small"
                                clearable
                                placeholder="全部状态"
                                style="width: 130px"
                                @change="loadTasks"
                            >
                                <el-option v-for="(t, v) in statusText" :key="v" :label="t" :value="v" />
                            </el-select>
                            <el-button v-if="auth('retry')" size="small" type="primary" plain :loading="retrying" @click="retrySelected"
                                >重试选中</el-button
                            >
                        </div>
                        <el-table :data="tasks" size="small" border stripe height="320" @selection-change="onTaskSelect">
                            <template #empty><el-empty description="暂无采集任务，系统将在开奖后自动创建" :image-size="70" /></template>
                            <el-table-column type="selection" width="42" />
                            <el-table-column prop="lottery_code" label="彩种" width="80" />
                            <el-table-column prop="issue" label="期号" width="120" />
                            <el-table-column label="状态" width="115">
                                <template #default="{ row }">
                                    <el-tag size="small" :type="taskTagType(row.status)" effect="plain">{{ row.status_text }}</el-tag>
                                </template>
                            </el-table-column>
                            <el-table-column label="尝试" width="80">
                                <template #default="{ row }">{{ row.attempt }}/{{ row.max_attempt }}</template>
                            </el-table-column>
                            <el-table-column prop="time_text" label="创建时间" width="150" />
                            <el-table-column prop="result" label="结果" min-width="180" show-overflow-tooltip />
                        </el-table>
                    </div>
                    <div class="fd-block">
                        <div class="fd-block-head">
                            <b>采集日志</b>
                            <el-button size="small" text type="danger" @click="filterErrorLogs">只看错误</el-button>
                            <el-select
                                v-model="logFilter.level"
                                size="small"
                                clearable
                                placeholder="全部级别"
                                style="width: 105px"
                                @change="loadLogs"
                            >
                                <el-option label="信息" value="info" />
                                <el-option label="警告" value="warn" />
                                <el-option label="错误" value="error" />
                            </el-select>
                            <el-select
                                v-model="logFilter.biz_type"
                                size="small"
                                clearable
                                placeholder="全部业务"
                                style="width: 110px"
                                @change="loadLogs"
                            >
                                <el-option label="开奖采集" value="draw" />
                                <el-option label="文章采集" value="article" />
                            </el-select>
                            <el-button v-if="auth('clean')" size="small" text @click="cleanLogs">清理</el-button>
                        </div>
                        <el-table :data="logs" size="small" border stripe height="320">
                            <template #empty><el-empty description="暂无采集日志" :image-size="70" /></template>
                            <el-table-column prop="time_text" label="时间" width="145" />
                            <el-table-column label="级别" width="76">
                                <template #default="{ row }">
                                    <el-tag
                                        size="small"
                                        :type="row.level === 'error' ? 'danger' : row.level === 'warn' ? 'warning' : 'info'"
                                        effect="plain"
                                    >
                                        {{ row.level }}
                                    </el-tag>
                                </template>
                            </el-table-column>
                            <el-table-column prop="action" label="动作" width="88" />
                            <el-table-column prop="message" label="内容" min-width="240" show-overflow-tooltip />
                        </el-table>
                    </div>
                </div>
            </el-tab-pane>

            <!-- ② 采集源 -->
            <el-tab-pane name="sources">
                <template #label
                    ><el-icon><Connection /></el-icon><span>采集源</span></template
                >
                <div class="fd-pane-intro">各彩种的开奖时刻与数据源。数字越小越优先；留空数据源则使用配置中的默认模板。</div>
                <el-table :data="sources" size="small" border stripe max-height="420">
                    <el-table-column prop="lottery_name" label="彩种" width="110" />
                    <el-table-column prop="lottery_code" label="代码" width="80" />
                    <el-table-column label="启用" width="78" align="center">
                        <template #default="{ row }">
                            <el-switch v-model="row.enabled" :active-value="1" :inactive-value="0" />
                        </template>
                    </el-table-column>
                    <el-table-column label="优先级" width="96" align="center">
                        <template #default="{ row }">
                            <el-input-number v-model="row.weigh" :min="0" :max="100000" size="small" controls-position="right" />
                        </template>
                    </el-table-column>
                    <el-table-column label="开奖时刻" width="130">
                        <template #default="{ row }"><el-input v-model="row.draw_times" size="small" placeholder="21:15" /></template>
                    </el-table-column>
                    <el-table-column label="开奖星期" width="150">
                        <template #default="{ row }"><el-input v-model="row.draw_weekdays" size="small" placeholder="0,1,2,3,4,5,6" /></template>
                    </el-table-column>
                    <el-table-column label="数据源（多个用 | 分隔）" min-width="260">
                        <template #default="{ row }"><el-input v-model="row.source_url" size="small" placeholder="留空使用默认模板" /></template>
                    </el-table-column>
                    <el-table-column prop="local_issue" label="本地最新期号" width="125" />
                    <el-table-column label="状态" min-width="150" show-overflow-tooltip>
                        <template #default="{ row }">
                            <el-tag v-if="row.last_error" size="small" type="danger" effect="plain">{{ row.last_error }}</el-tag>
                            <el-tag v-else-if="!row.url_count" size="small" type="warning" effect="plain">待配置数据源</el-tag>
                            <el-tag v-else size="small" type="success" effect="plain">就绪 · {{ row.last_collect_text }}</el-tag>
                        </template>
                    </el-table-column>
                </el-table>
                <div class="fd-tip">
                    开奖星期
                    0=周日；只有到了开奖时刻之后的巡检窗口才会触发，当天该场尚未成功采集时自动补采。牛彩源为第一优先级，在「采集配置」中维护。
                </div>
                <el-button v-if="auth('savesources')" type="primary" plain :loading="savingSources" @click="saveSources">保存采集源</el-button>
            </el-tab-pane>

            <!-- ③ 数据补采 -->
            <el-tab-pane name="gap">
                <template #label
                    ><el-icon><Cellphone /></el-icon><span>数据补采</span></template
                >
                <div class="fd-pane-intro">比对本地与数据源的期号差异，一键补齐遗漏开奖数据（支持断点续传）。</div>
                <div class="fd-block-head">
                    <el-select v-model="gapLottery" size="small" clearable placeholder="全部彩种" style="width: 140px">
                        <el-option v-for="s in sources" :key="s.lottery_id" :label="s.lottery_name" :value="s.lottery_id" />
                    </el-select>
                    <el-button
                        v-if="auth('gapanalyze') && auth('gapstart') && auth('gaprun')"
                        type="primary"
                        :loading="oneGapRunning"
                        @click="oneClickGap"
                        >一键诊断并补采</el-button
                    >
                    <el-button v-if="auth('gapanalyze')" size="small" :loading="gapScanning" @click="scanGap">仅扫描比对</el-button>
                    <el-button v-if="auth('gapstart')" size="small" plain :loading="gapStarting" @click="startGap">创建批次</el-button>
                    <el-button v-if="auth('gaprun')" size="small" plain :loading="gapRunning" @click="runGap">推进补采</el-button>
                    <el-button size="small" text @click="loadGapStatus">刷新进度</el-button>
                </div>
                <div
                    v-if="oneGapRunning || gapBatches.some((b: any) => ['待补采', '补采中'].includes(b.status_text))"
                    class="fd-gap-live"
                    aria-live="polite"
                >
                    <div class="fd-gap-live-head">
                        <span class="fd-gap-live-title">
                            <span class="fd-gap-live-dot" :class="oneGapRunning ? 'is-running' : ''"></span>
                            {{ oneGapRunning ? '自动补采进行中，进度实时更新' : '有未完成的补采批次' }}
                        </span>
                        <span class="fd-mono">第 {{ gapRound || '—' }} 轮 · 本次推进 {{ gapProcessed }} 期</span>
                    </div>
                    <div class="fd-gap-live-body">
                        <el-progress :percentage="gapOverallProgress" :stroke-width="10" striped />
                        <el-button v-if="oneGapRunning" size="small" type="danger" plain @click="stopGapAuto">停止推进</el-button>
                    </div>
                </div>
                <el-table :data="gapRows" size="small" border stripe max-height="240" empty-text="点击「一键诊断并补采」或「仅扫描比对」查看遗漏区间">
                    <el-table-column prop="lottery_name" label="彩种" width="110" />
                    <el-table-column label="本地范围" min-width="180">
                        <template #default="{ row }">{{ row.local_min || '—' }} ~ {{ row.local_max || '—' }}（{{ row.local_count }} 期）</template>
                    </el-table-column>
                    <el-table-column label="数据源范围" min-width="180">
                        <template #default="{ row }">
                            <el-tag v-if="row.remote_error" size="small" type="danger" effect="plain" class="fd-gap-error">
                                源不可用：{{ row.remote_error }}
                            </el-tag>
                            <span v-else>{{ row.remote_min || '—' }} ~ {{ row.remote_max || '—' }}（{{ row.remote_count }} 期）</span>
                        </template>
                    </el-table-column>
                    <el-table-column label="遗漏" width="90" align="center">
                        <template #default="{ row }">
                            <el-tag size="small" :type="row.missing_count > 0 ? 'danger' : 'success'" effect="plain">{{ row.missing_count }}</el-tag>
                        </template>
                    </el-table-column>
                    <el-table-column label="遗漏期号（预览）" min-width="220" show-overflow-tooltip>
                        <template #default="{ row }">{{ (row.missing_preview || []).join('、') || '无' }}</template>
                    </el-table-column>
                </el-table>
                <div class="fd-block-head" style="margin-top: 14px"><b>补采批次</b></div>
                <el-table :data="gapBatches" size="small" border stripe max-height="240" empty-text="暂无补采批次">
                    <el-table-column prop="lottery_code" label="彩种" width="90" />
                    <el-table-column label="区间" min-width="170">
                        <template #default="{ row }">{{ row.range_start }} ~ {{ row.range_end }}</template>
                    </el-table-column>
                    <el-table-column label="进度" min-width="220">
                        <template #default="{ row }">
                            <el-progress
                                :percentage="row.progress"
                                :status="row.status_text === '已完成' ? 'success' : row.status_text === '已暂停' ? 'exception' : undefined"
                            />
                            <span class="fd-sub">{{ row.cursor }}/{{ row.expected_total }} 期 · 成功 {{ row.done }} / 失败 {{ row.failed }}</span>
                        </template>
                    </el-table-column>
                    <el-table-column prop="status_text" label="状态" width="100" />
                    <el-table-column prop="time_text" label="创建时间" width="145" />
                    <el-table-column label="操作" width="140">
                        <template #default="{ row }">
                            <el-button
                                v-if="auth('gappause') && ['待补采', '补采中'].includes(row.status_text)"
                                size="small"
                                text
                                @click="gapAction('gappause', row.id)"
                                >暂停</el-button
                            >
                            <el-button
                                v-if="auth('gapresume') && ['已暂停', '已终止'].includes(row.status_text)"
                                size="small"
                                text
                                type="primary"
                                @click="gapAction('gapresume', row.id)"
                                >续传</el-button
                            >
                        </template>
                    </el-table-column>
                </el-table>
            </el-tab-pane>

            <!-- ④ 文章采集 -->
            <el-tab-pane name="article">
                <template #label
                    ><el-icon><Document /></el-icon><span>文章采集</span></template
                >
                <div class="fd-pane-intro">配置资讯采集源后自动入库；规则可留空使用内置通用规则，修改后建议先「测试规则」再采集。</div>
                <el-alert
                    class="fd-article-policy"
                    :type="config.collect_article_auto_publish === '1' ? 'success' : 'info'"
                    show-icon
                    :closable="false"
                    :title="config.collect_article_auto_publish === '1' ? '全局策略：采集文章直接发布' : '全局策略：采集文章草稿入库'"
                    :description="
                        config.collect_article_auto_publish === '1'
                            ? '所有启用源新采集的文章直接发布；已存在的草稿文章在下次采集命中时自动启用。源级「发布模式」仅在全局策略关闭时生效。'
                            : '新采集文章按各源的「发布模式」入库；如需直接发布，请在「采集配置」开启「采集文章直接发布」。'
                    "
                />
                <div class="fd-block-head">
                    <el-button size="small" :loading="articleLoading" @click="loadArticleSources">刷新</el-button>
                    <el-button v-if="auth('articlerun')" size="small" type="primary" plain :loading="articleRunning" @click="runArticle(0)"
                        >采集全部启用源</el-button
                    >
                    <el-button v-if="auth('articlerepair')" size="small" plain :loading="repairingArticles" @click="repairArticleAttribution"
                        >修复历史归属</el-button
                    >
                    <el-button v-if="auth('savearticlesources')" size="small" type="primary" @click="saveArticleSources">保存采集源</el-button>
                </div>
                <el-table :data="articleSources" size="small" border stripe max-height="380" empty-text="暂无采集源">
                    <el-table-column label="名称" width="140">
                        <template #default="{ row }"><el-input v-model="row.name" size="small" /></template>
                    </el-table-column>
                    <el-table-column label="启用" width="76" align="center">
                        <template #default="{ row }"
                            ><el-switch v-model="row.enabled" :active-value="1" :inactive-value="0" @change="toggleArticleSource(row)"
                        /></template>
                    </el-table-column>
                    <el-table-column label="优先级" width="90" align="center">
                        <template #default="{ row }"
                            ><el-input-number v-model="row.weigh" :min="0" :max="100000" size="small" controls-position="right"
                        /></template>
                    </el-table-column>
                    <el-table-column label="列表页地址" min-width="220">
                        <template #default="{ row }"><el-input v-model="row.list_url" size="small" placeholder="https://..." /></template>
                    </el-table-column>
                    <el-table-column label="发布模式" width="115">
                        <template #default="{ row }">
                            <el-select v-model="row.publish_mode" size="small">
                                <el-option label="草稿入库" value="draft" />
                                <el-option label="直接发布" value="publish" />
                            </el-select>
                        </template>
                    </el-table-column>
                    <el-table-column label="彩种" width="135">
                        <template #default="{ row }">
                            <el-select v-model="row.lottery_id" size="small" placeholder="自动识别">
                                <el-option :value="0" label="按文章自动识别" />
                                <el-option v-for="l in articleOptions.lotteries" :key="l.id" :value="Number(l.id)" :label="l.name" />
                            </el-select>
                        </template>
                    </el-table-column>
                    <el-table-column label="栏目" width="150">
                        <template #default="{ row }">
                            <el-select v-model="row.category_id" size="small" filterable placeholder="自动识别">
                                <el-option :value="0" label="按文章自动识别" />
                                <el-option
                                    v-for="c in articleOptions.categories"
                                    :key="c.id"
                                    :value="Number(c.id)"
                                    :label="
                                        (articleOptions.lotteries.find((l: any) => Number(l.id) === Number(c.lottery_id))?.name || '') +
                                        ' / ' +
                                        c.name
                                    "
                                />
                            </el-select>
                        </template>
                    </el-table-column>
                    <el-table-column label="已入库 / 任务" width="100" align="center">
                        <template #default="{ row }">{{ row.article_count }} / {{ row.task_count }}</template>
                    </el-table-column>
                    <el-table-column label="操作" width="150">
                        <template #default="{ row }">
                            <el-button size="small" text :disabled="!auth('savearticlesources')" @click="openRuleDialog(row)">规则</el-button>
                            <el-button v-if="auth('articletest')" size="small" text @click="testArticleRule(row)">测试</el-button>
                            <el-button v-if="auth('articlerun')" size="small" text type="primary" @click="runArticle(row.id)">采集</el-button>
                        </template>
                    </el-table-column>
                </el-table>
                <div class="fd-tip">
                    彩种/栏目选「按文章自动识别」时，系统按原站标签与标题关键词匹配本站栏目。牛彩源正文会自动清洗为 Markdown 入库。
                </div>
                <div v-if="articleLastResult" class="fd-article-result">
                    <el-tag type="success" effect="plain">新建 {{ articleLastResult.created || 0 }}</el-tag>
                    <el-tag effect="plain">已存在 {{ articleLastResult.updated || 0 }}</el-tag>
                    <el-tag v-if="articleLastResult.republished" type="warning" effect="plain">
                        启用 {{ articleLastResult.republished }}
                    </el-tag>
                    <el-tag v-if="articleLastResult.failed" type="danger" effect="plain">
                        失败 {{ articleLastResult.failed }}
                    </el-tag>
                    <span class="fd-sub">最近一次采集结果 · 已存在的文章不会重复录入</span>
                </div>
                <div class="fd-block-head" style="margin-top: 14px"><b>文章采集任务</b></div>
                <el-table :data="articleTasks" size="small" border stripe height="200">
                    <el-table-column prop="title" label="标题" min-width="220" show-overflow-tooltip />
                    <el-table-column prop="status_text" label="状态" width="100" />
                    <el-table-column prop="article_id" label="文章ID" width="90" />
                    <el-table-column prop="result" label="结果" min-width="150" show-overflow-tooltip />
                    <el-table-column prop="time_text" label="时间" width="145" />
                </el-table>
            </el-tab-pane>

            <!-- ⑤ 开机号 / 试机号 -->
            <el-tab-pane name="machine">
                <template #label
                    ><el-icon><Ticket /></el-icon><span>开机号 / 试机号</span></template
                >
                <div class="fd-pane-intro">从 cz89 五个站点补采开机号 / 试机号，按「彩种 + 期号」并入开奖记录，已有开奖号不会被覆盖。</div>
                <div class="fd-block-head">
                    <el-button size="small" :loading="machineLoading" @click="loadMachineSites">刷新站点</el-button>
                    <el-select v-model="machineLottery" size="small" clearable placeholder="全部彩种" style="width: 130px">
                        <el-option label="福彩3D" value="3d" /><el-option label="双色球" value="ssq" />
                        <el-option label="大乐透" value="dlt" /><el-option label="排列三" value="p3" />
                    </el-select>
                    <el-select v-model="machineType" size="small" clearable placeholder="全部类型" style="width: 120px">
                        <el-option label="开机号" value="kaiji" /><el-option label="试机号" value="trial" />
                    </el-select>
                    <el-input-number v-model="machineLimit" :min="1" :max="200" size="small" controls-position="right" title="每站点补采期数" />
                    <el-button v-if="auth('machinerun')" size="small" type="primary" :loading="machineRunning" @click="runMachine"
                        >一键补采</el-button
                    >
                </div>
                <el-alert v-if="machineResult" class="fd-alert" type="success" show-icon :closable="false" :title="machineResult.msg" />
                <el-table
                    :data="machineSites"
                    size="small"
                    border
                    stripe
                    max-height="300"
                    empty-text="暂无站点，请检查权限节点 fd/collect/machinesites"
                >
                    <el-table-column prop="label" label="站点" width="150" />
                    <el-table-column prop="code" label="彩种" width="80" />
                    <el-table-column label="类型" width="90">
                        <template #default="{ row }"
                            ><el-tag size="small" :type="row.type === 'trial' ? 'warning' : 'primary'">{{
                                row.type === 'trial' ? '试机号' : '开机号'
                            }}</el-tag></template
                        >
                    </el-table-column>
                    <el-table-column label="数据源 URL">
                        <template #default="{ row }"><el-input v-model="config[row.key]" size="small" :placeholder="row.url" /></template>
                    </el-table-column>
                </el-table>
                <div class="fd-tip">
                    站点地址修改后需点下方「保存配置」生效；也可在服务器执行 <code>php think fd:collect --machine</code> 定时补采。
                </div>
                <el-button v-if="auth('saveconfig')" type="primary" plain :loading="savingConfig" @click="saveConfig">保存站点配置</el-button>
            </el-tab-pane>

            <!-- ⑥ 采集配置 -->
            <el-tab-pane name="config">
                <template #label
                    ><el-icon><Setting /></el-icon><span>采集配置</span></template
                >
                <div class="fd-pane-intro">按用途分组的采集参数，保存后立即生效（无缓存）。鼠标悬停问号可查看技术说明。</div>
                <div v-for="g in configGroups" :key="g.key" class="fd-config-group">
                    <div class="fd-config-group-title">{{ g.title }}</div>
                    <div class="fd-config-grid">
                        <div v-for="key in g.keys" :key="key" v-show="titles[key]" class="fd-config-field">
                            <div class="fd-config-label">
                                <span>{{ titles[key] || key }}</span>
                                <el-tooltip v-if="techTips[key]" :content="techTips[key]" placement="top">
                                    <el-icon class="fd-help"><QuestionFilled /></el-icon>
                                </el-tooltip>
                            </div>
                            <el-switch
                                v-if="flagKeys.includes(key)"
                                v-model="config[key]"
                                active-value="1"
                                inactive-value="0"
                                active-text="开启"
                                inactive-text="关闭"
                            />
                            <el-select v-else-if="selectOptions[key]" v-model="config[key]" style="width: 100%">
                                <el-option v-for="op in selectOptions[key]" :key="op.value" :label="op.label" :value="op.value" />
                            </el-select>
                            <el-input v-else-if="numberKeys.includes(key)" v-model="config[key]" type="number" />
                            <el-input v-else v-model="config[key]" />
                        </div>
                    </div>
                </div>
                <div class="fd-config-actions">
                    <el-button v-if="auth('saveconfig')" type="primary" :loading="savingConfig" @click="saveConfig">保存配置</el-button>
                    <el-button @click="resetConfig">恢复已保存值</el-button>
                    <span class="fd-tip">总开关请用页面顶部的开关切换，此处不包含该项。</span>
                </div>
            </el-tab-pane>

            <!-- ⑦ 服务器状态 -->
            <el-tab-pane name="health">
                <template #label
                    ><el-icon><Cpu /></el-icon><span>服务器状态</span></template
                >
                <div class="fd-pane-intro">资源守护阈值与当前运行状态；超阈值时自动采集、补采、文章采集全部跳过并写告警日志。</div>
                <div class="fd-health-grid">
                    <div class="fd-health-card">
                        <span>CPU 1 分钟负载</span><b>{{ health?.metrics?.load ?? '不适用' }}</b>
                    </div>
                    <div class="fd-health-card">
                        <span>内存占用</span><b>{{ health?.metrics?.mem_percent ?? '不适用' }}%</b>
                    </div>
                    <div class="fd-health-card">
                        <span>剩余磁盘</span><b>{{ health?.metrics?.disk_free_mb ?? '不适用' }} MB</b>
                    </div>
                    <div class="fd-health-card">
                        <span>PHP 峰值内存</span><b>{{ health?.metrics?.php_peak_mb ?? 0 }} MB</b>
                    </div>
                </div>
                <el-alert
                    class="fd-alert"
                    :type="health?.ok ? 'success' : 'warning'"
                    show-icon
                    :closable="false"
                    :title="health?.ok ? '服务器状态正常' : '服务器资源已达阈值'"
                    :description="health?.reason || ''"
                />
                <div class="fd-tip">
                    当前阈值：负载 {{ health?.thresholds?.cpu }} / 内存 {{ health?.thresholds?.mem }}% / 磁盘 {{ health?.thresholds?.disk }}MB。 配置
                    Webhook 后异常将同时推送通知（5 分钟去重）。宝塔计划任务入口：<code>tools/bt_fd_collect.sh</code>。
                </div>
            </el-tab-pane>
        </el-tabs>

        <!-- 规则编辑弹窗：把 JSON 从表格内联移出，降低视觉噪音 -->
        <el-dialog v-model="ruleDialogVisible" title="采集规则（JSON）" width="640px" destroy-on-close>
            <template v-if="ruleEditing">
                <div class="fd-tip">
                    留空使用内置通用规则。支持 list_pattern / title_pattern / link_pattern / date_pattern / content_pattern 等标准正则（取第 1
                    个捕获组）； 牛彩资讯源另可配置 driver / api_base / page / size / tag_id。修改后建议先「测试」再采集。
                </div>
                <el-input v-model="ruleEditing.rule_text" type="textarea" :rows="14" placeholder="留空使用内置通用规则" />
            </template>
            <template #footer>
                <el-button @click="ruleDialogVisible = false">取消</el-button>
                <el-button type="primary" @click="applyRule">应用</el-button>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { ElMessage, ElMessageBox } from 'element-plus'
import {
    QuestionFilled,
    SwitchButton,
    VideoPlay,
    Refresh,
    Monitor,
    Connection,
    Cellphone,
    Document,
    Ticket,
    Setting,
    Cpu,
    DataLine,
    Timer,
    CircleCheck,
    Warning,
    WarningFilled,
    Files,
    Coin,
} from '@element-plus/icons-vue'
import createAxios from '/@/utils/axios'
import { auth } from '/@/utils/common'

defineOptions({ name: 'fd/collect' })

const base = '/admin/fd.Collect/'
const get = (action: string, params: Record<string, any> = {}) => createAxios<any>({ url: base + action, method: 'get', params })
const post = (action: string, data: Record<string, any> = {}) => createAxios<any>({ url: base + action, method: 'POST', data })

/**
 * 长耗时任务专用通道：文章采集要抓多站点多页 + 逐篇详情，数分钟很常见，
 * 默认 axios 10s 超时会误报 "timeout of 10000ms exceeded"。这里放宽到 5 分钟。
 */
const LONG_TIMEOUT = 300000
/** Web 端单轮文章采集上限：CLI 可跑全量，页面点一次只跑一小批，保证能在超时前返回 */
const ARTICLE_WEB_BATCH = 120
const postLong = (action: string, data: Record<string, any> = {}) =>
    createAxios<any>({ url: base + action, method: 'POST', data, timeout: LONG_TIMEOUT })

/** 统一的错误信息提取：把 axios 超时翻译成可操作的中文引导 */
const errMsg = (e: any, fallback: string): string => {
    const raw = String(e?.msg || e?.message || '')
    if (/timeout|超时/i.test(raw)) {
        return '采集耗时过长已被中断，请减少单轮采集量后重试；大批量采集建议在服务器配置计划任务（php think fd:collect --article）'
    }
    return raw || fallback
}

/** 相同 key 的并发请求只真正发出一次，避免轮询与手动操作重复请求被 axios 取消 */
const flights = new Map<string, Promise<any>>()
const fly = (key: string, fn: () => Promise<any>): Promise<any> => {
    const existing = flights.get(key)
    if (existing) return existing
    const p = fn().finally(() => {
        if (flights.get(key) === p) flights.delete(key)
    })
    flights.set(key, p)
    return p
}

const loaded = ref(false)
const loading = ref(false)
const toggling = ref(false)
const running = ref(false)
const savingConfig = ref(false)
const savingSources = ref(false)
const retrying = ref(false)
const autoRefresh = ref(true)
const enabled = ref(false)
const mode = ref('auto')
const config = ref<Record<string, any>>({})
const backup = ref<Record<string, any>>({})
const titles = ref<Record<string, string>>({})
const sources = ref<any[]>([])
const status = ref<any>(null)
const counts = ref<Record<string, number>>({})
const tasks = ref<any[]>([])
const logs = ref<any[]>([])
const selectedTasks = ref<any[]>([])
const activeTab = ref('monitor')
const taskFilter = reactive<Record<string, any>>({ status: '' })
const logFilter = reactive<Record<string, any>>({ level: '', biz_type: '' })
const gapRows = ref<any[]>([])
const gapBatches = ref<any[]>([])
const gapLottery = ref<number | ''>('')
const machineSites = ref<any[]>([])
const machineLoading = ref(false)
const machineRunning = ref(false)
const machineLottery = ref('')
const machineType = ref('')
const machineLimit = ref(60)
const machineResult = ref<any>(null)
const gapScanning = ref(false)
const gapStarting = ref(false)
const gapRunning = ref(false)
const oneGapRunning = ref(false)
const gapStopFlag = ref(false)
const gapRound = ref(0)
const gapProcessed = ref(0)
const health = ref<any>(null)
const articleSources = ref<any[]>([])
const articleTasks = ref<any[]>([])
const articleOptions = ref<{ lotteries: any[]; categories: any[] }>({ lotteries: [], categories: [] })
const articleLoading = ref(false)
const articleRunning = ref(false)
const articleLastResult = ref<any>(null)
const repairingArticles = ref(false)
const ruleDialogVisible = ref(false)
const ruleEditing = ref<any>(null)
const statusText: Record<string, string> = { 0: '待处理', 1: '运行中', 2: '成功', 3: '失败待重试', 4: '已终止' }
let timer: ReturnType<typeof setInterval> | null = null

const numberKeys = [
    'collect_interval',
    'collect_retry_max',
    'collect_retry_base',
    'collect_timeout',
    'collect_log_keep_days',
    'collect_lazy_budget',
    'collect_article_limit',
    'collect_article_per_lottery',
    'collect_article_pages',
    'collect_gap_max',
    'collect_cpu_max',
    'collect_mem_max',
    'collect_disk_min',
]
const flagKeys = ['collect_insecure_ssl', 'collect_gap_enabled', 'collect_bt_guard', 'collect_article_enabled', 'collect_article_auto_publish']
const selectOptions: Record<string, { label: string; value: string }[]> = {
    collect_mode: [
        { label: '自动巡检 + 计划任务', value: 'auto' },
        { label: '仅计划任务', value: 'cron' },
    ],
    collect_alert_level: [
        { label: '仅错误', value: 'error' },
        { label: '错误及以上', value: 'warn' },
    ],
}
const techTips: Record<string, string> = {
    collect_interval: '前台页面触发巡检的最小间隔（秒），计划任务不受此限制',
    collect_retry_max: '单个采集任务失败后的最大尝试次数',
    collect_retry_base: '指数退避基数（秒），失败次数越多间隔越长',
    collect_timeout: '单个数据源请求超时（秒）',
    collect_lazy_budget: '单次前台请求最多处理的采集任务数',
    collect_source_niucai: '开奖数据第一优先级源，失败后自动级联到彩种源与兜底源',
    collect_source_default: '兜底数据源模板，支持 {code} 占位符',
    collect_gap_max: '单次扫描最多补采期数，避免一次拉爆源站',
    collect_bt_guard: '负载 / 内存 / 磁盘超阈值时暂停全部采集',
    collect_alert_webhook: '异常告警推送地址（POST JSON），留空则仅写日志',
    collect_article_limit: '单轮文章采集总入库上限，按站点在册彩种均分',
    collect_article_per_lottery: '每个彩种单轮目标入库数',
    collect_article_pages: '每个彩种拉取页数（每页 100 条候选）',
}
const configGroups: { key: string; title: string; keys: string[] }[] = [
    {
        key: 'basic',
        title: '基础调度',
        keys: [
            'collect_mode',
            'collect_interval',
            'collect_retry_max',
            'collect_retry_base',
            'collect_timeout',
            'collect_log_keep_days',
            'collect_lazy_budget',
        ],
    },
    { key: 'source', title: '开奖数据源', keys: ['collect_source_niucai', 'collect_source_default', 'collect_insecure_ssl'] },
    {
        key: 'guard',
        title: '资源守护与告警',
        keys: ['collect_bt_guard', 'collect_cpu_max', 'collect_mem_max', 'collect_disk_min', 'collect_alert_webhook', 'collect_alert_level'],
    },
    { key: 'gap', title: '遗漏补采', keys: ['collect_gap_enabled', 'collect_gap_max'] },
    {
        key: 'article',
        title: '文章采集',
        keys: [
            'collect_article_enabled',
            'collect_article_limit',
            'collect_article_per_lottery',
            'collect_article_pages',
            'collect_article_auto_publish',
            'collect_article_source',
        ],
    },
]

const statCards = computed(() =>
    [
        { key: 'sources_on', label: '启用采集源', hint: '当前生效的数据源', icon: Connection, tone: 'brand', tab: 'sources' },
        { key: 'today', label: '今日任务', hint: '今日创建的采集任务', icon: Timer, tone: 'brand', tab: 'monitor' },
        { key: 'success', label: '成功任务', hint: '累计成功入库', icon: CircleCheck, tone: 'ok', tab: 'monitor' },
        { key: 'draws', label: '开奖记录', hint: '本地开奖数据总量', icon: Files, tone: 'ok', tab: 'monitor' },
        { key: 'retry', label: '待重试', hint: '失败待重试任务', icon: Warning, tone: 'warn', danger: true, tab: 'monitor' },
        { key: 'aborted', label: '已终止', hint: '重试耗尽的任务', icon: WarningFilled, tone: 'danger', danger: true, tab: 'monitor' },
        { key: 'logs', label: '日志条数', hint: '采集日志累计', icon: DataLine, tone: 'muted', tab: 'health' },
        { key: 'errors', label: '错误日志', hint: '需关注的错误', icon: Coin, tone: 'danger', danger: true, tab: 'health' },
    ].map((c) => ({ ...c, value: counts.value[c.key] ?? 0 }))
)

/** 补采批次整体进度：按待办批次的游标加权，一键补采时实时显示在进度面板 */
const gapOverallProgress = computed(() => {
    const active = (gapBatches.value || []).filter((b: any) =>
        ['待补采', '补采中'].includes(b.status_text))
    if (!active.length) return 100
    const total = active.reduce((n: number, b: any) => n + Math.max(1, Number(b.expected_total) || 0), 0)
    const done = active.reduce((n: number, b: any) => n + (Number(b.cursor) || 0), 0)
    return Math.min(100, Math.round((done / total) * 100))
})

const loadAll = async () => {
    loading.value = true
    try {
        const res: any = await fly('index', () => get('index'))
        const d = res?.data || {}
        config.value = { ...(d.config || {}) }
        backup.value = { ...(d.config || {}) }
        titles.value = d.titles || {}
        sources.value = (d.sources || []).map((s: any) => ({ ...s }))
        counts.value = d.counts || {}
        tasks.value = d.recent_tasks || []
        logs.value = d.recent_logs || []
        enabled.value = !!d.enabled
        mode.value = d.mode || 'auto'
        status.value = { next_run_at: d.next_run_at, counts: d.counts }
        loaded.value = true
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '采集工作台数据加载失败')
    } finally {
        loading.value = false
    }
}

const loadStatus = async () => {
    try {
        const res: any = await fly('status', () => get('status'))
        const d = res?.data || {}
        status.value = d || null
        counts.value = d.counts || counts.value
        // 其它标签 / CLI 改了开关时同步；切换中的短暂窗口由 toggling 守卫跳过，避免覆盖用户刚点的状态
        if (!toggling.value && typeof d.enabled === 'boolean') enabled.value = d.enabled
        if (d.mode) mode.value = d.mode
    } catch {
        /* 轮询失败不打断页面 */
    }
}
const loadTasks = async () => {
    try {
        const res: any = await fly('tasks:' + taskFilter.status, () => get('tasks', { status: taskFilter.status, limit: 30 }))
        tasks.value = res?.data?.list || []
    } catch {
        /* ignore */
    }
}
const loadLogs = async () => {
    try {
        const key = 'logs:' + logFilter.level + ':' + logFilter.biz_type
        const res: any = await fly(key, () => get('logs', { level: logFilter.level, biz_type: logFilter.biz_type, limit: 30 }))
        logs.value = res?.data?.list || []
    } catch {
        /* ignore */
    }
}

let polling = false
const poll = async () => {
    if (!autoRefresh.value || document.hidden || polling || toggling.value) return
    polling = true
    try {
        await Promise.all([loadStatus(), loadTasks(), loadLogs(), loadGapStatus()])
    } finally {
        polling = false
    }
}

const doToggle = async (value: any) => {
    toggling.value = true
    try {
        const res: any = await post('toggle', { enabled: value ? 1 : 0 })
        enabled.value = !!res?.data?.enabled
        status.value = res?.data?.status || status.value
        config.value.collect_enabled = enabled.value ? '1' : '0'
        backup.value.collect_enabled = config.value.collect_enabled
        ElMessage.success(res?.msg || (value ? '自动采集已开启' : '自动采集已关闭'))
    } catch (e: any) {
        enabled.value = !value
        ElMessage.error(e?.msg || e?.message || '开关保存失败')
    } finally {
        toggling.value = false
    }
}

const saveConfig = async () => {
    savingConfig.value = true
    try {
        const items: Record<string, any> = {}
        for (const key of Object.keys(titles.value)) {
            if (key === 'collect_enabled') continue
            items[key] = config.value[key]
        }
        const res: any = await post('saveConfig', { items })
        config.value = { ...(res?.data?.items || config.value) }
        backup.value = { ...config.value }
        enabled.value = !!res?.data?.enabled
        ElMessage.success(res?.msg || '配置已保存并即时生效')
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '配置保存失败')
    } finally {
        savingConfig.value = false
    }
}
const resetConfig = () => {
    config.value = { ...backup.value }
    ElMessage.info('已恢复上次保存的值')
}

const saveSources = async () => {
    savingSources.value = true
    try {
        const rows = sources.value.map((s) => ({
            lottery_id: s.lottery_id,
            source_name: s.source_name,
            source_url: s.source_url,
            draw_times: s.draw_times,
            draw_weekdays: s.draw_weekdays,
            enabled: s.enabled,
            weigh: Number(s.weigh ?? 0),
        }))
        const res: any = await post('saveSources', { rows })
        ElMessage.success(res?.msg || '采集源已保存，下一次巡检即生效')
        await loadAll()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '采集源保存失败')
    } finally {
        savingSources.value = false
    }
}

const runNow = async () => {
    running.value = true
    try {
        const res: any = await postLong('run', { force: 1 })
        const r = res?.data?.result || {}
        // 后端 runTip() 的提示在响应顶层 msg；data.msg 不存在，此前一直读不到语义化提示
        const msg = res?.msg || ''
        const level = res?.data?.tip_level || ((r.failed ?? 0) > 0 ? 'warning' : 'success')
        const fallback = `采集完成：扫描 ${r.scanned ?? 0} / 新建任务 ${r.created ?? 0} / 成功 ${r.success ?? 0} / 失败 ${r.failed ?? 0}`
        if (level === 'warning') ElMessage.warning(msg || fallback)
        else if (level === 'info') ElMessage.info(msg || fallback)
        else ElMessage.success(msg || fallback)
        await loadAll()
        await loadTasks()
        await loadLogs()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '采集执行失败')
    } finally {
        running.value = false
    }
}

const onTaskSelect = (rows: any[]) => (selectedTasks.value = rows)
const filterFailedTasks = () => {
    taskFilter.status = '3'
    loadTasks()
}
const filterErrorLogs = () => {
    logFilter.level = 'error'
    loadLogs()
}
const retrySelected = async () => {
    const ids = selectedTasks.value.map((r) => r.id)
    if (!ids.length) {
        ElMessage.warning('请先勾选要重试的任务')
        return
    }
    retrying.value = true
    try {
        const res: any = await post('retry', { ids })
        const r = res?.data?.result || {}
        ElMessage.success(res?.msg || `已重置 ${r.reset ?? 0} 个任务，成功 ${r.success ?? 0} / 失败 ${r.failed ?? 0}`)
        await loadTasks()
        await loadLogs()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '重试失败')
    } finally {
        retrying.value = false
    }
}

const cleanLogs = async () => {
    try {
        await ElMessageBox.confirm('按配置的保留天数清理过期日志与已成功的历史任务，是否继续？', '清理采集日志', { type: 'warning' })
    } catch {
        return
    }
    try {
        const res: any = await post('clean', {})
        const r = res?.data?.result || {}
        ElMessage.success(`已清理日志 ${r.logs ?? 0} 条、历史任务 ${r.tasks ?? 0} 条`)
        await loadAll()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '清理失败')
    }
}

const taskTagType = (s: number) => (s === 2 ? 'success' : s === 3 || s === 4 ? 'danger' : s === 1 ? 'warning' : 'info')

/* ---------- 数据补采 ---------- */
const scanGap = async () => {
    gapScanning.value = true
    try {
        const res: any = await get('gapAnalyze', { lottery_id: gapLottery.value || 0 })
        gapRows.value = res?.data?.list || []
        gapBatches.value = res?.data?.batches?.list || []
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '数据完整性比对失败')
    } finally {
        gapScanning.value = false
    }
}
const loadGapStatus = async () => {
    try {
        const res: any = await fly('gapStatus', () => get('gapStatus'))
        gapBatches.value = res?.data?.batches?.list || []
    } catch {
        /* ignore */
    }
}
const startGap = async () => {
    gapStarting.value = true
    try {
        const res: any = await post('gapStart', { lottery_id: gapLottery.value || 0, limit: 0 })
        ElMessage.success(res?.msg || '补采批次已创建')
        await scanGap()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '创建补采批次失败')
    } finally {
        gapStarting.value = false
    }
}
const runGap = async () => {
    gapRunning.value = true
    try {
        const res: any = await post('gapRun', { limit: 20 })
        ElMessage.success(res?.msg || '补采已推进')
        await loadGapStatus()
        await loadAll()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '推进补采失败')
    } finally {
        gapRunning.value = false
    }
}
/** 一键诊断并补采：扫描 → 建批次 → 自动循环推进，实时刷新下方批次进度，可随时停止。
 *  修复前只推进一次 gapRun(limit:20)，必须反复点击才能继续，表现为「点了没反应」。 */
const oneClickGap = async () => {
    if (oneGapRunning.value) return
    oneGapRunning.value = true
    gapStopFlag.value = false
    gapRound.value = 0
    gapProcessed.value = 0
    const notice = ElMessage({ message: '正在诊断遗漏期号并自动推进补采…', type: 'info', duration: 0 })
    try {
        const scan: any = await get('gapAnalyze', { lottery_id: gapLottery.value || 0 })
        gapRows.value = scan?.data?.list || []
        gapBatches.value = scan?.data?.batches?.list || []
        const rows = scan?.data?.list || []
        const missing = rows.reduce((n: number, r: any) => n + (Number(r.missing_count) || 0), 0)
        if (missing <= 0) {
            notice.close()
            if (rows.some((r: any) => r.remote_error)) {
                ElMessage.warning('部分数据源不可用，暂无法判断遗漏，请先检查采集源地址')
            } else {
                ElMessage.success('数据完整，暂无遗漏期号')
            }
            return
        }
        await post('gapStart', { lottery_id: gapLottery.value || 0, limit: 0 })
        await loadGapStatus()
        // 每轮最多 20 期，长超时通道防止单轮抓取超过 axios 默认 10s；
        // 每轮结束立刻刷新批次进度，直到无待办批次 / 资源守护暂停 / 用户停止。
        for (let round = 1; round <= 200; round++) {
            if (gapStopFlag.value) break
            gapRound.value = round
            const res: any = await postLong('gapRun', { limit: 20 })
            const processed = Number(res?.data?.result?.processed || 0)
            gapProcessed.value += processed
            await loadGapStatus()
            const active = (gapBatches.value || []).filter((b: any) =>
                ['待补采', '补采中'].includes(b.status_text))
            if (active.length === 0 || processed === 0) break
            await new Promise<void>((resolve) => setTimeout(resolve, 300))
        }
        notice.close()
        await scanGap()
        await loadAll()
        ElMessage.success(
            gapStopFlag.value
                ? `已停止自动补采，本轮推进 ${gapProcessed.value} 期（进度已保存，可断点续传）`
                : `补采完成：共推进 ${gapProcessed.value} 期，${gapRound.value} 轮`
        )
    } catch (e: any) {
        notice.close()
        ElMessage.error(errMsg(e, '一键补采失败'))
    } finally {
        oneGapRunning.value = false
    }
}
const stopGapAuto = () => {
    gapStopFlag.value = true
}
const gapAction = async (action: string, id: number) => {
    try {
        const res: any = await post(action, { id })
        ElMessage.success(res?.msg || '操作已生效')
        await loadGapStatus()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '操作失败')
    }
}

/* ---------- 文章采集 ---------- */
const loadArticleSources = async () => {
    articleLoading.value = true
    try {
        const res: any = await get('articleSources')
        articleSources.value = (res?.data?.list || []).map((s: any) => ({
            ...s,
            category_id: Number(s.category_id ?? 0),
            lottery_id: Number(s.lottery_id ?? 0),
            rule_text: JSON.stringify(s.rule || {}, null, 2),
        }))
        articleOptions.value = res?.data?.options || { lotteries: [], categories: [] }
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '文章采集源加载失败')
    } finally {
        articleLoading.value = false
    }
}
const loadArticleTasks = async () => {
    try {
        const res: any = await get('articleTasks', { limit: 30 })
        articleTasks.value = res?.data?.list || []
    } catch {
        /* ignore */
    }
}
const openRuleDialog = (row: any) => {
    ruleEditing.value = row
}
const applyRule = () => {
    try {
        if (ruleEditing.value?.rule_text) JSON.parse(ruleEditing.value.rule_text)
    } catch {
        ElMessage.error('规则不是合法 JSON，请检查后重试')
        return
    }
    ruleDialogVisible.value = false
    ElMessage.info('规则已修改，记得点「保存采集源」')
}
const saveArticleSources = async () => {
    try {
        const rows = articleSources.value.map((s) => {
            let rule: any = {}
            try {
                rule = s.rule_text ? JSON.parse(s.rule_text) : {}
            } catch {
                throw new Error('规则不是合法 JSON：' + s.name)
            }
            return {
                id: s.id,
                name: s.name,
                list_url: s.list_url,
                enabled: s.enabled,
                publish_mode: s.publish_mode,
                category_id: s.category_id,
                lottery_id: s.lottery_id,
                weigh: Number(s.weigh ?? 0),
                rule,
            }
        })
        const res: any = await post('saveArticleSources', { rows })
        ElMessage.success(res?.msg || '文章采集源已保存')
        await loadArticleSources()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '保存失败')
    }
}
const repairArticleAttribution = async () => {
    repairingArticles.value = true
    const notice = ElMessage({ message: '正在扫描并修复历史文章归属，请稍候…', type: 'info', duration: 0 })
    try {
        const res: any = await postLong('articleRepair', { limit: 200 })
        notice.close()
        ElMessage.success(res?.msg || '历史文章归属已修复')
        await loadLogs()
    } catch (e: any) {
        notice.close()
        ElMessage.error(errMsg(e, '归属修复失败'))
    } finally {
        repairingArticles.value = false
    }
}
const toggleArticleSource = async (row: any) => {
    try {
        await post('articleToggle', { id: row.id, enabled: row.enabled })
        ElMessage.success(row.enabled ? '已启用' : '已停用')
    } catch (e: any) {
        row.enabled = row.enabled ? 0 : 1
        ElMessage.error(e?.msg || e?.message || '启停失败')
    }
}
/**
 * 文章采集：走长超时通道 + 单轮限量（默认 120 篇，避免 Web 请求跑满 400 篇超时）。
 * 按钮保持 loading 并给出「采集中」提示，让用户明确知道后台正在工作。
 */
const runArticle = async (sourceId: number) => {
    articleRunning.value = true
    const notice = ElMessage({ message: '文章采集中，正在抓取多个站点，请稍候…', type: 'info', duration: 0 })
    try {
        const res: any = await postLong('articleRun', { source_id: sourceId, limit: ARTICLE_WEB_BATCH })
        notice.close()
        articleLastResult.value = res?.data?.result || null
        ElMessage.success(res?.msg || '文章采集完成')
        await loadArticleSources()
        await loadArticleTasks()
        await loadLogs()
    } catch (e: any) {
        notice.close()
        ElMessage.error(errMsg(e, '文章采集失败'))
    } finally {
        articleRunning.value = false
    }
}
const testArticleRule = async (row: any) => {
    const notice = ElMessage({ message: '正在抓取并解析规则预览，请稍候…', type: 'info', duration: 0 })
    try {
        const res: any = await postLong('articleTest', { id: row.id })
        notice.close()
        const list = res?.data?.list || []
        ElMessage.info(`规则解析到 ${list.length} 条预览：` + (list[0]?.title || '无'))
    } catch (e: any) {
        notice.close()
        ElMessage.error(errMsg(e, '规则联调失败'))
    }
}

/* ---------- 开机号 / 服务器 ---------- */
const loadMachineSites = async () => {
    if (!auth('machinesites')) return
    machineLoading.value = true
    try {
        const res: any = await get('machineSites')
        machineSites.value = res?.data?.sites || []
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '开机号站点加载失败')
    } finally {
        machineLoading.value = false
    }
}
const runMachine = async () => {
    machineRunning.value = true
    try {
        const res: any = await postLong('machineRun', {
            lottery: machineLottery.value,
            type: machineType.value,
            limit: machineLimit.value,
        })
        machineResult.value = { msg: res?.msg || '补采完成' }
        ElMessage.success(machineResult.value.msg)
        await loadAll()
    } catch (e: any) {
        ElMessage.error(e?.msg || e?.message || '开机号补采失败')
    } finally {
        machineRunning.value = false
    }
}
const loadHealth = async () => {
    try {
        const res: any = await get('health')
        health.value = res?.data || null
    } catch {
        /* ignore */
    }
}

onMounted(async () => {
    await loadAll()
    await Promise.all([loadGapStatus(), loadArticleSources(), loadArticleTasks(), loadHealth(), loadMachineSites()])
    timer = setInterval(poll, 5000)
})
onBeforeUnmount(() => {
    if (timer) clearInterval(timer)
})
</script>

<style scoped lang="scss">
.fd-collect {
    --fd-radius: 10px;
    --fd-soft: var(--el-fill-color-light);
    --fd-mono: ui-monospace, SFMono-Regular, Menlo, Consolas, 'Liberation Mono', monospace;
    color: var(--el-text-color-primary);
    padding: 20px;
}
.fd-mono {
    font-family: var(--fd-mono);
    font-variant-numeric: tabular-nums;
}

/* 工业实用风 Hero：左侧灯塔是整页唯一记忆点，运行中呼吸、暂停时静止 */
.fd-hero {
    position: relative;
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 18px;
    padding: 20px 24px 20px 30px;
    margin-bottom: 14px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--fd-radius);
    background: var(--el-bg-color-overlay);
    overflow: hidden;
    &::before {
        content: '';
        position: absolute;
        inset: 0 auto 0 0;
        width: 3px;
        background: var(--el-color-primary);
    }
}
.fd-hero-beacon {
    position: absolute;
    left: 18px;
    top: 26px;
    width: 12px;
    height: 12px;
    .fd-beacon-core,
    .fd-beacon-wave {
        position: absolute;
        inset: 0;
        border-radius: 50%;
        background: var(--el-color-info);
    }
    .fd-beacon-wave {
        opacity: 0;
    }
}
.fd-hero.is-live .fd-hero-beacon {
    .fd-beacon-core {
        background: var(--el-color-success);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--el-color-success) 22%, transparent);
    }
    .fd-beacon-wave {
        background: var(--el-color-success);
        animation: fd-beacon 2.4s ease-out infinite;
    }
}
.fd-hero.is-paused .fd-hero-beacon .fd-beacon-core {
    background: var(--el-color-info);
}
@keyframes fd-beacon {
    0% {
        opacity: 0.55;
        transform: scale(1);
    }
    70%,
    100% {
        opacity: 0;
        transform: scale(3.2);
    }
}
.fd-hero-main {
    flex: 1;
    min-width: 320px;
}
.fd-hero-kicker {
    font-family: var(--fd-mono);
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.16em;
    color: var(--el-color-primary);
    .fd-kicker-sep {
        margin: 0 8px;
        opacity: 0.4;
    }
}
.fd-hero h2 {
    margin: 6px 0 4px;
    font-size: 23px;
    font-weight: 700;
    letter-spacing: 0.02em;
    color: var(--el-text-color-primary);
}
.fd-hero p {
    margin: 0 0 12px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-hero-chips {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}
.fd-state-chip {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 3px 10px;
    border-radius: 999px;
    font-size: 12px;
    font-weight: 600;
    border: 1px solid transparent;
    &.ok {
        color: var(--el-color-success);
        background: color-mix(in srgb, var(--el-color-success) 10%, transparent);
        border-color: color-mix(in srgb, var(--el-color-success) 25%, transparent);
    }
    &.off {
        color: var(--el-text-color-secondary);
        background: var(--el-fill-color-light);
    }
    .fd-state-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: currentColor;
    }
    &.ok .fd-state-dot {
        animation: fd-state-pulse 2s ease-in-out infinite;
    }
}
@keyframes fd-state-pulse {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.35;
    }
}
.fd-hero-next {
    font-size: 12px;
    color: var(--el-text-color-secondary);
    b {
        color: var(--el-text-color-primary);
        font-weight: 600;
    }
}
.fd-hero-ops {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}
.fd-hero-switch {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 12px;
    font-size: 13px;
    background: var(--el-fill-color-blank);
    border: 1px solid var(--el-border-color-lighter);
    border-radius: 999px;
    .el-icon {
        color: var(--el-text-color-secondary);
    }
}
.fd-hero-auto {
    margin-left: 2px;
}

.fd-boot {
    padding: 18px 20px;
    margin-bottom: 14px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--fd-radius);
    background: var(--el-bg-color-overlay);
}
.fd-boot-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 16px;
    margin-top: 22px;
}
.fd-alert {
    margin-bottom: 14px;
}
.fd-stats {
    margin-bottom: 14px;
}

/* 统计卡：左侧语义色条 + 等宽数字 + 悬浮提示，异常项高亮但不喧宾夺主 */
.fd-stat {
    position: relative;
    padding: 13px 14px 12px 16px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--fd-radius);
    background: var(--el-bg-color-overlay);
    transition:
        transform 0.18s ease,
        box-shadow 0.18s ease,
        border-color 0.18s ease;
    cursor: default;
    &::before {
        content: '';
        position: absolute;
        left: 0;
        top: 12px;
        bottom: 12px;
        width: 3px;
        border-radius: 0 3px 3px 0;
        background: var(--el-color-primary);
    }
    &:hover {
        transform: translateY(-2px);
        box-shadow: var(--el-box-shadow-light);
        border-color: var(--el-color-primary-light-7);
    }
    &.is-ok::before {
        background: var(--el-color-success);
    }
    &.is-warn::before {
        background: var(--el-color-warning);
    }
    &.is-danger::before {
        background: var(--el-color-danger);
    }
    &.is-muted::before {
        background: var(--el-border-color);
    }
    &.is-alert {
        background: color-mix(in srgb, var(--el-color-danger) 5%, var(--el-bg-color-overlay));
    }
}
.fd-stat-head {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
    .el-icon {
        font-size: 14px;
    }
}
.fd-stat-value {
    margin-top: 8px;
    font-size: 26px;
    font-weight: 700;
    line-height: 1;
    letter-spacing: -0.02em;
    color: var(--el-text-color-primary);
}
.fd-stat.is-warn .fd-stat-value {
    color: var(--el-color-warning);
}
.fd-stat.is-danger .fd-stat-value {
    color: var(--el-color-danger);
}
.fd-stat-hint {
    margin-top: 6px;
    font-size: 11px;
    color: var(--el-text-color-placeholder);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.fd-tabs {
    :deep(.el-tabs__header) {
        margin-bottom: 0;
    }
    :deep(.el-tabs__content) {
        padding: 16px;
    }
    :deep(.el-tabs__item) {
        .el-icon {
            margin-right: 6px;
            vertical-align: -2px;
        }
    }
}
.fd-tab-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    margin-left: 7px;
    border-radius: 9px;
    background: var(--el-color-danger);
    color: #fff;
    font-family: var(--fd-mono);
    font-size: 11px;
    line-height: 1;
}
.fd-pane-intro {
    margin-bottom: 12px;
    padding: 8px 12px;
    border-left: 3px solid var(--el-color-primary);
    border-radius: 0 6px 6px 0;
    background: var(--el-fill-color-light);
    font-size: 12px;
    line-height: 1.7;
    color: var(--el-text-color-regular);
}
.fd-monitor {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(460px, 1fr));
    gap: 14px;
}
.fd-block-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
    b {
        margin-right: auto;
        font-size: 13px;
        color: var(--el-text-color-primary);
    }
}
.fd-tip {
    margin: 8px 0 12px;
    font-size: 12px;
    line-height: 1.8;
    color: var(--el-text-color-secondary);
    code {
        padding: 1px 5px;
        background: var(--fd-soft);
        border-radius: 3px;
        font-family: var(--fd-mono);
    }
}
.fd-sub {
    display: block;
    margin-top: 2px;
    font-size: 11px;
    color: var(--el-text-color-secondary);
    font-family: var(--fd-mono);
}
.fd-gap-error {
    max-width: 100%;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.fd-config-group {
    margin-bottom: 18px;
}
.fd-config-group-title {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 10px;
    padding-bottom: 6px;
    border-bottom: 1px solid var(--el-border-color-lighter);
    font-size: 13px;
    font-weight: 700;
    color: var(--el-text-color-primary);
    &::before {
        content: '';
        width: 3px;
        height: 13px;
        border-radius: 2px;
        background: var(--el-color-primary);
    }
}
.fd-config-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(235px, 1fr));
    gap: 10px 18px;
}
.fd-config-label {
    display: flex;
    align-items: center;
    gap: 4px;
    margin-bottom: 4px;
    font-size: 12px;
    color: var(--el-text-color-regular);
}
.fd-help {
    color: var(--el-text-color-placeholder);
    cursor: help;
}
.fd-config-actions {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin-top: 8px;
    .fd-tip {
        margin: 0;
    }
}

.fd-health-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 12px;
    margin-bottom: 14px;
}
.fd-health-card {
    display: flex;
    flex-direction: column;
    gap: 6px;
    padding: 14px 16px;
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--fd-radius);
    background: var(--el-bg-color-overlay);
    transition:
        border-color 0.18s ease,
        transform 0.18s ease;
    &:hover {
        border-color: var(--el-color-primary-light-7);
        transform: translateY(-2px);
    }
    span {
        font-size: 12px;
        color: var(--el-text-color-secondary);
    }
    b {
        font-family: var(--fd-mono);
        font-size: 20px;
        font-variant-numeric: tabular-nums;
        color: var(--el-text-color-primary);
    }
}

/* 可访问性：键盘焦点清晰可见；reduced-motion 下关闭呼吸与位移动画 */
.fd-collect :deep(:focus-visible) {
    outline: 2px solid var(--el-color-primary);
    outline-offset: 2px;
}
@media (prefers-reduced-motion: reduce) {
    .fd-hero.is-live .fd-hero-beacon .fd-beacon-wave,
    .fd-state-chip.ok .fd-state-dot {
        animation: none;
    }
    .fd-stat,
    .fd-health-card {
        transition: none;
        &:hover {
            transform: none;
        }
    }
}
@media screen and (max-width: 768px) {
    .fd-monitor {
        grid-template-columns: 1fr;
    }
    .fd-hero-ops {
        width: 100%;
    }
    .fd-hero {
        padding-left: 22px;
    }
    .fd-hero-beacon {
        left: 10px;
    }
    .fd-stat-value {
        font-size: 22px;
    }
}

/* 2026-11-27 工作台提质：实时进度 / 发布策略 / 结果摘要 / 可点击统计卡 */
.fd-stat {
    cursor: pointer;
    outline: none;
    &:hover,
    &:focus-visible {
        border-color: var(--el-color-primary-light-5);
        box-shadow: var(--el-box-shadow-light);
        transform: translateY(-2px);
    }
}

.fd-gap-live {
    margin-bottom: 14px;
    padding: 12px 14px;
    border: 1px solid var(--el-color-primary-light-7);
    border-radius: var(--fd-radius);
    background: var(--el-color-primary-light-9);
}

.fd-gap-live-head {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
    font-size: 13px;
}

.fd-gap-live-title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-weight: 600;
    color: var(--el-text-color-primary);
}

.fd-gap-live-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: var(--el-color-info);
    &.is-running {
        background: var(--el-color-success);
        box-shadow: 0 0 0 4px var(--el-color-success-light-7);
        animation: fd-gap-pulse 1.4s ease-in-out infinite;
    }
}

.fd-gap-live-body {
    display: flex;
    align-items: center;
    gap: 14px;
    .el-progress {
        flex: 1;
        min-width: 0;
    }
}

.fd-article-policy {
    margin-bottom: 12px;
}

.fd-article-result {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin: 12px 0 2px;
    padding: 10px 12px;
    border: 1px dashed var(--el-border-color);
    border-radius: var(--fd-radius);
    background: var(--el-fill-color-lighter);
}

@keyframes fd-gap-pulse {
    0%,
    100% {
        opacity: 1;
    }
    50% {
        opacity: 0.35;
    }
}

@media (max-width: 768px) {
    .fd-gap-live-body {
        flex-direction: column;
        align-items: stretch;
    }
}

@media (prefers-reduced-motion: reduce) {
    .fd-gap-live-dot.is-running {
        animation: none;
    }
}
</style>
