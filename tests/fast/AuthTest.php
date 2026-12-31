<?php

declare(strict_types=1);

namespace tests;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use tests\support\TestCase;
use think\Db;
use think\Request;

/**
 * fast\Auth 测试套件
 */
final class AuthTest extends TestCase
{
    #[TestDox('arrayToLower 递归转换键和字符串值')]
    public function test001(): void
    {
        $auth = new \fast\Auth();
        $method = new ReflectionMethod($auth, 'arrayToLower');
        $method->setAccessible(true);

        $input = [
            'TYPE' => 'AbC',
            'Nested' => ['Key' => 'VaL', 2 => 'XyZ'],
            0 => 'MiXeD',
            'Number' => 10,
            'Flag' => true,
        ];
        $expected = [
            'type' => 'abc',
            'nested' => ['key' => 'val', 2 => 'xyz'],
            0 => 'mixed',
            'number' => 10,
            'flag' => true,
        ];
        Assert::assertSame($expected, $method->invoke($auth, $input));
        Assert::assertSame('abc', $method->invoke($auth, 'AbC'));
        Assert::assertSame(123, $method->invoke($auth, 123));
    }

    #[TestDox('关闭 auth_on 时直接放行')]
    public function test002(): void
    {
        $auth = new \fast\Auth();
        $prop = new ReflectionProperty($auth, 'config');
        $prop->setAccessible(true);
        $config = $prop->getValue($auth);
        $config['auth_on'] = 0;
        $prop->setValue($auth, $config);

        Assert::assertTrue($auth->check('any_nonexistent_rule', 999999));
        Assert::assertTrue($auth->check('a,b', 999999, 'and'));

        // 恢复默认配置，避免影响其它用例
        $config['auth_on'] = 1;
        $prop->setValue($auth, $config);
    }

    #[TestDox('instance 返回单例')]
    public function test003(): void
    {
        Assert::assertSame(\fast\Auth::instance(), \fast\Auth::instance());
    }

