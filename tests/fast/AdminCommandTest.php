<?php

declare(strict_types=1);

namespace tests;

use app\admin\command\Addon;
use app\admin\command\Crud;
use app\admin\command\Install;
use app\admin\command\Menu;
use app\admin\command\Min;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use ReflectionProperty;
use tests\support\TestCase;
use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\Exception;

/**
 * 后台 Crud、Menu、Min、Install、Addon 命令缺陷修复测试套件
 */
final class AdminCommandTest extends TestCase
{
    private static function runCommand(Command $command, array $tokens): string
    {
        $input = new Input($tokens);
        $input->setInteractive(false);
        $output = new Output('buffer');
        $command->run($input, $output);
        return $output->fetch();
    }

    private static function callProtected(object $object, string $method, array $args = []): mixed
    {
        $ref = new ReflectionMethod($object, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs($object, $args);
    }

    private static function validInstallArgs(): array
    {
        return [
            '127.0.0.1',
            '3306',
            'fastadmin_demo',
            'root',
            'DbPass#123',
            'fa_',
            'admin_user',
            'StrongPass#99',
            'admin@example.com',
            'Demo Site',
        ];
    }

    #[TestDox('Crud 拦截表名特殊字符、单引号注入与系统表大小写绕过')]
    public function test001CrudTableInputAndSystemTableProtection(): void
    {
        foreach (['user\' OR 1=1 --', 'user%', 'user-name', '../user'] as $badTable) {
            self::assertThrows(
                fn () => self::runCommand(new Crud(), ['-t', $badTable]),
                Exception::class,
                'table name is invalid'
            );
        }
        $prefix = (string)config('database.prefix');
        foreach (['user', strtoupper($prefix) . 'USER', $prefix . 'auth_rule', 'Admin'] as $systemTable) {
            self::assertThrows(
                fn () => self::runCommand(new Crud(), ['-t', $systemTable]),
                Exception::class,
                "system table can't be crud"
            );
        }
    }

    #[TestDox('Crud 关联表名、关联模式与关联键前置校验')]
    public function test002CrudRelationInputValidation(): void
    {
        self::assertThrows(
            fn () => self::runCommand(new Crud(), ['-t', 'unit_only_table', '-r', 'bad%table']),
            Exception::class,
            'relation table name is invalid'
        );
        self::assertThrows(
            fn () => self::runCommand(new Crud(), [
                '-t', 'unit_only_table',
                '-r', 'unit_rel_table',
                '-o', 'bad_mode',
            ]),
            Exception::class,
            'relation mode is not supported'
        );
        self::assertThrows(
            fn () => self::runCommand(new Crud(), [
                '-t', 'unit_only_table',
                '-r', 'unit_rel_table',
                '-k', 'bad`key',
            ]),
            Exception::class,
            'relation key is invalid'
        );
    }

    #[TestDox('Crud 类名命名空间段校验与 PHP 8 保留关键字拦截')]
    public function test003CrudParseNameDataValidation(): void
    {
        $crud = new Crud();
        foreach (['foo//bar', '../evil', 'foo bar', '.', 'foo/../../bar'] as $badName) {
            $nameArgs = ['admin', $badName, 'unit_table', 'controller'];
            self::assertThrows(
                fn () => self::callProtected($crud, 'getParseNameData', $nameArgs),
                Exception::class,
                'Name segment is invalid'
            );
        }
        foreach (['match', 'enum', 'readonly', 'fn', 'never', 'mixed'] as $keyword) {
            $keywordArgs = ['admin', $keyword, 'unit_table', 'controller'];
            self::assertThrows(
                fn () => self::callProtected($crud, 'getParseNameData', $keywordArgs),
                Exception::class,
                'Unable to use internal variable'
            );
        }
        [$namespace, $shortName, $file, $arr] = self::callProtected(
            $crud,
            'getParseNameData',
            ['admin', 'auth/unit_item', 'unit_item', 'controller']
        );
        Assert::assertSame('app\admin\controller\auth', $namespace);
        Assert::assertSame('Unit_item', $shortName);
        Assert::assertSame(['auth', 'Unit_item'], $arr);
        Assert::assertStringEndsWith('application/admin/controller/auth/Unit_item.php', str_replace('\\', '/', $file));
    }

    #[TestDox('Crud 无括号 BLOB 与空间字段类型正确拦截，普通类型正常放行')]
    public function test004CrudDisabledColumnTypeDetection(): void
    {
        $crud = new Crud();
        foreach (['blob', 'longblob', 'mediumblob', 'binary', 'geometry', 'point'] as $type) {
            self::assertThrows(
                fn () => self::callProtected($crud, 'assertColumnTypeSupported', [[
                    'DATA_TYPE'   => $type,
                    'COLUMN_TYPE' => $type,
                ]]),
                Exception::class,
                'Column type not supported: ' . strtoupper($type)
            );
        }
        self::assertThrows(
            fn () => self::callProtected($crud, 'assertColumnTypeSupported', [['COLUMN_TYPE' => 'tinyblob']]),
            Exception::class,
            'Column type not supported: TINYBLOB'
        );
        Assert::assertSame('VARCHAR', self::callProtected($crud, 'assertColumnTypeSupported', [[
            'DATA_TYPE'   => 'varchar',
            'COLUMN_TYPE' => 'varchar(64)',
        ]]));
    }

    #[TestDox('Crud 语言注释中冒号与单引号不再截断且生成合法 PHP')]
    public function test005CrudLangItemColonAndQuoteEscaping(): void
    {
        $crud = new Crud();
        $line = self::callProtected($crud, 'getLangItem', ['type', '类型:0=未启用,1=已:生效\'\'']);
        Assert::assertStringContainsString('已:生效', $line);
        // 回环验证生成的是合法 PHP 字面量且转义后值不丢失
        $parsed = eval('return [' . $line . '];');
        Assert::assertSame(
            ['Type' => '类型', 'Type 0' => '未启用', 'Type 1' => "已:生效''"],
            $parsed
        );

        $itemArr = self::callProtected($crud, 'getItemArray', [[], 'status', '状态:1=可用:是,0=停用']);
        Assert::assertSame([1 => 'status 1', 0 => 'status 0'], $itemArr);

        $langArray = self::callProtected($crud, 'getLangArray', [['0' => "It's ok"], false]);
        Assert::assertSame(["__('It\\'s ok')"], $langArray);

        $enumOut = [];
        $enumAssign = [];
        self::callProtected($crud, 'getEnum', [&$enumOut, &$enumAssign, 'status', ['0' => "It's"], 'select']);
        Assert::assertStringContainsString("return ['0' => __('It\\'s')];", $enumOut[0]);

        $code = self::callProtected($crud, 'getArrayString', [['k\'e' => "v'al\\ue"]]);
        $evaluated = eval('return [' . $code . '];');
        Assert::assertSame(["k'e" => "v'al\\ue"], $evaluated);
    }

    #[TestDox('Crud searchList 直接生成合法 JS 表达式，不被标签内特殊字符破坏')]
    public function test006CrudJsColumnSearchListSafeBuild(): void
    {
        $crud = new Crud();
        $js = self::callProtected($crud, 'getJsColumn', [
            'color_kind',
            'enum',
            '',
            ['0' => '关闭:隐藏', '1' => "启用'标签", '2' => '包含 " 引号'],
            [],
        ]);
        Assert::assertStringContainsString('searchList: {', $js);
        Assert::assertStringContainsString('"0":__(\'关闭:隐藏\')', $js);
        Assert::assertStringContainsString("__('启用\\'标签')", $js);
        Assert::assertStringContainsString('formatter: Table.api.formatter.normal}', $js);
        Assert::assertSame(4, substr_count($js, '__('));
    }

    #[TestDox('Crud runThinkCommand 检查子进程退出码且不拼接 shell 元字符')]
    public function test007CrudRunThinkCommandExitCode(): void
    {
        $crud = new Crud();
        $lines = self::callProtected($crud, 'runThinkCommand', [['list', '--raw']]);
        Assert::assertIsArray($lines);
        Assert::assertStringContainsString('crud', implode("\n", $lines));

        self::assertThrows(
            fn () => self::callProtected($crud, 'runThinkCommand', [['nonexistent_command_xyz_123']]),
            Exception::class,
            'Command execution failed'
        );
    }

    #[TestDox('Menu 拒绝路径穿越控制器与不存在控制器并返回明确异常')]
    public function test008MenuControllerInputValidation(): void
    {
        foreach (['../auth/admin', 'auth/%admin', 'auth//admin', 'foo..bar'] as $bad) {
            self::assertThrows(
                fn () => self::runCommand(new Menu(), ['-c', $bad]),
                Exception::class,
                'controller name is incorrect'
            );
        }
        self::assertThrows(
            fn () => self::runCommand(new Menu(), ['-c', 'nonexistent_controller_xyz_123']),
            Exception::class,
            'controller not found'
        );
        self::assertThrows(
            fn () => self::runCommand(new Menu(), ['-c', 'all-controller', '-d', '1']),
            Exception::class,
            'could not delete all menu'
        );
    }

    #[TestDox('Menu 控制器类源码重写兼容换行花括号并校验命名空间与类名')]
    public function test009MenuRewriteControllerClassSource(): void
    {
        $menu = new Menu();
        $source = "<?php\nnamespace app\\admin\\controller\\sub {\n    class DemoCtrl\n    {\n    }\n}\n";
        // 嵌套命名空间块中包含多级大括号，仅替换类声明本身
        $rewritten = self::callProtected($menu, 'rewriteControllerClassSource', [$source, 'DemoCtrl', 'UniqueCtrl']);
        Assert::assertStringContainsString('class UniqueCtrl', $rewritten);
        Assert::assertStringContainsString('namespace app\admin\command', $rewritten);
        Assert::assertStringNotContainsString('class DemoCtrl', $rewritten);

        $bracketOpen = "<?php\nnamespace app\\admin\\controller;\nfinal class DemoCtrl{\n}\n";
        $rewritten2 = self::callProtected($menu, 'rewriteControllerClassSource', [$bracketOpen, 'DemoCtrl', 'TmpCtrl']);
        Assert::assertStringContainsString('final class TmpCtrl{', $rewritten2);

        $otherSource = "<?php\nnamespace app\\x;\nclass Other {}\n";
        self::assertThrows(
            fn () => self::callProtected($menu, 'rewriteControllerClassSource', [$otherSource, 'DemoCtrl', 'Tmp']),
            Exception::class,
            'Unable to parse namespace or class name'
        );
    }

    #[TestDox('Menu 参数校验位于模型与数据库查询之前')]
    public function test010MenuAllControllerAndMissingInputChecks(): void
    {
        self::assertThrows(
            fn () => self::runCommand(new Menu(), []),
            Exception::class,
            'please input controller name'
        );
    }

    private static function makeMockMin(int $exitCode): Min
    {
        return new class ($exitCode) extends Min {
            public array $writtenTempFiles = [];
            public array $tempExistsDuringRun = [];
            private int $mockExitCode;

            public function __construct(int $exitCode)
            {
                parent::__construct();
                $this->mockExitCode = $exitCode;
            }

            protected function writeToFile($name, $data, $pathname)
            {
                $result = parent::writeToFile($name, $data, $pathname);
                $this->writtenTempFiles[] = $pathname;
                return $result;
            }

            protected function runMinifierCommand($command, &$cmdOutput = [])
            {
                $cmdOutput = ['mock minifier output'];
                $last = end($this->writtenTempFiles);
                $this->tempExistsDuringRun[] = is_string($last) && is_file($last);
                return $this->mockExitCode;
            }
        };
    }

    #[TestDox('Min 非法 optimize 参数在调用 node 前抛异常')]
    public function test011MinOptimizeWhitelist(): void
    {
        self::assertThrows(
            fn () => self::runCommand(new Min(), ['-m', 'backend', '-r', 'js', '-o', 'evil']),
            Exception::class,
            'Please input correct optimize type'
        );
    }

    #[TestDox('Min 压缩子进程失败时抛异常且不输出成功提示并清理临时文件')]
    public function test012MinFailureThrowsAndCleansTempFile(): void
    {
        $min = self::makeMockMin(2);
        self::assertThrows(
            fn () => self::runCommand($min, ['-m', 'backend', '-r', 'js']),
            Exception::class,
            'exit code 2'
        );
        Assert::assertCount(1, $min->writtenTempFiles);
        Assert::assertSame([true], $min->tempExistsDuringRun);
        Assert::assertFileDoesNotExist($min->writtenTempFiles[0]);
        Assert::assertStringStartsWith(sys_get_temp_dir(), $min->writtenTempFiles[0]);
    }

    #[TestDox('Min 压缩子进程成功时正常输出成功提示并清理独立临时文件')]
    public function test013MinSuccessCleansTempFile(): void
    {
        $min = self::makeMockMin(0);
        $out = self::runCommand($min, ['-m', 'backend', '-r', 'css']);
        Assert::assertStringContainsString('Build Successed!', $out);
        Assert::assertCount(1, $min->writtenTempFiles);
        Assert::assertSame([true], $min->tempExistsDuringRun);
        Assert::assertFileDoesNotExist($min->writtenTempFiles[0]);
    }

    #[TestDox('Min 源文件不存在时抛异常而非静默继续')]
    public function test014MinMissingSourceThrows(): void
    {
        $min = new class () extends Min {
            protected $options = [
                'cssBaseUrl'  => 'runtime/',
                'cssBaseName' => 'missing_css_fixture_{module}',
                'jsBaseUrl'   => 'runtime/',
                'jsBaseName'  => 'missing_js_fixture_{module}',
            ];
        };
        self::assertThrows(
            fn () => self::runCommand($min, ['-m', 'backend', '-r', 'css']),
            Exception::class,
            'source file not found'
        );
    }

    #[TestDox('Min 写入文件目录保留大小写并正确生成内容')]
    public function test015MinWriteToFilePreservesCase(): void
    {
        $baseDir = RUNTIME_PATH . 'MinCaseFixture_' . uniqid() . DS;
        $dir = $baseDir . 'MixedSubDir';
        $target = $dir . DS . 'Out.js';
        self::registerCleanup(static function () use ($baseDir, $dir, $target) {
            if (is_file($target)) {
                @unlink($target);
            }
            if (is_dir($dir)) {
                @rmdir($dir);
            }
            if (is_dir($baseDir)) {
                @rmdir($baseDir);
            }
        });
        $min = new Min();
        self::callProtected($min, 'writeToFile', [
            'css',
            ['cssBasePath' => '/tmp/', 'cssBaseName' => 'backend', 'optimize' => 'none'],
            $target,
        ]);
        Assert::assertFileExists($target);
    }

    #[TestDox('Install 最低 PHP 版本与 composer 要求一致')]
    public function test016InstallMinPhpVersion(): void
    {
        $prop = new ReflectionProperty(Install::class, 'minPhpVersion');
        $prop->setAccessible(true);
        Assert::assertSame('8.2.0', $prop->getValue(new Install()));
    }

    #[TestDox('Install 参数校验规则完整且先于环境检查与数据库连接执行')]
    public function test017InstallParamValidationBeforeEnvCheck(): void
    {
        $install = new Install();
        Assert::assertTrue(self::callProtected($install, 'validateInstallationParams', self::validInstallArgs()));

        $mutations = [
            'Please input correct hostname' => [0, '127.0.0.1 DROP'],
            'Please input correct port'     => [1, '65536'],
            'Please input correct database' => [2, 'db-name'],
            'Table prefix'                  => [5, 'pre-fix!'],
            'Please input correct username' => [6, 'ab'],
            'Please input correct password' => [7, 'short'],
            'Password is too weak'          => [7, 'password'],
            'Please input correct email'    => [8, 'invalid-email'],
            'Please input correct website'  => [9, 'FastAdmin Demo'],
        ];
        foreach ($mutations as $expected => [$index, $value]) {
            $args = self::validInstallArgs();
            $args[$index] = $value;
            self::assertThrows(
                fn () => self::callProtected($install, 'validateInstallationParams', $args),
                Exception::class,
                $expected
            );
        }

        // 通过 installation 入口验证先参数后 checkenv（无需可写环境或安装锁）
        $badArgs = self::validInstallArgs();
        $badArgs[2] = 'invalid/db';
        self::assertThrows(
            fn () => self::callProtected($install, 'installation', $badArgs),
            Exception::class,
            'Please input correct database'
        );
    }

    #[TestDox('Install 构造 .env 数据库配置仅更新 database 段且保留 CRLF 与特殊字符')]
    public function test018InstallBuildDatabaseEnvContent(): void
    {
        $install = new Install();
        $raw = "[app]\r\ndebug = true\r\nprefix = keep_app\r\n\r\n# database = comment\r\n"
            . "[database]\r\nhostname = 127.0.0.1\r\npassword = old\r\n\r\n[cache]\r\nprefix = cache_pre\r\n";
        $password = 'p@ss"word#1\\end';
        $result = self::callProtected($install, 'buildDatabaseEnvContent', [$raw, [
            'hostname' => 'db.example.com',
            'hostport' => '3307',
            'database' => 'new_db',
            'username' => 'new_user',
            'password' => $password,
            'prefix'   => 'demo_',
        ]]);

        Assert::assertSame(substr_count($result, "\n"), substr_count($result, "\r\n"));
        Assert::assertStringContainsString('prefix = keep_app', $result);
        Assert::assertStringContainsString('prefix = cache_pre', $result);
        Assert::assertStringContainsString('# database = comment', $result);
        Assert::assertStringNotContainsString('password = old', $result);

        $parsed = parse_ini_string($result, true);
        Assert::assertIsArray($parsed);
        Assert::assertSame($password, $parsed['database']['password']);
        Assert::assertSame('3307', (string)$parsed['database']['hostport']);
        Assert::assertSame('db.example.com', $parsed['database']['hostname']);
        Assert::assertSame('keep_app', $parsed['app']['prefix']);
        Assert::assertSame('cache_pre', $parsed['cache']['prefix']);

        // 无 [database] 段时自动补齐，不会污染其他段
        $without = self::callProtected($install, 'buildDatabaseEnvContent', [
            "[app]\ndebug = true\n",
            ['password' => 'abc'],
        ]);
        $parsed2 = parse_ini_string($without, true);
        Assert::assertSame('abc', $parsed2['database']['password']);
        Assert::assertSame('1', (string)$parsed2['app']['debug']);
    }

    #[TestDox('Install token key 替换兼容正则特殊字符并在旧值不匹配时回退替换')]
    public function test019InstallTokenKeyReplacement(): void
    {
        $install = new Install();
        $text = "<?php\nreturn ['token' => ['key' => 'old.key+special[1]', 'type' => 'Mysql']];\n";
        $updated = self::callProtected($install, 'buildCoreConfigWithTokenKey', [
            $text,
            'old.key+special[1]',
            'NewKey123',
        ]);
        // substr 去掉 <?php 标签后已包含 return 语句，直接回环校验配置数组
        $cfg = eval(substr($updated, 5));
        Assert::assertSame('NewKey123', $cfg['token']['key']);

        $fallback = self::callProtected($install, 'buildCoreConfigWithTokenKey', [
            $text,
            'not_found_value',
            'FallbackKey',
        ]);
        $cfg2 = eval(substr($fallback, 5));
        Assert::assertSame('FallbackKey', $cfg2['token']['key']);
    }

    #[TestDox('Addon 插件名路径穿越与非法动作在连库前被拦截')]
    public function test020AddonNameAndActionValidationBeforeDb(): void
    {
        foreach (['../../etc', 'addons/../../evil', 'addons/sub/name', 'foo/bar', 'a b', 'foo.php'] as $badName) {
            self::assertThrows(
                fn () => self::runCommand(new Addon(), ['-c', 'create', '-a', $badName]),
                Exception::class,
                'Addon name is incorrect'
            );
        }
        self::assertThrows(
            fn () => self::runCommand(new Addon(), ['-c', 'install', '-a', '']),
            Exception::class,
            'Addon name could not be empty'
        );
        self::assertThrows(
            fn () => self::runCommand(new Addon(), ['-c', 'bogus', '-a', 'demo']),
            Exception::class,
            'Please input correct action name'
        );
    }

    #[TestDox('Addon 本地安装包路径与扩展名前置校验')]
    public function test021AddonLocalPackageValidation(): void
    {
        $addon = new Addon();
        self::assertThrows(
            fn () => self::callProtected($addon, 'installLocalPackage', ['/nonexistent/path/pkg.zip', [], false]),
            Exception::class,
            'Local package file not found'
        );
        $fake = RUNTIME_PATH . 'addon_fake_' . uniqid() . '.txt';
        file_put_contents($fake, 'not a zip');
        self::registerCleanup(static function () use ($fake) {
            if (is_file($fake)) {
                @unlink($fake);
            }
        });
        self::assertThrows(
            fn () => self::callProtected($addon, 'installLocalPackage', [$fake, [], false]),
            Exception::class,
            'Local package must be a zip or fastaddon file'
        );
    }
}
