<template>
    <el-card class="fd-panel" shadow="never">
        <template #header>
            <div class="fd-panel-head">
                <span class="fd-panel-title">SEO 中心 · 无备案域名适配</span>
                <span class="fd-panel-hint">全局 SEO 逐字段回退 · 绝对域名 canonical · Google / Bing 验证 · URL 清单提交闭环</span>
            </div>
        </template>

        <el-tabs v-model="activeTab" class="fd-seo-tabs">
            <!-- ============ 全局 SEO ============ -->
            <el-tab-pane label="全局 SEO" name="global">
                <div class="fd-seo-layout">
                    <el-form class="fd-global-form" label-width="96px" label-position="right">
                        <el-form-item label="SEO 标题">
                            <el-input v-model="form.seo_title" clearable placeholder="留空则使用页面原标题 + 站点名" />
                            <div class="fd-field-help">填写后作为完整标题输出到 &lt;title&gt; 与 og:title</div>
                        </el-form-item>
                        <el-form-item label="SEO 关键词">
                            <el-input v-model="form.keywords" clearable placeholder="多个关键词用英文逗号分隔" />
                        </el-form-item>
                        <el-form-item label="SEO 描述">
                            <el-input v-model="form.description" type="textarea" :rows="3" clearable placeholder="建议 60~120 字，概括页面内容" />
                        </el-form-item>
                        <el-form-item label="规范链接">
                            <el-input v-model="form.canonical" clearable placeholder="留空自动取当前页面 URL" />
                        </el-form-item>
                        <el-form-item label="robots">
                            <el-select v-model="form.robots" style="width: 100%">
                                <el-option v-for="(label, value) in robotsContent" :key="value" :label="label" :value="value" />
                            </el-select>
                        </el-form-item>
                        <el-form-item>
                            <el-button v-if="auth('saveglobal')" type="primary" :loading="saving" @click="saveGlobal">保存全局配置</el-button>
                            <el-button v-if="auth('initdefaults')" plain @click="initDefaults">恢复默认</el-button>
                            <span class="fd-save-hint">保存后前台所有页面立即生效</span>
                        </el-form-item>
                    </el-form>

                    <div class="fd-seo-side">
                        <div class="fd-side-title">优先级规则（高 → 低）</div>
                        <ol class="fd-priority-list">
                            <li v-for="(item, idx) in priorities" :key="item.title">
                                <span class="fd-priority-index">{{ idx + 1 }}</span>
                                <div>
                                    <b>{{ item.title }}</b
                                    ><small>{{ item.desc }}</small>
                                </div>
                            </li>
                        </ol>
                        <div class="fd-side-note">同一字段独立回退：单页只填标题时，关键词与描述继续向下取值。</div>
                    </div>
                </div>

                <div class="fd-preview-bar">
                    <span class="fd-preview-title">生效预览</span>
                    <el-select
                        v-model="selectedPage"
                        clearable
                        filterable
                        placeholder="从现有页面选择（免记格式）"
                        style="width: 300px"
                        @change="onPagePick"
                    >
                        <el-option-group label="常用页面">
                            <el-option v-for="page in pages" :key="page.page_key" :label="page.page_name" :value="page.page_key" />
                        </el-option-group>
                        <el-option-group label="场景通配">
                            <el-option v-for="scene in scenes" :key="scene.page_key" :label="scene.page_name" :value="scene.page_key" />
                        </el-option-group>
                    </el-select>
                    <el-input v-model="previewKey" clearable placeholder="或直接输入页面键 / 地址" style="width: 230px" />
                    <el-button @click="doPreview">查看最终结果</el-button>
                    <el-button v-if="auth('add')" type="primary" plain @click="createForPage">为当前页面新增配置</el-button>
                </div>

                <div v-if="preview" class="fd-preview-result">
                    <div class="fd-preview-row">
                        <span>最终标题</span><b>{{ preview.seo.pageTitle }}</b>
                    </div>
                    <div v-if="preview.segments?.length" class="fd-preview-segments">
                        <span class="fd-preview-seg-label">标题结构</span>
                        <template v-for="(seg, idx) in preview.segments" :key="seg.text">
                            <el-link v-if="seg.page_key && auth('edit')" type="primary" :underline="false" @click="editSegment(seg)">
                                {{ seg.text }}
                            </el-link>
                            <code v-else>{{ seg.text }}</code>
                            <span v-if="Number(idx) < segLastIndex" class="fd-preview-seg-dash">-</span>
                        </template>
                        <span class="fd-preview-seg-tip">第一部分可点击进入对应级别配置，其余为动态变量</span>
                    </div>
                    <div class="fd-preview-row">
                        <span>关键词</span><b>{{ preview.seo.keywords || '（回退到站点配置）' }}</b>
                    </div>
                    <div class="fd-preview-row">
                        <span>描述</span><b>{{ preview.seo.description || '（回退到站点配置）' }}</b>
                    </div>
                    <div class="fd-preview-row">
                        <span>canonical</span><b>{{ preview.seo.canonical }}</b>
                    </div>
                    <div class="fd-preview-row">
                        <span>robots</span><b>{{ preview.seo.robots }}</b>
                    </div>
                    <div class="fd-preview-chain">
                        命中链：
                        <el-tag v-for="node in preview.chain" :key="node.key" size="small" effect="plain" type="primary">
                            {{ node.key }} · {{ node.type_text }}
                        </el-tag>
                        <span v-if="!preview.chain.length">无自定义配置，全部回退到内容/站点配置</span>
                    </div>
                </div>
            </el-tab-pane>

            <!-- ============ 无备案域名 ============ -->
            <el-tab-pane label="无备案域名" name="domain">
                <el-form class="fd-unfiled-form" label-width="130px">
                    <el-form-item label="站点绝对域名">
                        <el-input v-model="site.seo_site_domain" clearable placeholder="https://www.example.com" />
                        <div class="fd-field-help">canonical / sitemap / robots 全部使用此域名；未备案站点请填写境外可正常访问的正式域名。</div>
                    </el-form-item>
                    <el-form-item label="域名备案状态">
                        <el-radio-group v-model="site.seo_filing_mode">
                            <el-radio-button value="unfiled">未备案（境外主机）</el-radio-button>
                            <el-radio-button value="filed">已备案（大陆主机）</el-radio-button>
                        </el-radio-group>
                    </el-form-item>
                    <el-form-item label="生成 XML Sitemap">
                        <el-switch v-model="site.seo_sitemap_enabled" active-value="1" inactive-value="0" />
                    </el-form-item>
                    <el-form-item label="页脚合规提示">
                        <el-input
                            v-model="site.seo_footer_notice"
                            clearable
                            maxlength="255"
                            placeholder="留空不显示，例：本站由境外服务器提供服务，未进行 ICP 备案"
                        />
                    </el-form-item>
                    <el-form-item>
                        <el-button v-if="auth('savesite')" type="primary" :loading="savingSite" @click="saveSite">保存域名配置</el-button>
                        <el-button v-if="auth('seeddemo')" plain :loading="seeding" @click="seedDemo">填充演示数据</el-button>
                        <span class="fd-save-hint">保存后前台 canonical 与站点地图立即跟随</span>
                    </el-form-item>
                </el-form>

                <div class="fd-health">
                    <div class="fd-health-head">
                        <b>上线检查（{{ health.filter((i) => i.ok).length }}/{{ health.length }}）</b>
                        <el-button link type="primary" v-if="auth('health')" @click="loadHealth">重新检查</el-button>
                    </div>
                    <div v-for="item in health" :key="item.key" class="fd-health-row">
                        <span class="fd-health-dot" :class="item.ok ? 'is-ok' : 'is-todo'">{{ item.ok ? '✓' : '!' }}</span>
                        <div>
                            <b>{{ item.title }}</b>
                            <small>{{ item.detail }}</small>
                            <small v-if="!item.ok" class="fd-health-hint">{{ item.hint }}</small>
                        </div>
                    </div>
                </div>
            </el-tab-pane>

            <!-- ============ 搜索引擎 ============ -->
            <el-tab-pane label="搜索引擎" name="engines">
                <div class="fd-engine-toolbar">
                    <span class="fd-field-help"
                        >无备案域名建议使用 HTML 标签验证：在站长平台复制 meta 标签的 content 值粘贴到下表，保存后自动输出到全站 &lt;head&gt;。</span
                    >
                    <el-button v-if="auth('saveengines')" type="primary" :loading="savingEngines" @click="saveEngines">保存验证码</el-button>
                </div>
                <el-table :data="engineRows" size="small" border style="width: 100%">
                    <el-table-column prop="name" label="搜索引擎" min-width="180" />
                    <el-table-column prop="engine" label="代码" width="100" />
                    <el-table-column label="备案要求" width="110">
                        <template #default="{ row }">
                            <el-tag :type="Number(row.filing_required) === 1 ? 'warning' : 'success'" size="small">
                                {{ Number(row.filing_required) === 1 ? '需备案' : '无需备案' }}
                            </el-tag>
                        </template>
                    </el-table-column>
                    <el-table-column label="启用" width="90">
                        <template #default="{ row }">
                            <el-tag :type="Number(row.enabled) === 1 ? 'success' : 'info'" size="small">
                                {{ Number(row.enabled) === 1 ? '已启用' : '未启用' }}
                            </el-tag>
                        </template>
                    </el-table-column>
                    <el-table-column label="验证码 content" min-width="260">
                        <template #default="{ row }">
                            <el-input v-model="row.verify_content" size="small" clearable placeholder="粘贴 content 值" />
                        </template>
                    </el-table-column>
                    <el-table-column label="验证标签" min-width="200">
                        <template #default="{ row }">
                            <code class="fd-engine-meta">&lt;meta name="{{ metaName(row.engine) }}" content="..."&gt;</code>
                        </template>
                    </el-table-column>
                </el-table>
                <div class="fd-engine-foot">
                    <span v-if="site.seo_filing_mode === 'unfiled'" class="fd-warn">当前为未备案模式：百度搜索资源平台保持关闭，避免无效投入。</span>
                    <el-button link type="primary" @click="gotoEnginePage">管理搜索引擎接入 →</el-button>
                </div>
            </el-tab-pane>

            <!-- ============ Sitemap / 提交 ============ -->
            <el-tab-pane label="Sitemap / 提交" name="submit">
                <div class="fd-submit-grid">
                    <div class="fd-code-card">
                        <div class="fd-code-head">
                            <b>robots.txt 预览</b>
                            <span
                                ><el-button link type="primary" @click="loadRobots">刷新</el-button
                                ><el-button link type="primary" @click="copy(robotsText)">复制</el-button></span
                            >
                        </div>
                        <pre class="fd-code-box">{{ robotsText || '加载中…' }}</pre>
                    </div>
                    <div class="fd-code-card">
                        <div class="fd-code-head">
                            <b>sitemap.xml 预览（{{ sitemap.count }} 条 URL）</b>
                            <span
                                ><el-button link type="primary" @click="loadSitemap">刷新</el-button
                                ><el-button link type="primary" @click="copy(sitemap.xml)">复制</el-button></span
                            >
                        </div>
                        <pre class="fd-code-box">{{ sitemap.xml || '加载中…' }}</pre>
                    </div>
                </div>

                <div class="fd-submit-bar">
                    <span class="fd-preview-title">待提交清单</span>
                    <el-button v-if="auth('submiturls')" @click="genSubmitUrls">生成 URL 清单</el-button>
                    <el-button v-if="submitInfo.text" type="primary" plain @click="copy(submitInfo.text, 'URL 清单已复制')">复制全部 URL</el-button>
                    <el-select v-model="submitEngine" placeholder="选择搜索引擎" style="width: 200px">
                        <el-option
                            v-for="row in engineRows.filter((r) => Number(r.enabled) === 1)"
                            :key="row.engine"
                            :label="row.name"
                            :value="row.engine"
                        />
                    </el-select>
                    <el-button v-if="auth('submit')" type="primary" @click="doSubmit">记录本次提交</el-button>
                </div>
                <div v-if="submitInfo.hint" class="fd-submit-hint">{{ submitInfo.hint }}</div>
                <div v-if="submitInfo.urls.length" class="fd-url-box">
                    <div v-for="(url, idx) in submitInfo.urls.slice(0, 30)" :key="idx">{{ idx + 1 }}. {{ url }}</div>
                    <div v-if="submitInfo.urls.length > 30" class="fd-submit-hint">… 其余 {{ submitInfo.urls.length - 30 }} 条请复制后查看</div>
                </div>

                <div class="fd-submit-log">
                    <div class="fd-code-head"><b>最近提交记录</b><el-button link type="primary" @click="loadSubmissions">刷新</el-button></div>
                    <el-table :data="submitRows" size="small" border>
                        <el-table-column prop="engine_name" label="引擎" min-width="150" />
                        <el-table-column prop="submit_type" label="类型" width="100">
                            <template #default="{ row }">{{ row.submit_type === 'sitemap' ? '站点地图' : '网址清单' }}</template>
                        </el-table-column>
                        <el-table-column prop="url_count" label="URL 数" width="90" />
                        <el-table-column prop="result" label="结果" min-width="220" show-overflow-tooltip />
                        <el-table-column label="状态" width="100">
                            <template #default="{ row }">
                                <el-tag :type="Number(row.status) === 1 ? 'success' : Number(row.status) === 2 ? 'danger' : 'warning'" size="small">
                                    {{ ['待提交', '已提交', '失败'][Number(row.status)] }}
                                </el-tag>
                            </template>
                        </el-table-column>
                        <el-table-column label="操作" width="140">
                            <template #default="{ row }">
                                <el-button v-if="auth('marksubmitted')" link type="primary" @click="markSubmitted(row.id, 1)">标记已提交</el-button>
                                <el-button v-if="auth('marksubmitted')" link type="danger" @click="markSubmitted(row.id, 2)">失败</el-button>
                            </template>
                        </el-table-column>
                    </el-table>
                </div>
            </el-tab-pane>

            <!-- ============ 页面检测 ============ -->
            <el-tab-pane label="页面检测" name="scan">
                <div class="fd-scan-intro">
                    <span>检测前台全部页面的 SEO 覆盖与实际命中链，一键为缺失页面建立规则；结果与前台生效规则同源。</span>
                    <el-button v-if="auth('scan')" type="primary" :loading="scanning" @click="runScan">开始检测</el-button>
                    <el-button v-if="auth('syncpages')" plain :disabled="!scanMissingRows.length" :loading="syncingPages" @click="syncMissing">
                        一键同步缺失（{{ scanMissingRows.length }}）
                    </el-button>
                    <span class="fd-field-help">表格中可勾选部分页面；未勾选时同步全部缺失页面。</span>
                </div>
                <div v-if="scanned" class="fd-scan-stats">
                    <el-tag type="primary" effect="plain">页面总数 {{ scanSummary.total }}</el-tag>
                    <el-tag type="success" effect="plain">已配置 {{ scanSummary.configured }}</el-tag>
                    <el-tag type="warning" effect="plain">未配置 {{ scanSummary.missing }}</el-tag>
                </div>
                <el-table
                    v-if="scanned"
                    :data="scanRows"
                    size="small"
                    border
                    stripe
                    height="440"
                    :row-class-name="({ row }: any) => (row.configured ? '' : 'fd-row-missing')"
                    @selection-change="(rows: any[]) => (scanSelection = rows)"
                >
                    <el-table-column type="selection" width="42" :selectable="(row: any) => !row.configured" />
                    <el-table-column prop="page_name" label="页面" min-width="200" show-overflow-tooltip />
                    <el-table-column prop="url" label="前台地址" min-width="200" show-overflow-tooltip>
                        <template #default="{ row }">
                            <a v-if="row.url" :href="row.url" target="_blank" class="fd-scan-link">{{ row.url }}</a>
                            <span v-else>—</span>
                        </template>
                    </el-table-column>
                    <el-table-column prop="page_key" label="页面键" min-width="170" show-overflow-tooltip />
                    <el-table-column label="命中来源" width="130">
                        <template #default="{ row }">
                            <el-tag :type="row.configured ? 'success' : 'info'" size="small" effect="plain">
                                {{ row.source }}
                            </el-tag>
                        </template>
                    </el-table-column>
                    <el-table-column label="生效标题" min-width="200" show-overflow-tooltip>
                        <template #default="{ row }">{{ row.effective_title || '（回退内容/站点）' }}</template>
                    </el-table-column>
                    <el-table-column label="操作" width="150" fixed="right">
                        <template #default="{ row }">
                            <el-button link type="primary" size="small" @click="previewScanRow(row)">预览</el-button>
                            <el-button v-if="auth('add') && !row.configured" link type="primary" size="small" @click="createScanRow(row)">
                                新增配置
                            </el-button>
                        </template>
                    </el-table-column>
                </el-table>
                <el-empty v-else description="点击「开始检测」扫描前台所有页面" :image-size="70" />
            </el-tab-pane>
        </el-tabs>
    </el-card>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { ElMessage } from 'element-plus'
