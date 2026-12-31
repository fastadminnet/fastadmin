<?php

declare(strict_types=1);

namespace tests;

use app\admin\command\Api;
use app\admin\command\Api\library\Builder;
use app\admin\command\Api\library\Extractor;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use tests\support\TestCase;
use think\console\Command;
use think\console\Input;
use think\console\Output;
use think\Exception;

/**
 * API 文档生成命令及 Builder、Extractor 缺陷修复测试套件
 */
final class ApiDocCommandTest extends TestCase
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

    private static function ensureDocFixtures(): void
    {
        if (!class_exists('tests\support\controller\DocFixtureAlpha', false)) {
            // 仅声明测试用纯注解夹具类，不执行任何外部输入
            eval(<<<'PHP'
namespace tests\support\controller;

/**
 * @ApiTitle("Alpha Demo")
 * @ApiSector(title="Alpha Sector")
 * @ApiWeigh(20)
 * @ApiRoute("/api/alpha")
 */
class DocFixtureAlpha
{
    protected $noNeedLogin = ['openMethod'];
    protected $noNeedRight = [];
    protected $demoProp = 'prop-value';

    /**
     * @ApiTitle("获取列表")
     * @ApiMethod("POST")
     * @ApiRoute("/list")
     * @param string $name 用户 真实姓名
     * @param int $age 年龄
     * @paramFoo string $bad 不应被识别为参数
     */
    public function fetchList($name = '', $age = 0)
    {
    }

    /**
     * @ApiTitle("公开接口")
     */
    public function openMethod()
    {
    }
}
PHP);
        }
        if (!class_exists('tests\support\controller\DocFixtureBeta', false)) {
            // 独立第二夹具用于验证不同 Builder 实例之间不串缓存
            eval(<<<'PHP'
namespace tests\support\controller;

/**
 * @ApiTitle("Beta Demo")
 * @ApiSector("Beta Sector")
 */
class DocFixtureBeta
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    public function ping()
    {
    }
}
PHP);
        }
    }

    #[TestDox('Api 语言包名称拒绝路径穿越且可重复加载语言数组')]
    public function test001ApiLanguageValidationAndRepeatInclude(): void
    {
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['--language=../config']),
            Exception::class,
            'language name not correct'
        );
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['--language=nonexistent_lang_xyz']),
            Exception::class,
            'language file not found'
        );

        // 两次传入相同合法语言包，第二次必须越过语言加载并在输出文件名处报错（验证未使用 include_once 返回值）
        for ($i = 0; $i < 2; $i++) {
            self::assertThrows(
                fn () => self::runCommand(new Api(), ['--language=zh-cn', '--output=bad/name.html']),
                Exception::class,
                'output file name not correct'
            );
        }
    }

    #[TestDox('Api 输出文件名禁止目录穿越与大小写绕过的保留名')]
    public function test002ApiOutputFilenameValidation(): void
    {
        foreach (['../evil.html', 'sub/dir.html', '..\\evil.html', 'bad..name.html', '.hidden.html'] as $bad) {
            self::assertThrows(
                fn () => self::runCommand(new Api(), ['--output=' . $bad]),
                Exception::class,
                'output file name not correct'
            );
        }
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['--output=API.html']),
            Exception::class,
            'api.html cannot be used as the output file name'
        );
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['--template=../../evil.html']),
            Exception::class,
            'template file not correct'
        );
    }

    #[TestDox('Api 模块、插件与控制器名称前置安全校验')]
    public function test003ApiModuleAddonAndControllerValidation(): void
    {
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['--module=Admin']),
            Exception::class,
            'module not allowed'
        );
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['--module=common']),
            Exception::class,
            'module not allowed'
        );
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['--module=../api']),
            Exception::class,
            'module name not correct'
        );
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['--addon=../demo']),
            Exception::class,
            'addon name not correct'
        );
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['-r', '../controller/Index']),
            Exception::class,
            'controller name not correct'
        );
        self::assertThrows(
            fn () => self::runCommand(new Api(), ['-r', 'nonexistent_controller_xyz']),
            Exception::class,
            'controller not found'
        );
    }

    #[TestDox('Api 类名提取兼容 Foo::class、命名空间块与匿名类')]
    public function test004ApiGetClassFromFileEdgeCases(): void
    {
        $dir = RUNTIME_PATH . 'api_cmd_fixture_' . uniqid() . DS;
        mkdir($dir, 0755, true);
        self::registerCleanup(static function () use ($dir) {
            foreach (glob($dir . '*.php') ?: [] as $file) {
                @unlink($file);
            }
            if (is_dir($dir)) {
                @rmdir($dir);
            }
        });

        $files = [
            'const_before.php' => implode("\n", [
                '<?php',
                'namespace App\Demo;',
                'use Foo\Bar\Baz;',
                'const REF = Baz::class;',
                'class RealController extends Baz {}',
                '',
            ]),
            'brace_ns.php'     => implode("\n", [
                '<?php',
                'namespace App\Brace {',
                'final class BraceCtrl{',
                '}',
                '}',
                '',
            ]),
            'anon_before.php'  => implode("\n", [
                '<?php',
                'namespace App\Anon;',
                '$x = new class extends \ArrayObject {',
                '};',
                'class AfterAnon {}',
                '',
            ]),
        ];
        $expected = [
            'const_before.php' => 'App\Demo\RealController',
            'brace_ns.php'     => 'App\Brace\BraceCtrl',
            'anon_before.php'  => 'App\Anon\AfterAnon',
        ];
        $api = new Api();
        foreach ($files as $file => $code) {
            $path = $dir . $file;
            file_put_contents($path, $code);
            Assert::assertSame($expected[$file], self::callProtected($api, 'getClassFromFile', [$path]), $file);
        }
        Assert::assertSame('', self::callProtected($api, 'getClassFromFile', [$dir . 'missing.php']));
    }

    #[TestDox('Extractor 多词 @param 描述完整保留且注解名有边界匹配')]
    public function test005ExtractorParamDescriptionAndBoundary(): void
    {
        self::ensureDocFixtures();
        $docs = Extractor::getMethodAnnotations('tests\support\controller\DocFixtureAlpha', 'fetchList');
        Assert::assertArrayHasKey('ApiParams', $docs);
        Assert::assertCount(2, $docs['ApiParams']);
        Assert::assertSame('name', $docs['ApiParams'][0]['name']);
        Assert::assertSame('string', $docs['ApiParams'][0]['type']);
        Assert::assertSame('用户 真实姓名', $docs['ApiParams'][0]['description']);
        Assert::assertSame('age', $docs['ApiParams'][1]['name']);
        Assert::assertSame('年龄', $docs['ApiParams'][1]['description']);
    }

    #[TestDox('Extractor 属性值缓存读取返回属性缓存而非方法注解缓存')]
    public function test006ExtractorClassPropertyValuesCache(): void
    {
        self::ensureDocFixtures();
        $class = 'tests\support\controller\DocFixtureAlpha';
        $methodAnnotations = Extractor::getClassMethodAnnotations($class);
        Assert::assertArrayHasKey('fetchList', $methodAnnotations);

        $oldMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        try {
            $values = Extractor::getClassPropertyValues($class);
        } finally {
            if ($oldMethod === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $oldMethod;
            }
        }
        Assert::assertArrayHasKey('demoProp', $values);
        Assert::assertSame('prop-value', $values['demoProp']);
        Assert::assertSame(['openMethod'], $values['noNeedLogin']);
        Assert::assertArrayNotHasKey('fetchList', $values);
    }

    #[TestDox('Builder 支持命名参数注解且路由、徽标、权限与排序正确生成')]
    public function test007BuilderNamedArgsAndDocsParse(): void
    {
        self::ensureDocFixtures();
        $alpha = 'tests\support\controller\DocFixtureAlpha';
        $builder = new Builder([$alpha]);
        $docs = $builder->parse();

        Assert::assertArrayHasKey('Alpha Sector', $docs);
        Assert::assertArrayHasKey('fetchList', $docs['Alpha Sector']);
        Assert::assertArrayHasKey('openMethod', $docs['Alpha Sector']);

        $item = $docs['Alpha Sector']['fetchList'];
        Assert::assertSame('获取列表', $item['title']);
        Assert::assertSame('POST', $item['method']);
        Assert::assertSame('label-primary', $item['methodLabel']);
        Assert::assertSame('/api/alpha/list', $item['route']);
        Assert::assertTrue($item['needLogin']);
        Assert::assertTrue($item['needRight']);

        $open = $docs['Alpha Sector']['openMethod'];
        Assert::assertFalse($open['needLogin']);
        Assert::assertFalse($open['needRight']);
        Assert::assertSame('get', $open['method']);
    }

    #[TestDox('Builder 多次实例化只包含各自类集合，不混入静态缓存历史数据')]
    public function test008BuilderInstancesDoNotLeakStaticCache(): void
    {
        self::ensureDocFixtures();
        $alpha = 'tests\support\controller\DocFixtureAlpha';
        $beta = 'tests\support\controller\DocFixtureBeta';

        $first = (new Builder([$alpha]))->parse();
        Assert::assertArrayHasKey('Alpha Sector', $first);

        $second = (new Builder([$beta]))->parse();
        Assert::assertArrayHasKey('Beta Sector', $second);
        Assert::assertArrayNotHasKey('Alpha Sector', $second);
        Assert::assertArrayHasKey('ping', $second['Beta Sector']);
        Assert::assertSame('tests/support/doc_fixture_beta/ping', $second['Beta Sector']['ping']['route']);
    }
}
