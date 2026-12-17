<?php

namespace app\common\library;

use fast\Random;
use think\Db;
use think\Hook;

/**
 * 短信验证码类
 */
class Sms
{

    /**
     * 验证码有效时长
     * @var int
     */
    protected static $expire = 120;

    /**
     * 最大允许检测的次数
     * @var int
     */
    protected static $maxCheckNums = 10;

    /**
     * 最后一次错误信息
     * @var string
     */
    protected static $error = '';

    /**
     * 获取最后一次手机发送的数据
     *
     * @param int    $mobile 手机号
     * @param string $event  事件
     * @return  Sms
     */
    public static function get($mobile, $event = 'default')
    {
        $sms = \app\common\model\Sms::where(['mobile' => $mobile, 'event' => $event])
            ->order('id', 'DESC')
            ->find();
        Hook::listen('sms_get', $sms, null, true);
        return $sms ?: null;
    }

    /**
     * 发送验证码
     *
     * @param int    $mobile 手机号
     * @param int    $code   验证码,为空时将自动生成4位数字
     * @param string $event  事件
     * @return  boolean
     */
    public static function send($mobile, $code = null, $event = 'default')
    {
        self::$error = '';
        $ip = request()->ip();

        // 发送频率限制：手机号发送间隔 / 手机号每日上限 / IP 每小时上限
        $interval = self::getLimitConfig('sms_send_interval', 60);
        $maxDaily = self::getLimitConfig('sms_send_max', 10);
        $ipMax = self::getLimitConfig('sms_send_ip_max', 5);
        $mobileHash = md5(strtolower((string)$mobile));
        $intervalKey = 'sms:interval:' . $mobileHash;
        $dailyKey = 'sms:daily:' . $mobileHash;
        $ipKey = 'sms:ip:' . $ip;

        $intervalAcquired = false;
        if ($interval > 0) {
            $wait = RateLimiter::acquire($intervalKey, $interval);
            if ($wait > 0) {
                self::$error = '发送过于频繁，请' . $wait . '秒后再试';
                return false;
            }
            $intervalAcquired = true;
        }
        if ($maxDaily > 0 && RateLimiter::attemptsDaily($dailyKey) >= $maxDaily) {
            if ($intervalAcquired) {
                RateLimiter::forget($intervalKey);
            }
            self::$error = '今日发送次数已达上限，请明天再试';
            return false;
        }
        if ($ipMax > 0 && RateLimiter::attempts($ipKey, 3600) >= $ipMax) {
            if ($intervalAcquired) {
                RateLimiter::forget($intervalKey);
            }
            self::$error = '当前IP发送次数已达上限，请稍后再试';
            return false;
        }

        $code = is_null($code) ? Random::numeric(config('fastadmin.sms_captcha_length') ?: 6) : $code;
        $time = time();
        $sms = \app\common\model\Sms::create(['event' => $event, 'mobile' => $mobile, 'code' => $code, 'ip' => $ip, 'createtime' => $time]);
        $result = Hook::listen('sms_send', $sms, null, true);
        if (!$result) {
            $sms->delete();
            if ($intervalAcquired) {
                RateLimiter::forget($intervalKey);
            }
            return false;
        }
        // 发送成功后记录计数
        if ($maxDaily > 0) {
            RateLimiter::hitDaily($dailyKey, $maxDaily);
        }
        if ($ipMax > 0) {
            RateLimiter::hit($ipKey, $ipMax, 3600);
        }
        return true;
    }

    /**
     * 获取最后一次错误信息
     *
     * @return string
     */
    public static function getError()
    {
        return self::$error;
    }

    /**
     * 读取限流配置
     *
     * @param string $name
     * @param int    $default
     * @return int
     */
    protected static function getLimitConfig($name, $default)
    {
        $value = config('fastadmin.' . $name);
        return $value === null || $value === '' ? $default : (int)$value;
    }

    /**
     * 发送通知
     *
     * @param mixed  $mobile   手机号,多个以,分隔
     * @param string $msg      消息内容
     * @param string $template 消息模板
     * @return  boolean
     */
    public static function notice($mobile, $msg = '', $template = null)
    {
        $params = [
            'mobile'   => $mobile,
            'msg'      => $msg,
            'template' => $template
        ];
        $result = Hook::listen('sms_notice', $params, null, true);
        return (bool)$result;
    }

    /**
     * 校验验证码
     *
     * @param int     $mobile 手机号
     * @param int     $code   验证码
     * @param string  $event  事件
     * @param boolean $flush  验证成功是否删除
     * @return  boolean
     */
    public static function check($mobile, $code, $event = 'default', $flush = false)
    {
        if (empty($mobile) || empty($code)) {
            return false;
        }

        $expireTime = time() - self::$expire;

        // 开启事务
        Db::startTrans();

        try {
            // 使用行锁查询最新的验证码记录
            $sms = \app\common\model\Sms::where([
                'mobile' => $mobile,
                'event'  => $event
            ])
                ->order('id', 'desc')
                ->lock(true)  // 行锁
                ->find();

            // 验证码记录不存在
            if (!$sms) {
                Db::rollback();
                return false;
            }

            // 验证码已过期
            if ($sms['createtime'] <= $expireTime) {
                self::flush($mobile, $event);
                Db::rollback();
                return false;
            }

            // 验证次数已超限
            if ($sms['times'] >= self::$maxCheckNums) {
                Db::rollback();
                return false;
            }

            // 先增加验证次数（无论验证成功失败都计数）
            Db::name('sms')
                ->where('id', $sms['id'])
                ->setInc('times');

            // 验证码不匹配
            if ($code != $sms['code']) {
                Db::commit();  // 提交次数增加
                return false;
            }

            // 验证成功后删除验证码
            if ($flush) {
                self::flush($mobile, $event);
            }

            // 验证成功，提交事务
            Db::commit();

            // 触发验证成功钩子
            Hook::listen('sms_check', $sms);

            return true;

        } catch (\Exception $e) {
            Db::rollback();
            // 记录错误日志
            \think\Log::record('SMS验证异常: ' . $e->getMessage(), 'error');
            return false;
        }
    }

    /**
     * 清空指定手机号验证码
     *
     * @param int    $mobile 手机号
     * @param string $event  事件
     * @return  boolean
     */
    public static function flush($mobile, $event = 'default')
    {
        \app\common\model\Sms::where(['mobile' => $mobile, 'event' => $event])
            ->delete();
        Hook::listen('sms_flush');
        return true;
    }
}
