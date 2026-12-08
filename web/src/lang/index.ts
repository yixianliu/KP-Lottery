import { isEmpty, uniq } from 'lodash-es'
import type { App } from 'vue'
import type { Composer, I18n } from 'vue-i18n'
import { createI18n } from 'vue-i18n'
import { handleMsglist } from './merge'
import { useConfig } from '/@/stores/config'

/*
 * 默认只引入 element-plus 的中英文语言包
 * 其他语言包请自行在此 import,并添加到 assignLocale 内
 * 动态 import 只支持相对路径，所以无法按需 import element-plus 的语言包
 * 但i18n的 messages 内是按需载入的
 */
import elementEnLocale from 'element-plus/es/locale/lang/en'
import elementZhcnLocale from 'element-plus/es/locale/lang/zh-cn'

/**
 * i18n 实例必须在「模块求值时」就存在，不能等异步的 loadLang() 执行完才创建。
 *
 * 背景：utils/validate.ts 的 validatorType、views/backend/crud/index.ts 的 fieldItem 等模块
 * 会在模块顶层访问 i18n.global；而 loadLang() 内有 await（按需加载语言包），只要这些模块
 * 先于 loadLang() 完成求值，i18n 就还是 undefined，从而抛出
 * `TypeError: Cannot read properties of undefined (reading 'global')`。
 *
 * 这里先创建一个空语言包实例，loadLang() 只把真实语言包与 locale 合并进去，
 * 不要重新 createI18n（否则早期求值的模块会持有另一个实例，翻译永远为空）。
 */
const i18nInstance = createI18n({
    locale: 'zh-cn',
    legacy: false, // 组合式api
    globalInjection: true, // 挂载$t,$d等到全局
    fallbackLocale: 'zh-cn',
    messages: {},
})

export const i18n = i18nInstance as unknown as { global: Composer }

// 准备要合并的语言包
const assignLocale: anyObj = {
    'zh-cn': [elementZhcnLocale],
    en: [elementEnLocale],
}

export async function loadLang(app: App) {
    const config = useConfig()
    const locale = config.lang.defaultLang

    // 加载框架全局语言包
    const lang = await import(`./globs-${locale}.ts`)
    const message = lang.default ?? {}

    // 按需加载语言包文件的句柄
    if (locale == 'zh-cn') {
        window.loadLangHandle = {
            ...import.meta.glob('./backend/zh-cn/**/*.ts'),
            ...import.meta.glob('./frontend/zh-cn/**/*.ts'),
            ...import.meta.glob('./backend/zh-cn.ts'),
            ...import.meta.glob('./frontend/zh-cn.ts'),
        }
    } else {
        window.loadLangHandle = {
            ...import.meta.glob('./backend/en/**/*.ts'),
            ...import.meta.glob('./frontend/en/**/*.ts'),
            ...import.meta.glob('./backend/en.ts'),
            ...import.meta.glob('./frontend/en.ts'),
        }
    }

    /*
     * 加载页面语言包 import.meta.glob 的路径不能使用变量 import() 在 Vite 中目录名不能使用变量(编译后,文件名可以)
     */
    if (locale == 'zh-cn') {
        assignLocale[locale].push(getLangFileMessage(import.meta.glob('./common/zh-cn/**/*.ts', { eager: true }), locale))
    } else if (locale == 'en') {
        assignLocale[locale].push(getLangFileMessage(import.meta.glob('./common/en/**/*.ts', { eager: true }), locale))
    }

    const messages = {
        [locale]: {
            ...message,
        },
    }

    // 合并语言包(含element-puls、页面语言包)
    Object.assign(messages[locale], ...assignLocale[locale])

    // 写入模块求值时已创建的实例，而不是重建实例
    i18n.global.setLocaleMessage(locale, messages[locale])
    i18n.global.locale.value = locale
    i18n.global.fallbackLocale.value = config.lang.fallbackLang

    app.use(i18nInstance as unknown as I18n)
    return i18n
}

function getLangFileMessage(mList: any, locale: string) {
    let msg: anyObj = {}
    locale = '/' + locale
    for (const path in mList) {
        if (mList[path].default) {
            //  获取文件名
            const pathName = path.slice(path.lastIndexOf(locale) + (locale.length + 1), path.lastIndexOf('.'))
            if (pathName.indexOf('/') > 0) {
                msg = handleMsglist(msg, mList[path].default, pathName)
            } else {
                msg[pathName] = mList[path].default
            }
        }
    }
    return msg
}

export function mergeMessage(message: anyObj, pathName = '') {
    if (isEmpty(message)) return
    if (!pathName) {
        return i18n.global.mergeLocaleMessage(i18n.global.locale.value, message)
    }
    let msg: anyObj = {}
    if (pathName.indexOf('/') > 0) {
        msg = handleMsglist(msg, message, pathName)
    } else {
        msg[pathName] = message
    }
    i18n.global.mergeLocaleMessage(i18n.global.locale.value, msg)
}

// 已加载的语言包文件路径，避免重复 import 与合并
const loadedLangPaths = new Set<string>()

/**
 * 按需加载并合并路由对应的语言包文件
 * @param rawPaths 语言包文件相对路径，支持 ${lang} 占位符
 * @param prefix 当前语言的前缀（如 ./backend/zh-cn），用于剥离出文件命名空间
 * @param lang 当前语言
 */
export async function loadAndMergeMessages(rawPaths: string[], prefix: string, lang: string) {
    const paths = uniq(rawPaths).map((path) => path.replaceAll('${lang}', lang))
    await Promise.all(
        paths.map(async (path) => {
            if (loadedLangPaths.has(path)) return
            const loader = window.loadLangHandle[path] as undefined | (() => Promise<{ default: anyObj }>)
            if (!loader) return
            loadedLangPaths.add(path)
            try {
                const res = await loader()
                const pathName = path.slice(path.lastIndexOf(prefix) + (prefix.length + 1), path.lastIndexOf('.'))
                mergeMessage(res.default, pathName)
            } catch (e) {
                // 加载失败时移除记录以允许下次重试，且不阻断路由跳转
                loadedLangPaths.delete(path)
                console.error(`[i18n] 语言包加载失败: ${path}`, e)
            }
        })
    )
}

export function editDefaultLang(lang: string): void {
    const config = useConfig()
    config.setLang(lang)

    /*
     * 语言包是按需加载的,比如默认语言为中文,则只在app实例内加载了中文语言包,所以切换语言需要进行 reload
     */
    location.reload()
}

export { handleMsglist, mergeMsg } from './merge'
