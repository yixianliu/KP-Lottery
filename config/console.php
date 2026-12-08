<?php
// +----------------------------------------------------------------------
// | 控制台配置
// +----------------------------------------------------------------------
return [
    // 指令定义
    'commands' => [
        'fd:install'   => \app\admin\command\FdInstall::class,
        'fd:uninstall' => \app\admin\command\FdUninstall::class,
        'fd:collect'   => \app\admin\command\FdCollect::class,
        'fd:test'      => \app\admin\command\FdTest::class,
        'fd:seo-init'  => \app\admin\command\FdSeoInit::class,
        'fd:collect-upgrade-test' => \app\admin\command\FdCollectUpgradeTest::class,
        'fd:qxc-snapshot'  => \app\admin\command\FdQxcSnapshot::class,
    ],
];
