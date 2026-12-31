<?php

declare(strict_types=1);

namespace tests;

use app\api\library\ExceptionHandle;
use app\common\controller\Api;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\ApiStubs;
use tests\support\TestCase;
use think\Config;
use think\Cookie;
use think\exception\HttpException;
use think\exception\ValidateException;

/**
 * common\Api 测试套件
 */
final class ApiBaseTest extends TestCase
{
    protected bool $isolateCache = true;

    #[TestDox('统一响应格式：code/msg/time/data 结构、HTTP 状态码推导与 statuscode 覆盖')]
    public function test001(): void
    {
        $make = static fn () => new class () extends Api {
            public function __construct()
            {
            }

            public function callSuccess($msg = '', $data = null, $code = 1): void
            {
                $this->success($msg, $data, $code);
            }

            public function callError($msg = '', $data = null, $code = 0, $header = []): void
            {
                $this->error($msg, $data, $code, null, $header);
            }
        };

        $r1 = ApiStubs::capture(static fn () => $make()->callSuccess('done', ['k' => 'v']));
        Assert::assertSame(200, $r1['status']);
        Assert::assertSame(1, $r1['json']['code']);
        Assert::assertSame('done', $r1['json']['msg']);
        Assert::assertSame(['k' => 'v'], $r1['json']['data']);
        Assert::assertSame(['code', 'msg', 'time', 'data'], array_keys($r1['json']));

        $r2 = ApiStubs::capture(static fn () => $make()->callError('biz fail'));
        Assert::assertSame(200, $r2['status'], 'code=0 映射 HTTP 200');
        Assert::assertSame(0, $r2['json']['code']);

        $r3 = ApiStubs::capture(static fn () => $make()->callError('unauthorized', null, 401));
        Assert::assertSame(401, $r3['status']);
        Assert::assertSame(401, $r3['json']['code']);

        $r4 = ApiStubs::capture(static fn () => $make()->callError('custom biz code', null, 12050));
        Assert::assertSame(200, $r4['status'], '业务码 >=1000 时 HTTP 状态码保持 200');
        Assert::assertSame(12050, $r4['json']['code']);

        $r5 = ApiStubs::capture(
            static fn () => $make()->callError('teapot', null, 500, ['statuscode' => 418, 'X-Trace' => 'ok'])
        );
        Assert::assertSame(418, $r5['status'], 'statuscode 响应头可覆盖 HTTP 状态码');
        Assert::assertSame(500, $r5['json']['code']);
        $headers = $r5['response']->getHeader();
        Assert::assertSame('ok', $headers['X-Trace'] ?? $headers['x-trace'] ?? null);
        Assert::assertFalse(isset($headers['statuscode']), 'statuscode 头不应透传给客户端');
    }

    #[TestDox('Api 基类登录检查、权限检查、Token 读取优先级与过滤器')]
    public function test002(): void
    {
        $req1 = ApiStubs::request('GET', [], 'demo', 'index');
        $auth1 = ApiStubs::auth($req1);
        $res1 = ApiStubs::run(Api::class, $req1, $auth1);
        Assert::assertSame(401, $res1['status']);
        Assert::assertSame(__('Please login first'), $res1['json']['msg']);
        Assert::assertSame('demo/index', $auth1->uri);
        Assert::assertSame(1, count($auth1->initTokens));

        $req2 = ApiStubs::request('GET', [], 'demo', 'index');
        $auth2 = ApiStubs::auth($req2);
        $auth2->loginFlag = true;
        $auth2->checkResult = false;
        $res2 = ApiStubs::run(Api::class, $req2, $auth2);
        Assert::assertSame(403, $res2['status']);
        Assert::assertSame(__('You have no permission'), $res2['json']['msg']);

        $req3 = ApiStubs::request('POST', ['name' => '  <b>Tom</b> & "jerry"  '], 'demo', 'index');
        $auth3 = ApiStubs::auth($req3);
        $auth3->loginFlag = true;
        $auth3->checkResult = true;
        ApiStubs::withEnv($req3, $auth3, null, static function () use ($req3): void {
            new Api($req3);
        });
        Assert::assertSame(
            'Tom &amp; &quot;jerry&quot;',
            $req3->post('name'),
            '默认 trim,strip_tags,htmlspecialchars 过滤生效'
        );

        Cookie::set('token', 'cookie-token');
        try {
            $reqH = ApiStubs::request(
                'POST',
                ['token' => 'param-token'],
                'user',
                'profile',
                ['HTTP_TOKEN' => 'header-token']
            );
            $authH = ApiStubs::auth($reqH);
            ApiStubs::run(Api::class, $reqH, $authH);
            Assert::assertSame(['header-token'], $authH->initTokens);

            $reqP = ApiStubs::request('POST', ['token' => 'param-token'], 'user', 'profile');
            $authP = ApiStubs::auth($reqP);
            ApiStubs::run(Api::class, $reqP, $authP);
            Assert::assertSame(['param-token'], $authP->initTokens);

            $reqC = ApiStubs::request('POST', [], 'user', 'profile');
            $authC = ApiStubs::auth($reqC);
            ApiStubs::run(Api::class, $reqC, $authC);
            Assert::assertSame(['cookie-token'], $authC->initTokens);
        } finally {
            Cookie::delete('token');
        }

        $reqN = ApiStubs::request('POST', ['token' => 'optional-tok'], 'index', 'index');
        $authN = ApiStubs::auth($reqN);
        $authN->loginFlag = false;
        $resN = ApiStubs::run(\app\api\controller\Index::class, $reqN, $authN, static fn ($c) => $c->index());
        Assert::assertSame(200, $resN['status']);
        Assert::assertSame(1, $resN['json']['code']);
        Assert::assertSame(['optional-tok'], $authN->initTokens);
    }