import { useRouter } from 'vue-router'
import type baTableClass from '/@/utils/baTable'
import createAxios from '/@/utils/axios'
import { auth } from '/@/utils/common'

defineOptions({ name: 'fd/seo/globalPanel' })

const props = defineProps<{ baTable: baTableClass }>()
const router = useRouter()
const base = String(props.baTable.api.actionUrl.get('index')).replace(/index$/, '')
const read = (action: string, params: Record<string, any> = {}) => createAxios<any>({ url: base + action, method: 'get', params })

const robotsContent: Record<string, string> = {
    'index,follow': '可索引、跟踪链接（默认）',
    'index,nofollow': '可索引、不跟踪链接',
    'noindex,follow': '不索引、跟踪链接',
    'noindex,nofollow': '不索引、不跟踪链接',
}
const priorities = [
    { title: '单页配置', desc: '按 URL、文章 ID、彩种/栏目代码精确匹配' },
    { title: '场景配置', desc: '一次性作用于全部文章页 / 频道页 / 工具页' },
    { title: '全局配置', desc: '本面板保存的全站默认值' },
    { title: '内容自带字段', desc: '文章、栏目自带的标题与关键词' },
    { title: '站点配置', desc: '站点配置中的站点标题 / 关键词 / 描述' },
]
const metaNames: Record<string, string> = {
    google: 'google-site-verification',
    bing: 'msvalidate.01',
    yandex: 'yandex-verification',
    sogou: 'sogou_site_verification',
    so360: '360-site-verification',
    baidu: 'baidu-site-verification',
}
const metaName = (code: string) => metaNames[code] || code + '-site-verification'

