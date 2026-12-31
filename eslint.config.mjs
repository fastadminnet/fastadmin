import js from '@eslint/js';
import globals from 'globals';
import prettier from 'eslint-config-prettier';

/**
 * ESLint 配置（Flat Config）
 *
 * 检查范围：public/assets/js 下的一方源码（忽略第三方库与压缩产物）
 * 约定：AMD/RequireJS + 浏览器环境 + jQuery 全局，保留历史 ES5 写法，不强制 no-var/eqeqeq。
 */
export default [
    {
        ignores: [
            'public/assets/libs/**',
            'public/assets/addons/**',
            'public/uploads/**',
            'public/assets/js/**/*.min.js',
            'public/assets/js/require.js',
            'public/assets/js/require.min.js',
            'public/assets/js/echarts.min.js',
            'public/assets/js/echarts-theme.js',
            'public/assets/js/html5shiv.js',
            'public/assets/js/respond.min.js',
            'public/assets/js/jquery.drag.min.js',
            'public/assets/js/jquery.drop.min.js',
            'public/assets/js/dropzone.js',
            'public/assets/js/autocomplete.js',
            'public/assets/js/tagsinput.js',
            'public/assets/js/adminlte.js'
        ]
    },
    js.configs.recommended,
    {
        files: ['public/assets/js/**/*.js'],
        languageOptions: {
            ecmaVersion: 2020,
            sourceType: 'script',
            globals: {
                ...globals.browser,
                ...globals.jquery,
                // RequireJS / AMD
                define: 'readonly',
                require: 'readonly',
                requirejs: 'readonly',
                // FastAdmin 运行时全局对象与常用第三方库
                $: 'readonly',
                jQuery: 'readonly',
                Fast: 'readonly',
                Backend: 'readonly',
                Frontend: 'readonly',
                Config: 'readonly',
                Lang: 'readonly',
                __: 'readonly',
                Toastr: 'readonly',
                Layer: 'readonly',
                layer: 'readonly',
                Form: 'readonly',
                FormEvents: 'readonly',
                Table: 'readonly',
                TableEvents: 'readonly',
                TableExport: 'readonly',
                Upload: 'readonly',
                UploadEvents: 'readonly',
                Dropzone: 'readonly',
                Sortable: 'readonly',
                SelectPage: 'readonly',
                cxSelect: 'readonly',
                Template: 'readonly',
                moment: 'readonly',
                NiceValidator: 'readonly',
                Controller: 'readonly',
                bootstrap: 'readonly'
            }
        },
        rules: {
            // 兼容历史代码：潜在问题级规则降级为 warning 提示，新代码应尽量清零
            'no-undef': 'warn',
            'no-unused-vars': [
                'warn',
                {
                    args: 'none',
                    caughtErrors: 'none',
                    varsIgnorePattern: '^_'
                }
            ],
            'no-redeclare': 'warn',
            'no-dupe-args': 'warn',
            'no-unreachable': 'warn',
            'no-useless-assignment': 'warn',
            'no-self-assign': 'warn',
            'no-constant-binary-expression': 'warn',
            'valid-typeof': 'warn',
            // AMD 模块工厂普遍使用 function ($, undefined, ...) 写法，属预期行为
            'no-shadow-restricted-names': 'off',
            'no-prototype-builtins': 'off',
            'no-empty': ['warn', { allowEmptyCatch: true }],
            'no-cond-assign': ['warn', 'except-parens'],
            'no-constant-condition': ['warn', { checkLoops: false }],
            'no-control-regex': 'off',
            'no-useless-escape': 'warn',
            'no-console': 'off',
            'no-var': 'off',
            eqeqeq: 'off',
            'no-case-declarations': 'off'
        }
    },
    {
        files: ['*.config.{js,mjs,cjs}', 'scripts/**/*.{js,mjs,cjs}'],
        languageOptions: {
            ecmaVersion: 'latest',
            sourceType: 'module',
            globals: {
                ...globals.node
            }
        }
    },
    prettier
];
