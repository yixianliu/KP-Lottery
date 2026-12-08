<template>
    <div class="default-main ba-table-box">


        <FdCrudAddons :ba-table="baTable" :meta="meta" page-key="category" />

        <el-alert class="ba-table-alert" v-if="baTable.table.remark" :title="baTable.table.remark" type="info" show-icon />

        <TableHeader
            :buttons="['refresh', 'add', 'edit', 'delete', 'unfold', 'comSearch', 'quickSearch', 'columnDisplay']"
            :quick-search-placeholder="t('fd.category.quickSearch')"
        >
            <template #refreshAppend>
                <FdActionBar :ba-table="baTable" :meta="meta" page-key="category" />
            </template>
        </TableHeader>

        <!-- 树形表格：彩种为第一级，展开显示该彩种栏目，栏目可再展开二级；
             缩进收敛为 32px/级（三级累计 96px），避免深层栏目右移过多 -->
        <Table
            ref="tableRef"
            :pagination="false"
            :indent="32"
            :tree-props="{ children: 'children', hasChildren: 'hasChildren' }"
        />

        <PopupForm />

        <!-- 操作列「查看文章」：展示该栏目（或整个彩种）下的文章 -->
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
                <el-table-column prop="title" :label="t('fd.category.articleDialog.title')" min-width="240" show-overflow-tooltip />
                <el-table-column prop="category_name" :label="t('fd.category.articleDialog.category')" width="130" show-overflow-tooltip />
                <el-table-column prop="publish_time" :label="t('fd.category.articleDialog.publishTime')" width="165" />
                <el-table-column prop="views" :label="t('fd.category.articleDialog.views')" width="80" align="center" />
                <el-table-column :label="t('Operate')" width="90" align="center" fixed="right">
                    <template #default="{ row }">
                        <a v-if="row.url" :href="row.url" target="_blank" rel="noopener noreferrer">
                            {{ t('fd.category.articleDialog.visit') }}
                        </a>
                        <span v-else>-</span>
                    </template>
                </el-table-column>
            </el-table>
            <div v-if="!articleDialog.loading && articleDialog.list.length === 0" class="fd-article-dialog-empty">
                {{ t('fd.category.articleDialog.empty') }}
            </div>
            <template #footer>
                <div class="fd-article-dialog-footer">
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
import { onMounted, provide, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { ElMessage } from 'element-plus'
import baTableClass from '/@/utils/baTable'
import { baTableApi } from '/@/api/common'
import { defaultOptButtons } from '/@/components/table'
import Table from '/@/components/table/index.vue'
import TableHeader from '/@/components/table/header/index.vue'
import PopupForm from './popupForm.vue'
import FdPageHead from '../crud/FdPageHead.vue'
import FdCrudAddons from '../crud/FdCrudAddons.vue'
import FdActionBar from '../crud/FdActionBar.vue'
import { fdFeatureMeta } from '../crud/fdFeatures'
import { relationFormatter } from '../crud/fdLookups'
import { fdApi } from '../crud/fdApi'

defineOptions({
    name: 'fd/category',
})

const { t } = useI18n()
const meta = fdFeatureMeta.category
const tableRef = ref<any>(null)

/** 彩种虚拟节点（id 形如 lottery:3d）不可编辑/删除，按行隐藏其操作按钮；查看文章对彩种同样可用 */
const isLotteryNode = (row: any) => String(row?.id ?? '').startsWith('lottery:')

const articleDialog = reactive({
    visible: false,
    loading: false,
    title: '',
    nodeId: '',
    list: [] as any[],
    total: 0,
    page: 1,
    limit: 10,
})

const openArticleDialog = (row: any) => {
    articleDialog.nodeId = String(row?.id ?? '')
    articleDialog.title = t('fd.category.articleDialog.titlePrefix') + '：' + String(row?.name ?? '')
    articleDialog.page = 1
    articleDialog.list = []
    articleDialog.total = 0
    articleDialog.visible = true
    loadArticles()
}

const loadArticles = async () => {
    if (!articleDialog.nodeId) return
    articleDialog.loading = true
    try {
        const res = await fdApi.categoryArticles(articleDialog.nodeId, articleDialog.page, articleDialog.limit)
        articleDialog.list = res?.list ?? []
        articleDialog.total = Number(res?.total ?? 0)
        if (res?.name) articleDialog.title = t('fd.category.articleDialog.titlePrefix') + '：' + res.name
    } catch (e) {
        ElMessage.error(t('fd.category.articleDialog.loadFailed'))
        articleDialog.list = []
        articleDialog.total = 0
    } finally {
        articleDialog.loading = false
    }
}

const articleButton: OptButton = {
    render: 'tipButton',
    name: 'articles',
    title: t('fd.category.action.articles.v.label'),
    text: '',
    type: 'success',
    icon: 'fa fa-list',
    class: 'table-row-articles',
    disabledTip: false,
    click: (row: TableRow) => openArticleDialog(row),
}

const optButtons: OptButton[] = [articleButton, ...defaultOptButtons(['edit', 'delete'])]
optButtons.forEach((btn) => {
    if (btn.name === 'edit' || btn.name === 'delete') {
        btn.display = (row: any) => !isLotteryNode(row)
    }
})

const baTable = new baTableClass(
    new baTableApi('/admin/fd.Category/'),
    {
        // 默认展开全部（含彩种与栏目），归类层级一目了然；顶部 unfold 可一键折叠
        expandAll: true,
        column: [
            { type: 'selection', align: 'center', operator: false },
            {
                label: t('fd.category.col.name.v.label'),
                prop: 'name',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.category.col.name.v.operatorPlaceholder'),
                sortable: 'custom',
                // 层级徽标 + 面包屑 + 前台锚链接由专用渲染器绘制，关闭单元格自带 tooltip 避免文案重叠
                render: 'fdCategoryName',
                // 树形缩进/展开箭头由 Element Plus 注入到 .cell 首位；给该列打标记，
                // 让下方 CSS 把「缩进 + 箭头 + 标题」排成同一行，标题随层级一起右移
                className: 'fd-cat-tree-cell',
                minWidth: 420,
            },
            {
                label: t('fd.category.col.code.v.label'),
                prop: 'code',
                align: 'left',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.category.col.code.v.operatorPlaceholder'),
                sortable: 'custom',
                showOverflowTooltip: true,
                formatter: (row: any) => (isLotteryNode(row) ? '/' + (row.code ?? '') : row.code ?? ''),
            },
            {
                label: t('fd.category.col.article_count.v.label'),
                prop: 'article_count',
                align: 'center',
                operator: false,
                render: 'fdCountBadge',
                width: 90,
            },
            {
                label: t('fd.category.col.lottery_id.v.label'),
                prop: 'lottery_id',
                formatter: relationFormatter('lotteries'),
                align: 'center',
                width: 130,
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.category.col.pid.v.label'),
                prop: 'pid',
                formatter: relationFormatter('categories', '顶级栏目'),
                align: 'center',
                width: 130,
                operator: '=',
                sortable: 'custom',
                showOverflowTooltip: true,
            },
            {
                label: t('fd.category.col.is_nav.v.label'),
                prop: 'is_nav',
                align: 'center',
                width: 100,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.category.col.is_nav.v.0'), '1': t('fd.category.col.is_nav.v.1') },
                custom: { '0': 'info', '1': 'success' },
            },
            {
                label: t('fd.category.col.weigh.v.label'),
                prop: 'weigh',
                align: 'center',
                operator: '=',
                sortable: 'custom',
                width: 80,
            },
            {
                label: t('fd.category.col.status.v.label'),
                prop: 'status',
                align: 'center',
                width: 90,
                render: 'tag',
                operator: '=',
                sortable: 'custom',
                replaceValue: { '0': t('fd.category.col.status.v.0'), '1': t('fd.category.col.status.v.1') },
                custom: { '0': 'danger', '1': 'success' },
            },
            {
                label: t('fd.category.field.seo_title.v.label'),
                prop: 'seo_title',
                align: 'center',
                operator: 'LIKE',
                operatorPlaceholder: t('fd.category.col.name.v.operatorPlaceholder'),
                showOverflowTooltip: true,
                minWidth: 160,
                show: false,
            },
            {
                label: t('fd.category.col.create_time.v.label'),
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
            pid: 0,
            is_nav: 1,
            weigh: 0,
            icon: '',
            seo_title: '',
            keywords: '',
            description: '',
        },
        labelWidth: 150,
    }
)

onMounted(() => {
    // unfold 按钮依赖表格 ref 调用 unFoldAll，需在挂载后赋值
    baTable.table.ref = tableRef.value
    baTable.mount()
    baTable.getData()
})

provide('baTable', baTable)
</script>

<style scoped lang="scss">
.fd-article-dialog-empty {
    padding: 24px 0;
    color: var(--el-text-color-secondary);
    text-align: center;
}
.fd-article-dialog-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}

/* 树名列：Element Plus 把「缩进 span + 展开按钮」作为 .cell 的首批 inline 子节点注入，
   而自定义渲染器 .fd-cat-name 是块级 flex，默认会另起一行导致标题不随层级右移。
   把 .cell 设为 flex 行，前缀与标题同排；标题 flex:1 占满剩余宽度并保留自身层级样式。 */
:deep(.el-table .fd-cat-tree-cell > .cell) {
    display: flex;
    align-items: center;
}
:deep(.el-table .fd-cat-tree-cell > .cell > .el-table__indent),
:deep(.el-table .fd-cat-tree-cell > .cell > .el-table__expand-icon),
:deep(.el-table .fd-cat-tree-cell > .cell > .el-table__placeholder) {
    flex: none;
}
:deep(.el-table .fd-cat-tree-cell > .cell > .fd-cat-name) {
    flex: 1 1 auto;
    min-width: 0;
}
</style>
