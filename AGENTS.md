# AGENTS.md

> 面向在本仓库工作的 AI 编码助手与开发者。本文件基于 FastAdmin 源码（`2.0.x-dev`）与官方文档 <https://doc.fastadmin.net/docs> 提炼，是对 `CONTRIBUTING.md` 的落地补充；代码风格、检查工具与提交规范以 `CONTRIBUTING.md` 和仓库锁定配置为准。

## 1. 项目概览与硬约束

- **技术栈**：FastAdmin 2.0（ThinkPHP 5.0 分支 `dev-develop as 5.0.29`）+ AdminLTE/Bootstrap 3 + jQuery + RequireJS（AMD）+ Less；MySQL（默认库 `fastadmin`、表前缀 `fa_`、`utf8mb4`）；默认缓存与会话驱动为 Redis。
- **PHP 版本**：运行时要求 `>= 8.2`（`composer.json`）；仓库 PHP 规范工具锁定依赖要求 **PHP >= 8.4**，执行 `composer cs:*` / `composer sniff*` 需使用 PHP 8.4（否则包装脚本直接退出）。
- **前端环境**：Node.js >= 20，使用 npm；前端依赖由 `package.json` 管理（已弃用 bower）。
- **核心原则**：**新增/修改的代码必须合规，存量代码逐步治理**。只做与任务相关的最小改动，不要顺手全量格式化历史文件；如自动格式化产生无关 diff，单独提交 `style:` 变更。
- **只读区域**：`thinkphp/`、`vendor/`、`public/assets/libs/`、`runtime/`（生成物）、`public/assets/css/`（Less 编译产物）、`*.min.js` / `*.min.css`、`application/admin/command/Install/install.lock`。不要直接修改这些目录/文件。
- **受版本忽略区域**：`.gitignore` 忽略 `/addons/*`（本机多为本地插件或软链）、`.env`、`/runtime/*`、`/public/uploads/*` 等。`addons/` 同时**不纳入任何 lint 检查**；除非任务明确指向某插件，否则不要改动。
- **依赖补丁机制**：不要直接改 `vendor/` 来修兼容问题。项目通过 `composer.json` 的 `scripts.post-autoload-dump` 自动执行 `patches/patch-php82.php` 与 `patches/patch-easywechat.php`（均为幂等补丁）。新增补丁须保持幂等并挂到该钩子，部署时同步 `patches/` 目录。
- **版本号唯一来源**：`application/version.php` 中的 `FA_VERSION`，由 `application/extra/fastadmin.php` 加载；升级只改该常量，不要在其他地方硬编码版本号。

## 2. 目录结构与职责

| 路径                         | 职责与注意事项                                                                                                                                                                                                      |
| ---------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `application/admin/`         | 后台模块。`config.php` 关闭了伪静态后缀并设置 `default_filter = xss_clean`；后台入口 `public/admin.php` 绑定 `admin` 模块并关闭路由，按 `/控制器/方法` 分段解析。                                                   |
| `application/index/`         | 前台与会员中心模块，遵循 TP5 标准 MVC；前台控制器继承 `Frontend`。                                                                                                                                                  |
| `application/api/`           | API 模块，默认路由匹配；控制器继承 `Api`；异常由 `library/ExceptionHandle` 输出统一 JSON。                                                                                                                          |
| `application/common/`        | 公共模块（禁止直接访问）：`controller/{Backend,Frontend,Api}.php` 基类、`library/` 业务库（Auth、Token、Upload、XssFilter、RateLimiter、LoginThrottle 等）、`model/` 公共模型、`behavior/` 公共行为、`exception/`。 |
| `application/extra/`         | 独立配置组：`fastadmin.php`（框架业务配置，`config('fastadmin.xxx')`）、`site.php`、`upload.php`、`addons.php`（插件路由/绑定域名/优先级）、`xssfilter.php`、`queue.php`。                                          |
| `application/admin/command/` | 命令行命令：`Crud`、`Menu`、`Api`、`Min`、`Addon`、`Install`，以及 `Crud/stubs/` 生成模板。                                                                                                                         |
| `application/admin/library/` | 后台 `Auth`、`traits/Backend.php`（`index/add/edit/del/multi/recyclebin/destroy/restore/import/selectpage` 的通用实现）。                                                                                           |
| `extend/fast/`               | 框架扩展工具类：`Auth`、`Date`、`Form`、`Http`、`Pinyin`、`Random`、`Rsa`、`Tree`、`Version`；改动应补充 `tests/fast/` 单测。                                                                                       |
| `public/`                    | Web 根目录：入口 `index.php`、`admin.php`、`install.php`、`router.php`；静态资源位于 `public/assets/{js,css,less,img,fonts,libs,addons}`。                                                                          |
| `public/assets/js/backend/`  | 后台控制器同名 JS（AMD 模块），与 `application/admin/controller/` 一一对应。                                                                                                                                        |
| `public/assets/js/frontend/` | 前台控制器同名 JS。                                                                                                                                                                                                 |
| `public/assets/less/`        | 样式源码；`public/assets/css/` 为编译产物，禁止直接改 CSS。                                                                                                                                                         |
| `addons/`                    | 应用插件目录（本地忽略/软链）。插件结构见第 6 节。                                                                                                                                                                  |
| `patches/`                   | vendor 兼容补丁脚本（自动执行）。                                                                                                                                                                                   |
| `scripts/`                   | PHP 规范与测试包装脚本：`php-cs-fixer.php`、`phpcs.php`、`phpcbf.php`、`phpunit.php`、`bootstrap-constants.php`、`php-fix-staged.sh`。                                                                              |
| `tests/fast/`                | PHPUnit 测试目录：根配置 `phpunit.xml.dist`，引导 `bootstrap.php`，基类与测试桩在 `support/`，各测试类为 `namespace tests` 下的 `*Test.php`。                                                                       |

