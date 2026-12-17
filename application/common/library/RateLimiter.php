<?php

namespace app\common\library;

use think\Cache;
use think\Log;

/**
 * 限流器
 *
 * 基于 ThinkPHP 缓存驱动的通用限流组件，支持：
 * - 固定窗口计数：hit() / attempts() / tooManyAttempts() / availableIn() / clear()
 * - 自然日计数：hitDaily() / attemptsDaily()
 * - 冷却/锁定：acquire() / put() / remaining() / forget()
 *
 * 依赖配置的缓存驱动（file/redis 等），缓存不可用时采用 fail-open 策略，
 * 仅记录错误日志，不影响业务正常访问。
 */
class RateLimiter
{
    const CACHE_PREFIX = 'ratelimit:';

    /**
     * 消耗配额（固定窗口，窗口按时间戳对齐 decaySeconds 的整数倍）
     *
     * @param string $key          限流标识
     * @param int    $maxAttempts  窗口内最大允许次数
     * @param int    $decaySeconds 窗口时长（秒）
     * @param int    $amount       本次消耗的数量
     * @return array allowed:是否允许 limit:上限 used:已用 remaining:剩余 retry_after:建议重试秒数(未超限为0) reset:重置时间 window:当前窗口剩余秒数
     */
    public static function hit($key, $maxAttempts, $decaySeconds, $amount = 1)
    {
        $decaySeconds = max(1, (int)$decaySeconds);
        $now = time();
        $bucket = (int)floor($now / $decaySeconds);
        $ttl = max(1, ($bucket + 1) * $decaySeconds - $now);
        return self::consume($key, $maxAttempts, $bucket, $ttl, $amount, $now);
    }

    /**
     * 消耗配额（自然日窗口，每日 00:00 重置）
     *
     * @param string $key         限流标识
     * @param int    $maxAttempts 每日最大允许次数
     * @param int    $amount      本次消耗的数量
     * @return array 同 hit()
     */
    public static function hitDaily($key, $maxAttempts, $amount = 1)
    {
        $now = time();
        $bucket = date('Ymd', $now);
        $ttl = max(1, strtotime(date('Y-m-d', $now) . ' +1 day') - $now);
        return self::consume($key, $maxAttempts, $bucket, $ttl, $amount, $now);
    }

    /**
     * 获取固定窗口内已使用的次数
     *
     * @param string $key
     * @param int    $decaySeconds
     * @return int
     */
    public static function attempts($key, $decaySeconds)
    {
        $decaySeconds = max(1, (int)$decaySeconds);
        $bucket = (int)floor(time() / $decaySeconds);
        return self::readCounter($key . ':' . $bucket);
    }

    /**
     * 获取自然日内已使用的次数
     *
     * @param string $key
     * @return int
     */
    public static function attemptsDaily($key)
    {
        return self::readCounter($key . ':' . date('Ymd'));
    }

    /**
     * 是否已超过阈值（不消耗配额）
     *
     * @param string $key
     * @param int    $maxAttempts
     * @param int    $decaySeconds
     * @return bool
     */
    public static function tooManyAttempts($key, $maxAttempts, $decaySeconds)
    {
        return self::attempts($key, $decaySeconds) >= max(1, (int)$maxAttempts);
    }

    /**
     * 超限后距离窗口重置的秒数，未超限返回 0
     *
     * @param string $key
     * @param int    $maxAttempts
     * @param int    $decaySeconds
     * @return int
     */
    public static function availableIn($key, $maxAttempts, $decaySeconds)
    {
        if (!self::tooManyAttempts($key, $maxAttempts, $decaySeconds)) {
            return 0;
        }
        $decaySeconds = max(1, (int)$decaySeconds);
        $now = time();
        $bucket = (int)floor($now / $decaySeconds);
        return max(1, ($bucket + 1) * $decaySeconds - $now);
    }

    /**
     * 清除当前窗口的计数
     *
     * @param string $key
     * @param int    $decaySeconds
     * @return bool
     */
    public static function clear($key, $decaySeconds)
    {
        $decaySeconds = max(1, (int)$decaySeconds);
        $bucket = (int)floor(time() / $decaySeconds);
        return self::forgetCounter($key . ':' . $bucket);
    }