const activeTab = ref('global')
const form = reactive({ seo_title: '', keywords: '', description: '', canonical: '', robots: 'index,follow' })
const site = reactive({
    seo_site_domain: '',
    seo_filing_mode: 'unfiled',
    seo_sitemap_enabled: '1',
    seo_footer_notice: '',
})
const saving = ref(false)
const savingSite = ref(false)
const savingEngines = ref(false)
const seeding = ref(false)
const pages = ref<any[]>([])
const scenes = ref<any[]>([])
const selectedPage = ref('')
const previewKey = ref('home')
const preview = ref<any>(null)
const health = ref<any[]>([])
const engineRows = ref<any[]>([])
const robotsText = ref('')
const sitemap = reactive<{ xml: string; count: number }>({ xml: '', count: 0 })
const submitEngine = ref('google')
const submitInfo = reactive<{ urls: string[]; text: string; hint: string; count: number }>({ urls: [], text: '', hint: '', count: 0 })
const submitRows = ref<any[]>([])
const scanning = ref(false)
const scanned = ref(false)
const syncingPages = ref(false)
const scanRows = ref<any[]>([])
const scanSelection = ref<any[]>([])
const scanSummary = reactive({ total: 0, configured: 0, missing: 0 })
const scanMissingRows = computed(() => scanRows.value.filter((row: any) => !row.configured))
const segLastIndex = computed(() => Math.max(0, Number(preview.value?.segments?.length || 0) - 1))