### 2.1 标准功能模块目录结构

一个标准 CRUD 功能模块（以控制器 `Foo` 为例，对应官方文档「架构 · 功能模块」与「前端 · 标准模块」）由以下文件成组构成，新增或修改时必须保持整套一一对应：

```text
application
├── admin                                          # 模块目录（index 模块同理）
│   ├── controller
│   │   └── Foo.php                                # 控制器：namespace app\admin\controller;
│   ├── model
│   │   └── Foo.php                                # 模型：namespace app\admin\model;
│   ├── validate
│   │   └── Foo.php                                # 验证器：namespace app\admin\validate;
│   ├── view
│   │   └── foo                                    # 控制器名转小写蛇形
│   │       ├── index.html                         # 列表视图（index 方法）
│   │       ├── add.html                           # 添加视图（add 方法）
│   │       ├── edit.html                          # 编辑视图（edit 方法）
│   │       └── recyclebin.html                    # 回收站视图（recyclebin 方法，软删除时）
│   └── lang
│       ├── zh-cn.php                              # 当前模块全局语言包
│       └── zh-cn
│           └── foo.php                            # 功能语言包（按控制器按需加载）
└── public/assets/js/backend
    └── foo.js                                     # 与控制器同名的 AMD 模块
```

命名与对应规则：

- **控制器 → 模型/验证器**：三者类名保持一致（StudlyCase，如 `AskQuestion.php`）。验证器类由模型类推导（`str_replace('\model\', '\validate\', get_class($model))`），因此 `app\admin\model\Foo` 对应 `app\admin\validate\Foo`；二级目录同样镜像（`app\admin\model\member\Teacher` ↔ `app\admin\validate\member\Teacher`）。
- **控制器 → 视图目录**：控制器类名经 `Loader::parseName($name, 0)` 转为全小写蛇形作为视图目录：`Foo.php` → `view/foo/`，`AskQuestion.php` → `view/ask_question/`；控制器在子目录时保留同级目录且全小写：`controller/member/Teacher.php` → `view/member/teacher/`。视图文件名与控制器 public 方法名一致（标准 `index/add/edit/recyclebin`，自定义方法如 `detail.html`）。
- **控制器 → JS**：`public/assets/js/backend/<controllerBaseName>.js`，转换规则同上：`controller/AskQuestion.php` → `js/backend/ask_question.js`；`controller/member/Teacher.php` → `js/backend/member/teacher.js`。前台模块对应 `public/assets/js/frontend/...`。JS 模块内 `Controller.<action>` 与控制器方法一一对应（`index`/`add`/`edit`/自定义方法），通过 `define(['jquery', 'bootstrap', 'backend', 'table', 'form'], function ($, undefined, Backend, Table, Form) { ... return Controller; })` 定义；后台布局启用时按 `Config.jsname` 自动加载，写法见 5.5。
- **控制器 → 语言包**：模块全局语言包为 `application/<module>/lang/zh-cn.php`（当前默认语言见 `application/config.php` 的 `default_lang`，支持语言见 `allow_lang_list`）；控制器语言包为 `application/<module>/lang/zh-cn/<controllerBaseName>.php`（子目录控制器同样保留层级，如 `controller/auth/Adminlog.php` → `lang/zh-cn/auth/adminlog.php`），基类 `loadlang()` 按当前语言与当前控制器自动加载。语言目录名使用 `zh-cn`、`zh-tw`、`en`、`ja`、`ko` 等现有约定，不要自造。
- **子目录控制器**：目录、命名空间、模型/验证器/视图/JS/语言包必须全部匹配同一层级（`application/admin/controller/member/Teacher.php` → `namespace app\admin\controller\member;`），不要只挪控制器路径。
- **公共视图与布局**：`application/admin/view/common/{meta,script,header,menu,control}.html` 与 `application/admin/view/layout/default.html` 为后台共享模板；前台对应 `application/index/view/common/`、`application/index/view/layout/default.html`。业务模块视图不要改动公共模板，需要页面级配置时通过 `assignconfig()` 注入。

