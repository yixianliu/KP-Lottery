<?php
declare(strict_types=1);

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\Output;
use app\admin\service\fd\MenuService;

/** 卸载内容站后台菜单与权限节点（业务表与前台模板保留） */
class FdUninstall extends Command
{
    protected function configure(): void
    {
        $this->setName('fd:uninstall')->setDescription('卸载福多多内容站后台菜单与权限节点');
    }

    protected function execute(Input $input, Output $output): int
    {
        try {
            MenuService::uninstall();
            $output->writeln('<info>菜单与权限节点已卸载。</info>');
            return 0;
        } catch (\Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return 1;
        }
    }
}
