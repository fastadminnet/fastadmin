<?php

declare(strict_types=1);

namespace tests;

use app\api\controller\Common as ApiCommon;
use app\api\controller\Demo as ApiDemo;
use app\api\controller\Index as ApiIndex;
use app\api\controller\Token as ApiToken;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use tests\support\ApiStubs;
use tests\support\TestCase;
use think\Config;

/**
 * api\PublicControllers 测试套件
 */
final class ApiCommonTest extends TestCase
{
    protected bool $isolateCache = true;

    #[TestDox('Index 首页接口无需登录直接返回成功 JSON')]
    public function test001(): void
    {
        $req = ApiStubs::request('GET', [], 'index', 'index');
        $auth = ApiStubs::auth($req);
        $res = ApiStubs::run(ApiIndex::class, $req, $auth, static fn ($c) => $c->index());
        Assert::assertSame(200, $res['status']);
        Assert::assertSame(1, $res['json']['code']);
        Assert::assertSame('请求成功', $res['json']['msg']);
        Assert::assertNull($res['json']['data']);
        Assert::assertSame([], $auth->initTokens, 'noNeedLogin 未命中携带 token 时无需初始化 Token');
    }

    #[TestDox('Demo 接口的 noNeedLogin/noNeedRight 矩阵与参数透传')]
    public function test002(): void
    {
        // test 与 test1 在 noNeedLogin 中，未登录可访问
        $req1 = ApiStubs::request('POST', ['id' => '5', 'name' => '  Alice  '], 'demo', 'test');
        $r1 = ApiStubs::run(ApiDemo::class, $req1, ApiStubs::auth($req1), static fn ($c) => $c->test());
        Assert::assertSame(200, $r1['status']);
        Assert::assertSame(1, $r1['json']['code']);
        Assert::assertSame('返回成功', $r1['json']['msg']);
        Assert::assertSame('5', (string)$r1['json']['data']['id']);
        Assert::assertSame('Alice', $r1['json']['data']['name'], '参数经 trim 过滤');

        $req2 = ApiStubs::request('POST', [], 'demo', 'test1');
        $r2 = ApiStubs::run(ApiDemo::class, $req2, ApiStubs::auth($req2), static fn ($c) => $c->test1());
        Assert::assertSame('test1', $r2['json']['data']['action']);

        // test2 需要登录但无需鉴权
        $req3 = ApiStubs::request('POST', [], 'demo', 'test2');
        $r3 = ApiStubs::run(ApiDemo::class, $req3, ApiStubs::auth($req3), static fn ($c) => $c->test2());
        Assert::assertSame(401, $r3['status']);

        $req4 = ApiStubs::request('POST', [], 'demo', 'test2');
        $auth4 = ApiStubs::auth($req4);
        $auth4->loginFlag = true;
        $auth4->checkResult = false;
        $r4 = ApiStubs::run(ApiDemo::class, $req4, $auth4, static fn ($c) => $c->test2());
        Assert::assertSame(200, $r4['status']);
        Assert::assertSame('test2', $r4['json']['data']['action'], 'noNeedRight 命中的 test2 不应检查权限');

        // test3 需要登录且需要鉴权
        $req5 = ApiStubs::request('POST', [], 'demo', 'test3');
        $auth5 = ApiStubs::auth($req5);
        $auth5->loginFlag = true;
        $auth5->checkResult = false;
        $r5 = ApiStubs::run(ApiDemo::class, $req5, $auth5, static fn ($c) => $c->test3());
        Assert::assertSame(403, $r5['status']);

        $req6 = ApiStubs::request('POST', [], 'demo', 'test3');
        $auth6 = ApiStubs::auth($req6);
        $auth6->loginFlag = true;
        $auth6->checkResult = true;
        $r6 = ApiStubs::run(ApiDemo::class, $req6, $auth6, static fn ($c) => $c->test3());
        Assert::assertSame(200, $r6['status']);
        Assert::assertSame('test3', $r6['json']['data']['action']);
    }