const copy = async (text: string, ok = '已复制到剪贴板') => {
    if (!text) return
    try {
        await navigator.clipboard.writeText(text)
        ElMessage.success(ok)
    } catch {
        const ta = document.createElement('textarea')
        ta.value = text
        document.body.appendChild(ta)
        ta.select()
        document.execCommand('copy')
        document.body.removeChild(ta)
        ElMessage.success(ok)
    }
}

const loadPages = async () => {
    try {
        const res: any = await read('pages', { limit: 30 })
        const data = res?.data || {}
        pages.value = data.pages || []
        scenes.value = data.scenes || []
        if (data.global_row) Object.assign(form, data.global_row)
    } catch {
        /* 目录读取失败不影响面板使用 */
    }
}
const loadSite = async () => {
    try {
        const res: any = await read('site')
        if (res?.data?.settings) Object.assign(site, res.data.settings)
    } catch {
        /* 忽略 */
    }
}
const loadHealth = async () => {
    try {
        const res: any = await read('health')
        health.value = res?.data?.items || []
    } catch {
        /* 忽略 */
    }
}
const loadEngines = async () => {
    try {
        const res: any = await createAxios<any>({ url: '/admin/fd.SeoEngine/index', method: 'get', params: { limit: 100 } })
        engineRows.value = res?.data?.list || []
    } catch {
        /* 忽略 */
    }
}
const loadRobots = async () => {
    try {
        const res: any = await read('robots')
        robotsText.value = res?.data?.robots || ''
    } catch {
        /* 忽略 */
    }
}
const loadSitemap = async () => {
    try {
        const res: any = await read('sitemap')
        sitemap.xml = res?.data?.xml || ''
        sitemap.count = res?.data?.count || 0
    } catch {
        /* 忽略 */
    }
}
const loadSubmissions = async () => {
    try {
        const res: any = await read('submissions', { limit: 20 })
        submitRows.value = res?.data?.list || []
    } catch {
        /* 忽略 */
    }
}

