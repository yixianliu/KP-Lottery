<template>
    <el-card class="fd-switch" shadow="never">
        <div class="fd-switch-row">
            <div class="fd-switch-main">
                <div class="fd-switch-title">
                    开奖结果自动采集
                    <el-tag size="small" :type="enabled ? 'success' : 'info'" effect="plain">
                        {{ enabled ? '运行中' : '已停用' }}
                    </el-tag>
                </div>
                <div class="fd-switch-desc">
                    开奖结果公布后系统自动触发采集，无需人工操作；开关变更<b>即时生效</b>，下一次巡检即按新状态执行。
                </div>
            </div>
            <div class="fd-switch-control">
                <el-switch
                    v-model="enabled"
                    :loading="saving"
                    :disabled="!loaded"
                    active-text="开启"
                    inactive-text="关闭"
                    inline-prompt
                    @change="doToggle"
                />
                <el-button size="small" text :loading="loading" @click="load">刷新状态</el-button>
                <el-button size="small" @click="goCollect">前往采集工作台</el-button>
            </div>
        </div>
        <div v-if="loaded" class="fd-switch-meta">
            <span>触发模式：<b>{{ mode === 'cron' ? '仅计划任务' : '自动巡检 + 计划任务' }}</b></span>
            <span>下次巡检：{{ status?.next_run_at || '—' }}</span>
            <span>成功 {{ status?.counts?.success ?? 0 }} / 待重试 {{ status?.counts?.retry ?? 0 }} / 终止 {{ status?.counts?.aborted ?? 0 }}</span>
            <span>开奖记录 {{ status?.counts?.draws ?? 0 }} 条</span>
        </div>
    </el-card>
</template>

<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { ElMessage } from 'element-plus'
import createAxios from '/@/utils/axios'

defineOptions({ name: 'fd/collectSwitch' })

const router = useRouter()
const base = '/admin/fd.Collect/'
const enabled = ref(false)
const mode = ref('auto')
const status = ref<any>(null)
const loaded = ref(false)
const loading = ref(false)
const saving = ref(false)

const load = async () => {
    loading.value = true
    try {
        const cfg: any = await createAxios({ url: base + 'config', method: 'get' })
        enabled.value = cfg?.data?.items?.collect_enabled === '1'
        mode.value = cfg?.data?.items?.collect_mode || 'auto'
        const st: any = await createAxios({ url: base + 'status', method: 'get' })
        status.value = st?.data || null
        loaded.value = true
    } catch {
        /* 无采集权限或未安装时静默隐藏状态，不干扰站点配置主流程 */
    } finally {
        loading.value = false
    }
}

const doToggle = async (value: any) => {
    saving.value = true
    try {
        const res: any = await createAxios({
            url: base + 'toggle',
            method: 'POST',
            data: { enabled: value ? 1 : 0 },
        })
        enabled.value = !!res?.data?.enabled
        status.value = res?.data?.status || status.value
        ElMessage.success(value ? '自动采集已开启' : '自动采集已关闭')
    } catch (e: any) {
        enabled.value = !value
        ElMessage.error(e?.message || '开关保存失败')
    } finally {
        saving.value = false
    }
}

const goCollect = () => router.push('/admin/fd/collect')
onMounted(load)
</script>

<style lang="scss">
.fd-switch {
    margin-bottom: 14px;
    border: 1px solid var(--fd-border, var(--el-border-color-lighter));
    border-radius: var(--fd-radius, 10px);
    background: var(--fd-panel-bg, var(--ba-bg-color-overlay));
    .el-card__body {
        padding: 14px 16px;
    }
}
.fd-switch-row {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.fd-switch-main {
    flex: 1;
    min-width: 280px;
}
.fd-switch-title {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 15px;
    font-weight: 600;
    color: var(--el-text-color-primary);
}
.fd-switch-desc {
    margin-top: 6px;
    font-size: 12px;
    line-height: 1.7;
    color: var(--el-text-color-secondary);
}
.fd-switch-control {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 10px;
}
.fd-switch-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 18px;
    margin-top: 12px;
    padding-top: 10px;
    font-size: 12px;
    color: var(--el-text-color-regular);
    border-top: 1px dashed var(--el-border-color-lighter);
}
</style>
