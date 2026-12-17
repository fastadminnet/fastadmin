<?php

namespace fast;

/**
 * 随机生成类
 */
class Random
{

    /**
     * 生成数字和字母
     *
     * @param int $len 长度
     * @return string
     */
    public static function alnum(int $len = 6): string
    {
        return self::build('alnum', $len);
    }

    /**
     * 仅生成字符
     *
     * @param int $len 长度
     * @return string
     */
    public static function alpha(int $len = 6): string
    {
        return self::build('alpha', $len);
    }

    /**
     * 生成指定长度的随机数字
     *
     * @param int $len 长度
     * @return string
     */
    public static function numeric(int $len = 4): string
    {
        return self::build('numeric', $len);
    }

    /**
     * 生成指定长度的无0随机数字
     *
     * @param int $len 长度
     * @return string
     */
    public static function nozero(int $len = 4): string
    {
        return self::build('nozero', $len);
    }

    /**
     * 能用的随机数生成
     * @param string $type 类型 alpha/alnum/numeric/nozero/unique/md5/encrypt/sha1
     * @param int    $len  长度
     * @return string
     */
    public static function build(string $type = 'alnum', int $len = 8): string
    {
        switch ($type) {
            case 'alpha':
            case 'alnum':
            case 'numeric':
            case 'nozero':
                switch ($type) {
                    case 'alpha':
                        $pool = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
                        break;
                    case 'alnum':
                        $pool = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
                        break;
                    case 'numeric':
                        $pool = '0123456789';
                        break;
                    case 'nozero':
                        $pool = '123456789';
                        break;
                }
                return substr(str_shuffle(str_repeat($pool, ceil($len / strlen($pool)))), 0, $len);
            case 'unique':
            case 'md5':
                return md5(uniqid(mt_rand()));
            case 'encrypt':
            case 'sha1':
                return sha1(uniqid(mt_rand(), true));
        }
    }

    /**
     * 生成随机用户名
     *
     * @return string
     * @throws \Exception 系统熵源不可用时抛出
     */
    public static function username(): string
    {
        return 'user_' . bin2hex(random_bytes(8));
    }

    /**
     * 生成 UUID v4 字符串（8-4-4-4-12，小写带连字符）
     *
     * 由 random_bytes 直接构造，输出格式与 ramsey/uuid 的 uuid4()->toString() 一致，
     * 但不再依赖外部包。
     *
     * @param string $tag 兼容旧调用的标识参数，不参与随机数生成
     * @return string
     * @throws \Exception 系统熵源不可用时抛出
     */
    public static function uuid($tag = ''): string
    {
        $bytes = random_bytes(16);

        // 第 7 字节高 4 位固定为 0100，标记版本号 v4
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        // 第 9 字节高 2 位固定为 10，标记 RFC 4122 变体
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        $hex = bin2hex($bytes);

        return substr($hex, 0, 8) . '-'
            . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-'
            . substr($hex, 20, 12);
    }
}
