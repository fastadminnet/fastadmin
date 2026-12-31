# 开发规范与代码检查

本文档说明本仓库的代码风格、静态检查工具与 Git 提交规范。所有工具配置均已提交到仓库，统一遵循「**新增/修改的代码必须合规，存量代码逐步治理**」的原则。

> 适用范围：仓库根目录框架代码（`application/`、`extend/`、`tests/`、`patches/`、`public/assets/js/`、`public/assets/less/` 等）。
> **`addons/` 目录不纳入任何检查**，同时在 `vendor/`、`thinkphp/`、`node_modules/`、`runtime/` 与各类压缩/编译产物上自动忽略。

## 1. 配置清单

| 范围           | 配置文件                                                                                        | 说明                                                    |
| -------------- | ----------------------------------------------------------------------------------------------- | ------------------------------------------------------- |
| 编辑器基础格式 | `.editorconfig`                                                                                 | 统一 UTF-8、LF、4 空格缩进、文件末尾换行                |
| Git 文本属性   | `.gitattributes`                                                                                | 文本统一 LF，二进制文件不做行尾转换                     |
| PHP 代码规范   | `.php-cs-fixer.dist.php`、`phpcs.xml.dist`                                                      | PSR-12 + 项目约定（短数组、单引号、导入排序、行宽提示） |
| JS 代码规范    | `eslint.config.mjs`                                                                             | ESLint Flat Config，AMD/RequireJS + 浏览器/jQuery 环境  |
| CSS/LESS 规范  | `stylelint.config.mjs`                                                                          | Stylelint 标准规则 + `postcss-less` 解析 Less           |
| 统一格式化     | `.prettierrc.json`、`.prettierignore`                                                           | JS / CSS / Less / JSON / Markdown 等格式化约定          |
| Git 提交规范   | `commitlint.config.mjs`、`.gitmessage`                                                          | Conventional Commits 校验与提交信息模板                 |
| Git 钩子       | `.husky/pre-commit`、`.husky/commit-msg`、`lint-staged.config.mjs`、`scripts/php-fix-staged.sh` | 提交前对暂存文件增量检查与自动修复；校验提交信息        |

## 2. 环境准备

- Node.js >= 20（当前使用 npm，仓库已配置 `.npmrc` 镜像源）
- PHP >= 8.2（推荐 PHP 8.4，与运行环境一致）

```bash
# 安装前端/提交规范依赖（会自动通过 prepare 脚本初始化 Husky 钩子）
npm install

# 安装 PHP 规范工具（php-cs-fixer、phpcs 为 require-dev 依赖）
composer install

# 可选：启用提交信息模板（每个克隆仓库执行一次）
git config commit.template .gitmessage
```

> 若仅修改后端且未安装 Node 依赖，提交钩子会跳过前端检查并给出提示，不会阻断提交。

## 3. 常用命令

### 前端 / 通用

| 命令                   | 作用                                              |
| ---------------------- | ------------------------------------------------- |
| `npm run lint`         | 依次执行 `lint:js`、`lint:css`、`lint:format`     |
| `npm run lint:js`      | 检查 `public/assets/js` 下的一方 JS               |
| `npm run lint:css`     | 检查 `public/assets/less` 下的项目 Less           |
| `npm run lint:format`  | 校验配置文件与本文档格式                          |
| `npm run format`       | 使用 Prettier 格式化 JS、Less、配置文件与本文档   |
| `npm run format:check` | 全量检查 JS/Less 的 Prettier 格式（用于存量治理） |
| `npm run lint:staged`  | 仅对暂存区文件执行 lint-staged                    |
| `npm run lint:php`     | 调用 Composer 的 PHP 规范检查                     |

### PHP