const saveGlobal = async () => {
    saving.value = true
    try {
        await props.baTable.api.postData('saveGlobal', { ...form })
        props.baTable.getData()
    } catch (e: any) {
        ElMessage.error(e?.message || '保存失败')
    } finally {
        saving.value = false
    }
}
const initDefaults = async () => {
    try {
        await props.baTable.api.postData('initDefaults', {})
        await loadPages()
        props.baTable.getData()
    } catch (e: any) {
        ElMessage.error(e?.message || '初始化失败')
    }
}
const saveSite = async () => {
    savingSite.value = true
    try {
        await props.baTable.api.postData('saveSite', { ...site })
        ElMessage.success('域名配置已保存')
        await Promise.all([loadSite(), loadHealth(), loadRobots(), loadSitemap(), doPreview()])
    } catch (e: any) {
        ElMessage.error(e?.message || '保存失败')
    } finally {
        savingSite.value = false
    }
}
const saveEngines = async () => {
    savingEngines.value = true
    try {
        await props.baTable.api.postData('saveEngines', {
            rows: engineRows.value.map((r) => ({
                engine: r.engine,
                verify_type: r.verify_type || 'meta',
                verify_content: r.verify_content || '',
            })),
        })
        ElMessage.success('验证码已保存')
        await Promise.all([loadEngines(), loadHealth()])
    } catch (e: any) {
        ElMessage.error(e?.message || '保存失败')
    } finally {
        savingEngines.value = false
    }
}
const seedDemo = async () => {
    seeding.value = true
    try {
        await props.baTable.api.postData('seedDemo', {})
        ElMessage.success('演示数据已就绪')
        await Promise.all([loadPages(), loadSite(), loadHealth(), loadEngines(), loadSubmissions(), loadSitemap(), props.baTable.getData()])
    } catch (e: any) {
        ElMessage.error(e?.message || '初始化失败')
    } finally {
        seeding.value = false
    }
}
const genSubmitUrls = async () => {
    try {
        const res: any = await read('submiturls', { limit: 500 })
        Object.assign(submitInfo, res?.data || {})
        ElMessage.success(`已生成 ${submitInfo.count} 条 URL`)
    } catch (e: any) {
        ElMessage.error(e?.message || '生成失败')
    }
}
const doSubmit = async () => {
    try {
        const res: any = await props.baTable.api.postData('submit', {
            engine: submitEngine.value,
            submit_type: 'url',
        })
        ElMessage.success('已记录，请在站长平台完成提交')
        await loadSubmissions()
        if (res?.data?.id) submitInfo.hint = `本次提交记录 #${res.data.id}，共 ${res.data.count} 条 URL。`
    } catch (e: any) {
        ElMessage.error(e?.message || '提交失败')
    }
}
const markSubmitted = async (id: number, status: number) => {
    try {
        await props.baTable.api.postData('markSubmitted', { id, status })
        await loadSubmissions()
    } catch (e: any) {
        ElMessage.error(e?.message || '更新失败')
    }
}
const gotoEnginePage = () => {
    void router.push('/admin/fd/seoengine')
}