其他模块的目录约定：

- `application/index/`：前台/会员中心模块，结构同 admin（`controller/`、`view/`、`lang/`、`public/assets/js/frontend/`）；默认不建独立 `model/`、`validate/` 目录，需要时可按同样规则新增，跨模块复用模型放 `application/common/model/`。
- `application/api/`：API 模块只有 `controller/`、`library/`（如 `ExceptionHandle`）、`lang/`，可选 `validate/`，**没有 `view/` 和对应 JS**；控制器继承 `Api`，统一 JSON 输出见 5.2。
- `application/common/`：公共基类 `controller/{Backend,Frontend,Api}.php`、公共模型 `model/`、业务库 `library/`、行为 `behavior/`、异常 `exception/`；不要在这里放具体业务控制器。

新增/变更标准模块时：

1. 优先用 `php think crud -t <表> -u 1` 生成上述整套文件及菜单权限，再按需改造；手动新建时必须同步补齐控制器、模型、验证器、视图、JS、语言包与菜单规则（`php think menu -c <controller>`）。
2. 控制器每个 public 方法需写注释（`@icon`、`@remark` 等）供 `php think menu` 生成权限；修改视图、语言包、JS 后清理缓存（`php think clear`），涉及压缩产物时重新执行 `php think min` / `npm run build`。
3. 若控制器 `$layout = false` 或视图关闭布局，将失去 JS 自动加载与 `Config` 注入，需要自行引入对应 JS/样式。

## 3. 常用命令

```bash
# 初始化
composer install                 # 安装 PHP 依赖并自动重打 patches
npm install                      # 安装前端/提交规范依赖并初始化 Husky
git config commit.template .gitmessage

# 代码检查与测试
npm run lint                     # lint:js + lint:css + lint:format
npm run lint:js                  # ESLint：public/assets/js 一方源码
npm run lint:css                 # Stylelint：public/assets/less
npm run format                   # Prettier：JS/Less/配置文件/CONTRIBUTING.md
composer lint:php                # cs:check + sniff（需 PHP >= 8.4）
composer cs:fix                  # PHP-CS-Fixer 自动修复（内部带 --sequential）
composer sniff:fix               # PHPCBF 自动修复
composer test:php                # 运行 PHPUnit 全量测试（经 scripts/phpunit.php 包装入口）
php scripts/phpunit.php --filter FormTest  # 仅运行匹配类名/方法名的测试（支持原生 PHPUnit 参数）

# 构建与缓存
npm run build                    # grunt：拷贝 libs、打包前后台 JS/CSS（含 .min 产物）
php think min -m all -r all      # 或使用命令压缩打包 JS/CSS
php think clear                  # 清理缓存（后台右上角"清除缓存"等价）

# 本地调试
# .env 中设置 [app] debug = true（生产环境必须关闭 app_debug）
php -S 127.0.0.1:8899 -t public public/router.php   # PHP 内置服务器示例
```

> PHP 规范工具必须通过 `scripts/php-cs-fixer.php`、`scripts/phpcs.php` 等包装入口运行（Composer 脚本已封装），因为包装脚本会补齐 `ROOT_PATH` 等 ThinkPHP 常量并强制 `--sequential`。不要在项目根目录直接执行 `vendor/bin/php-cs-fixer` / `vendor/bin/phpcs`（会因缺少常量 fatal）。

### 3.1 常用 `php think` 命令

