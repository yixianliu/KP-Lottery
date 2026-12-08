<?php
declare(strict_types=1);

namespace app\admin\command;

use app\admin\service\fd\MenuService;
use app\admin\service\fd\SeoCatalog;
use app\admin\service\fd\SiteCacheService;
use app\common\service\UnfiledSeoService;
use think\console\Command;
use think\console\Input;
use think\console\Output;

/**
 * 无备案域名 SEO 数据初始化（幂等，可反复执行）
 * 用法： php think fd:seo-init
 *
 * 完成：全局 SEO 默认行 + 搜索引擎 6 条 + SEO 配置 4 项 + 场景/单页演示数据 + 提交记录演示数据
 * 已存在的业务数据一律跳过，不会覆盖管理员手工配置。
 */
class FdSeoInit extends Command
{
    protected function configure(): void
    {
        $this->setName('fd:seo-init')->setDescription('初始化无备案域名 SEO 配置与演示数据（幂等）');
    }

    protected function execute(Input $input, Output $output): int
    {
        $output->writeln('==== 无备案域名 SEO 初始化 ====');

        $global = SeoCatalog::installDefaults();
        $stat   = UnfiledSeoService::seedDemo(true);

        // 菜单与权限节点：新增的 seo 动作、seoengine / seosubmit 两个菜单
        MenuService::install();

        SiteCacheService::flush();

        $output->writeln(sprintf(
            '  全局配置新增:%d  搜索引擎新增:%d  SEO配置新增:%d  演示SEO行:%d  提交记录:%d',
            $global, $stat['engines'], $stat['settings'], $stat['seo'], $stat['submit']
        ));
        $output->writeln('  域名:' . (UnfiledSeoService::domain() ?: '（未配置，请在后台「SEO 管理 → 无备案域名」填写）'));
        $output->writeln('  备案模式:' . UnfiledSeoService::FILING_MODES[UnfiledSeoService::filingMode()]);
        $output->writeln('  缺失权限节点:' . (MenuService::missingNodes() ? implode(',', MenuService::missingNodes()) : '无'));
        $output->writeln('==== 完成 ====');
        return 0;
    }
}