    /**
     * 获取冷却/锁定剩余秒数，未冷却或已过期返回 0
     *
     * @param string $key
     * @return int
     */
    public static function remaining($key)
    {
        try {
            $expire = Cache::get(self::buildKey($key . ':expire'));
        } catch (\Throwable $e) {
            self::logError($e);
            return 0;
        }
        if (!$expire) {
            return 0;
        }
        return max(0, (int)$expire - time());
    }

    /**
     * 尝试获取冷却/锁定，成功返回 0，已在冷却中返回剩余秒数
     *
     * @param string $key
     * @param int    $seconds
     * @return int
     */
    public static function acquire($key, $seconds)
    {
        $wait = self::remaining($key);
        if ($wait > 0) {
            return $wait;
        }
        self::put($key, $seconds);
        return 0;
    }

    /**
     * 设置冷却/锁定
     *
     * @param string $key
     * @param int    $seconds
     * @return bool
     */
    public static function put($key, $seconds)
    {
        $seconds = max(1, (int)$seconds);
        try {
            Cache::set(self::buildKey($key . ':expire'), time() + $seconds, $seconds);
            return true;
        } catch (\Throwable $e) {
            self::logError($e);
            return false;
        }
    }

    /**
     * 解除冷却/锁定
     *
     * @param string $key
     * @return bool
     */
    public static function forget($key)
    {
        try {
            return (bool)Cache::rm(self::buildKey($key . ':expire'));
        } catch (\Throwable $e) {
            self::logError($e);
            return false;
        }
    }

    /**
     * 自增计数并返回限流结果
     *
     * @param string     $key
     * @param int        $maxAttempts
     * @param int|string $bucket
     * @param int        $ttl
     * @param int        $amount
     * @param int        $now
     * @return array
     */
    protected static function consume($key, $maxAttempts, $bucket, $ttl, $amount, $now)
    {
        $maxAttempts = max(1, (int)$maxAttempts);
        $amount = max(1, (int)$amount);
        $cacheKey = self::buildKey($key . ':' . $bucket);
        try {
            $value = Cache::get($cacheKey);
            if ($value === false || $value === null) {
                Cache::set($cacheKey, $amount, $ttl);
                $used = $amount;
            } else {
                $inc = Cache::inc($cacheKey, $amount);
                if ($inc === false || $inc === null) {
                    $used = (int)$value + $amount;
                    Cache::set($cacheKey, $used, $ttl);
                } else {
                    $used = (int)$inc;
                }
            }
        } catch (\Throwable $e) {
            self::logError($e);
            return [
                'allowed'     => true,
                'limit'       => $maxAttempts,
                'used'        => 0,
                'remaining'   => $maxAttempts,
                'retry_after' => 0,
                'reset'       => $now,
                'window'      => $ttl,
            ];
        }
        return [
            'allowed'     => $used <= $maxAttempts,
            'limit'       => $maxAttempts,
            'used'        => $used,
            'remaining'   => max(0, $maxAttempts - $used),
            'retry_after' => $used <= $maxAttempts ? 0 : $ttl,
            'reset'       => $now + $ttl,
            'window'      => $ttl,
        ];
    }

    /**
     * 读取计数器
     *
     * @param string $name
     * @return int
     */
    protected static function readCounter($name)
    {
        try {
            $value = Cache::get(self::buildKey($name));
        } catch (\Throwable $e) {
            self::logError($e);
            return 0;
        }
        return ($value === false || $value === null) ? 0 : (int)$value;
    }

    /**
     * 删除计数器
     *
     * @param string $name
     * @return bool
     */
    protected static function forgetCounter($name)
    {
        try {
            return (bool)Cache::rm(self::buildKey($name));
        } catch (\Throwable $e) {
            self::logError($e);
            return false;
        }
    }

    /**
     * 生成缓存键名
     *
     * @param string $name
     * @return string
     */
    protected static function buildKey($name)
    {
        return self::CACHE_PREFIX . md5($name);
    }

    /**
     * 记录缓存异常日志
     *
     * @param \Throwable $e
     */
    protected static function logError($e)
    {
        try {
            Log::record('[RateLimiter] ' . $e->getMessage(), 'error');
        } catch (\Throwable $ignore) {
        }
    }
}
