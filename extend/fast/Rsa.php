<?php

namespace fast;

/**
 * RSA签名类
 */
class Rsa
{
    public $publicKey = '';
    public $privateKey = '';

    /**
     * @var \OpenSSLAsymmetricKey|null
     */
    private $_privKey;

    /**
     * @var \OpenSSLAsymmetricKey|null
     */
    private $_pubKey;

    /**
     * 缓存对应的原始密钥字符串，用于检测外部直接修改 publicKey/privateKey 属性
     * @var string|null
     */
    private $_privKeySource;

    /**
     * @var string|null
     */
    private $_pubKeySource;

    /**
     * 最近一次错误信息
     * @var string
     */
    protected $error = '';

    /**
     * @param string $publicKey  公钥
     * @param string $privateKey 私钥
     */
    public function __construct($publicKey = null, $privateKey = null)
    {
        $this->setKey($publicKey, $privateKey);
    }

    /**
     * 设置公钥和私钥
     * @param string $publicKey  公钥
     * @param string $privateKey 私钥
     */
    public function setKey($publicKey = null, $privateKey = null)
    {
        if (!is_null($publicKey)) {
            $this->publicKey = (string)$publicKey;
            $this->_pubKey = null;
            $this->_pubKeySource = null;
        }
        if (!is_null($privateKey)) {
            $this->privateKey = (string)$privateKey;
            $this->_privKey = null;
            $this->_privKeySource = null;
        }
    }

    /**
     * 获取最近一次错误信息
     * @return string
     */
    public function getError()
    {
        return $this->error;
    }

    /**
     * 整理 PEM 内容：支持完整 PEM 或纯 base64 正文
     * @param string $key
     * @param string $label 例如 PRIVATE KEY / PUBLIC KEY / RSA PRIVATE KEY
     * @return string
     */
    private function normalizePem($key, $label)
    {
        $key = trim((string)$key);
        if ($key === '') {
            return '';
        }
        if (strpos($key, '-----BEGIN') !== false) {
            return $key;
        }
        $body = preg_replace('/\s+/', '', $key);
        return "-----BEGIN {$label}-----\n" . chunk_split($body, 64, "\n") . "-----END {$label}-----\n";
    }

    /**
     * 清空 OpenSSL 错误队列，避免旧错误影响后续判断
     */
    private function clearOpenSslErrors()
    {
        while (openssl_error_string() !== false) {
            // clear
        }
    }

    /**
     * 加载私钥
     * @return bool
     */
    private function setupPrivKey()
    {
        $source = (string)$this->privateKey;
        if ($source === '') {
            $this->_privKey = null;
            $this->_privKeySource = null;
            $this->error = 'Private key is empty';
            return false;
        }
        if ($this->_privKey instanceof \OpenSSLAsymmetricKey && $this->_privKeySource === $source) {
            return true;
        }

        $this->clearOpenSslErrors();
        $key = @openssl_pkey_get_private($this->normalizePem($source, 'PRIVATE KEY'));
        if (!$key) {
            $key = @openssl_pkey_get_private($this->normalizePem($source, 'RSA PRIVATE KEY'));
        }
        if (!$key) {
            $this->clearOpenSslErrors();
            $this->_privKey = null;
            $this->_privKeySource = null;
            $this->error = 'Invalid private key';
            return false;
        }

        $this->_privKey = $key;
        $this->_privKeySource = $source;
        return true;
    }

    /**
     * 加载公钥
     * @return bool
     */
    private function setupPubKey()
    {
        $source = (string)$this->publicKey;
        if ($source === '') {
            $this->_pubKey = null;
            $this->_pubKeySource = null;
            $this->error = 'Public key is empty';
            return false;
        }
        if ($this->_pubKey instanceof \OpenSSLAsymmetricKey && $this->_pubKeySource === $source) {
            return true;
        }

        $this->clearOpenSslErrors();
        $key = @openssl_pkey_get_public($this->normalizePem($source, 'PUBLIC KEY'));
        if (!$key) {
            $key = @openssl_pkey_get_public($this->normalizePem($source, 'RSA PUBLIC KEY'));
        }
        if (!$key) {
            $this->clearOpenSslErrors();
            $this->_pubKey = null;
            $this->_pubKeySource = null;
            $this->error = 'Invalid public key';
            return false;
        }

        $this->_pubKey = $key;
        $this->_pubKeySource = $source;
        return true;
    }

    /**
     * 用私钥加密
     * @param string $data
     * @return string|null
     */
    public function privEncrypt($data)
    {
        if (!is_string($data) || !$this->setupPrivKey()) {
            return null;
        }
        $encrypted = '';
        $r = @openssl_private_encrypt($data, $encrypted, $this->_privKey);
        if ($r) {
            return base64_encode($encrypted);
        }
        return null;
    }

    /**
     * 用私钥解密
     * @param string $encrypted
     * @return string|null
     */
    public function privDecrypt($encrypted)
    {
        if (!is_string($encrypted) || !$this->setupPrivKey()) {
            return null;
        }
        $raw = base64_decode(preg_replace('/\s+/', '', $encrypted), true);
        if ($raw === false) {
            return null;
        }
        $decrypted = '';
        $r = @openssl_private_decrypt($raw, $decrypted, $this->_privKey);
        if ($r) {
            return $decrypted;
        }
        return null;
    }

    /**
     * 用公钥加密
     * @param string $data
     * @return string|null
     */
    public function pubEncrypt($data)
    {
        if (!is_string($data) || !$this->setupPubKey()) {
            return null;
        }
        $encrypted = '';
        $r = @openssl_public_encrypt($data, $encrypted, $this->_pubKey);
        if ($r) {
            return base64_encode($encrypted);
        }
        return null;
    }

    /**
     * 用公钥解密
     * @param string $crypted
     * @return string|null
     */
    public function pubDecrypt($crypted)
    {
        if (!is_string($crypted) || !$this->setupPubKey()) {
            return null;
        }
        $raw = base64_decode(preg_replace('/\s+/', '', $crypted), true);
        if ($raw === false) {
            return null;
        }
        $decrypted = '';
        $r = @openssl_public_decrypt($raw, $decrypted, $this->_pubKey);
        if ($r) {
            return $decrypted;
        }
        return null;
    }

    /**
     * 构造签名
     * @param string $dataString 被签名数据
     * @param int    $algorithm  签名算法，默认 SHA256
     * @return string|null
     */
    public function sign($dataString, $algorithm = OPENSSL_ALGO_SHA256)
    {
        if (!is_string($dataString) || !$this->setupPrivKey()) {
            return null;
        }
        $signature = '';
        $r = @openssl_sign($dataString, $signature, $this->_privKey, $algorithm);
        if ($r && $signature !== '') {
            return base64_encode($signature);
        }
        return null;
    }

    /**
     * 验证签名
     * @param string $dataString 被签名数据
     * @param string $signString 已经签名的字符串
     * @param int    $algorithm  签名算法，默认 SHA256
     * @return bool
     */
    public function verify($dataString, $signString, $algorithm = OPENSSL_ALGO_SHA256)
    {
        if (!is_string($dataString) || !is_string($signString) || !$this->setupPubKey()) {
            return false;
        }
        $signature = base64_decode(preg_replace('/\s+/', '', $signString), true);
        if ($signature === false) {
            return false;
        }
        $flg = @openssl_verify($dataString, $signature, $this->_pubKey, $algorithm);
        return $flg === 1;
    }
}
