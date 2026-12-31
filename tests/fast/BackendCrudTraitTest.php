<?php

declare(strict_types=1);

namespace tests;

use app\common\controller\Backend;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use ReflectionProperty;
use tests\model\CrudItem;
use tests\support\ActionHaltException;
use tests\support\Stubs;
use tests\support\TestCase;
use tests\validate\CrudItem as CrudItemValidate;
use think\Db;
use think\Loader;
use think\Request;

/**
 * admin\BackendCrudTrait 测试套件
 */
final class BackendCrudTraitTest extends TestCase
{
    /** @var array<string, mixed> 跨用例共享的测试工厂闭包与表上下文 */
    private static array $ctx = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        $crudTraitTable = Db::getConfig('prefix') . 'trait_unit_crud';
        $crudTraitDbAvailable = fast_test_db_available();
        $resetCrudTraitTable = static function () use ($crudTraitTable, $crudTraitDbAvailable): void {
            if ($crudTraitDbAvailable) {
                Db::table($crudTraitTable)->where('id', '>=', 0)->delete();
            }
        };
        $makeCrudTraitCtrl = static function (
            string $httpMethod = 'GET',
            array $post = [],
            array $get = [],
            array $props = [],
            ?object $auth = null,
            bool $ajax = true
        ): array {
            $ctrl = new class () extends Backend {
                public function __construct()
                {
                }

                protected function error($msg = '', $url = null, $data = '', $wait = 3, array $header = [])
                {
                    throw new ActionHaltException('error', (string)$msg, $url, $data);
                }

                protected function success($msg = '', $url = null, $data = '', $wait = 3, array $header = [])
                {
                    throw new ActionHaltException('success', (string)$msg, $url, $data);
                }

                public function callImport(): void
                {
                    $this->import();
                }

                public function callPreExcludeFields($params): array
                {
                    return $this->preExcludeFields($params);
                }

                public function callPreExcludePrimaryKey($params): array
                {
                    return $this->preExcludePrimaryKey($params);
                }
            };

            $server = $ajax ? ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'] : [];
            $req = Request::create(
                'http://example.test/admin/trait_crud/index',
                $httpMethod,
                $httpMethod === 'POST' ? $post : $get,
                [],
                [],
                $server
            );
            if ($get) {
                $req->get($get);
            }
            if ($post) {
                $req->post($post);
            }
            $req->request(array_merge($get, $post));

            $model = $props['model'] ?? new CrudItem();
            $view = Stubs::view();
            $auth = $auth ?: Stubs::auth();
            Stubs::inject($ctrl, $req, $view, $auth);
            Stubs::setProp($ctrl, 'model', $model);
            foreach ($props as $key => $value) {
                Stubs::setProp($ctrl, $key, $value);
            }

            return [$ctrl, $req, $view, $model, $auth];
        };
        $invokeCrudTrait = static function (callable $fn): array {
            try {
                return ['return', $fn()];
            } catch (ActionHaltException $e) {
                return [$e->kind, $e];
            }
        };
        $assertCrudSuccess = static function (callable $fn) use ($invokeCrudTrait): void {
            [$kind, $res] = $invokeCrudTrait($fn);
            $msg = $res instanceof ActionHaltException ? $res->getMessage() : '';
            Assert::assertSame('success', $kind, '期望执行成功，实际返回：' . $msg);
        };
        $assertCrudError = static function (string $contains, callable $fn) use ($invokeCrudTrait): void {
            [$kind, $res] = $invokeCrudTrait($fn);
            Assert::assertSame('error', $kind, '期望返回 error 分支');
            if ($res instanceof ActionHaltException) {
                Assert::assertStringContainsString($contains, $res->getMessage());
            }
        };
        $insertCrudRow = static function (array $data) use ($crudTraitTable): int {
            return (int)Db::table($crudTraitTable)->insertGetId(array_merge([
                'admin_id' => 99001,
                'name'     => 'seed',
                'status'   => '1',
                'weigh'    => 10,
            ], $data));
        };
        $runCrudImport = static function (
            string $ext,
            callable $writer,
            array $ctrlProps = [],
            int $attachmentAdminId = 99001,
            int $authId = 99001
        ) use (
            $makeCrudTraitCtrl,
            $invokeCrudTrait
        ): array {
            $fname = 'trait_unit_' . bin2hex(random_bytes(6)) . '.' . $ext;
            $url = '/uploads/' . $fname;
            $filePath = ROOT_PATH . 'public/uploads/' . $fname;
            $beforeTmp = glob(sys_get_temp_dir() . '/import_csv*') ?: [];
            $attId = 0;
            // fast\Auth 单例槽位在子类间共享，临时置空以保证 Auth::instance() 解析为后台 Auth 子类
            $authSingletonProp = new ReflectionProperty(\fast\Auth::class, 'instance');
            $authSingletonProp->setAccessible(true);
            $prevAuthInstance = $authSingletonProp->getValue();

            try {
                $authSingletonProp->setValue(null);
                $writer($filePath);
                $attId = (int)Db::name('attachment')->insertGetId([
                    'admin_id'    => $attachmentAdminId,
                    'user_id'     => 0,
                    'filename'    => $fname,
                    'category'    => '',
                    'filesize'    => (int)filesize($filePath),
                    'mimetype'    => $ext === 'xlsx'
                        ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
                        : 'text/csv',
                    'url'         => $url,
                    'imagewidth'  => 0,
                    'imageheight' => 0,
                    'imagetype'   => '',
                    'imageframes' => 0,
                    'extparam'    => '',
                    'createtime'  => time(),
                    'updatetime'  => time(),
                    'uploadtime'  => time(),
                    'storage'     => 'local',
                    'sha1'        => '',
                ]);

                $auth = Stubs::auth();
                $auth->id = $authId;
                [$ctrl] = $makeCrudTraitCtrl('POST', ['file' => $url], [], $ctrlProps, $auth);
                [$kind, $res] = $invokeCrudTrait(static fn () => $ctrl->callImport());
                $msg = $res instanceof ActionHaltException ? $res->getMessage() : '';
                return [$kind, $msg];
            } finally {
                $authSingletonProp->setValue($prevAuthInstance);
                if ($attId > 0) {
                    Db::name('attachment')->where('id', $attId)->delete();
                }
                if (is_file($filePath)) {
                    unlink($filePath);
                }
                foreach (array_diff(glob(sys_get_temp_dir() . '/import_csv*') ?: [], $beforeTmp) as $tmp) {
                    if (is_file($tmp)) {
                        unlink($tmp);
                    }
                }
            }
        };
        $invokeImportMethod = static function (object $ctrl) use ($invokeCrudTrait): array {
            $method = new ReflectionMethod(Backend::class, 'import');
            $method->setAccessible(true);
            [$kind, $res] = $invokeCrudTrait(static fn () => $method->invoke($ctrl));
            $msg = $res instanceof ActionHaltException ? $res->getMessage() : '';
            return [$kind, $msg];
        };

