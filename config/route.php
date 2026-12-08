<?php
// +----------------------------------------------------------------------
// | 路由设置
// +----------------------------------------------------------------------

return [
    // pathinfo分隔符
    'pathinfo_depr'         => '/',
    // URL伪静态后缀。福彩前台(fd)经 front.php 入口（http->name('front')）绑定，
    // 其 URL 形态为字面量 /3d.html（1:1 复刻 3d345.com）。若此处强制为 'html'，会导致
    // 「无后缀路由」(如 /lotteries) 与「.html 出现在通配规则中」的路由(如 /{彩种}.html => :lottery.html)
    // 无法命中（后缀从 URL 剥离却未从通配规则剥离）。置为 false 后 .html 作为路径字面量参与匹配，
    // 所有含/不含 .html 的路由均可正确解析；admin / api 应用本就用无后缀 URL，不受影响。
    'url_html_suffix'       => false,
    // URL普通方式参数 用于自动生成
    'url_common_param'      => true,
    // 是否开启路由延迟解析
    'url_lazy_route'        => false,
    // 是否强制使用路由
    'url_route_must'        => false,
    // 合并路由规则
    'route_rule_merge'      => false,
    // 路由是否完全匹配
    'route_complete_match'  => false,
    // 访问控制器层名称
    'controller_layer'      => 'controller',
    // 空控制器名
    'empty_controller'      => 'Error',
    // 是否使用控制器后缀
    'controller_suffix'     => false,
    // 默认的路由变量规则
    'default_route_pattern' => '[\w\.]+',
    // 是否开启请求缓存 true自动缓存 支持设置请求缓存规则
    'request_cache_key'     => false,
    // 请求缓存有效期
    'request_cache_expire'  => null,
    // 全局请求缓存排除规则
    'request_cache_except'  => [],
    // 默认控制器名
    'default_controller'    => 'Index',
    // 默认操作名
    'default_action'        => 'index',
    // 操作方法后缀
    'action_suffix'         => '',
    // 默认JSONP格式返回的处理方法
    'default_jsonp_handler' => 'jsonpReturn',
    // 默认JSONP处理方法
    'var_jsonp_handler'     => 'callback',
];
