import { adminBaseRoutePath } from '/@/router/static/adminBase'

/*
 * 语言包按需加载映射表
 * 使用固定字符串 ${lang} 指代当前语言
 * key 为页面 path，value 为语言包文件相对路径，访问时，按需自动加载映射表的语言包，同时加载 path 对应的语言包（若存在）
 */
export default {
    '/': ['./frontend/${lang}/index.ts'],
    [adminBaseRoutePath + '/moduleStore']: ['./backend/${lang}/module.ts'],
    [adminBaseRoutePath + '/user/rule']: ['./backend/${lang}/auth/rule.ts'],
    [adminBaseRoutePath + '/user/scoreLog']: ['./backend/${lang}/user/moneyLog.ts'],
    [adminBaseRoutePath + '/crud/crud']: ['./backend/${lang}/crud/log.ts', './backend/${lang}/crud/state.ts'],
    [adminBaseRoutePath + '/fd/ad']: ['./backend/${lang}/fd/ad.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/link']: ['./backend/${lang}/fd/link.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/article']: ['./backend/${lang}/fd/article.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/block']: ['./backend/${lang}/fd/block.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/category']: ['./backend/${lang}/fd/category.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/tag']: ['./backend/${lang}/fd/tag.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/lottery']: ['./backend/${lang}/fd/lottery.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/member']: ['./backend/${lang}/fd/member.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/expert']: ['./backend/${lang}/fd/expert.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/draw']: ['./backend/${lang}/fd/draw.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/trend']: ['./backend/${lang}/fd/trend.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/tool']: ['./backend/${lang}/fd/tool.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/searchlog']: ['./backend/${lang}/fd/searchlog.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/setting']: ['./backend/${lang}/fd/setting.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/template']: ['./backend/${lang}/fd/template.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/seo']: ['./backend/${lang}/fd/seo.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/seoengine']: ['./backend/${lang}/fd/seoengine.ts', './backend/${lang}/fd/shell.ts'],
    [adminBaseRoutePath + '/fd/seosubmit']: ['./backend/${lang}/fd/seosubmit.ts', './backend/${lang}/fd/shell.ts'],
}
