<?php

declare(strict_types=1);

namespace tests;

use fast\Rsa;
use PHPUnit\Framework\Assert;
use PHPUnit\Framework\Attributes\TestDox;
use ReflectionClass;
use RuntimeException;
use tests\support\TestCase;

/**
 * 生成测试用 RSA 密钥对
 *
 * @return array{pubRaw:string, privRaw:string, pubPem:string, privPem:string}
 */
function fast_rsa_test_keys(bool $fresh = false): array
{
    static $keys = [];
    if (!$fresh && isset($keys['default'])) {
        return $keys['default'];
    }

    $resource = openssl_pkey_new([
        'private_key_bits' => 2048,
        'private_key_type' => OPENSSL_KEYTYPE_RSA,
    ]);
    if (!$resource) {
        throw new RuntimeException('生成测试 RSA 密钥失败: ' . openssl_error_string());
    }
    $privPem = '';
    if (!openssl_pkey_export($resource, $privPem)) {
        throw new RuntimeException('导出测试私钥失败: ' . openssl_error_string());
    }
    $pubPem = openssl_pkey_get_details($resource)['key'];

    $strip = static function (string $pem, string $label): string {
        return trim(preg_replace('/-----(BEGIN|END) ' . $label . '-----|\s+/', '', $pem));
    };

    $pair = [
        'pubRaw'  => $strip($pubPem, 'PUBLIC KEY'),
        'privRaw' => $strip($privPem, 'PRIVATE KEY'),
        'pubPem'  => $pubPem,
        'privPem' => $privPem,
    ];
    if (!$fresh) {
        $keys['default'] = $pair;
    }
    return $pair;
}

/**
 * fast\Rsa 测试套件
 */
final class RsaTest extends TestCase
{
    #[TestDox('base64 正文密钥：SHA256 签名与验签')]
    public function test001(): void
    {
        $keys = fast_rsa_test_keys();
        $rsa = new Rsa($keys['pubRaw'], $keys['privRaw']);

        $sig = $rsa->sign('hello');
        Assert::assertTrue(is_string($sig) && $sig !== '');
        Assert::assertSame($sig, $rsa->sign('hello'), 'PKCS#1 v1.5 签名应确定性一致');

        Assert::assertTrue($rsa->verify('hello', $sig));
        Assert::assertFalse($rsa->verify('tampered', $sig));
        Assert::assertFalse($rsa->verify('hello', $rsa->sign('other')));
        Assert::assertFalse($rsa->verify('hello', 'not-base64!!'));
        Assert::assertFalse($rsa->verify('hello', ''));
        Assert::assertFalse($rsa->verify(null, $sig));
        Assert::assertNull($rsa->sign(null));

        // 签名带空白换行仍可验证
        Assert::assertTrue($rsa->verify('hello', chunk_split($sig, 16, "\n")));

        // 默认算法为 SHA256
        $decoded = base64_decode($sig, true);
        Assert::assertSame(1, openssl_verify('hello', $decoded, $keys['pubPem'], OPENSSL_ALGO_SHA256));
        Assert::assertSame(0, openssl_verify('hello', $decoded, $keys['pubPem'], OPENSSL_ALGO_SHA1));
    }

    #[TestDox('完整 PEM 密钥、跨实例验签与自定义算法')]
    public function test002(): void
    {
        $keys = fast_rsa_test_keys();
        $rawRsa = new Rsa($keys['pubRaw'], $keys['privRaw']);
        $pemRsa = new Rsa($keys['pubPem'], $keys['privPem']);

        $sig = $pemRsa->sign('hello pem');
        Assert::assertTrue($pemRsa->verify('hello pem', $sig));
        Assert::assertTrue($rawRsa->verify('hello pem', $sig), '原始正文与完整 PEM 可互相验签');
        Assert::assertTrue($pemRsa->verify('raw', $rawRsa->sign('raw')));

        // SHA1 显式算法
        $sha1Sig = $rawRsa->sign('hello', OPENSSL_ALGO_SHA1);
        Assert::assertTrue($rawRsa->verify('hello', $sha1Sig, OPENSSL_ALGO_SHA1));
        Assert::assertFalse($rawRsa->verify('hello', $sha1Sig), '默认 SHA256 不应验证 SHA1 签名');
        Assert::assertSame(1, openssl_verify('hello', base64_decode($sha1Sig), $keys['pubPem'], OPENSSL_ALGO_SHA1));
    }