| 命令                 | 作用                                            |
| -------------------- | ----------------------------------------------- |
| `composer cs:check`  | PHP-CS-Fixer 只检查不修改（`--dry-run --diff`） |
| `composer cs:fix`    | PHP-CS-Fixer 自动修复                           |
| `composer sniff`     | PHPCS 按 PSR-12 检查                            |
| `composer sniff:fix` | PHPCBF 自动修复 PHPCS 可修复项                  |
| `composer lint:php`  | 依次执行 `cs:check` + `sniff`                   |
| `composer test:php`  | 运行 PHPUnit 测试套件（`tests/fast/`）          |

单元测试使用 PHPUnit 11，配置文件为 `phpunit.xml.dist`。直接运行 `vendor/bin/phpunit` 会因缺少 `ROOT_PATH` 常量失败，请使用 `composer test:php` 或 `php scripts/phpunit.php`（支持 `--filter TestClassName` 等原生 PHPUnit 参数）。

## 4. PHP 编码规范

以 **PSR-12** 为基础，并结合项目约定：

- 文件编码 UTF-8、LF 换行，文件末尾保留一个换行；缩进 4 个空格，不使用 Tab。
- 纯 PHP 文件使用 `<?php` 开头，省略结尾 `?>`；命名空间与类声明之间保留空行。
- 数组统一使用短语法 `[]`；字符串优先单引号（需要变量插值等场景除外）。
- `use` 导入按字母排序并置于类注释之后、类声明之前；删除未使用的导入。
- 控制结构左大括号换行（PSR-12），方法/类左大括号另起一行；行宽建议不超过 120 字符（超出以 warning 提示，不强制阻断）。
- 新增独立类/方法建议补充 PHPDoc；不要在方法体内滥用 `mixed`，保持参数与返回类型清晰。
- 新增文件建议声明 `declare(strict_types=1);`（仅新代码推荐，存量文件不强制改造）。
- 遵循现有业务分层：`application/` 控制器/模型/逻辑、`extend/fast/` 基础类库、`tests/fast/` 测试；不要修改 `thinkphp/` 与 `vendor/`。

检查与修复：

```bash
composer cs:check      # 只检查
composer cs:fix        # 自动修复
composer sniff         # PSR-12 检查（含超长行 warning）
```

> 项目通过 `scripts/php-cs-fixer.php`、`scripts/phpcs.php`、`scripts/phpcbf.php` 包装脚本启动工具，Composer 命令已自动使用这些入口（提前补齐 ThinkPHP 常量，避免 CLI 工具直接加载项目 `vendor/autoload.php` 时报缺少 `ROOT_PATH`）。如需手动执行，请使用 `php scripts/php-cs-fixer.php fix --sequential` 或在配置好常量后调用 `vendor/bin` 下工具。

## 5. JavaScript 编码规范

- 沿用 FastAdmin 的 **AMD（RequireJS `define`）** 模块写法与浏览器全局环境，不引入打包器依赖。
- 缩进 4 空格、单引号、语句末尾分号、无尾随逗号、行宽 120。
- 允许保留历史 ES5 写法（`var`、`==` 等规则未强制），新代码建议使用 `const/let`，但需确认浏览器兼容性。
- 避免新增未声明全局变量；模块内依赖通过 AMD 参数或 `Fast`、`Config`、`Lang` 等既有全局获取。
- 压缩文件（`*.min.js`）、第三方库（`require.js`、`echarts`、`html5shiv` 等）不检查；修改源码后按构建流程执行 `grunt` 重新生成压缩产物。
- ESLint 中 `no-undef`、`no-unused-vars`、`no-redeclare` 等存量问题以 warning 形式展示，**新增代码应保持零警告**。

```bash
npm run lint:js
npx eslint public/assets/js/fast.js --fix
```

## 6. CSS / Less 编码规范

- 样式源码位于 `public/assets/less/`，`public/assets/css/` 为编译产物，**不要直接修改 CSS 产物**；改完 Less 后使用项目构建流程重新编译（参见 `Gruntfile.js` 与 `package.json` 的 `build` 脚本）。
- 缩进 4 空格；属性声明以分号结尾；选择器与属性书写遵循 Stylelint 标准规则。
- Less 文件使用 `postcss-less` 解析，因此关闭了与 Less 变量、函数、混入、嵌套等语法冲突的 CSS 规则。
- 忽略第三方目录（`bootstrap/`、`bootstrap-less/`、`lesshat.less` 等）。
- 存量样式问题（伪元素单冒号、`0px`、空块等）以 warning 展示，提交时 `stylelint --fix` 会自动修复可修复项。

