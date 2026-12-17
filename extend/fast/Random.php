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
            case 'unique':
                // 兼容历史行为：始终返回32位十六进制唯一串，忽略 $len
                return bin2hex(random_bytes(16));
            case 'md5':
                return md5(bin2hex(random_bytes(16)));
            case 'encrypt':
            case 'sha1':
                return hash('sha1', bin2hex(random_bytes(16)));
            default:
                return '';
        }

        $result = '';
        $poolLen = strlen($pool);
        for ($i = 0; $i < $len; $i++) {
            $result .= $pool[random_int(0, $poolLen - 1)];
        }
        return $result;
    }

    /**
     * 生成随机用户名
     *
     * @return string
     * @throws \Exception 系统熵源不可用时抛出
     */
    public static function username(): string
    {
        return 'user_' . bin2hex(random_bytes(12));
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
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40); // version 4
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80); // variant 1

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
