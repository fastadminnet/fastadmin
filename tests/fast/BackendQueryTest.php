<?php

declare(strict_types=1);

namespace tests;

use app\common\library\QueryParamBuilder;
use app\common\library\SelectPage;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionMethod;
use tests\support\TestCase;
use think\Request;

/**
 * common\BackendQuery 测试套件
 */
final class BackendQueryTest extends TestCase
{
    #[TestDox('QueryParamBuilder 分页边界与排序方向校验')]
    public function test001(): void
    {
        $req = Request::create('http://example.test/list', 'GET', [
            'offset' => -10,
            'limit'  => 0,
        ]);
        [$where, $sort, $order, $offset, $limit, $page] = (new QueryParamBuilder(null, $req))->build();
        Assert::assertSame([], $where);
        Assert::assertSame('id', $sort);
        Assert::assertSame('DESC', $order);
        Assert::assertSame(0, $offset);
        Assert::assertSame(999999, $limit);
        Assert::assertSame(1, $page);

        $req2 = Request::create('http://example.test/list', 'GET', [
            'offset' => 20,
            'limit'  => 10,
            'sort'   => 'create_time,weigh',
            'order'  => 'ASC',
        ]);
        [, $sort2, $order2, $offset2, $limit2, $page2] = (new QueryParamBuilder(null, $req2))->build();
        Assert::assertSame('create_time,weigh', $sort2);
        Assert::assertSame('ASC', $order2);
        Assert::assertSame(20, $offset2);
        Assert::assertSame(10, $limit2);
        Assert::assertSame(3, $page2);

        $req3 = Request::create('http://example.test/list', 'GET', ['order' => 'DESC; DROP TABLE user']);
        \tests\support\TestCase::assertThrows(static function () use ($req3): void {
            (new QueryParamBuilder(null, $req3))->build();
        }, \think\Exception::class, 'invalid order field');
    }

    #[TestDox('QueryParamBuilder 过滤条件、操作符白名单与范围降级')]
    public function test002(): void
    {
        $req = Request::create('http://example.test/list', 'GET', [
            'search' => 'tom',
            'filter' => json_encode([
                'username'    => ' tom ',
                'age'         => '12abc',
                'ids'         => '1,2',
                'range'       => '10,20',
                'rdate'       => '2026-01-01 - 2026-01-02',
                'half'        => ',8',
                'noval'       => '5,',
                'emptystr'    => '""',
                'nullfield'   => 'NULL',
                'bad field;'  => 'hack',
                'ignore_op'   => 'x',
                'tags'        => 'red,blue',
            ], JSON_UNESCAPED_UNICODE),
            'op' => json_encode([
                'username'    => 'LIKE %...%',
                'age'         => '>',
                'ids'         => 'IN',
                'range'       => 'BETWEEN',
                'rdate'       => 'RANGE',
                'half'        => 'BETWEEN',
                'noval'       => 'BETWEEN',
                'emptystr'    => '=',
                'nullfield'   => '=',
                'bad field;'  => '=',
                'ignore_op'   => 'DROP COLUMN',
                'tags'        => 'FIND_IN_SET',
            ]),
        ]);

        [$where, , , , , , , $bind] = (new QueryParamBuilder(null, $req))
            ->setSearchFields('username,nickname')
            ->setDataLimit('auth', 'admin_id', [3, 9])
            ->build();

        Assert::assertSame([
            ['admin_id', 'in', [3, 9]],
            ['username|nickname', 'LIKE', '%tom%'],
            ['username', 'LIKE', '%tom%'],
            ['age', '>', 12],
            ['ids', 'IN', ['1', '2']],
            ['range', 'BETWEEN', ['10', '20']],
            ['rdate', 'BETWEEN TIME', ['2026-01-01', '2026-01-02']],
            ['half', '<=', '8'],
        ], array_slice($where, 0, 8));

        // noval 右侧为空降级 >=，emptystr 归一化为 = ''，NULL 转为 not/null 关键字，非法字段和非法操作符被跳过
        $strings = array_filter($where, 'is_array');
        $flatFields = array_column($strings, 0);
        Assert::assertTrue(in_array('noval', $flatFields, true));
        Assert::assertFalse(in_array('ignore_op', $flatFields, true));
        Assert::assertFalse(in_array('bad field;', $flatFields, true));

        $expectedTail = [
            ['noval', '>=', '5'],
            ['emptystr', '=', ''],
            ['nullfield', 'null'],
        ];
        $normalTail = array_values(array_filter(
            array_filter($where, 'is_array'),
            static fn (array $row): bool => in_array($row[0], ['noval', 'emptystr', 'nullfield'], true)
        ));
        Assert::assertSame($expectedTail, $normalTail);

        $rawFindInSet = array_values(array_filter($where, 'is_string'));
        Assert::assertSame(2, count($rawFindInSet));
        Assert::assertMatchesRegularExpression('/^FIND_IN_SET\(:item_\d+_0, `tags`\)$/', $rawFindInSet[0]);
        Assert::assertSame(['red', 'blue'], array_values($bind));
    }