```bash
php think crud -t test -u 1                         # 根据 fa_test 生成 CRUD 并生成菜单
php think crud -t test -c mydir/test                # 控制器生成到二级目录
php think crud -t test -d 1                         # 删除该表 CRUD 产物
php think crud -t test -m testmodel -r category -k category_id -p id
php think menu -c test                              # 生成控制器权限菜单规则
php think menu -c all-controller                    # 生成所有控制器菜单（先备份数据库）
php think menu -c test -d 1                         # 删除控制器菜单
php think api --force=true                          # 生成 API 文档（输出到 runtime/docs/doc_*.html）
php think min -m all -r all                         # 打包前后台 JS/CSS
php think addon -a demo -c create|enable|disable|install|uninstall|upgrade|refresh|package|move [--force=1] [--local=/path/pkg.zip]
php think install                                   # 命令行安装/重装
```

## 4. 编码与提交规范

### 4.1 PHP

- 以 **PSR-12** 为基础，额外约定：UTF-8/LF、4 空格缩进、文件末尾保留一个换行；纯 PHP 文件省略结尾 `?>`；命名空间与类声明间空一行。
- 数组用短语法 `[]`；字符串优先单引号（需插值等场景除外）；`use` 导入按字母排序并置于类注释后、类声明前，删除未使用导入。
- 类/方法左大括号另起一行；控制结构左大括号换行；行宽建议不超过 120 字符（超出仅 warning）。
- 新增独立类/方法补充 PHPDoc，参数与返回类型清晰，不在方法体内滥用 `mixed`；**新增文件建议声明 `declare(strict_types=1);`**（仅新代码，存量不强制改造）。
- 注意 PHP 8.2+ 兼容：默认值为 `null` 的带类型参数需显式 `?Type`；向内部函数传参前做好类型归一化（如 `(string)$val`），避免 null/数组触发弃用告警（TP5 错误处理会把告警转异常）。
- 遵循现有分层：`application/` 控制器/模型/逻辑、`extend/fast/` 基础类库、`tests/fast/` 测试；不要跨层堆积业务逻辑或修改 `thinkphp/`、`vendor/`。

### 4.2 JavaScript

- 沿用 **AMD（RequireJS `define`）** 写法与浏览器全局环境（`Fast`、`Backend`、`Config`、`Lang`、`$`、`Table`、`Form` 等），不引入打包器依赖。
- 4 空格、单引号、语句末尾分号、无尾随逗号、行宽 120。允许历史 ES5（`var`、`==`），新代码建议 `const/let` 并确认兼容性。
- 不新增未声明全局变量；新增代码应保持 ESLint **零 warning**（存量 `no-undef`、`no-unused-vars` 等已降级为 warning）。
- `*.min.js`、`require.js`、`echarts`、`html5shiv`、第三方库等忽略检查；修改一方源码后使用 `npm run build` 或 `php think min` 重新生成压缩产物。

### 4.3 CSS / Less

- 修改 `public/assets/less/` 源码，**不要直接改 `public/assets/css/`**；改完通过 `npm run build` / `php think min` 重新编译。
- 4 空格缩进；属性声明以分号结尾；遵循 Stylelint 标准规则；`bootstrap/`、`bootstrap-less/`、`lesshat.less` 等第三方 Less 被忽略。
- 存量样式问题（空块、`0px`、伪元素单冒号等）为 warning；提交时 `stylelint --fix` 自动修复可修项。新增样式保持零 warning。

### 4.4 Git 提交与钩子

- 采用 **Conventional Commits**：`<type>(<scope>): <subject>`，`type` 为 `feat/fix/docs/style/refactor/perf/test/build/ci/chore/revert`，`scope` 可选（建议 `admin`、`api`、`common`、`extend`、`public`、`build` 等），`subject` 中英文均可且不超过 100 字符，破坏性变更加 `!` 并在 footer 写 `BREAKING CHANGE:`。
- **pre-commit**：`lint-staged` 仅处理暂存文件（JS：`eslint --fix` + `prettier --write`；CSS/Less：`stylelint --fix` + `prettier --write`；JSON/MD/YAML：Prettier；PHP：`scripts/php-fix-staged.sh` 自动修复，未安装工具则跳过）。
- **commit-msg**：`commitlint` 校验格式。紧急情况才可跳过钩子（`--no-verify` 或 `HUSKY=0`），并需说明原因。

## 5. 后端开发规范

### 5.1 控制器

- 后台控制器必须继承 `\app\common\controller\Backend`；前台继承 `Frontend`；API 继承 `Api`。父类通过 trait 引入标准 CRUD 方法，需要定制时把 `application/admin/library/traits/Backend.php` 中对应方法复制到当前控制器再改。
- `_initialize()` 必须调用 `parent::_initialize()`；若需动态设置 `$noNeedLogin` / `$noNeedRight`，必须在调用父类 `_initialize()` **之前**赋值，否则不生效。
- 权限属性：
  - `protected $noNeedLogin = [];` 无需登录（同时无需鉴权）。
  - `protected $noNeedRight = [];` 需登录但无需鉴权，支持 `'*'` 表示全部方法。
