<?php

namespace app\common\library;

/**
 * 登录防暴力破解
 *
 * 按 账号 + IP 双维度统计登录失败次数，统计窗口内达到阈值后临时锁定。
 * 配置项位于 application/extra/fastadmin.php：
 * - login_limit_max    单个账号窗口内最大失败次数（0 关闭账号维度）
 * - login_limit_ip_max 单个 IP 窗口内最大失败次数（0 关闭 IP 维度）
 * - login_limit_window 统计窗口与锁定时长（秒，0 关闭登录限流）
 */
class LoginThrottle
{
    /**
     * 检查是否已被锁定
     *
     * @param string      $scope   场景标识，如 admin / user
     * @param string      $account 登录账号（用户名/邮箱/手机号）
     * @param string|null $ip      IP，默认取当前请求 IP
     * @return int 剩余锁定秒数，0 表示允许登录
     */
    public static function check($scope, $account, $ip = null)
    {
        $config = self::config();
        if (!$config) {
            return 0;
        }
        $ip = $ip === null ? (string)request()->ip() : (string)$ip;

        $wait = RateLimiter::remaining(self::accountLockKey($scope, $account));
        if ($wait > 0) {
            return $wait;
        }
        $wait = RateLimiter::remaining(self::ipLockKey($scope, $ip));
        if ($wait > 0) {
            return $wait;
        }
        // 兜底：计数已达阈值但锁定尚未生效时仍按窗口拒绝
        if ($config['max'] > 0) {
            $wait = RateLimiter::availableIn(self::accountKey($scope, $account), $config['max'], $config['window']);
            if ($wait > 0) {
                return $wait;
            }
        }
        if ($config['ip_max'] > 0) {
            $wait = RateLimiter::availableIn(self::ipKey($scope, $ip), $config['ip_max'], $config['window']);
            if ($wait > 0) {
                return $wait;
            }
        }
        return 0;
    }

    /**
     * 记录一次登录失败
     *
     * @param string      $scope
     * @param string      $account
     * @param string|null $ip
     * @return int 触发锁定后的锁定秒数，未锁定返回 0
     */
    public static function fail($scope, $account, $ip = null)
    {
        $config = self::config();
        if (!$config) {
            return 0;
        }
        $ip = $ip === null ? (string)request()->ip() : (string)$ip;
        $lock = 0;

        if ($config['max'] > 0) {
            $result = RateLimiter::hit(self::accountKey($scope, $account), $config['max'], $config['window']);
            if ($result['used'] >= $config['max']) {
                RateLimiter::put(self::accountLockKey($scope, $account), $config['window']);
                $lock = max($lock, $config['window']);
            }
        }
        if ($config['ip_max'] > 0) {
            $result = RateLimiter::hit(self::ipKey($scope, $ip), $config['ip_max'], $config['window']);
            if ($result['used'] >= $config['ip_max']) {
                RateLimiter::put(self::ipLockKey($scope, $ip), $config['window']);
                $lock = max($lock, $config['window']);
            }
        }
        return $lock;
    }

    /**
     * 登录成功后清除账号维度的失败计数与锁定（IP 维度保留，防止正常账号被用于重置 IP 计数）
     *
     * @param string $scope
     * @param string $account
     */
    public static function clear($scope, $account)
    {
        $config = self::config();
        if (!$config) {
            return;
        }
        RateLimiter::clear(self::accountKey($scope, $account), $config['window']);
        RateLimiter::forget(self::accountLockKey($scope, $account));
    }

    /**
     * 读取配置
     *
     * @return array|null
     */
    protected static function config()
    {
        $window = config('fastadmin.login_limit_window');
        $window = $window === null ? 600 : (int)$window;
        if ($window <= 0) {
            return null;
        }
        $max = config('fastadmin.login_limit_max');
        $max = $max === null ? 5 : (int)$max;
        $ipMax = config('fastadmin.login_limit_ip_max');
        $ipMax = $ipMax === null ? 20 : (int)$ipMax;
        if ($max <= 0 && $ipMax <= 0) {
            return null;
        }
        return [
            'max'     => max(0, $max),
            'ip_max'  => max(0, $ipMax),
            'window'  => $window,
        ];
    }

    /**
     * 账号维度计数键
     *
     * @param string $scope
     * @param string $account
     * @return string
     */
    protected static function accountKey($scope, $account)
    {
        return 'login:' . $scope . ':account:' . self::normalizeAccount($account);
    }

    /**
     * IP 维度计数键
     *
     * @param string $scope
     * @param string $ip
     * @return string
     */
    protected static function ipKey($scope, $ip)
    {
        return 'login:' . $scope . ':ip:' . md5(trim((string)$ip));
    }

    /**
     * 账号维度锁定键
     *
     * @param string $scope
     * @param string $account
     * @return string
     */
    protected static function accountLockKey($scope, $account)
    {
        return 'login:' . $scope . ':account:lock:' . self::normalizeAccount($account);
    }

    /**
     * IP 维度锁定键
     *
     * @param string $scope
     * @param string $ip
     * @return string
     */
    protected static function ipLockKey($scope, $ip)
    {
        return 'login:' . $scope . ':ip:lock:' . md5(trim((string)$ip));
    }

    /**
     * 归一化账号（忽略大小写与首尾空格，并哈希避免缓存键暴露账号）
     *
     * @param string $account
     * @return string
     */
    protected static function normalizeAccount($account)
    {
        return md5(mb_strtolower(trim((string)$account)));
    }
}
