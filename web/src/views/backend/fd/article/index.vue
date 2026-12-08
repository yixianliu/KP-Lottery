<template>
    <div class="default-main ba-table-box">
        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="article" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <!-- 表格顶部菜单 -->
        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.article.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="article" />
            </template>
        </TableHeader>

        <!-- 表格 -->
        <Table />

        <!-- 表单 -->
        <PopupForm />
    </div>
</template>

<script setup lang="ts">
import { provide } from 'vue'
import { useI18n } from 'vue-i18n'
import baTableClass from '/@/utils/baTable'
import { baTableApi } from '/@/api/common'
import { defaultOptButtons } from '/@/components/table'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import PopupForm from './popupForm.vue'
import FdCrudAddons from '../crud/FdCrudAddons.vue'
import FdActionBar from '../crud/FdActionBar.vue'
import { fdFeatureMeta } from '../crud/fdFeatures'

defineOptions({
    name: 'fd/article',
})

const { t } = useI18n()
const meta = fdFeatureMeta.article

/** 转义 HTML 文本，防止标题/URL 中的特殊字符破坏锚点结构 */
const escapeHtml = (value: unknown): string => {
    return String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;')
}

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Article/'),
    {
        filter: {
            limit: 50,
        },
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.article.col.title.v.label'),
                prop: 'title',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.article.col.title.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                render: 'customTemplate',
                customTemplate: (row: any) => {
                    const title = escapeHtml(row?.title ?? '')
                    const url = String(row?.url ?? '')
                    // 仅接受形如 /{栏目}/{ID}.html 的站内相对地址；排除未重建的草稿占位地址，
                    // 同时避免 javascript: 等协议注入。
                    if (!/^\/[^\s"'<>]*\.html$/.test(url) || url.startsWith('/draft/')) {
                        return `<span>${title}</span>`
                    }
                    return `<a class="fd-article-title-link" href="${escapeHtml(url)}" target="_blank" rel="noopener noreferrer" title="${t('fd.article.openFront')}">${title}</a>`
                },
            },
            {
                label: t('fd.article.col.short_title.v.label'),
                prop: 'short_title',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.article.col.short_title.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.article.col.lottery_id.v.label'),
                prop: 'lottery_id',
                formatter: (row: any) => row?.lottery_name || `ID ${row?.lottery_id ?? ''}`,
                align: 'center',
                width: 130,
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.article.col.category_id.v.label'),
                prop: 'category_id',
                formatter: (row: any) => row?.category_name || `ID ${row?.category_id ?? ''}`,
                align: 'center',
                width: 140,
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.article.col.url.v.label'),
                prop: 'url',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.article.col.url.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 280,
            },
            {
                label: t('fd.article.col.content_format.v.label'),
                prop: 'content_format',
                align: 'center',
                width: 110,
                render: 'tag',
                operator: '=',
                replaceValue: {
                    markdown: t('fd.article.col.content_format.v.markdown'),
                    html: t('fd.article.col.content_format.v.html'),
                },
                custom: { markdown: 'success', html: 'info' },
            },
            {
                label: t('fd.article.col.views.v.label'),
                prop: 'views',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 90,
            },
            {
                label: t('fd.article.col.digg.v.label'),
                prop: 'digg',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 90,
            },
            {
                label: t('fd.article.col.publish_time.v.label'),
                prop: 'publish_time',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.article.col.publish_time.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                width: 160,
            },
            {
                label: t('fd.article.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.article.col.status.v.0'), '1': t('fd.article.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('fd.article.col.create_time.v.label'),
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
                width: '130',
                render: 'buttons',
                buttons: defaultOptButtons(['edit', 'delete']),
                operator: false,
                fixed: 'right',
            },
        ],
        dblClickNotEditColumn: [undefined, 'status'],
    },
    {
        defaultItems: {
            status: 1,
            views: 0,
            digg: 0,
            hot_rank: 0,
            weigh: 0,
            author: '福多多',
            source: '福多多',
            content_format: 'markdown',
            // 留空即由后端自动生成，新增时不必逐项手填
            url: '',
            short_title: '',
            publish_time: '',
            summary: '',
            content: '',
            keywords: '',
            description: '',
            image: '',
            badge: '',
            tags: '',
        },
        labelWidth: 150,
    }
)

baTable.mount()
baTable.getData()

provide('baTable', baTable)
</script>

<style scoped lang="scss">
:deep(.fd-article-title-link) {
    color: var(--el-color-primary);
    text-decoration: none;
    cursor: pointer;

    &:hover {
        color: var(--el-color-primary-light-3);
        text-decoration: underline;
    }
}
</style>
