/**
 * Commitlint 配置：约定式提交（Conventional Commits）
 *
 * 格式：<type>(<scope>): <subject>
 * 示例：feat(admin): 后台顶栏增加调试模式提示
 *       fix(api): 修复限流窗口计算错误
 */
export default {
    extends: ['@commitlint/config-conventional'],
    rules: {
        // 允许的提交类型
        'type-enum': [
            2,
            'always',
            ['feat', 'fix', 'docs', 'style', 'refactor', 'perf', 'test', 'build', 'ci', 'chore', 'revert']
        ],
        // scope 为可选，不限制具体取值（建议使用模块名，如 admin、api、common、extend、build）
        'scope-enum': [0],
        // 主题可使用中文，不强制大小写
        'subject-case': [0],
        'subject-full-stop': [0],
        // 标题不超过 100 个字符，正文/脚注不限制行长
        'header-max-length': [2, 'always', 100],
        'body-max-line-length': [0],
        'footer-max-line-length': [0]
    }
};