- 控制器与每个 public 方法建议写注释，支持 `@icon`、`@remark`、`@internal`，供 `php think menu`/`php think api` 使用；`protected`/`private` 方法自动忽略。控制器放在子目录时，命名空间必须匹配目录（如 `application/admin/controller/member/Teacher.php` → `namespace app\admin\controller\member;`）。
- 后台常用属性：`$model`、`$layout`、`$searchFields`、`$relationSearch`、`$dataLimit`、`$dataLimitField`、`$dataLimitFieldAutoFill`、`$modelValidate`、`$modelSceneValidate`、`$multiFields`、`$selectpageFields`、`$excludeFields`、`$dragsortFields`、`$importHeadType`。优先通过属性配置而非重写通用逻辑。
- 常用基类方法：`buildparams()` 生成查询条件/排序；`getDataLimitAdminIds()` 获取数据限制范围；`selectpage()` 通用下拉搜索；`assignconfig($key, $value)` 向 JS 注入 `Config.*`；`loadlang($name)` 加载语言包。
- **数据限制**：启用 `$dataLimit = 'auth' | 'personal'` 前，确保对应表存在 `admin_id`（`int`，可自定义 `$dataLimitField`）；列表、编辑、删除、批量操作应遵循基类的数据范围过滤，避免越权。
- **模型验证**：开启 `$modelValidate = true` 后，验证器自动映射到 `application/admin/validate/` 下同名类；开启 `$modelSceneValidate = true` 时 `add/edit` 使用 `add`/`edit` 场景。
- **关联查询**：控制器设 `$relationSearch = true`，在对应模型定义 `belongsTo(...)->setEagerlyType(0)`，JS 中可用 `relation.field`。
- 视图默认注入 `$site`、`$config`、`$auth`、`$admin`；JS 中用 `Config.site.*`、`Config.modulename`、`Config.controllername`、`Config.actionname` 等访问。自定义布局或关闭布局（`$this->view->engine->layout(false)`）会失去 JS 按需加载与 `Config` 注入，谨慎使用。
- 后台表单提交默认使用 `row[field]` 结构；`add/edit` 中的 POST 请求需校验 Token：`$this->token()`，表单模板加 `{:token()}`。
- 请求过滤：`Api` / `Frontend` 基类默认过滤 `trim,strip_tags,htmlspecialchars`；`Backend` 默认为 `xss_clean`。不要依赖默认过滤处理富文本/JSON，按需显式设置过滤器；如需原始请求数据，用 `$this->request->post('name', 'default', null)` 获取后必须在服务端做严格校验与安全输出。

### 5.2 API 规范

- 控制器继承 `app\common\controller\Api`；默认所有方法需要登录与鉴权，按需配置 `$noNeedLogin`、`$noNeedRight`。
- 登录令牌读取顺序：Header `HTTP_TOKEN`（`token`）→ 请求参数 `token` → Cookie `token`；未登录返回 HTTP 401，无权限返回 403。
- **统一返回格式**：`success($msg = '', $data = null, $code = 1)` 与 `error($msg = '', $data = null, $code = 0)` 最终输出 `['code' => .., 'msg' => .., 'time' => .., 'data' => ..]`。成功 `code=1`，失败 `code=0`；HTTP 状态码默认根据 code 推导，也可通过 `$header['statuscode']` 覆盖。不要自行 `return json(...)` 破坏格式（除非确为特殊接口）。
- API 基类默认开启限流（配置 `fastadmin.api_rate_limit*`，超限返回 429 及 `Retry-After`、`X-RateLimit-*` 头）；涉及登录的接口复用 `LoginThrottle`、`Sms`/`Ems` 校验与 `Auth`，不要重复造轮子。
- 生产环境异常由 `application/api/library/ExceptionHandle` 统一转为 JSON；调试信息不要在接口中直接输出。
- 方法注释使用 API 文档注解：控制器级 `@ApiSector`、`@ApiRoute`、`@ApiWeigh`、`@ApiInternal`；方法级 `@ApiTitle`、`@ApiSummary`、`@ApiMethod`、`@ApiRoute`、`@ApiParams`、`@ApiHeaders`、`@ApiReturn`、`@ApiReturnParams`、`@ApiReturnHeaders`、`@ApiInternal`。改完接口后执行 `php think api --force=true` 更新文档。
- 会员与前台/API 共用 `app\common\library\Auth` 与 Token 体系，但 Web 与 API 登录态互不影响；监听 `user_login_successed`、`user_register_successed`、`user_delete_successed`、`user_logout_successed` 等钩子扩展业务。