    #[TestDox('数据库权限数据：分组、规则、条件、URL 参数与 or/and')]
    public function test004(): void
    {
        if (!fast_test_db_available()) {
            Assert::markTestSkipped('数据库不可用');
        }

        $uid = 990101;
        $groupId = 990101;
        $now = time();

        try {
            // 清理可能残留的旧数据
            $cleanup = static function () use ($uid, $groupId): void {
                Db::name('auth_group_access')->where('uid', $uid)->delete();
                Db::name('user')->where('id', $uid)->delete();
                Db::name('auth_group')->where('id', $groupId)->delete();
                Db::name('auth_rule')->where('id', 'in', [990101, 990102, 990103, 990104])->delete();
            };
            $cleanup();

            // 测试用户（condition 规则使用 score 字段）
            Db::name('user')->insert([
                'id'                        => $uid,
                'group_id'                  => 0,
                'username'                  => 'fasttest_auth_user',
                'nickname'                  => 'FastTest',
                'password'                  => 'x',
                'salt'                      => 'x',
                'email'                     => 'fasttest_auth@example.com',
                'mobile'                    => '13900009901',
                'avatar'                    => '',
                'level'                     => 1,
                'gender'                    => 0,
                'company'                   => '',
                'website'                   => '',
                'address'                   => '',
                'money'                     => 0,
                'score'                     => 10,
                'successions'               => 1,
                'maxsuccessions'            => 1,
                'loginfailure'              => 0,
                'status'                    => 'normal',
                'verification'              => '',
                'dingpiao_parent_user_id'   => 0,
                'dingpiao_openid'           => '',
                'dingpiao_first_order'      => 0,
                'createtime'                => $now,
                'updatetime'                => $now,
            ]);

            // 测试规则
            $rules = [
                [990101, 'fasttest_simple', '简单规则', ''],
                [990102, 'fasttest_condition', '条件规则', '{score}>5'],
                [990103, 'fasttest_url?type=1&x=2', 'URL参数规则', ''],
                [990104, 'fasttest_condition_false', '不满足条件规则', '{score}>100'],
            ];
            foreach ($rules as [$id, $name, $title, $condition]) {
                Db::name('auth_rule')->insert([
                    'id'        => $id,
                    'type'      => 'file',
                    'pid'       => 0,
                    'name'      => $name,
                    'title'     => $title,
                    'condition' => $condition,
                    'ismenu'    => 0,
                    'weigh'     => 0,
                    'status'    => 'normal',
                ]);
            }

            // 测试用户组
            Db::name('auth_group')->insert([
                'id'         => $groupId,
                'pid'        => 0,
                'name'       => 'FastTestGroup',
                'rules'      => '990101,990102,990103,990104',
                'createtime' => $now,
                'updatetime' => $now,
                'status'     => 'normal',
            ]);

            // 用户-用户组关系
            Db::name('auth_group_access')->insert(['uid' => $uid, 'group_id' => $groupId]);

            $auth = new \fast\Auth();

            // getGroups / getRuleIds
            $groups = $auth->getGroups($uid);
            Assert::assertSame(1, count($groups));
            Assert::assertSame(990101, (int)$groups[0]['group_id']);
            Assert::assertSame([], $auth->getGroups("x' OR '1'='1"));
            Assert::assertSame(['990101', '990102', '990103', '990104'], $auth->getRuleIds($uid));

            // getRuleList：条件规则过滤
            $ruleList = $auth->getRuleList($uid);
            Assert::assertTrue(in_array('fasttest_simple', $ruleList, true), '应包含无条件的规则');
            Assert::assertTrue(in_array('fasttest_condition', $ruleList, true), '应包含满足条件的规则');
            Assert::assertTrue(in_array('fasttest_url?type=1&x=2', $ruleList, true), '应包含 URL 规则名');
            Assert::assertTrue(!in_array('fasttest_condition_false', $ruleList, true), '不满足条件的规则应被过滤');

            // check：普通模式
            Assert::assertTrue($auth->check('fasttest_simple', $uid));
            Assert::assertTrue($auth->check('FASTTEST_SIMPLE', $uid), '规则名不区分大小写');
            Assert::assertFalse($auth->check('fasttest_missing', $uid));
            Assert::assertTrue($auth->check('fasttest_simple,fasttest_missing', $uid, 'or'));
            Assert::assertFalse($auth->check('fasttest_simple,fasttest_missing', $uid, 'and'));
            Assert::assertTrue($auth->check(['fasttest_simple', 'fasttest_condition'], $uid, 'and', 'normal'));
            Assert::assertFalse($auth->check(['fasttest_simple', 'fasttest_condition_false'], $uid, 'and', 'normal'));
            Assert::assertFalse($auth->check('fasttest_condition_false', $uid, 'or', 'normal'));
            Assert::assertTrue($auth->check('fasttest_url?type=1&x=2', $uid, 'or', 'normal'));

            // URL 模式：解析规则中的 query 参数并匹配请求参数
            $request = Request::instance();
            $reflection = new ReflectionClass($request);
            $propNames = ['get', 'param', 'mergeParam', 'route'];
            $original = [];
            foreach ($propNames as $propName) {
                if ($reflection->hasProperty($propName)) {
                    $p = $reflection->getProperty($propName);
                    $p->setAccessible(true);
                    $original[$propName] = $p->getValue($request);
                }
            }
            $setRequestProps = static function (array $get) use ($request, $reflection): void {
                foreach (['get' => $get, 'param' => [], 'mergeParam' => false, 'route' => []] as $name => $value) {
                    if ($reflection->hasProperty($name)) {
                        $p = $reflection->getProperty($name);
                        $p->setAccessible(true);
                        $p->setValue($request, $value);
                    }
                }
            };

            try {
                $setRequestProps(['type' => '1', 'x' => '2']);
                Assert::assertTrue($auth->check('fasttest_url', $uid), 'URL 参数完全匹配应通过');
                Assert::assertTrue($auth->check('FASTTEST_URL', $uid), 'URL 规则名大小写不敏感');

                $setRequestProps(['type' => '1', 'x' => '3']);
                Assert::assertFalse($auth->check('fasttest_url', $uid), 'URL 参数不匹配应拒绝');

                $setRequestProps(['type' => '1', 'x' => '2', 'extra' => 'yes']);
                Assert::assertTrue($auth->check('fasttest_url', $uid), '额外请求参数不影响匹配');

                $setRequestProps(['TYPE' => '1', 'X' => '2']);
                Assert::assertTrue($auth->check('fasttest_url', $uid), '参数键值大小写不敏感');
            } finally {
                foreach ($original as $name => $value) {
                    $p = $reflection->getProperty($name);
                    $p->setAccessible(true);
                    $p->setValue($request, $value);
                }
            }
        } finally {
            $cleanup();
        }
    }
}