const onPagePick = (key: string) => {
    if (key) previewKey.value = key
}
const doPreview = async () => {
    try {
        const res: any = await read('preview', { key: previewKey.value || 'home' })
        preview.value = res.data
    } catch (e: any) {
        ElMessage.error(e?.message || '预览失败')
    }
}
const createForPage = () => {
    const key = previewKey.value || selectedPage.value || 'home'
    const hit = [...pages.value, ...scenes.value].find((item) => item.page_key === key)
    props.baTable.toggleForm('Add')
    Object.assign(props.baTable.form.items!, {
        page_key: key,
        page_name: hit?.page_name || key,
        page_type: hit?.page_type || 'page',
    })
}

/** 点击标题第一段：直接打开对应彩种级 SEO 配置，未配置时转为新增 */
const editSegment = (seg: any) => {
    if (!seg?.page_key) return
    const hit = (preview.value?.configs || []).find((row: any) => row.page_key === seg.page_key)
    if (hit?.id && auth('edit')) {
        props.baTable.toggleForm('Edit', [String(hit.id)])
        return
    }
    if (auth('add')) {
        props.baTable.toggleForm('Add')
        Object.assign(props.baTable.form.items!, {
            page_key: seg.page_key,
            page_name: seg.text,
            page_type: 'page',
        })
    }
}