### 5.3 数据库与表设计

- 建表必须有**表注释和字段注释**，有且仅有一个主键（CRUD 不支持复合主键）。引擎 InnoDB、字符集 `utf8mb4`。
- 遵循 FastAdmin 字段约定，`php think crud` 才能自动生成正确组件：
  - `weigh`（int）：排序/拖拽排序。
  - `createtime` / `updatetime`（bigint 或 datetime）：时间戳，模型 `$autoWriteTimestamp` 自动维护。
  - `deletetime`（bigint 或 datetime）：软删除；**默认值必须为 `NULL`**，否则新数据会直接进入回收站。模型使用 `think\model\concern\SoftDelete`。
  - `status`（enum/varchar）：列表筛选与 TAB 选项卡；字段注释可写 `状态:0=隐藏,1=正常,2=推荐` 自动生成枚举语言包。
  - 关联字段：`user_id`/`user_ids`、`admin_id`/`admin_ids`、`category_id`/`category_ids` 生成 SelectPage/分类下拉；`*_id`/`*_ids` 自动识别关联并生成自动完成控件。
  - 后缀规则：`*image/*images`、`*file/*files`、`*avatar/*avatars`、`*content`（富文本）、`*time`（日期时间）、`*list`（enum 下拉）、`*data`（enum 单选 / set 复选）、`*json`（键值组件）、`*switch`（开关，默认 `1` 开、`0` 关）、`*range`（时间区间）、`*tag/*tags`（标签输入）。以 `list`/`data` 结尾需搭配 enum/set 类型。
- 新增/变更表结构后，重建 CRUD 会覆盖已有改动；否则需手动同步控制器、模型、视图、JS 和语言包。CRUD 默认会保护系统核心表（`admin`、`admin_log`、`auth_group`、`auth_group_access`、`auth_rule`、`attachment`、`config`、`category`、`ems`、`sms`、`user`、`user_group`、`user_rule`、`user_score_log`、`user_token`），不要对这些表执行 CRUD。
- 多数据库支持：CRUD 使用 `--db=<key>`，需先在数据库配置中定义对应连接。
- 查询优先使用模型/查询构造器，禁止将用户输入直接拼接进 SQL；确需原生 SQL 时必须使用参数绑定。

### 5.4 多语言

- 任意位置使用 `__('语言标识')`：PHP/JS 直接调用，模板中用 `{:__('标识')}`；未定义的标识原样输出。`__` 支持多参数占位（`__('Hello %s', $name)`），第三个参数 `$lang` 仅在第二个参数传数组时生效。
- 框架按控制器自动加载：`application/<module>/lang/zh-cn.php`（全局）+ `application/<module>/lang/zh-cn/<controller>.php`（按控制器，大小写不敏感，按需加载）；CRUD 会生成对应语言包。
- JS 中语言包由后台 `ajax/lang` 接口注入全局 `__`。
- 语言包键名通常就是英文源文本，保持与界面/提示一致；新增界面文案优先使用 `__()` 包装，不要硬编码中文（既有逻辑常量除外）。

### 5.5 视图与后台前端

