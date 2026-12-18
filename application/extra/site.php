<?php

/**
 * 站点配置
 *
 * 定义站点名称、备案号、CDN 地址、语言、分类及邮件等基础信息。
 */

return [
    // 站点名称
    'name'               => 'My Website',
    // 备案号
    'beian'              => '',
    // CDN 地址
    'cdnurl'             => '',
    // 版本号
    'version'            => '1.0.1',
    // 时区
    'timezone'           => 'Asia/Shanghai',
    // 禁止访问的 IP，多个以换行分隔
    'forbiddenip'        => '',
    // 前后台语言配置
    'languages'          => [
        'backend'  => 'zh-cn',
        'frontend' => 'zh-cn',
    ],
    // 登录或初始化后默认打开的固定页面
    'fixedpage'          => 'dashboard',
    // 用户注册协议内容
    'agreement'          => '协议内容',
    // 分类类型
    'categorytype'       => [
        'default' => 'Default',
        'page'    => 'Page',
        'article' => 'Article',
        'test'    => 'Test',
    ],
    // 配置分组
    'configgroup'        => [
        'basic'      => 'Basic',
        'email'      => 'Email',
        'dictionary' => 'Dictionary',
        'user'       => 'User',
        'example'    => 'Example',
    ],
    // 附件分类
    'attachmentcategory' => [
        'category1' => 'Category1',
        'category2' => 'Category2',
        'custom'    => 'Custom',
    ],
    // 邮件发送方式，1=SMTP，2=Mail
    'mail_type'          => '1',
    // SMTP 服务器地址
    'mail_smtp_host'     => 'smtp.qq.com',
    // SMTP 服务器端口
    'mail_smtp_port'     => '465',
    // SMTP 账号
    'mail_smtp_user'     => '',
    // SMTP 密码
    'mail_smtp_pass'     => '',
    // SMTP 加密方式，1=SSL，2=TSL
    'mail_verify_type'   => '2',
    // 发件人邮箱
    'mail_from'          => '',
];
