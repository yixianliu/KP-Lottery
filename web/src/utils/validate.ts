import type { RuleType } from 'async-validator'
import type { FormItemRule } from 'element-plus'
import { i18n } from '../lang'

/**
 * 安全的翻译取值。
 *
 * 语言包由异步的 loadLang() 合并，本模块却可能在语言包就绪之前被求值（模块顶层常量、
 * 校验函数被提前调用等）。因此所有翻译都必须在使用时解析，并对 i18n 尚未就绪的情况降级为 key，
 * 避免访问 `undefined.global`。
 */
function t(key: string, named?: anyObj): string {
    const composer = i18n?.global
    if (!composer || typeof composer.t !== 'function') return key
    return (named ? composer.t(key, named) : composer.t(key)) as string
}

/**
 * 手机号码验证
 */
export function validatorMobile(rule: any, mobile: string | number, callback: Function) {
    // 允许空值，若需必填请添加多验证规则
    if (!mobile) {
        return callback()
    }
    if (!/^(1[3-9])\d{9}$/.test(mobile.toString())) {
        return callback(new Error(t('validate.Please enter the correct mobile number')))
    }
    return callback()
}

/**
 * 身份证号验证
 */
export function validatorIdNumber(rule: any, idNumber: string | number, callback: Function) {
    if (!idNumber) {
        return callback()
    }
    if (!/(^\d{15}$)|(^\d{18}$)|(^\d{17}(\d|X|x)$)/.test(idNumber.toString())) {
        return callback(new Error(t('validate.Please enter the correct ID number')))
    }
    return callback()
}

/**
 * 账户名验证
 */
export function validatorAccount(rule: any, val: string, callback: Function) {
    if (!val) {
        return callback()
    }
    if (!/^[a-zA-Z][a-zA-Z0-9_]{2,15}$/.test(val)) {
        return callback(new Error(t('validate.Please enter the correct account')))
    }
    return callback()
}

/**
 * 密码验证
 */
export function regularPassword(val: string) {
    return /^(?!.*[&<>"'\n\r]).{6,32}$/.test(val)
}
export function validatorPassword(rule: any, val: string, callback: Function) {
    if (!val) {
        return callback()
    }
    if (!regularPassword(val)) {
        return callback(new Error(t('validate.Please enter the correct password')))
    }
    return callback()
}

/**
 * 变量名验证
 */
export function regularVarName(val: string) {
    return /^([^\x00-\xff]|[a-zA-Z_$])([^\x00-\xff]|[a-zA-Z0-9_$])*$/.test(val)
}
export function validatorVarName(rule: any, val: string, callback: Function) {
    if (!val) {
        return callback()
    }
    if (!regularVarName(val)) {
        return callback(new Error(t('validate.Please enter the correct name')))
    }
    return callback()
}

export function validatorEditorRequired(rule: any, val: string, callback: Function) {
    if (!val || val == '<p><br></p>') {
        return callback(new Error(t('validate.Content cannot be empty')))
    }
    return callback()
}

/**
 * 支持的表单验证规则
 *
 * 使用 getter 延迟翻译：本常量原先在模块求值时就调用 i18n.global.t()，此时语言包往往尚未
 * 由 loadLang() 合并完成，既可能抛 `undefined.global`，也会把未翻译的 key 固化下来。
 * getter 保持 `validatorType.xxx` / `for...in` 的既有调用契约不变，翻译在真正读取时才解析。
 */
export const validatorType = {
    get required() {
        return t('validate.required')
    },
    get mobile() {
        return t('utils.mobile')
    },
    get idNumber() {
        return t('utils.Id number')
    },
    get account() {
        return t('utils.account')
    },
    get password() {
        return t('utils.password')
    },
    get varName() {
        return t('utils.variable name')
    },
    get editorRequired() {
        return t('validate.editor required')
    },
    url: 'URL',
    get email() {
        return t('utils.email')
    },
    get date() {
        return t('utils.date')
    },
    get number() {
        return t('validate.number') // 数字（包括浮点和整数）
    },
    get integer() {
        return t('validate.integer') // 整数（不包括浮点数）
    },
    get float() {
        return t('validate.float') // 浮点数（不包括整数）
    },
}

export interface buildValidatorParams {
    // 规则名:required=必填,mobile=手机号,idNumber=身份证号,account=账户,password=密码,varName=变量名,editorRequired=富文本必填,number、integer、float、date、url、email
    name:
        | 'required'
        | 'mobile'
        | 'idNumber'
        | 'account'
        | 'password'
        | 'varName'
        | 'editorRequired'
        | 'number'
        | 'integer'
        | 'float'
        | 'date'
        | 'url'
        | 'email'
    // 自定义验证错误消息
    message?: string
    // 验证项的标题，这些验证方式不支持:mobile、account、password、varName、editorRequired
    title?: string
    // 验证触发方式
    trigger?: 'change' | 'blur'
}

/**
 * 构建表单验证规则
 * @param {buildValidatorParams} paramsObj 参数对象
 */
export function buildValidatorData({ name, message, title, trigger = 'blur' }: buildValidatorParams): FormItemRule {
    // 必填
    if (name == 'required') {
        return {
            required: true,
            message: message ? message : t('Please input field', { field: title }),
            trigger: trigger,
        }
    }

    // 常见类型
    const validatorType = ['number', 'integer', 'float', 'date', 'url', 'email']
    if (validatorType.includes(name)) {
        return {
            type: name as RuleType,
            message: message ? message : t('Please enter the correct field', { field: title }),
            trigger: trigger,
        }
    }

    // 自定义验证方法
    const validatorCustomFun: anyObj = {
        mobile: validatorMobile,
        idNumber: validatorIdNumber,
        account: validatorAccount,
        password: validatorPassword,
        varName: validatorVarName,
        editorRequired: validatorEditorRequired,
    }
    if (validatorCustomFun[name]) {
        return {
            required: name == 'editorRequired' ? true : false,
            validator: validatorCustomFun[name],
            trigger: trigger,
            message: message,
        }
    }
    return {}
}