    #[TestDox('CORS 跨域白名单与 IP 黑名单拦截')]
    public function test003(): void
    {
        $origOrigin = $_SERVER['HTTP_ORIGIN'] ?? null;
        $origMethod = $_SERVER['REQUEST_METHOD'] ?? null;
        $origCorsDomain = config('fastadmin.cors_request_domain');
        $origForbidden = config('site.forbiddenip');

        try {
            Config::set('fastadmin.cors_request_domain', 'allowed.example.com');
            $_SERVER['HTTP_ORIGIN'] = 'http://evil.example.com';
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $req = ApiStubs::request('POST', [], 'index', 'index');
            $auth = ApiStubs::auth($req);
            $res = ApiStubs::run(\app\api\controller\Index::class, $req, $auth);
            Assert::assertSame(403, $res['status'], '非白名单 Origin 应被跨域检测拦截');

            unset($_SERVER['HTTP_ORIGIN']);
            Config::set('site.forbiddenip', '203.0.113.5');
            $reqIp = ApiStubs::request('POST', [], 'index', 'index', ['REMOTE_ADDR' => '203.0.113.5']);
            $authIp = ApiStubs::auth($reqIp);
            $resIp = ApiStubs::run(\app\api\controller\Index::class, $reqIp, $authIp);
            Assert::assertSame(403, $resIp['status'], '命中 forbiddenip 黑名单应返回 403');
        } finally {
            if ($origOrigin !== null) {
                $_SERVER['HTTP_ORIGIN'] = $origOrigin;
            } else {
                unset($_SERVER['HTTP_ORIGIN']);
            }
            if ($origMethod !== null) {
                $_SERVER['REQUEST_METHOD'] = $origMethod;
            } else {
                unset($_SERVER['REQUEST_METHOD']);
            }
            Config::set('fastadmin.cors_request_domain', $origCorsDomain);
            Config::set('site.forbiddenip', $origForbidden);
        }
    }