    #[TestDox('QueryParamBuilder 绑定参数不直接拼接用户输入')]
    public function test003(): void
    {
        $payload = "1,2'); DROP TABLE fa_user; --";
        $req = Request::create('http://example.test/list', 'GET', [
            'filter' => json_encode(['tags' => $payload]),
            'op'     => json_encode(['tags' => 'FIND_IN_SET']),
        ]);
        [$where, , , , , , , $bind] = (new QueryParamBuilder(null, $req))->build();
        $raw = array_values(array_filter($where, 'is_string'));
        foreach ($raw as $sqlFragment) {
            Assert::assertStringNotContainsString('DROP', $sqlFragment);
        }
        Assert::assertStringContainsString('DROP', implode(',', $bind));
    }

    #[TestDox('QueryParamBuilder 真实模型生成闭包条件并可在数据库执行')]
    public function test004(): void
    {
        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用');
        }
        $model = new \app\common\model\User();
        $req = Request::create('http://example.test/user/index', 'GET', [
            'search' => 'test',
            'filter' => json_encode(['id' => '0']),
            'op'     => json_encode(['id' => '>']),
            'sort'   => 'id',
            'order'  => 'DESC',
            'limit'  => 5,
        ]);
        [$where, $sort, $order, $offset, $limit] = (new QueryParamBuilder($model, $req))
            ->setSearchFields('username,email')
            ->build();
        Assert::assertTrue(is_callable($where));
        Assert::assertSame('id', $sort);
        Assert::assertSame('DESC', $order);
        Assert::assertSame(0, $offset);
        Assert::assertSame(5, $limit);

        $rows = (new \app\common\model\User())->where($where)->limit($limit)->select();
        Assert::assertTrue(count($rows) <= 5);
    }

    #[TestDox('SelectPage 严格校验显示字段、搜索字段与自定义条件')]
    public function test005(): void
    {
        $model = new class () {
            public function getTableFields(): array
            {
                return ['id', 'username', 'status', 'weigh'];
            }
        };
        $sp = new SelectPage($model, '*');

        \tests\support\TestCase::assertThrows(static function () use ($sp): void {
            $sp->execute(['showField' => 'username; DROP TABLE user', 'keyField' => 'id']);
        }, \think\Exception::class, 'Invalid parameters');

        \tests\support\TestCase::assertThrows(static function () use ($sp): void {
            $sp->execute(['showField' => 'username', 'keyField' => 'id', 'searchField' => ['password']]);
        }, \think\Exception::class);

        \tests\support\TestCase::assertThrows(static function () use ($sp): void {
            $sp->execute(['showField' => 'username', 'keyField' => 'id', 'custom' => ['status' => ['NOT REAL OP', 1]]]);
        }, \think\Exception::class);

        \tests\support\TestCase::assertThrows(static function () use ($sp): void {
            $sp->execute(['showField' => 'username', 'keyField' => 'id', 'custom' => ['nonexistent_col' => '1']]);
        }, \think\Exception::class);
    }

    #[TestDox('SelectPage 排序白名单与结果敏感字段剔除/HTML转义')]
    public function test006(): void
    {
        $model = new class () {
            public function getTableFields(): array
            {
                return ['id', 'username', 'weigh'];
            }
        };
        $sp = new SelectPage($model, '*');

        $orderMethod = new ReflectionMethod($sp, 'buildOrder');
        $orderMethod->setAccessible(true);
        $order = $orderMethod->invoke($sp, [
            ['weigh', 'asc'],
            ['id', 'desc'],
            ['username', 'INVALID_DIR'],
            ['not_in_table', 'ASC'],
            ['incomplete'],
        ]);
        Assert::assertSame(['weigh' => 'ASC', 'id' => 'DESC', 'username' => 'DESC'], $order);

        $listMethod = new ReflectionMethod($sp, 'buildResultList');
        $listMethod->setAccessible(true);
        $rows = $listMethod->invoke($sp, [[
            'id'       => 7,
            'username' => '<b>bold</b>',
            'password' => 'secret-hash',
            'salt'     => 'secret-salt',
            'pid'      => 3,
        ]], 'username', 'id');

        Assert::assertSame('7', $rows[0]['id']);
        Assert::assertSame('&lt;b&gt;bold&lt;/b&gt;', $rows[0]['username']);
        Assert::assertFalse(array_key_exists('password', $rows[0]));
        Assert::assertFalse(array_key_exists('salt', $rows[0]));
    }

    #[TestDox('SelectPage 数据限制在数据库查询中生效')]
    public function test007(): void
    {
        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用');
        }
        $model = new \app\common\model\User();
        $sp = new SelectPage($model, 'id,username');
        $res = $sp->execute([
            'showField'  => 'username',
            'keyField'   => 'id',
            'pageNumber' => 1,
            'pageSize'   => 5,
        ]);
        Assert::assertTrue(is_int($res['total']));
        Assert::assertTrue(is_array($res['list']));
        if ($res['total'] > 0 && $res['list']) {
            Assert::assertTrue(array_key_exists('id', $res['list'][0]));
            Assert::assertTrue(array_key_exists('username', $res['list'][0]));
            Assert::assertFalse(array_key_exists('password', $res['list'][0]));
        }

        $restricted = new SelectPage(new \app\common\model\User(), 'id,username');
        $restricted->setDataLimit(true, 'id', [-99999999]);
        $res2 = $restricted->execute([
            'showField'  => 'username',
            'keyField'   => 'id',
            'pageNumber' => 1,
            'pageSize'   => 5,
        ]);
        Assert::assertSame(0, $res2['total']);
        Assert::assertSame([], $res2['list']);
    }
}