    #[TestDox('公钥/私钥加解密与非法入参')]
    public function test003(): void
    {
        $keys = fast_rsa_test_keys();
        $rsa = new Rsa($keys['pubRaw'], $keys['privRaw']);

        $encrypted = $rsa->privEncrypt('secret');
        Assert::assertTrue(is_string($encrypted) && $encrypted !== '');
        Assert::assertSame('secret', $rsa->pubDecrypt($encrypted));
        Assert::assertSame('secret', $rsa->pubDecrypt(chunk_split($encrypted, 12, "\r\n")));

        $encrypted2 = $rsa->pubEncrypt('secret2');
        Assert::assertTrue(is_string($encrypted2) && $encrypted2 !== '');
        Assert::assertSame('secret2', $rsa->privDecrypt($encrypted2));
        Assert::assertSame('secret2', $rsa->privDecrypt(chunk_split($encrypted2, 12, "\n")));

        Assert::assertNull($rsa->privEncrypt(['not-string']));
        Assert::assertNull($rsa->pubEncrypt(null));
        Assert::assertNull($rsa->privDecrypt('not-base64!!'));
        Assert::assertNull($rsa->pubDecrypt('not-base64!!'));
        Assert::assertNull($rsa->privDecrypt(123));
        Assert::assertNull($rsa->pubDecrypt([]));
    }

    #[TestDox('空密钥与非法密钥返回 null/false 并记录错误信息')]
    public function test004(): void
    {
        $empty = new Rsa();
        Assert::assertNull($empty->sign('x'));
        Assert::assertStringContainsString('empty', strtolower($empty->getError()));
        Assert::assertNull($empty->privEncrypt('x'));
        Assert::assertFalse($empty->verify('x', 'AAAA'));
        Assert::assertStringContainsString('empty', strtolower($empty->getError()));
        Assert::assertNull($empty->pubEncrypt('x'));
        Assert::assertNull($empty->privDecrypt('AAAA'));
        Assert::assertNull($empty->pubDecrypt('AAAA'));

        $badPriv = new Rsa('badkey', 'badkey');
        Assert::assertNull($badPriv->sign('x'));
        Assert::assertSame('Invalid private key', $badPriv->getError());

        $badPub = new Rsa('badkey', 'badkey');
        Assert::assertFalse($badPub->verify('x', 'AAAA'));
        Assert::assertSame('Invalid public key', $badPub->getError());
        Assert::assertNull($badPub->pubEncrypt('x'));
        Assert::assertSame('Invalid public key', $badPub->getError());
    }

    #[TestDox('setKey 重置缓存、直接修改属性可被检测')]
    public function test005(): void
    {
        $keys1 = fast_rsa_test_keys();
        $keys2 = fast_rsa_test_keys(true);

        $rsa = new Rsa($keys1['pubRaw'], $keys1['privRaw']);
        $sig1 = $rsa->sign('hello');

        $rsa->setKey($keys2['pubRaw'], $keys2['privRaw']);
        $sig2 = $rsa->sign('hello');
        Assert::assertTrue($rsa->verify('hello', $sig2));
        Assert::assertFalse($rsa->verify('hello', $sig1), '旧密钥签名不应再通过');

        // 直接修改 publicKey 属性应使缓存失效
        $savedPub = $rsa->publicKey;
        $rsa->publicKey = 'badkey';
        Assert::assertFalse($rsa->verify('hello', $sig2));
        $rsa->publicKey = $savedPub;
        Assert::assertTrue($rsa->verify('hello', $sig2));

        // 直接修改 privateKey 属性
        $savedPriv = $rsa->privateKey;
        $rsa->privateKey = 'badkey';
        Assert::assertNull($rsa->sign('hello'));
        $rsa->privateKey = $savedPriv;
        Assert::assertTrue(is_string($rsa->sign('hello')));
    }

    #[TestDox('OpenSSLAsymmetricKey 对象缓存复用')]
    public function test006(): void
    {
        $keys = fast_rsa_test_keys();
        $rsa = new Rsa($keys['pubRaw'], $keys['privRaw']);

        $ref = new ReflectionClass($rsa);
        $privProp = $ref->getProperty('_privKey');
        $privProp->setAccessible(true);
        $pubProp = $ref->getProperty('_pubKey');
        $pubProp->setAccessible(true);

        Assert::assertNull($privProp->getValue($rsa));
        Assert::assertNull($pubProp->getValue($rsa));

        $rsa->sign('a');
        $priv1 = $privProp->getValue($rsa);
        Assert::assertInstanceOf(\OpenSSLAsymmetricKey::class, $priv1);
        $rsa->sign('b');
        Assert::assertSame($priv1, $privProp->getValue($rsa), '同一密钥应复用解析后的对象');

        $sig = $rsa->sign('c');
        $rsa->verify('c', $sig);
        $pub1 = $pubProp->getValue($rsa);
        Assert::assertInstanceOf(\OpenSSLAsymmetricKey::class, $pub1);
        $rsa->verify('c', $sig);
        Assert::assertSame($pub1, $pubProp->getValue($rsa));

        $rsa->setKey($keys['pubRaw'], $keys['privRaw']);
        Assert::assertNull($privProp->getValue($rsa));
        Assert::assertNull($pubProp->getValue($rsa));
    }
}
