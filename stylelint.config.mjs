/**
 * Stylelint 配置
 *
 * 检查范围：public/assets/less 下的项目自研样式（忽略 Bootstrap/LessHat 等第三方 Less、
 * 以及 public/assets/css 编译产物）。Less 文件使用 postcss-less 解析。
 *
 * 说明：仓库存在历史样式，部分与 Less 语法或旧版写法相关的规则关闭或降级为 warning，
 * 保证 `npm run lint:css` 可作为增量治理工具使用；提交时 lint-staged 会对暂存 Less 自动 --fix。
 */
export default {
    extends: ['stylelint-config-standard'],
    ignoreFiles: [
        'public/assets/libs/**',
        'public/assets/addons/**',
        'public/uploads/**',
        'public/assets/css/**',
        'public/assets/less/bootstrap/**',
        'public/assets/less/bootstrap-less/**',
        'public/assets/less/lesshat.less'
    ],
    overrides: [
        {
            files: ['**/*.less'],
            customSyntax: 'postcss-less',
            rules: {
                // Less 变量/内置函数/混入/媒体查询变量等语法不是标准 CSS，交由 Less 编译器校验
                'value-no-invalid': null,
                'media-query-no-invalid': null,
                'at-rule-prelude-no-invalid': null,
                'declaration-property-value-no-unknown': null,
                'function-no-unknown': null,
                'at-rule-no-unknown': null,
                'no-invalid-double-slash-comments': null,
                // 历史样式保留了 -webkit- 等厂商前缀，交由构建工具处理
                'property-no-vendor-prefix': null,
                'selector-no-vendor-prefix': null,
                'value-no-vendor-prefix': null,
                'at-rule-no-vendor-prefix': null,
                // Less 嵌套语法下存在误报，且历史 keyframes 采用驼峰命名
                'selector-no-unmatchable': null,
                'keyframes-name-pattern': null
            }
        }
    ],
    rules: {
        // 兼容 FastAdmin 既有命名与写法，避免历史样式大面积报错
        'selector-class-pattern': null,
        'custom-property-pattern': null,
        'no-descending-specificity': null,
        'no-duplicate-selectors': null,
        'declaration-block-no-redundant-longhand-properties': null,
        'declaration-block-no-duplicate-properties': null,
        'font-family-no-missing-generic-family-keyword': null,
        'value-keyword-case': null,
        'number-max-precision': null,
        'shorthand-property-no-redundant-values': null,
        'import-notation': null,
        'color-function-notation': null,
        'color-function-alias-notation': null,
        'alpha-value-notation': null,
        'hue-degree-notation': null,
        'color-hex-length': null,
        'media-feature-range-notation': null,
        'selector-not-notation': null,
        'rule-empty-line-before': null,
        'at-rule-empty-line-before': null,
        'comment-empty-line-before': null,
        'comment-whitespace-inside': null,
        'custom-property-empty-line-before': null,
        'declaration-empty-line-before': null,
        'no-invalid-position-at-import-rule': null,
        'no-empty-source': null,
        // 历史代码存量问题：降级为 warning，可见但不阻断；新代码请保持零 warning
        'block-no-empty': [true, { severity: 'warning' }],
        'declaration-block-no-shorthand-property-overrides': [true, { severity: 'warning' }],
        'declaration-block-no-duplicate-custom-properties': [true, { severity: 'warning' }],
        'property-no-deprecated': [true, { severity: 'warning' }],
        'selector-pseudo-element-colon-notation': ['double', { severity: 'warning' }],
        'length-zero-no-unit': [true, { ignore: ['custom-properties'], severity: 'warning' }],
        'selector-attribute-quotes': ['always', { severity: 'warning' }],
        'font-family-name-quotes': ['always-where-recommended', { severity: 'warning' }],
        'function-url-quotes': ['always', { severity: 'warning' }]
    }
};