    #[TestDox('API 限流：开关、通配符豁免、窗口阈值 429 响应头与用户维度隔离')]
    public function test004(): void
    {
        // 关闭限流时不拦截
        $off = ApiStubs::withFastadminConfig(
            ['api_rate_limit' => false, 'api_rate_limit_max' => 1],
            static function (): bool {
                return ApiStubs::withCache(static function (): bool {
                    for ($i = 0; $i < 5; $i++) {
                        $req = ApiStubs::request('GET', [], 'index', 'index', ['REMOTE_ADDR' => '198.51.100.1']);
                        $r = ApiStubs::run(
                            \app\api\controller\Index::class,
                            $req,
                            ApiStubs::auth($req),
                            static fn ($c) => $c->index()
                        );
                        if ($r['status'] !== 200) {
                            return false;
                        }
                    }
                    return true;
                });
            }
        );
        Assert::assertTrue($off);

        // max=2 窗口限流：前两次放行，第三次 429 且带 Retry-After / X-RateLimit 头
        $resList = ApiStubs::withFastadminConfig([
            'api_rate_limit' => true,
            'api_rate_limit_max' => 2,
            'api_rate_limit_window' => 60,
            'api_rate_limit_exclude' => '',
        ], static function (): array {
            return ApiStubs::withCache(static function (): array {
                $out = [];
                for ($i = 0; $i < 3; $i++) {
                    $req = ApiStubs::request('GET', [], 'index', 'index', ['REMOTE_ADDR' => '198.51.100.2']);
                    $out[] = ApiStubs::run(
                        \app\api\controller\Index::class,
                        $req,
                        ApiStubs::auth($req),
                        static fn ($c) => $c->index()
                    );
                }
                return $out;
            });
        });
        Assert::assertSame(200, $resList[0]['status']);
        Assert::assertSame(200, $resList[1]['status']);
        $third = $resList[2];
        Assert::assertSame(429, $third['status']);
        Assert::assertSame(429, $third['json']['code']);
        Assert::assertSame(__('Too many requests, please try again later'), $third['json']['msg']);
        Assert::assertGreaterThan(0, (int)$third['json']['data']['retry_after']);
        $headers = $third['response']->getHeader();
        $lowerHeaders = array_change_key_case($headers, CASE_LOWER);
        Assert::assertSame('2', (string)$lowerHeaders['x-ratelimit-limit']);
        Assert::assertSame('0', (string)$lowerHeaders['x-ratelimit-remaining']);
        Assert::assertTrue(isset($lowerHeaders['retry-after']) && isset($lowerHeaders['x-ratelimit-reset']));

        // 已登录按 user:id 分桶：用户 901 第二次触发 429，但同 IP 的用户 902 和匿名 IP 桶互不影响
        $bucketResults = ApiStubs::withFastadminConfig([
            'api_rate_limit' => true,
            'api_rate_limit_max' => 1,
            'api_rate_limit_window' => 60,
            'api_rate_limit_exclude' => 'demo/*',
        ], static function (): array {
            return ApiStubs::withCache(static function (): array {
                $runUser = static function (int $uid): array {
                    $req = ApiStubs::request('POST', [], 'user', 'login', ['REMOTE_ADDR' => '198.51.100.3']);
                    $auth = ApiStubs::auth($req);
                    $auth->loginFlag = true;
                    $auth->id = $uid;
                    // 只测试限流分支：超过限流后应在进入 User::login 之前返回 429
                    return ApiStubs::run(\app\api\controller\User::class, $req, $auth, static fn ($c) => $c->login());
                };

                $u1First = $runUser(901);
                $u1Second = $runUser(901);
                $u2First = $runUser(902);

                // exclude 通配符：demo/* 即使超过 max=1 也全部豁免
                $demoReq1 = ApiStubs::request('GET', [], 'demo', 'test1', ['REMOTE_ADDR' => '198.51.100.4']);
                $demoReq2 = ApiStubs::request('GET', [], 'demo', 'test1', ['REMOTE_ADDR' => '198.51.100.4']);
                $d1 = ApiStubs::run(
                    \app\api\controller\Demo::class,
                    $demoReq1,
                    ApiStubs::auth($demoReq1),
                    static fn ($c) => $c->test1()
                );
                $d2 = ApiStubs::run(
                    \app\api\controller\Demo::class,
                    $demoReq2,
                    ApiStubs::auth($demoReq2),
                    static fn ($c) => $c->test1()
                );

                return [$u1First, $u1Second, $u2First, $d1, $d2];
            });
        });

        Assert::assertSame(200, $bucketResults[0]['status'], '用户 901 首次请求应放行（业务参数错误属于正常进入业务）');
        Assert::assertSame(429, $bucketResults[1]['status'], '用户 901 第二次请求超出配额应限流 429');
        Assert::assertSame(200, $bucketResults[2]['status'], '同 IP 的用户 902 拥有独立限流配额');
        Assert::assertSame(200, $bucketResults[3]['status']);
        Assert::assertSame(200, $bucketResults[4]['status'], 'exclude 通配符 demo/* 应豁免限流');
    }

    #[TestDox('beforeAction 前置操作 only/except 数组与逗号字符串匹配')]
    public function test005(): void
    {
        $make = static function (string $action) {
            $req = ApiStubs::request('GET', [], 'demo', $action);
            return new class ($req) extends Api {
                public array $log = [];

                public function __construct($req)
                {
                    $this->request = $req;
                }

                public function hook(): void
                {
                    $this->log[] = 'hook';
                }
            };
        };

        $c1 = $make('edit');
        ApiStubs::callProtected($c1, 'beforeAction', ['hook', ['only' => 'index,edit']]);
        Assert::assertSame(['hook'], $c1->log);

        $c2 = $make('add');
        ApiStubs::callProtected($c2, 'beforeAction', ['hook', ['only' => ['edit']]]);
        Assert::assertSame([], $c2->log);

        $c3 = $make('edit');
        ApiStubs::callProtected($c3, 'beforeAction', ['hook', ['except' => 'edit']]);
        Assert::assertSame([], $c3->log);

        $c4 = $make('index');
        ApiStubs::callProtected($c4, 'beforeAction', ['hook', ['except' => 'edit']]);
        Assert::assertSame(['hook'], $c4->log);
    }