```bash
npm run lint:css
npx stylelint "public/assets/less/**/*.less" --fix
```

## 7. Git 提交规范

采用 **Conventional Commits** 约定式提交：

```text
<type>(<scope>): <subject>

<body>

<footer>
```

- `type` 必填，取值如下：

| type       | 含义                             |
| ---------- | -------------------------------- |
| `feat`     | 新功能                           |
| `fix`      | 修复缺陷                         |
| `docs`     | 文档变更                         |
| `style`    | 代码格式调整（不影响逻辑）       |
| `refactor` | 重构（既非新增功能也非修复缺陷） |
| `perf`     | 性能优化                         |
| `test`     | 测试相关                         |
| `build`    | 构建、依赖、打包配置变更         |
| `ci`       | 持续集成配置变更                 |
| `chore`    | 其他杂项（不影响源码与测试）     |
| `revert`   | 回滚提交                         |

- `scope` 可选，建议填写模块名，如 `admin`、`api`、`common`、`extend`、`public`、`build` 等。
- `subject` 中英文均可，不超过 100 字符，结尾不加句号；建议使用动词开头、清晰描述变更。
- 破坏性变更在 `type` 后加 `!`（如 `feat(api)!: 调整分页参数`），并在 footer 写明 `BREAKING CHANGE: ...`。
- 提交信息模板可通过 `git config commit.template .gitmessage` 启用。
- 使用 VS Code CodeBuddy 插件的「AI COMMIT」按钮时，请在**用户设置**中配置 `"codingcopilot.commitMessageStyle": "ConventionalCommits"`（该设置作用域为 application，仓库内的 `.vscode/settings.json` 不会生效）。插件目前仅开放语言与风格选项，不提供自定义按钮提示词。若插件仍生成纯标题（如 `优化PHP8.x兼容`），请补充 `type:` 前缀后再提交。

示例：

```text
feat(admin): 后台顶栏增加调试模式提示
fix(api): 修复限流窗口计算错误
docs: 补充项目代码规范与提交说明
refactor(common): 拆分登录限流逻辑
```

### 提交钩子行为

- **pre-commit**：执行 `lint-staged`，仅处理本次暂存文件：
  - `*.{js,mjs,cjs}`：`eslint --fix` + `prettier --write`
  - `*.{css,less}`：`stylelint --fix` + `prettier --write`
  - `*.{json,md,yml,yaml}`：`prettier --write`
  - `*.php`：在已安装 `vendor/bin/php-cs-fixer` 时执行自动修复，未安装则跳过并提示
- **commit-msg**：执行 `commitlint` 校验提交信息格式，不合规的提交会被拒绝。

紧急情况下可临时跳过钩子（不推荐）：

```bash
git commit --no-verify -m "chore: 紧急发布"
# 或
HUSKY=0 git commit -m "chore: 紧急发布"
```

## 8. 存量治理建议

仓库历史代码较多，全量检查目前会报告部分存量问题：

- `npm run lint` 已通过（JS/CSS 仅有 warning 提示），可作为日常增量检查入口。
- PHP 全量检查（`composer lint:php`）当前会报告存量文件的可修复格式问题与 PSR-12 告警，可先执行 `composer cs:fix` 或按模块分批修复，再逐步清零。
- `npm run format` 与 `composer cs:fix` 会大范围改动既有文件，首次执行前请确认 diff 范围，建议按模块分批提交。
- 修改历史文件时，提交钩子会自动格式化该文件；如产生无关格式 diff，可先单独提交一次 `style: 格式化 <模块>` 再提交业务改动，保持业务提交干净。
- 新增文件应在首次提交时达到零 warning / 零 error。
