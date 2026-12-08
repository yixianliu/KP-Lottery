<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="tag" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.tag.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="tag" />
            </template>
        </TableHeader>

        <!-- 表格 -->
        <Table />

        <!-- 表单 -->
        <PopupForm />

        <!-- 操作列「查看文章」：展示该标签下的文章 -->
        <el-dialog v-model="articleDialog.visible" :title="articleDialog.title" width="820px" top="8vh" destroy-on-close>
            <el-table
                :data="articleDialog.list"
                v-loading="articleDialog.loading"
                border
                stripe
                size="small"
                max-height="52vh"
                row-key="id"
            >
                <el-table-column type="index" label="#" width="50" align="center" />
                <el-table-column prop="title" :label="t('fd.tag.articleDialog.title')" min-width="240" show-overflow-tooltip />
                <el-table-column prop="category_name" :label="t('fd.tag.articleDialog.category')" width="130" show-overflow-tooltip />
                <el-table-column prop="publish_time" :label="t('fd.tag.articleDialog.publishTime')" width="165" />
                <el-table-column prop="views" :label="t('fd.tag.articleDialog.views')" width="80" align="center" />
                <el-table-column :label="t('Operate')" width="90" align="center" fixed="right">
                    <template #default="{ row }">
                        <a v-if="row.url" :href="row.url" target="_blank" rel="noopener noreferrer">
                            {{ t('fd.tag.articleDialog.visit') }}
                        </a>
                        <span v-else>-</span>
                    </template>
                </el-table-column>
            </el-table>
            <div v-if="!articleDialog.loading && articleDialog.list.length === 0" class="fd-tag-article-dialog-empty">
                {{ t('fd.tag.articleDialog.empty') }}
            </div>
            <template #footer>
                <div class="fd-tag-article-dialog-footer">
                    <el-pagination
                        v-model:current-page="articleDialog.page"
                        :page-size="articleDialog.limit"
                        :total="articleDialog.total"
                        layout="total, prev, pager, next"
                        background
                        @current-change="loadArticles"
                    />
                    <el-button @click="articleDialog.visible = false">{{ t('fd.shell.close') }}</el-button>
                </div>
            </template>
        </el-dialog>
    </div>
</template>

<script setup lang="ts">
import { provide, reactive } from 'vue'
import { useI18n } from 'vue-i18n'
import { ElMessage } from 'element-plus'
import baTableClass from '/@/utils/baTable'
import { baTableApi } from '/@/api/common'
import { defaultOptButtons } from '/@/components/table'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import PopupForm from './popupForm.vue'
import FdCrudAddons from '../crud/FdCrudAddons.vue'
import FdActionBar from '../crud/FdActionBar.vue'
import { fdFeatureMeta } from '../crud/fdFeatures'
import { fdApi } from '../crud/fdApi'

defineOptions({
    name: 'fd/tag',
})

const { t } = useI18n()
const meta = fdFeatureMeta.tag

/** 转义 HTML 文本，防止标题/代码中的特殊字符破坏锚点结构 */
const escapeHtml = (value: unknown): string => {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
}

const articleDialog = reactive({
    visible: false,
    loading: false,
    title: '',
    tagId: 0,
    list: [] as any[],
    total: 0,
    page: 1,
    limit: 10,
})

const openArticleDialog = (row: any) => {
    articleDialog.tagId = Number(row?.id ?? 0)
    articleDialog.title = t('fd.tag.articleDialog.titlePrefix') + '：' + String(row?.title ?? '')
    articleDialog.page = 1
    articleDialog.list = []
    articleDialog.total = 0
    articleDialog.visible = true
    loadArticles()
}

const loadArticles = async () => {
    if (!articleDialog.tagId) return
    articleDialog.loading = true
    try {
        const res = await fdApi.tagArticles(articleDialog.tagId, articleDialog.page, articleDialog.limit)
        articleDialog.list = res?.list ?? []
        articleDialog.total = Number(res?.total ?? 0)
        if (res?.name) articleDialog.title = t('fd.tag.articleDialog.titlePrefix') + '：' + res.name
    } catch (e) {
        ElMessage.error(t('fd.tag.articleDialog.loadFailed'))
        articleDialog.list = []
        articleDialog.total = 0
    } finally {
        articleDialog.loading = false
    }
}

const articleButton: OptButton = {
    render: 'tipButton',
    name: 'articles',
    title: t('fd.tag.action.articles.v.label'),
    text: '',
    type: 'success',
    icon: 'fa fa-list',
    class: 'table-row-articles',
    disabledTip: false,
    click: (row: TableRow) => openArticleDialog(row),
}

const optButtons: OptButton[] = [articleButton, ...defaultOptButtons(['edit', 'delete'])]

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Tag/'),
    {
        filter: {
            limit: 50,
        },
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.tag.col.title.v.label'),
                prop: 'title',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.tag.col.title.v.operatorPlaceholder'),
                sortable: 'custom',
                render: 'customTemplate',
                customTemplate: (row: any) => {
                    const title = escapeHtml(row?.title ?? '')
                    const code = String(row?.code ?? '')
                    // 仅接受稳健的标签代码，拼出前台 /tag/{code}.html；异常数据退化为纯文本
                    if (!/^[A-Za-z0-9_-]+$/.test(code)) {
                        return `<span class="fd-tag-title-plain">${title}</span>`
                    }
                    const url = `/tag/${code}.html`
                    return `<a class="fd-tag-title-link" href="${url}" target="_blank" rel="noopener noreferrer" title="${escapeHtml(t('fd.tag.openFront'))}">${title}</a>`
                },
            },
            {
                label: t('fd.tag.col.code.v.label'),
                prop: 'code',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.tag.col.code.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.tag.col.article_count.v.label'),
                prop: 'article_count',
                align: 'center',
                operator: false,
                render: 'fdCountBadge',
                width: 150,
            },
            {
                label: t('fd.tag.col.weigh.v.label'),
                prop: 'weigh',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 150,
            },
            {
                label: t('fd.tag.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.tag.col.status.v.0'), '1': t('fd.tag.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('fd.tag.col.create_time.v.label'),
                prop: 'create_time',
                align: 'center',
                render: 'datetime',
                operator: 'RANGE',
                sortable: 'custom',
                width: 160,
                showOverflowTooltip: true,
            },
            {
                label: t('Operate'),
                align: 'center',
                width: '210',
                render: 'buttons',
                buttons: optButtons,
                operator: false,
                fixed: 'right',
            },
        ],
        dblClickNotEditColumn: [undefined, 'status'],
    },
    {
        defaultItems: {
            status: 1,
            weigh: 0,
        },
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)
</script>

<style scoped lang="scss">
.fd-tag-article-dialog-empty {
    padding: 24px 0;
    color: var(--el-text-color-secondary);
    text-align: center;
}
.fd-tag-article-dialog-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
:deep(.fd-tag-title-link) {
    color: var(--el-color-primary);
    text-decoration: none;
    cursor: pointer;

    &:hover {
        color: var(--el-color-primary-light-3);
        text-decoration: underline;
    }
}
</style>