- 标准功能模块的目录与文件对应关系见 2.1 节；控制器方法、视图、JS、验证器、语言包任一处改动都应同步检查其余部分。
- **控制器方法 ↔ 视图 ↔ JS 方法一一对应**：需要页面的每个 public 方法（`index`/`add`/`edit`/自定义 `detail` 等）都对应同名视图 `view/<controller>/<action>.html` 与 JS 中同名方法 `Controller.<action>`；新增、重命名或删除方法时必须同步增删视图和 JS 方法（纯接口方法如 `del`/`multi`/`selectpage` 可无视图）。JS 中 `Controller.api.bindevent` 统一绑定表单事件（`Form.api.bindevent($("form[role=form]"))`）。
- **视图内不写业务脚本**：视图文件只负责 HTML 结构与模板渲染，尽量不要在视图内编写 `<script>` 或内联事件（`onclick`/`onchange` 等）；事件绑定、DOM 操作、接口请求等脚本必须放到该控制器对应的 JS 文件中（后台 `public/assets/js/backend/<controller>.js`、前台 `public/assets/js/frontend/<controller>.js`）。唯一例外是 **Art-Template 模板**（`<script id="xxx" type="text/html">...</script>`，用于表格列/弹窗等内容渲染），可保留在视图内。需要把后端数据传给 JS 时，在控制器中用 `$this->assignconfig($key, $value)` 注入并由 JS 读取 `Config.<key>`，不要用 `<script>var xx = ...</script>` 传值；`view/user/group/add.html` 等存量写法属于历史遗留，新代码不要照抄。
- 后台列表 JS 标准结构：`Table.api.init({extend: {index_url, add_url, edit_url, del_url, multi_url, dragsort_url, table}})` → `table.bootstrapTable({... columns ...})` → `Table.api.bindevent(table)`；列字段/格式化使用 `Table.api.formatter.*`、`Table.api.events.*`，按钮与 `operate` 列遵循 CRUD 生成模式。
- 模板中表单使用 `row[field]`、`{:token()}`、`data-rule` 校验属性、`Form`/`build_*` 辅助方法、`{:__('...')}` 语言调用和 `{$auth->check('controller/action')}` 控制按钮显隐。
- **输出转义**：模板输出用户可控数据必须转义，如 `{$value|htmlentities}`；不要直接输出 `{$Think.get.*}`、`{$_GET[...]}`。表格默认 `escape: true`，若非必要不要关闭；富文本渲染需配合白名单过滤（`xss_clean` / `XssFilter`）。
- 后台新增交互尽量复用现有 `Fast.api`、`Backend.api`、`Table.api`、`Form.api`、`Upload.api`、`Layer`、`Toastr`，不要引入新框架或重复造轮子。
- 修改 `application/admin/view/` 模板不会经过 Prettier（`.prettierignore` 已排除）。

## 6. 插件（addons）规范

> 本仓库 `addons/` 被 `.gitignore` 忽略且不参与 lint；仅在任务明确要求时修改某插件，并自行验证。

- 插件目录 `addons/<name>/` 的标准结构：`<Name>.php`（插件核心类：安装/卸载/启用/禁用/菜单/行为方法，文件名首字母大写）、`info.ini`（必备，`name/title/intro/author/website/version/state`）、`config.php`（必备，配置项数组）、`config.html`（可选）、`install.sql`（可选，表名用 `__PREFIX__<name>_` 前缀）、`controller/`、`model/`、`view/`、`lang/`、`assets/`、`public/`、`application/`、`bootstrap.js`。
- `application/` 与 `public/` 会在安装/启用时覆盖到根目录对应位置；`assets/` 会复制到 `public/assets/addons/<name>/`；视图/静态资源中可用 `__ADDON__` 指向插件资源目录。
- 插件行为方法使用**驼峰命名**（如事件 `upload_after` → 方法 `uploadAfter`），支持 `upload_after`、`login_init`、`wipecache_after`、`admin_nologin`、`admin_nopermission`、`upload_config_init`、`config_init` 等 FastAdmin 行为及全部 TP5 行为。
- 插件配置使用 `get_addon_config('<name>')` 读取；配置类型遵循 `string/text/number/datetime/array/select/selects/image/images/file/files/checkbox/radio/bool` 及 `rule/msg/tip/ok/visible/group` 等字段约定。
- 插件静态资源修改后，需要同步到 `public/assets/addons/<name>/`（可执行 `php think addon -a <name> -c enable -f 1` 或 disable + enable），再清理后台缓存；插件启用/禁用/卸载等操作后如不生效，先刷新插件缓存并清除站点缓存。
- 涉及数据库的插件表名必须以 `__PREFIX__<name>_` 开头；`install.sql` 中只放 SQL，表前缀用 `__PREFIX__` 占位。
- 涉及插件包签名、下载域名、卸载调试限制等安全配置位于 `application/extra/fastadmin.php`（`addon_sign_*`、`addon_download_hosts`、`addon_uninstall_require_debug` 等），不要随意放宽或关闭。

## 7. 安全红线