    #[TestDox('Token 接口强制 POST 与登录，check/refresh 使用隔离的 Token 存储')]
    public function test003(): void
    {
        $driver = ApiStubs::tokenDriver();
        $driver->set('tok_old_1', 42, 3600);

        // 未登录返回 401
        $reqNoLogin = ApiStubs::request('POST', [], 'token', 'check');
        $rNoLogin = ApiStubs::run(
            ApiToken::class,
            $reqNoLogin,
            ApiStubs::auth($reqNoLogin),
            static fn ($c) => $c->check(),
            $driver
        );
        Assert::assertSame(401, $rNoLogin['status']);

        // 已登录但非 POST 返回请求错误
        $reqGet = ApiStubs::request('GET', [], 'token', 'check');
        $authGet = ApiStubs::auth($reqGet);
        $authGet->loginFlag = true;
        $rGet = ApiStubs::run(ApiToken::class, $reqGet, $authGet, static fn ($c) => $c->check(), $driver);
        Assert::assertSame(200, $rGet['status']);
        Assert::assertSame(0, $rGet['json']['code']);
        Assert::assertSame(__('请求错误'), $rGet['json']['msg']);

        // check 返回当前 token 与 expires_in
        $reqCheck = ApiStubs::request('POST', [], 'token', 'check');
        $authCheck = ApiStubs::auth($reqCheck);
        $authCheck->loginFlag = true;
        $authCheck->token = 'tok_old_1';
        $rCheck = ApiStubs::run(ApiToken::class, $reqCheck, $authCheck, static fn ($c) => $c->check(), $driver);
        Assert::assertSame(1, $rCheck['json']['code']);
        Assert::assertSame('tok_old_1', $rCheck['json']['data']['token']);
        Assert::assertSame(3600, $rCheck['json']['data']['expires_in']);

        // refresh 删除旧 token 并签发新 token（30 天有效期）
        $reqRef = ApiStubs::request('POST', [], 'token', 'refresh');
        $authRef = ApiStubs::auth($reqRef);
        $authRef->loginFlag = true;
        $authRef->id = 42;
        $authRef->token = 'tok_old_1';
        $rRef = ApiStubs::run(ApiToken::class, $reqRef, $authRef, static fn ($c) => $c->refresh(), $driver);
        Assert::assertSame(1, $rRef['json']['code']);
        $newToken = $rRef['json']['data']['token'];
        Assert::assertTrue(is_string($newToken) && $newToken !== '' && $newToken !== 'tok_old_1');
        Assert::assertSame(2592000, (int)$rRef['json']['data']['expires_in']);
        Assert::assertSame([], $driver->get('tok_old_1'), 'refresh 后旧 token 已被删除');
        Assert::assertSame(42, $driver->get($newToken)['user_id'], '新 token 绑定原登录用户');
    }

    #[TestDox('Common::init 参数校验与初始化配置下发')]
    public function test004(): void
    {
        ApiStubs::withCache(function (): void {
            // 未登录即可访问，但缺少 version 报错
            $req1 = ApiStubs::request('POST', [], 'common', 'init');
            $r1 = ApiStubs::run(ApiCommon::class, $req1, ApiStubs::auth($req1), static fn ($c) => $c->init());
            Assert::assertSame(0, $r1['json']['code']);
            Assert::assertSame(__('Invalid parameters'), $r1['json']['msg']);

            // 携带版本号返回 versiondata 与 uploaddata 结构
            $req2 = ApiStubs::request('POST', ['version' => '1.0.0'], 'common', 'init');
            $r2 = ApiStubs::run(ApiCommon::class, $req2, ApiStubs::auth($req2), static fn ($c) => $c->init());
            Assert::assertSame(1, $r2['json']['code']);
            Assert::assertTrue(array_key_exists('versiondata', $r2['json']['data']));
            Assert::assertTrue(array_key_exists('uploaddata', $r2['json']['data']));
            $upload = $r2['json']['data']['uploaddata'];
            Assert::assertTrue(is_string($upload['cdnurl']) && $upload['cdnurl'] !== '');
            Assert::assertStringContainsString('/api/common/upload', $upload['uploadurl']);
        });
    }

    #[TestDox('Common::upload 需登录、空文件与分片开关拦截')]
    public function test005(): void
    {
        // upload 不在 noNeedLogin 中，未登录返回 401
        $req1 = ApiStubs::request('POST', [], 'common', 'upload');
        $r1 = ApiStubs::run(ApiCommon::class, $req1, ApiStubs::auth($req1), static fn ($c) => $c->upload());
        Assert::assertSame(401, $r1['status']);

        // 登录后无文件上传 -> UploadException 转为 code=0
        $req2 = ApiStubs::request('POST', [], 'common', 'upload');
        $auth2 = ApiStubs::auth($req2);
        $auth2->loginFlag = true;
        $r2 = ApiStubs::run(ApiCommon::class, $req2, $auth2, static fn ($c) => $c->upload());
        Assert::assertSame(0, $r2['json']['code']);
        Assert::assertStringContainsString('No file upload', $r2['json']['msg']);

        // 分片关闭时携带 chunkid 上传 -> Chunk file disabled
        $origChunking = Config::get('upload.chunking');
        Config::set('upload.chunking', false);
        try {
            $req3 = ApiStubs::request('POST', ['chunkid' => 'chunk-abc-001'], 'common', 'upload');
            $auth3 = ApiStubs::auth($req3);
            $auth3->loginFlag = true;
            $r3 = ApiStubs::run(ApiCommon::class, $req3, $auth3, static fn ($c) => $c->upload());
            Assert::assertSame(0, $r3['json']['code']);
            Assert::assertSame(__('Chunk file disabled'), $r3['json']['msg']);
        } finally {
            Config::set('upload.chunking', $origChunking);
        }
    }

    #[TestDox('Common::captcha 无需登录返回 PNG 图片响应')]
    public function test006(): void
    {
        $origCaptcha = Config::get('captcha');
        try {
            $req = ApiStubs::request('GET', [], 'common', 'captcha');
            $r = ApiStubs::run(
                ApiCommon::class,
                $req,
                ApiStubs::auth($req),
                static fn ($c) => $c->captcha('api_unit_id')
            );
            Assert::assertSame(200, $r['status']);
            Assert::assertInstanceOf(\think\Response::class, $r['returned']);
            Assert::assertStringContainsString('image/png', (string)$r['response']->getHeader('Content-Type'));
            Assert::assertGreaterThan(100, strlen($r['raw']), '验证码图片二进制内容非空');
        } finally {
            Config::set('captcha', $origCaptcha);
        }
    }
}
