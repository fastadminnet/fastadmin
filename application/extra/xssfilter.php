<?php

/**
 * XSS 过滤配置
 *
 * 只需声明允许嵌入的第三方媒体地址前缀。
 * 本站域名与云存储域名会自动加入白名单，无需在此填写。
 */

return [
    // 允许嵌入的第三方媒体地址前缀
    'whitelist' => [
        // 哔哩哔哩
        'https://player.bilibili.com/player.html',
        // 腾讯视频
        'https://v.qq.com/txp/iframe/player.html',
        // 优酷
        'https://player.youku.com/embed/',
    ],
];