/* ---------- 页面检测与联动 ---------- */
const runScan = async () => {
    scanning.value = true
    try {
        const res: any = await read('scan', { limit: 60 })
        scanRows.value = res?.data?.list || []
        scanSummary.total = Number(res?.data?.total || 0)
        scanSummary.configured = Number(res?.data?.configured || 0)
        scanSummary.missing = Number(res?.data?.missing || 0)
        scanned.value = true
        ElMessage.success(`检测完成：共 ${scanSummary.total} 个页面，${scanSummary.missing} 个未配置`)
    } catch (e: any) {
        ElMessage.error(e?.message || '页面检测失败')
    } finally {
        scanning.value = false
    }
}
const syncMissing = async () => {
    const picked = scanSelection.value.filter((row: any) => !row.configured)
    const rows = picked.length ? picked : scanMissingRows.value
    if (!rows.length) {
        ElMessage.warning('没有需要同步的页面')
        return
    }
    syncingPages.value = true
    try {
        const res: any = await props.baTable.api.postData('syncPages', { keys: rows.map((row: any) => row.page_key) })
        ElMessage.success(res?.msg || `已同步 ${rows.length} 个页面`)
        await runScan()
        props.baTable.getData()
    } catch (e: any) {
        ElMessage.error(e?.message || '同步失败')
    } finally {
        syncingPages.value = false
    }
}
const previewScanRow = (row: any) => {
    previewKey.value = row.page_key
    selectedPage.value = row.page_key
    activeTab.value = 'global'
    void doPreview()
}
const createScanRow = (row: any) => {
    props.baTable.toggleForm('Add')
    Object.assign(props.baTable.form.items!, {
        page_key: row.page_key,
        page_name: row.page_name,
        page_type: row.page_type || 'page',
    })
}

onMounted(() => {
    loadPages()
    doPreview()
    loadSite()
    loadHealth()
    loadEngines()
    loadRobots()
    loadSitemap()
    loadSubmissions()
})
</script>