    #[TestDox('validate 规则/消息/批量/回调与 failException 分支')]
    public function test006(): void
    {
        $ctrl = new class () extends Api {
            public function __construct()
            {
            }

            public function runValidate($data, $rule, $msg = [], $batch = false, $callback = null)
            {
                return $this->validate($data, $rule, $msg, $batch, $callback);
            }

            public function setFailException(bool $flag): void
            {
                $this->validateFailException($flag);
            }
        };

        $rules = ['name' => 'require|min:3', 'age' => 'integer|between:1,10'];
        Assert::assertSame(true, $ctrl->runValidate(['name' => 'Tom', 'age' => 5], $rules));
        $err = $ctrl->runValidate(['name' => 'a', 'age' => 99], $rules);
        Assert::assertTrue(is_string($err));

        $customErr = $ctrl->runValidate(['name' => 'a'], $rules, ['name.min' => '名称太短啦']);
        Assert::assertSame('名称太短啦', $customErr);

        $batchErr = $ctrl->runValidate(['name' => 'a', 'age' => 99], $rules, [], true);
        Assert::assertTrue(is_array($batchErr) || is_string($batchErr));
        Assert::assertStringContainsString('age', json_encode($batchErr, JSON_UNESCAPED_UNICODE));

        $called = false;
        $cb = static function ($v, &$data) use (&$called): void {
            $called = true;
            $data['age'] = 3;
        };
        Assert::assertSame(true, $ctrl->runValidate(['name' => 'Tom', 'age' => 'bad'], $rules, [], false, $cb));
        Assert::assertTrue($called);

        $ctrl->setFailException(true);
        \tests\support\TestCase::assertThrows(
            static fn () => $ctrl->runValidate(['name' => 'a'], $rules),
            ValidateException::class
        );
        $ctrl->setFailException(false);
    }

    #[TestDox('API token() CSRF 校验拒绝伪造与重放')]
    public function test007(): void
    {
        $token = ApiStubs::request('GET')->token();

        $makeCtrl = static function (string $tok) {
            $req = ApiStubs::request('POST', ['__token__' => $tok], 'user', 'profile');
            $req->post(['__token__' => $tok]);
            return new class ($req) extends Api {
                public function __construct($req)
                {
                    $this->request = $req;
                }

                public function callToken(): void
                {
                    $this->token();
                }
            };
        };

        // 首次合法 token 通过并轮换
        $makeCtrl($token)->callToken();
        // 同一 token 重放被拒绝并附带新 token
        $rReplay = ApiStubs::capture(static fn () => $makeCtrl($token)->callToken());
        Assert::assertSame(0, $rReplay['json']['code']);
        $replayToken = $rReplay['json']['data']['__token__'] ?? null;
        Assert::assertTrue(is_string($replayToken) && $replayToken !== '');
        // 伪造 token 被拒绝
        $rForged = ApiStubs::capture(static fn () => $makeCtrl('forged-token-xyz')->callToken());
        Assert::assertSame(0, $rForged['json']['code']);
    }

    #[TestDox('ExceptionHandle 生产环境不泄露内部异常、转换验证与 Http 异常')]
    public function test008(): void
    {
        $origDebug = Config::get('app_debug');
        Config::set('app_debug', false);
        try {
            $handler = new ExceptionHandle();

            $r1 = $handler->render(new \Exception('sensitive internal sql error'));
            $j1 = json_decode($r1->getContent(), true);
            Assert::assertSame(500, $r1->getCode());
            Assert::assertSame(500, $j1['code']);
            Assert::assertSame('An error occurred', $j1['msg']);
            Assert::assertNull($j1['data']);
            Assert::assertStringNotContainsString('sensitive', $r1->getContent(), '内部异常详情不得泄露给客户端');

            $r2 = $handler->render(new ValidateException('手机号格式错误'));
            $j2 = json_decode($r2->getContent(), true);
            Assert::assertSame(200, $r2->getCode());
            Assert::assertSame(0, $j2['code']);
            Assert::assertSame('手机号格式错误', $j2['msg']);

            $r3 = $handler->render(new HttpException(404, 'secret route detail'));
            $j3 = json_decode($r3->getContent(), true);
            Assert::assertSame(404, $r3->getCode());
            Assert::assertSame(404, $j3['code']);
            Assert::assertSame('An error occurred', $j3['msg']);

            $r4 = $handler->render(new HttpException(503, 'service down'));
            Assert::assertSame(503, $r4->getCode());
            Assert::assertSame(503, json_decode($r4->getContent(), true)['code']);
        } finally {
            Config::set('app_debug', $origDebug);
        }
    }
}