        self::$ctx = compact(
            'crudTraitTable',
            'crudTraitDbAvailable',
            'resetCrudTraitTable',
            'makeCrudTraitCtrl',
            'invokeCrudTrait',
            'assertCrudSuccess',
            'assertCrudError',
            'insertCrudRow',
            'runCrudImport',
            'invokeImportMethod'
        );

        if ($crudTraitDbAvailable) {
            Db::execute("DROP TABLE IF EXISTS `{$crudTraitTable}`");
            Db::execute(
                "CREATE TABLE `{$crudTraitTable}` (
                    `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键',
                    `admin_id` int(11) NOT NULL DEFAULT 0 COMMENT '管理员ID',
                    `name` varchar(50) NOT NULL DEFAULT '' COMMENT '名称',
                    `status` varchar(10) NOT NULL DEFAULT '1' COMMENT '状态:0=隐藏,1=正常',
                    `weigh` int(11) NOT NULL DEFAULT 0 COMMENT '权重',
                    `deletetime` bigint(20) DEFAULT NULL COMMENT '删除时间',
                    PRIMARY KEY (`id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='Backend trait 单测表'"
            );
            self::registerCleanup(static function () use ($crudTraitTable): void {
                Db::execute("DROP TABLE IF EXISTS `{$crudTraitTable}`");
            });
        }
    }

    #[TestDox('preExcludeFields 支持数组/字符串配置并忽略不存在字段')]
    public function test001(): void
    {
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];

        [$ctrl] = $makeCrudTraitCtrl('POST', [], [], ['excludeFields' => ['weigh', 'admin_id', 'missing']]);
        Assert::assertSame(
            ['name' => 'keep'],
            $ctrl->callPreExcludeFields(['name' => 'keep', 'weigh' => 5, 'admin_id' => 2])
        );

        [$ctrl2] = $makeCrudTraitCtrl('POST', [], [], ['excludeFields' => 'name']);
        Assert::assertSame(['weigh' => 3], $ctrl2->callPreExcludeFields(['name' => 'x', 'weigh' => 3]));

        [$ctrl3] = $makeCrudTraitCtrl('POST', [], [], ['excludeFields' => '']);
        Assert::assertSame(['name' => 'x'], $ctrl3->callPreExcludeFields(['name' => 'x']));
    }

    #[TestDox('preExcludePrimaryKey 剔除模型主键字段')]
    public function test002(): void
    {
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];

        [$ctrl] = $makeCrudTraitCtrl('POST');
        Assert::assertSame(
            ['name' => 'x', 'weigh' => 1],
            $ctrl->callPreExcludePrimaryKey(['id' => 99, 'name' => 'x', 'weigh' => 1])
        );
    }

    #[TestDox('index 覆盖非 AJAX 视图、AJAX 分页、软删过滤、keyField 转发与 dataLimit')]
    public function test003(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $insertCrudRow = self::$ctx['insertCrudRow'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        $insertCrudRow(['name' => 'Alpha', 'admin_id' => 99001]);
        $insertCrudRow(['name' => 'Beta', 'admin_id' => 99001]);
        $insertCrudRow(['name' => 'Gamma', 'admin_id' => 99002]);
        $trashedId = $insertCrudRow(['name' => 'Trashed', 'admin_id' => 99001]);
        Db::table($crudTraitTable)->where('id', $trashedId)->update(['deletetime' => time()]);

        [$ctrlView] = $makeCrudTraitCtrl('GET', [], [], [], null, false);
        Assert::assertSame('rendered:default', $ctrlView->index());

        [$ctrlAjax] = $makeCrudTraitCtrl('GET', [], ['page' => 1, 'limit' => 2]);
        $res = $ctrlAjax->index();
        Assert::assertInstanceOf(\think\Response::class, $res);
        $payload = json_decode($res->getContent(), true);
        Assert::assertSame(3, $payload['total'], '默认列表不应包含已软删除记录');
        Assert::assertSame(2, count($payload['rows']));

        [$ctrlSelectPage] = $makeCrudTraitCtrl('GET', [], [
            'keyField' => 'id', 'showField' => 'name', 'pageNumber' => 1, 'pageSize' => 5,
        ]);
        $spRes = $ctrlSelectPage->index();
        Assert::assertInstanceOf(\think\Response::class, $spRes);
        $spData = json_decode($spRes->getContent(), true);
        Assert::assertSame(3, $spData['total']);
        Assert::assertSame(3, count($spData['list']));

        $auth = Stubs::auth();
        $auth->id = 99001;
        [$ctrlLimit] = $makeCrudTraitCtrl('GET', [], ['page' => 1, 'limit' => 20], [
            'dataLimit' => 'personal',
        ], $auth);
        $limitData = json_decode($ctrlLimit->index()->getContent(), true);
        Assert::assertSame(2, $limitData['total'], 'personal 数据限制下只返回本人记录');
    }

    #[TestDox('recyclebin 覆盖非 AJAX 视图、回收站分页与 dataLimit')]
    public function test004(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $insertCrudRow = self::$ctx['insertCrudRow'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        $insertCrudRow(['name' => 'Alive', 'admin_id' => 99001]);
        $t1 = $insertCrudRow(['name' => 'OwnTrash', 'admin_id' => 99001]);
        $t2 = $insertCrudRow(['name' => 'OtherTrash', 'admin_id' => 99002]);
        Db::table($crudTraitTable)->where('id', 'in', [$t1, $t2])->update(['deletetime' => time()]);

        [$ctrlView] = $makeCrudTraitCtrl('GET', [], [], [], null, false);
        Assert::assertSame('rendered:default', $ctrlView->recyclebin());

        [$ctrl] = $makeCrudTraitCtrl('GET', [], ['page' => 1, 'limit' => 20]);
        $data = json_decode($ctrl->recyclebin()->getContent(), true);
        Assert::assertSame(2, $data['total']);
        foreach ($data['rows'] as $row) {
            Assert::assertNotNull($row['deletetime']);
        }

        $auth = Stubs::auth();
        $auth->id = 99001;
        [$ctrlLimit] = $makeCrudTraitCtrl('GET', [], ['page' => 1, 'limit' => 20], [
            'dataLimit' => 'personal',
        ], $auth);
        $limitData = json_decode($ctrlLimit->recyclebin()->getContent(), true);
        Assert::assertSame(1, $limitData['total']);
        Assert::assertSame('OwnTrash', $limitData['rows'][0]['name']);
    }

    #[TestDox('add 覆盖非 POST、空参数、excludeFields 与 dataLimit 字段自动填充')]
    public function test005(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $assertCrudSuccess = self::$ctx['assertCrudSuccess'];
        $assertCrudError = self::$ctx['assertCrudError'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();

        [$ctrlGet] = $makeCrudTraitCtrl('GET');
        Assert::assertSame('rendered:default', $ctrlGet->add());

        [$ctrlEmpty] = $makeCrudTraitCtrl('POST', ['row' => []]);
        $assertCrudError('Parameter', static fn () => $ctrlEmpty->add());

        $auth = Stubs::auth();
        $auth->id = 99001;
        [$ctrlOk] = $makeCrudTraitCtrl('POST', [
            'row' => ['name' => 'Created', 'weigh' => 88, 'status' => '1', 'admin_id' => 99002],
        ], [], [
            'excludeFields' => ['weigh'],
            'dataLimit' => 'personal',
            'dataLimitFieldAutoFill' => true,
        ], $auth);
        $assertCrudSuccess(static fn () => $ctrlOk->add());
        $row = Db::table($crudTraitTable)->where('name', 'Created')->find();
        Assert::assertNotNull($row);
        Assert::assertSame(0, (int)$row['weigh'], 'excludeFields 排除的 weigh 不应写入');
        Assert::assertSame(99001, (int)$row['admin_id'], 'dataLimitFieldAutoFill 应覆盖提交者指定的 admin_id');

        [$ctrlNoFill] = $makeCrudTraitCtrl('POST', [
            'row' => ['name' => 'NoFill', 'status' => '1', 'admin_id' => 99002],
        ], [], [
            'dataLimit' => 'personal',
            'dataLimitFieldAutoFill' => false,
        ], $auth);
        $assertCrudSuccess(static fn () => $ctrlNoFill->add());
        $row2 = Db::table($crudTraitTable)->where('name', 'NoFill')->find();
        Assert::assertSame(99002, (int)$row2['admin_id']);
    }

    #[TestDox('add/edit 模型验证普通规则、场景验证与失败事务回滚')]
    public function test006(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $assertCrudSuccess = self::$ctx['assertCrudSuccess'];
        $assertCrudError = self::$ctx['assertCrudError'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        // 重置缓存验证器的当前场景，确保非场景校验不受其他用例影响
        Loader::validate(CrudItemValidate::class)->scene('');

        [$ctrlStr] = $makeCrudTraitCtrl('POST', ['row' => ['name' => 'a', 'status' => '1']], [], [
            'modelValidate' => CrudItemValidate::class,
        ]);
        $assertCrudError('', static fn () => $ctrlStr->add());
        Assert::assertSame(0, (int)Db::table($crudTraitTable)->count(), '验证失败后回滚，不应落库');

        [$ctrlBool] = $makeCrudTraitCtrl('POST', ['row' => ['name' => 'abcd', 'status' => '9']], [], [
            'modelValidate' => true,
            'modelSceneValidate' => false,
        ]);
        $assertCrudError('', static fn () => $ctrlBool->add());

        [$ctrlSceneOk] = $makeCrudTraitCtrl('POST', ['row' => ['name' => 'SceneOk', 'status' => '9']], [], [
            'modelValidate' => true,
            'modelSceneValidate' => true,
        ]);
        $assertCrudSuccess(static fn () => $ctrlSceneOk->add());
        Assert::assertSame(1, (int)Db::table($crudTraitTable)->where('name', 'SceneOk')->count());

        $insertId = (int)Db::table($crudTraitTable)->insertGetId([
            'admin_id' => 99001, 'name' => 'BeforeEdit', 'status' => '1', 'weigh' => 1,
        ]);
        [$ctrlEditOk] = $makeCrudTraitCtrl('POST', ['row' => ['name' => 'a', 'status' => '0']], [], [
            'modelValidate' => true,
            'modelSceneValidate' => true,
        ]);
        $assertCrudSuccess(static fn () => $ctrlEditOk->edit($insertId));
        $afterEdit = Db::table($crudTraitTable)->where('id', $insertId)->find();
        Assert::assertSame('a', $afterEdit['name']);

        [$ctrlEditFail] = $makeCrudTraitCtrl('POST', ['row' => ['name' => 'xyz', 'status' => '9']], [], [
            'modelValidate' => true,
            'modelSceneValidate' => true,
        ]);
        $assertCrudError('', static fn () => $ctrlEditFail->edit($insertId));
        Assert::assertSame('a', Db::table($crudTraitTable)->where('id', $insertId)->value('name'), 'edit 验证失败不应修改原值');
    }

    #[TestDox('edit 覆盖记录不存在、dataLimit 拦截、GET 赋值、POST 更新与主键保护')]
    public function test007(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $assertCrudSuccess = self::$ctx['assertCrudSuccess'];
        $assertCrudError = self::$ctx['assertCrudError'];
        $insertCrudRow = self::$ctx['insertCrudRow'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        $ownId = $insertCrudRow(['name' => 'Own', 'admin_id' => 99001, 'weigh' => 11]);
        $otherId = $insertCrudRow(['name' => 'Other', 'admin_id' => 99002, 'weigh' => 22]);

        [$ctrl404] = $makeCrudTraitCtrl('GET');
        $assertCrudError('No Results were found', static fn () => $ctrl404->edit(99999999));

        $auth = Stubs::auth();
        $auth->id = 99001;
        [$ctrlForbidden] = $makeCrudTraitCtrl('GET', [], [], ['dataLimit' => 'personal'], $auth);
        $assertCrudError('You have no permission', static fn () => $ctrlForbidden->edit($otherId));

        [$ctrlGet, , $viewGet] = $makeCrudTraitCtrl('GET', [], [], [], $auth);
        Assert::assertSame('rendered:default', $ctrlGet->edit($ownId));
        Assert::assertSame($ownId, (int)$viewGet->vars['row']['id']);

        [$ctrlPost] = $makeCrudTraitCtrl('POST', [
            'row' => ['id' => 888888, 'name' => 'Edited', 'weigh' => 77],
        ], [], [
            'dataLimit' => 'personal',
            'excludeFields' => ['weigh'],
        ], $auth);
        $assertCrudSuccess(static fn () => $ctrlPost->edit($ownId));
        $row = Db::table($crudTraitTable)->where('id', $ownId)->find();
        Assert::assertNotNull($row, '主键不应被提交值覆盖');
        Assert::assertSame(0, (int)Db::table($crudTraitTable)->where('id', 888888)->count());
        Assert::assertSame('Edited', $row['name']);
        Assert::assertSame(11, (int)$row['weigh'], 'excludeFields 字段不应被更新');

        [$ctrlEmptyPost] = $makeCrudTraitCtrl('POST', ['row' => []], [], [], $auth);
        $assertCrudError('Parameter', static fn () => $ctrlEmptyPost->edit($ownId));
    }

    #[TestDox('del 非 POST、空 ids、软删除计数与 dataLimit 过滤')]
    public function test008(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $assertCrudSuccess = self::$ctx['assertCrudSuccess'];
        $assertCrudError = self::$ctx['assertCrudError'];
        $insertCrudRow = self::$ctx['insertCrudRow'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        $a = $insertCrudRow(['name' => 'A', 'admin_id' => 99001]);
        $b = $insertCrudRow(['name' => 'B', 'admin_id' => 99001]);
        $c = $insertCrudRow(['name' => 'C', 'admin_id' => 99002]);

        [$ctrlGet] = $makeCrudTraitCtrl('GET');
        $assertCrudError('Invalid parameters', static fn () => $ctrlGet->del($a));

        [$ctrlNoIds] = $makeCrudTraitCtrl('POST', ['ids' => '']);
        $assertCrudError('ids', static fn () => $ctrlNoIds->del());

        $auth = Stubs::auth();
        $auth->id = 99001;
        [$ctrlOk] = $makeCrudTraitCtrl('POST', ['ids' => "$a,$b,$c"], [], ['dataLimit' => 'personal'], $auth);
        $assertCrudSuccess(static fn () => $ctrlOk->del());
        Assert::assertNotNull(Db::table($crudTraitTable)->where('id', $a)->value('deletetime'));
        Assert::assertNotNull(Db::table($crudTraitTable)->where('id', $b)->value('deletetime'));
        Assert::assertNull(Db::table($crudTraitTable)->where('id', $c)->value('deletetime'), '越权记录不应被删除');

        [$ctrlOutOfScope] = $makeCrudTraitCtrl('POST', ['ids' => (string)$c], [], ['dataLimit' => 'personal'], $auth);
        $assertCrudError('No rows were deleted', static fn () => $ctrlOutOfScope->del());
    }

    #[TestDox('destroy 仅彻底删除已软删记录并受 dataLimit 约束')]
    public function test009(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $assertCrudSuccess = self::$ctx['assertCrudSuccess'];
        $assertCrudError = self::$ctx['assertCrudError'];
        $insertCrudRow = self::$ctx['insertCrudRow'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        $ownTrash = $insertCrudRow(['name' => 'OwnTrash', 'admin_id' => 99001, 'deletetime' => time()]);
        $otherTrash = $insertCrudRow(['name' => 'OtherTrash', 'admin_id' => 99002, 'deletetime' => time()]);
        $active = $insertCrudRow(['name' => 'Active', 'admin_id' => 99001]);

        [$ctrlGet] = $makeCrudTraitCtrl('GET');
        $assertCrudError('Invalid parameters', static fn () => $ctrlGet->destroy($ownTrash));

        [$ctrl] = $makeCrudTraitCtrl('POST', ['ids' => "$ownTrash,$active"]);
        $assertCrudSuccess(static fn () => $ctrl->destroy());
        Assert::assertNull(Db::table($crudTraitTable)->where('id', $ownTrash)->find(), '已软删记录应被物理删除');
        Assert::assertNotNull(Db::table($crudTraitTable)->where('id', $active)->find(), '未软删记录不应被 destroy 删除');
        Assert::assertNotNull(Db::table($crudTraitTable)->where('id', $otherTrash)->find(), '未指定 ids 的记录不应删除');

        $auth = Stubs::auth();
        $auth->id = 99001;
        [$ctrlLimit] = $makeCrudTraitCtrl(
            'POST',
            ['ids' => (string)$otherTrash],
            [],
            ['dataLimit' => 'personal'],
            $auth
        );
        $assertCrudError('No rows were deleted', static fn () => $ctrlLimit->destroy());
        Assert::assertNotNull(Db::table($crudTraitTable)->where('id', $otherTrash)->find(), '越权软删记录不应被彻底删除');
    }

    #[TestDox('restore 恢复软删记录并处理非回收站记录与 dataLimit')]
    public function test010(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $assertCrudSuccess = self::$ctx['assertCrudSuccess'];
        $assertCrudError = self::$ctx['assertCrudError'];
        $insertCrudRow = self::$ctx['insertCrudRow'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        $ownTrash = $insertCrudRow(['name' => 'OwnTrash', 'admin_id' => 99001, 'deletetime' => time()]);
        $otherTrash = $insertCrudRow(['name' => 'OtherTrash', 'admin_id' => 99002, 'deletetime' => time()]);
        $active = $insertCrudRow(['name' => 'Active', 'admin_id' => 99001]);

        [$ctrlGet] = $makeCrudTraitCtrl('GET');
        $assertCrudError('Invalid parameters', static fn () => $ctrlGet->restore($ownTrash));

        [$ctrl] = $makeCrudTraitCtrl('POST', ['ids' => "$ownTrash,$active"]);
        $assertCrudSuccess(static fn () => $ctrl->restore());
        Assert::assertNull(
            Db::table($crudTraitTable)->where('id', $ownTrash)->value('deletetime'),
            'restore 后 deletetime 应清空'
        );

        [$ctrlActiveOnly] = $makeCrudTraitCtrl('POST', ['ids' => (string)$active]);
        $assertCrudError('No rows were updated', static fn () => $ctrlActiveOnly->restore());

        $auth = Stubs::auth();
        $auth->id = 99001;
        [$ctrlLimit] = $makeCrudTraitCtrl(
            'POST',
            ['ids' => (string)$otherTrash],
            [],
            ['dataLimit' => 'personal'],
            $auth
        );
        $assertCrudError('No rows were updated', static fn () => $ctrlLimit->restore());
        Assert::assertNotNull(Db::table($crudTraitTable)->where('id', $otherTrash)->value('deletetime'));
    }

    #[TestDox('multi 字段白名单、超管绕过、参数缺失与 dataLimit')]
    public function test011(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $assertCrudSuccess = self::$ctx['assertCrudSuccess'];
        $assertCrudError = self::$ctx['assertCrudError'];
        $insertCrudRow = self::$ctx['insertCrudRow'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        $own1 = $insertCrudRow(['name' => 'M1', 'status' => '1', 'admin_id' => 99001]);
        $own2 = $insertCrudRow(['name' => 'M2', 'status' => '1', 'admin_id' => 99001]);
        $other = $insertCrudRow(['name' => 'M3', 'status' => '1', 'admin_id' => 99002]);

        [$ctrlGet] = $makeCrudTraitCtrl('GET');
        $assertCrudError('Invalid parameters', static fn () => $ctrlGet->multi($own1));

        [$ctrlNoIds] = $makeCrudTraitCtrl('POST', ['params' => 'status=0']);
        $assertCrudError('ids', static fn () => $ctrlNoIds->multi());

        [$ctrlNoParams] = $makeCrudTraitCtrl('POST', ['ids' => $own1]);
        $assertCrudError('No rows were updated', static fn () => $ctrlNoParams->multi());

        $limitAuth = Stubs::auth();
        $limitAuth->id = 99001;
        $limitAuth->superAdmin = false;
        [$ctrlStrWhite] = $makeCrudTraitCtrl('POST', [
            'ids' => "$own1,$own2,$other",
            'params' => http_build_query(['status' => '0', 'name' => 'HackName']),
        ], [], [
            'multiFields' => 'status',
            'dataLimit' => 'personal',
        ], $limitAuth);
        $assertCrudSuccess(static fn () => $ctrlStrWhite->multi());
        Assert::assertSame('0', Db::table($crudTraitTable)->where('id', $own1)->value('status'));
        Assert::assertSame('M1', Db::table($crudTraitTable)->where('id', $own1)->value('name'));
        Assert::assertSame(
            '1',
            Db::table($crudTraitTable)->where('id', $other)->value('status'),
            'dataLimit 外记录不被批量更新'
        );

        [$ctrlEmptyWhite] = $makeCrudTraitCtrl('POST', [
            'ids' => $own1,
            'params' => http_build_query(['name' => 'OnlyName']),
        ], [], [
            'multiFields' => ['status'],
        ]);
        $assertCrudError('You have no permission', static fn () => $ctrlEmptyWhite->multi());

        $superAuth = Stubs::auth();
        $superAuth->superAdmin = true;
        [$ctrlSuper] = $makeCrudTraitCtrl('POST', [
            'ids' => $own1,
            'params' => http_build_query(['name' => 'SuperRenamed']),
        ], [], [
            'multiFields' => 'status',
        ], $superAuth);
        $assertCrudSuccess(static fn () => $ctrlSuper->multi());
        Assert::assertSame('SuperRenamed', Db::table($crudTraitTable)->where('id', $own1)->value('name'));

        [$ctrlNoHit] = $makeCrudTraitCtrl('POST', [
            'ids' => $other,
            'params' => 'status=0',
        ], [], [
            'dataLimit' => 'personal',
        ], $limitAuth);
        $assertCrudError('No rows were updated', static fn () => $ctrlNoHit->multi());
    }

    #[TestDox('dragsort 参数校验、字段白名单、升降序与非法 orderway 降级')]
    public function test012(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $assertCrudSuccess = self::$ctx['assertCrudSuccess'];
        $assertCrudError = self::$ctx['assertCrudError'];
        $insertCrudRow = self::$ctx['insertCrudRow'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();
        $i1 = $insertCrudRow(['name' => 'W1', 'weigh' => 11]);
        $i2 = $insertCrudRow(['name' => 'W2', 'weigh' => 22]);
        $i3 = $insertCrudRow(['name' => 'W3', 'weigh' => 33]);

        [$ctrlEmpty] = $makeCrudTraitCtrl('POST', ['ids' => '', 'changeid' => '']);
        $assertCrudError('Invalid parameters', static fn () => $ctrlEmpty->dragsort());

        [$ctrlNotIn] = $makeCrudTraitCtrl('POST', ['ids' => "$i1,$i2", 'changeid' => '99999999']);
        $assertCrudError('Invalid parameters', static fn () => $ctrlNotIn->dragsort());

        [$ctrlBadField] = $makeCrudTraitCtrl('POST', [
            'ids' => "$i1,$i2", 'changeid' => $i1, 'field' => 'name',
        ], [], [
            'dragsortFields' => 'weigh',
        ]);
        $assertCrudError('You have no permission', static fn () => $ctrlBadField->dragsort());

        [$ctrlAsc] = $makeCrudTraitCtrl('POST', [
            'ids' => "$i3,$i1,$i2", 'changeid' => $i3, 'orderway' => 'asc', 'field' => 'weigh',
        ]);
        $assertCrudSuccess(static fn () => $ctrlAsc->dragsort());
        $weights = Db::table($crudTraitTable)->where('id', 'in', [$i1, $i2, $i3])->column('weigh', 'id');
        Assert::assertSame(12, (int)$weights[$i1]);
        Assert::assertSame(13, (int)$weights[$i2]);
        Assert::assertSame(11, (int)$weights[$i3]);

        [$ctrlDesc] = $makeCrudTraitCtrl('POST', [
            'ids' => "$i1,$i2,$i3", 'changeid' => $i1, 'orderway' => 'sideways',
        ]);
        $assertCrudSuccess(static fn () => $ctrlDesc->dragsort());
        $weights2 = Db::table($crudTraitTable)->where('id', 'in', [$i1, $i2, $i3])->column('weigh', 'id');
        Assert::assertSame(13, (int)$weights2[$i1]);
        Assert::assertSame(12, (int)$weights2[$i2]);
        Assert::assertSame(11, (int)$weights2[$i3]);
    }

    #[TestDox('import 非 POST、路径穿越、扩展名、文件存在性与附件归属校验')]
    public function test013(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $runCrudImport = self::$ctx['runCrudImport'];
        $invokeImportMethod = self::$ctx['invokeImportMethod'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();

        [$ctrlGet] = $makeCrudTraitCtrl('GET');
        [$kindGet, $msgGet] = $invokeImportMethod($ctrlGet);
        Assert::assertSame('error', $kindGet);
        Assert::assertSame('Invalid parameters', $msgGet);

        $cases = [
            [[], 'Parameter'],
            [['file' => '../../etc/passwd.csv'], 'No results were found'],
            [['file' => "evil\0.csv"], 'No results were found'],
            [['file' => 'a/b:c.csv'], 'No results were found'],
            [['file' => '/uploads/trait_unit_none.txt'], 'Unknown data format'],
            [['file' => '/uploads/trait_unit_not_exists_999.csv'], 'No results were found'],
        ];
        foreach ($cases as [$post, $expectMsg]) {
            [$ctrl] = $makeCrudTraitCtrl('POST', $post);
            [$kind, $msg] = $invokeImportMethod($ctrl);
            Assert::assertSame('error', $kind);
            Assert::assertStringContainsString($expectMsg, $msg);
        }

        $fname = 'trait_unit_noatt_' . bin2hex(random_bytes(4)) . '.csv';
        $path = ROOT_PATH . 'public/uploads/' . $fname;
        try {
            file_put_contents($path, "名称\nItemX\n");
            [$ctrl] = $makeCrudTraitCtrl('POST', ['file' => '/uploads/' . $fname]);
            [$kindNoAtt, $msgNoAtt] = $invokeImportMethod($ctrl);
            Assert::assertSame('error', $kindNoAtt);
            Assert::assertSame('No results were found', $msgNoAtt);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        [$kindOther, $msgOther] = $runCrudImport('csv', static function (string $p): void {
            file_put_contents($p, "名称\nItemY\n");
        }, [], 99002, 99001);
        Assert::assertSame('error', $kindOther);
        Assert::assertSame('No results were found', $msgOther);
    }

    #[TestDox('import CSV comment/name 表头映射、admin_id 自动填充与 dataLimit 安全')]
    public function test014(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $runCrudImport = self::$ctx['runCrudImport'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();

        [$kind, $msg] = $runCrudImport('csv', static function (string $p): void {
            file_put_contents($p, "名称,状态,权重,管理员ID\nItemA,1,50,99001\nItemB,0,60,\n");
        });
        Assert::assertSame('success', $kind, $msg);
        $rowA = Db::table($crudTraitTable)->where('name', 'ItemA')->find();
        Assert::assertNotNull($rowA);
        Assert::assertSame('1', $rowA['status']);
        Assert::assertSame(50, (int)$rowA['weigh']);
        Assert::assertSame(99001, (int)$rowA['admin_id']);
        $rowB = Db::table($crudTraitTable)->where('name', 'ItemB')->find();
        Assert::assertSame('0', $rowB['status']);
        Assert::assertSame(0, (int)$rowB['admin_id'], '空 admin_id 应由未登录态 Auth 填充为 0');

        [$kindName] = $runCrudImport('csv', static function (string $p): void {
            file_put_contents($p, "name,weigh,unknown_col\nItemC,77,999\n");
        }, ['importHeadType' => 'name']);
        Assert::assertSame('success', $kindName);
        $rowC = Db::table($crudTraitTable)->where('name', 'ItemC')->find();
        Assert::assertNotNull($rowC);
        Assert::assertSame(77, (int)$rowC['weigh']);
        Assert::assertSame('1', $rowC['status']);

        [$kindEmpty] = $runCrudImport('csv', static function (string $p): void {
            file_put_contents($p, "name,weigh\n");
        }, ['importHeadType' => 'name']);
        Assert::assertSame('error', $kindEmpty);

        [$kindDeny, $msgDeny] = $runCrudImport('csv', static function (string $p): void {
            file_put_contents($p, "名称,管理员ID\nItemBad,99002\n");
        }, [
            'dataLimit' => 'personal',
        ], 99001, 99001);
        Assert::assertSame('error', $kindDeny);
        Assert::assertSame('You have no permission', $msgDeny);
        Assert::assertSame(0, (int)Db::table($crudTraitTable)->where('name', 'ItemBad')->count());

        [$kindAllow] = $runCrudImport('csv', static function (string $p): void {
            file_put_contents($p, "名称,管理员ID\nItemSelf,99001\n");
        }, [
            'dataLimit' => 'personal',
        ], 99001, 99001);
        Assert::assertSame('success', $kindAllow);
        Assert::assertSame(1, (int)Db::table($crudTraitTable)->where('name', 'ItemSelf')->count());

        $foreignPk = (int)Db::table($crudTraitTable)->insertGetId([
            'admin_id' => 99002, 'name' => 'ForeignPk', 'status' => '1', 'weigh' => 5,
        ]);
        [$kindPkDeny] = $runCrudImport('csv', static function (string $p) use ($foreignPk): void {
            file_put_contents($p, "id,name\n{$foreignPk},PkOverwritten\n");
        }, [
            'dataLimit' => 'personal',
            'importHeadType' => 'name',
        ], 99001, 99001);
        Assert::assertSame('error', $kindPkDeny);
        Assert::assertSame('ForeignPk', Db::table($crudTraitTable)->where('id', $foreignPk)->value('name'));
    }

    #[TestDox('import XLSX 文件读取与字段映射')]
    public function test015(): void
    {
        $crudTraitTable = self::$ctx['crudTraitTable'];
        $crudTraitDbAvailable = self::$ctx['crudTraitDbAvailable'];
        $resetCrudTraitTable = self::$ctx['resetCrudTraitTable'];
        $makeCrudTraitCtrl = self::$ctx['makeCrudTraitCtrl'];
        $invokeCrudTrait = self::$ctx['invokeCrudTrait'];
        $runCrudImport = self::$ctx['runCrudImport'];

        if (!$crudTraitDbAvailable) {
            Assert::markTestSkipped('数据库不可用');
        }
        $resetCrudTraitTable();

        [$kind, $msg] = $runCrudImport('xlsx', static function (string $p): void {
            $book = new Spreadsheet();
            $sheet = $book->getActiveSheet();
            $sheet->setCellValue('A1', 'name');
            $sheet->setCellValue('B1', 'weigh');
            $sheet->setCellValue('A2', 'XlsxRow');
            $sheet->setCellValue('B2', 42);
            (new XlsxWriter($book))->save($p);
        }, ['importHeadType' => 'name']);

        Assert::assertSame('success', $kind, $msg);
        $row = Db::table($crudTraitTable)->where('name', 'XlsxRow')->find();
        Assert::assertNotNull($row);
        Assert::assertSame(42, (int)$row['weigh']);
    }
}
