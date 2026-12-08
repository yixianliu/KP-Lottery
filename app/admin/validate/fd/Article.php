<?php
declare(strict_types=1);

namespace app\admin\validate\fd;

use think\Validate;

/**
 * fd_article 验证器
 * 错误文案面向运营人员，字段命名与前端 entities.ts 的分组表单一致。
 */
class Article extends Validate
{
    protected $failException = true;

    protected $rule = [
        'lottery_id' => 'require|integer|gt:0',
        'category_id' => 'require|integer|gt:0',
        'url' => 'max:255|unique:fd_article',
        'title' => 'require|max:255',
        'short_title' => 'max:255',
        'keywords' => 'max:255',
        'description' => 'max:500',
        'author' => 'max:60',
        'source' => 'max:100',
        'image' => 'max:255',
        'summary' => 'max:2000',
        'content' => 'max:65535',
        'content_format' => 'in:markdown,html',
        'badge' => 'max:50',
        'tags' => 'max:255',
        'origin_id' => 'max:60',
        'views' => 'integer|egt:0',
        'digg' => 'integer|egt:0',
        'hot_rank' => 'integer|egt:0',
        'home_today' => 'in:0,1',
        'home_recommend' => 'in:0,1',
        'home_hot' => 'in:0,1',
        'home_lottery' => 'in:0,1',
        'is_top' => 'in:0,1',
        'is_recommend' => 'in:0,1',
        'is_hot' => 'in:0,1',
        'status' => 'in:0,1',
        'publish_time' => 'dateFormat:Y-m-d H:i:s',
    ];

    protected $message = [
        'lottery_id.require'  => '请选择所属彩种',
        'lottery_id.gt'       => '请选择所属彩种',
        'category_id.require' => '请选择所属栏目',
        'category_id.gt'      => '请选择所属栏目',
        'url.max'             => '伪静态地址不能超过 255 个字符（留空由系统自动生成）',
        'url.unique'          => '该伪静态地址已被占用，修改栏目代码后系统会自动重建',
        'title.require'       => '请填写文章标题',
        'title.max'           => '文章标题不能超过 255 个字符',
        'short_title.max'     => '短标题不能超过 255 个字符',
        'keywords.max'        => '关键词不能超过 255 个字符',
        'description.max'     => 'SEO 描述不能超过 500 个字符',
        'summary.max'         => '摘要不能超过 2000 个字符',
        'content.max'         => '正文不能超过 65535 个字符，请精简或拆分内容',
        'content_format.in'   => '正文格式只能是 Markdown 或历史 HTML',
        'publish_time.dateFormat' => '发布时间格式应为 YYYY-MM-DD HH:mm:ss',
    ];

    protected $field = [
        'lottery_id' => '所属彩种',
        'category_id' => '所属栏目',
        'url' => '伪静态地址',
        'title' => '标题',
        'content' => '正文',
        'content_format' => '正文格式',
        'status' => '状态',
        'publish_time' => '发布时间',
        'home_today' => '今日更新',
        'home_recommend' => '推荐阅读',
        'home_hot' => '本月热点',
        'home_lottery' => '彩种板块',
    ];

    protected $scene = [
        'add'  => ['lottery_id', 'category_id', 'url', 'title', 'short_title', 'keywords', 'description', 'author', 'source', 'image', 'summary', 'content', 'content_format', 'badge', 'tags', 'origin_id', 'views', 'digg', 'hot_rank', 'home_today', 'home_recommend', 'home_hot', 'home_lottery', 'is_top', 'is_recommend', 'is_hot', 'status', 'publish_time'],
        'edit' => ['lottery_id', 'category_id', 'url', 'title', 'short_title', 'keywords', 'description', 'author', 'source', 'image', 'summary', 'content', 'content_format', 'badge', 'tags', 'origin_id', 'views', 'digg', 'hot_rank', 'home_today', 'home_recommend', 'home_hot', 'home_lottery', 'is_top', 'is_recommend', 'is_hot', 'status', 'publish_time'],
    ];
}
