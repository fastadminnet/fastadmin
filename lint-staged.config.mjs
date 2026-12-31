/**
 * lint-staged 配置：只对本次暂存的文件做增量检查与自动格式化。
 * 未安装对应工具（如 PHP-CS-Fixer）时自动跳过，不阻断提交。
 */
export default {
    '*.{js,mjs,cjs}': ['eslint --fix --no-warn-ignored', 'prettier --write'],
    '*.{css,less}': ['stylelint --fix --allow-empty-input', 'prettier --write'],
    '*.{json,md,yml,yaml}': ['prettier --write'],
    '*.php': 'bash scripts/php-fix-staged.sh'
};