<style scoped lang="scss">
.fd-panel {
    margin-bottom: 12px;
    :deep(.el-card__header) {
        padding: 12px 16px;
    }
    :deep(.el-card__body) {
        padding: 8px 16px 14px;
    }
}
.fd-panel-head {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 12px;
}
.fd-panel-title {
    font-size: 14px;
    font-weight: 600;
    color: var(--el-text-color-primary);
}
.fd-panel-hint {
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-seo-tabs :deep(.el-tabs__header) {
    margin-bottom: 14px;
}
.fd-seo-layout {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 300px;
    gap: 20px;
}
@media (max-width: 1100px) {
    .fd-seo-layout {
        grid-template-columns: 1fr;
    }
}
.fd-field-help {
    width: 100%;
    font-size: 12px;
    line-height: 1.6;
    color: var(--el-text-color-secondary);
}
.fd-save-hint {
    margin-left: 12px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-seo-side {
    padding: 12px 14px;
    background: var(--el-color-info-light-9);
    border-radius: var(--el-border-radius-base);
}
.fd-side-title {
    margin-bottom: 10px;
    font-size: 13px;
    font-weight: 600;
    color: var(--el-text-color-primary);
}
.fd-priority-list {
    margin: 0;
    padding: 0;
    list-style: none;
    li {
        display: flex;
        gap: 9px;
        align-items: flex-start;
        margin-bottom: 9px;
        b {
            display: block;
            font-size: 12px;
            color: var(--el-text-color-primary);
        }
        small {
            display: block;
            font-size: 11px;
            line-height: 1.5;
            color: var(--el-text-color-secondary);
        }
    }
}
.fd-priority-index {
    flex: 0 0 18px;
    height: 18px;
    line-height: 18px;
    text-align: center;
    font-size: 11px;
    color: #fff;
    background: var(--el-color-primary);
    border-radius: 50%;
}
.fd-side-note {
    margin-top: 8px;
    font-size: 11px;
    line-height: 1.6;
    color: var(--el-text-color-secondary);
}
.fd-preview-bar,
.fd-submit-bar {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 8px;
    margin-top: 14px;
    padding-top: 12px;
    border-top: 1px dashed var(--el-border-color-lighter);
}
.fd-preview-title {
    font-size: 13px;
    font-weight: 600;
    color: var(--el-text-color-primary);
    margin-right: 4px;
}
.fd-preview-result {
    margin-top: 12px;
    padding: 12px 14px;
    background: var(--el-color-primary-light-9);
    border-radius: var(--el-border-radius-base);
}
.fd-preview-row {
    display: flex;
    gap: 10px;
    font-size: 12px;
    line-height: 1.9;
    span {
        flex: 0 0 66px;
        color: var(--el-text-color-secondary);
    }
    b {
        font-weight: 500;
        color: var(--el-text-color-primary);
        word-break: break-all;
    }
}
.fd-preview-segments {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin: 2px 0 6px;
    padding: 6px 10px;
    border: 1px dashed var(--el-border-color);
    border-radius: var(--el-border-radius-base);
    background: var(--el-bg-color-overlay);
    font-size: 12px;
    code {
        padding: 1px 5px;
        border-radius: 4px;
        background: var(--el-fill-color-light);
        color: var(--el-text-color-regular);
    }
}
.fd-preview-seg-label {
    color: var(--el-text-color-secondary);
    font-weight: 600;
}
.fd-preview-seg-dash {
    color: var(--el-text-color-placeholder);
}
.fd-preview-seg-tip {
    margin-left: auto;
    color: var(--el-text-color-secondary);
    font-size: 11px;
}
.fd-preview-chain {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 6px;
    margin-top: 8px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-unfiled-form {
    max-width: 780px;
}
.fd-health {
    margin-top: 12px;
    padding: 12px 14px;
    background: var(--el-color-info-light-9);
    border-radius: var(--el-border-radius-base);
}
.fd-health-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 8px;
    font-size: 13px;
}
.fd-health-row {
    display: flex;
    gap: 9px;
    align-items: flex-start;
    padding: 5px 0;
    font-size: 12px;
    b {
        display: block;
        color: var(--el-text-color-primary);
    }
    small {
        display: block;
        color: var(--el-text-color-secondary);
    }
}
.fd-health-dot {
    flex: 0 0 18px;
    height: 18px;
    line-height: 18px;
    text-align: center;
    border-radius: 50%;
    color: #fff;
    font-size: 11px;
    &.is-ok {
        background: var(--el-color-success);
    }
    &.is-todo {
        background: var(--el-color-warning);
    }
}
.fd-health-hint {
    line-height: 1.6;
}
.fd-engine-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 10px;
}
.fd-engine-meta {
    font-size: 11px;
    color: var(--el-text-color-secondary);
    word-break: break-all;
}
.fd-engine-foot {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 10px;
}
.fd-warn {
    color: var(--el-color-warning);
    font-size: 12px;
}
.fd-submit-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 14px;
}
@media (max-width: 1200px) {
    .fd-submit-grid {
        grid-template-columns: 1fr;
    }
}
.fd-code-card {
    min-width: 0;
}
.fd-code-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 6px;
    font-size: 13px;
}
.fd-code-box {
    max-height: 240px;
    overflow: auto;
    margin: 0;
    padding: 10px 12px;
    background: var(--el-fill-color-light);
    border: 1px solid var(--el-border-color-lighter);
    border-radius: var(--el-border-radius-base);
    font-size: 11px;
    line-height: 1.6;
    white-space: pre-wrap;
    word-break: break-all;
}
.fd-submit-hint {
    margin-top: 8px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
    line-height: 1.6;
}
.fd-url-box {
    max-height: 220px;
    overflow: auto;
    margin-top: 10px;
    padding: 10px 12px;
    background: var(--el-color-primary-light-9);
    border-radius: var(--el-border-radius-base);
    font-size: 12px;
    line-height: 1.9;
    word-break: break-all;
}
.fd-submit-log {
    margin-top: 16px;
    padding-top: 12px;
    border-top: 1px dashed var(--el-border-color-lighter);
}

/* 2026-11-27 页面检测：全站页面覆盖状态与一键联动 */
.fd-scan-intro {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
    margin-bottom: 12px;
    font-size: 12px;
    color: var(--el-text-color-secondary);
}
.fd-scan-stats {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 10px;
}
.fd-scan-link {
    color: var(--el-color-primary);
    text-decoration: none;
    &:hover {
        text-decoration: underline;
    }
}
:deep(.fd-row-missing) {
    --el-table-tr-bg-color: var(--el-color-warning-light-9);
}
@media (max-width: 768px) {
    .fd-scan-intro .fd-field-help {
        width: 100%;
    }
}
</style>