- **SQL 注入**：禁止字符串拼接 SQL；使用 ORM/查询构造器或参数绑定。输入可使用 TP5 修饰符（`/s`、`/d`、`/b`、`/a`、`/f`）和 `xss_clean` 过滤。
- **XSS**：输入过滤 + 输出编码并重；模板输出用户数据加 `|htmlentities`，富文本内容使用 `xss_clean` / `XssFilter`，不要信任前端提交。
- **CSRF**：后台/前台表单包含 `{:token()}`，POST 操作调用 `$this->token()` 或等价验证；登出等敏感操作校验同源 Referer。
- **文件上传/URL**：使用项目 `Upload` 库与 `application/extra/upload.php` 白名单（`mimetype`、`maxsize`）；不要随意把 `php/phtml/phar` 等后缀加入白名单；URL 输出前使用 `url_clean` / `check_url_allowed` / `file_url_clean`，防止 `javascript:`、协议相对 URL、越权路径等。
- **权限与数据隔离**：后台控制器未列入 `$noNeedLogin`/`$noNeedRight` 的方法默认需要登录和鉴权；开启 `$dataLimit` 时所有查询、编辑、删除、批量、导出都必须带上数据范围校验，避免越权。
- **配置与敏感信息**：数据库/调试配置放 `.env`（不入库）；生产环境必须 `app_debug = false`；后台入口文件名应随机化，不要使用 `admin.php`；不要在前端泄露 Token、密钥、内部路径或异常堆栈。
- **认证与限流**：复用 `Auth`、`Token`、`LoginThrottle`、`RateLimiter`、`check_ip_allowed()` 等既有安全组件；不要在业务中绕开限流或登录失败锁定。

## 8. 测试与交付检查

- `tests/fast/` 使用 PHPUnit 11 测试：测试类位于 `namespace tests`，继承 `tests\support\TestCase`（`tests/fast/support/TestCase.php`），测试方法以 `test` 开头并加 `#[TestDox('原用例中文描述')]`；断言使用 `PHPUnit\Framework\Assert`（如 `Assert::assertSame/assertTrue/assertStringContainsString`），异常断言可用返回 `Throwable` 且可单测内多次调用的 `TestCase::assertThrows()`，跳过用 `Assert::markTestSkipped()`；需要数据库时用 `fast_test_db_available()` 判断。
- 新增测试文件必须在 `phpunit.xml.dist` 的 `<testsuite name="FastAdmin">` 中通过 `<file>` 注册；API 套件放在列表末尾，避免 `loadlang` 加载的 API 语言包覆盖其他套件的英文提示断言。类级清理在 `setUpBeforeClass()` 中通过 `self::registerCleanup()` 注册（由基类 `tearDownAfterClass()` 倒序执行）。API 测试类设置 `protected bool $isolateCache = true;` 即可由基类自动隔离限流缓存桶。
- 运行测试统一用 `composer test:php` 或 `php scripts/phpunit.php`（包装脚本会先加载 `scripts/bootstrap-constants.php` 补齐 `ROOT_PATH` 等常量）；不要直接执行 `vendor/bin/phpunit`。`tests/fast/bootstrap.php` 兼容两种加载场景：PHPUnit 下 Composer autoload 已就绪时按 `base.php` 补齐常量与命名空间初始化，子进程 fixture 直接 `require` 且无 `think\Loader` 时回退原生 `thinkphp/base.php`。改动 `extend/fast/` 工具类时同步补/跑对应测试。
- **提交前检查清单**：
  1. 仅改动任务相关文件，无无关格式化 diff。
  2. `npm run lint`（改动前端/配置时）与 `composer lint:php`（改动 PHP 时，使用 PHP 8.4；至少对新文件保持零 error/warning）。
  3. `composer test:php` 通过。
  4. 改表/改 CRUD：重新核对控制器、模型、验证器、视图、JS、语言包、菜单权限是否齐全；生产前执行 `npm run build` 更新压缩产物。
  5. 改 API：补齐注解并执行 `php think api --force=true` 更新文档。
  6. 改插件/配置/菜单后清理缓存（后台清除缓存或 `php think clear`）。
  7. 提交信息符合 Conventional Commits；不绕过钩子（除非紧急并说明）。

## 9. 官方参考文档

- 文档首页：<https://doc.fastadmin.net/docs>
- 架构：<https://doc.fastadmin.net/doc/construct.html>
- 控制器：<https://doc.fastadmin.net/doc/controller.html>
- 数据库：<https://doc.fastadmin.net/doc/database.html>
- 前端：<https://doc.fastadmin.net/doc/frontend.html>
- 多语言：<https://doc.fastadmin.net/doc/language.html>
- 一键生成 CRUD：<https://doc.fastadmin.net/doc/crud.html>
- 命令行：<https://doc.fastadmin.net/doc/command.html>
- 插件目录结构：<https://doc.fastadmin.net/doc/173.html>
- 行为事件：<https://doc.fastadmin.net/doc/174.html>
- 代码安全：<https://doc.fastadmin.net/doc/170.html>
- 贡献代码：<https://doc.fastadmin.net/doc/2482.html>
