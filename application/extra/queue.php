<?php

/**
 * 队列配置
 *
 * 定义队列驱动、连接参数及任务过期时间等设置。
 */

return [
    // 队列驱动类型
    'connector'  => 'Redis',
    // 任务过期时间（秒），0 表示不过期
    'expire'     => 0,
    // 默认队列名称
    'default'    => 'default',
    // Redis 主机地址
    'host'       => '127.0.0.1',
    // Redis 端口
    'port'       => 6379,
    // Redis 密码
    'password'   => '',
    // 使用的 Redis 数据库编号，默认为 db0
    'select'     => 0,
    // Redis 连接超时时间（秒）
    'timeout'    => 0,
    // 是否使用持久连接
    'persistent' => false,
];
