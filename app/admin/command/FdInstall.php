<?php
declare(strict_types=1);

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use app\admin\service\fd\CollectService;
use app\admin\service\fd\MenuService;
use app\admin\service\fd\SeedService;
use app\admin\service\fd\SeoCatalog;
use app\admin\service\fd\SiteCacheService;
use app\admin\service\fd\SyncService;
use app\admin\service\fd\TemplateCatalog;
use app\common\service\UnfiledSeoService;

/**
 * 一键安装内容站：导入参考站数据 + 安装后台菜单/权限节点 + 刷新前台缓存
 * 用法： php think fd:install [--reset] [--menu-only] [--seed-only]
 */
class FdInstall extends Command
{
    protected function configure(): void
    {
        $this->setName('fd:install')
            ->addOption('reset', 'r', Option::VALUE_NONE, '清空内容表后重新导入（不影响 BuildAdmin 基础表）')
            ->addOption('menu-only', null, Option::VALUE_NONE, '仅安装菜单与权限节点')
            ->addOption('seed-only', null, Option::VALUE_NONE, '仅导入演示数据')
            ->setDescription('安装福多多内容站（app\\front + app\\admin\\fd）');
    }

    protected function execute(Input $input, Output $output): int
    {
        $menuOnly = (bool)$input->getOption('menu-only');
        $seedOnly = (bool)$input->getOption('seed-only');
        $reset    = (bool)$input->getOption('reset');

        try {
            if (!$menuOnly) {
                $counts = SeedService::run($reset);
                $output->writeln('<info>[seed]</info> ' . json_encode($counts, JSON_UNESCAPED_UNICODE));
                // 按首页板块配置回填文章标记，避免首次安装后今日/推荐/热点 Tab 空白
                $flags = SyncService::syncHomeFlags();
                $output->writeln('<info>[sync]</info> 首页标记同步 ' . $flags . ' 条');
            }
            if (!$seedOnly) {
                $result = MenuService::install();
                $output->writeln('<info>[menu]</info> ' . json_encode($result, JSON_UNESCAPED_UNICODE));
                // 自动采集：幂等写入配置项 + 每个彩种一条采集源（表未建时安全返回 0）
                $collect = CollectService::installDefaults();
                $output->writeln('<info>[collect]</info> ' . json_encode($collect, JSON_UNESCAPED_UNICODE));
                // 模板管理 / SEO 管理的默认配置（幂等；表未建时安全跳过并给出提示）
                $tplN = TemplateCatalog::installDefaults();
                $seoN = SeoCatalog::installDefaults();
                $output->writeln('<info>[features]</info> 模板 ' . $tplN . ' 条 / SEO ' . $seoN . ' 条');
                // 无备案域名 SEO 适配数据（幂等）：搜索引擎、域名配置、演示 SEO 与提交记录
                $unfiled = UnfiledSeoService::seedDemo(true);
                $output->writeln('<info>[seo-unfiled]</info> 引擎 ' . $unfiled['engines']
                    . ' 条 / 配置 ' . $unfiled['settings'] . ' 项 / 演示 SEO ' . $unfiled['seo']
                    . ' 行 / 提交记录 ' . $unfiled['submit'] . ' 条');
                if (!\app\front\service\TemplateService::tableExists() || !\app\front\service\SeoService::tableExists()) {
                    $output->writeln('<comment>提示：未检测到 fd_template / fd_seo，请先执行 php think migrate:run 再运行本命令。</comment>');
                }
            }
            $output->writeln('<info>[cache]</info> 已清理 ' . SiteCacheService::flush() . ' 个模板编译文件');
            $output->writeln('<info>安装完成。</info>');
            return 0;
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            $output->writeln('<comment>' . $e->getTraceAsString() . '</comment>');
            return 1;
        }
    }
}
