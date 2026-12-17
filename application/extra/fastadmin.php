<?php

// +----------------------------------------------------------------------
// | FastAdmin 配置（由 application/config.php 分离而来）
// | ThinkPHP 会自动加载 application/extra/fastadmin.php 并注册为 fastadmin 配置组
// | 原有调用方式 config('fastadmin.xxx') / Config::get('fastadmin.xxx') 保持不变
// +----------------------------------------------------------------------

// 加载版本常量 FA_VERSION（TP5 先加载 extra 配置，这里需先定义常量）
// 版本号唯一来源 application/version.php
require_once dirname(__DIR__) . '/version.php';

return [
    //是否开启前台会员中心
    'usercenter'              => true,
    //是否开启用户注册，不会影响使用手机号快捷注册登录
    'user_register'           => true,
    //会员注册验证码类型,支持email/mobile/wechat/text/false
    'user_register_captcha'   => 'text',
    //是否启用发送前验证码(用于短信和邮件发送)
    'user_api_captcha'        => false,
    //会员登录默认类型,支持mobile和account
    'user_login_type'         => 'account',
    //会员登录有效期时长(秒)
    'user_login_keeptime'     => 2592000,
    //会员允许输出的字段
    'user_allow_fields'       => ['id', 'username', 'nickname', 'mobile', 'avatar', 'score'],
    //用户注册协议
    'user_register_agreement' => true,
    //会员主页URL规则，{uid}表示用户的ID
    'user_home_url'           => '/u/{uid}',
    //是否启用会员字母头像
    'user_letter_avatar'      => true,
    //会员默认头像，仅当user_letter_avatar为false时有效
    'user_default_avatar'     => '/assets/img/avatar.png',
    //会员默认组别
    'user_default_group'      => 0,
    //会员初始积分
    'user_initial_score'      => 0,
    //是否启用会员等级规则,支持none/auto/up,none表示不影响等级,auto表示自动升降级,up表示只升不降
    'user_level_rule'         => '',
    //会员等级积分字典，键名表示等级，值表示所需的积分
    'user_level_dict'         => [1 => 0, 2 => 30, 3 => 100, 4 => 500, 5 => 1000, 6 => 2000, 7 => 3000, 8 => 5000, 9 => 8000, 10 => 10000],
    //后台登录验证码
    'login_captcha'           => !true,
    //后台登录失败超过10次则1天后重试
    'login_failure_retry'     => true,
    //登录防暴力破解：统计窗口内单账号最大失败次数(0关闭账号维度)
    'login_limit_max'         => 5,
    //登录防暴力破解：统计窗口内单IP最大失败次数(0关闭IP维度)
    'login_limit_ip_max'      => 20,
    //登录防暴力破解：统计窗口与锁定时长(秒,0关闭登录限流)
    'login_limit_window'      => 600,
    //后台是否同一账号同一时间只能在一个地方登录
    'login_unique'            => false,
    //后台是否开启IP变动检测
    'loginip_check'           => true,
    //后台登录页默认背景图
    'login_background'      => "",
    //短信验证码长度
    'sms_captcha_length'    => 6,
    //短信：同一手机号发送间隔(秒),0为不限制
    'sms_send_interval'     => 60,
    //短信：同一手机号每日最大发送次数,0为不限制
    'sms_send_max'          => 10,
    //短信：同一IP每小时最大发送次数,0为不限制
    'sms_send_ip_max'       => 5,
    //邮件验证码长度
    'ems_captcha_length'    => 6,
    //邮件：同一邮箱发送间隔(秒),0为不限制
    'ems_send_interval'     => 60,
    //邮件：同一邮箱每日最大发送次数,0为不限制
    'ems_send_max'          => 10,
    //邮件：同一IP每小时最大发送次数,0为不限制
    'ems_send_ip_max'       => 5,
    //是否启用简洁导航，如同时启用多级菜单导航，简洁导航将失效
    'simplenav'               => false,
    //是否启用多级菜单导航
    'multiplenav'             => false,
    //是否开启多选项卡(仅在开启多级菜单时起作用)
    'multipletab'             => true,
    //是否默认展示子菜单
    'show_submenu'            => false,
    //是否开启批量删除会员
    'multi_delete_user'       => false,
    //后台皮肤,为空时表示使用skin-color
    'adminskin'               => 'skin-color',
    //后台主体颜色
    'admin_primary_color'     => '#435ab9',
    //后台是否启用面包屑
    'breadcrumb'              => false,
    //是否允许未知来源的插件压缩包
    'unknownsources'          => false,
    //插件启用禁用时是否备份对应的全局文件
    'backup_global_files'     => true,
    //是否开启后台自动日志记录
    'auto_record_log'         => true,
    //插件纯净模式，插件启用后是否删除插件目录的application、public和assets文件夹
    'addon_pure_mode'       => !true,
    //允许跨域的域名,多个以,分隔
    'cors_request_domain'     => 'localhost,127.0.0.1,null',
    //是否开启API接口限流
    'api_rate_limit'          => true,
    //API接口限流：每个统计周期内单IP/单用户最大请求次数
    'api_rate_limit_max'      => 120,
    //API接口限流：统计周期(秒)
    'api_rate_limit_window'   => 60,
    //API接口限流排除的控制器/方法,格式如 common/init,支持通配符 *
    'api_rate_limit_exclude'  => [],
    //版本号（引用 application/version.php 中的 FA_VERSION 常量，升级只改该常量）
    'version'               => FA_VERSION,
    //API接口地址
    'api_url'               => 'https://api.fastadmin.net',

    //【安全】插件 API 的 SPKI 证书固定指纹（sha256// 前缀可省略），留空则仅依赖系统 CA
    'addon_api_pins'        => [],
    //【安全】插件 API 自定义 CA 证书路径，留空使用系统 CA Bundle
    'addon_api_ca_bundle'   => '',
    //【安全】公钥环：['keyid' => 'PEM 内容或文件路径', ...]，插件包验签的唯一公钥来源
    //签名信封中的 keyid 必须能在此找到，且未被 addon_sign_revoked_keyids 吊销；留空则回退到官方 API 的 md5 背书
    'addon_sign_keys'       => [
        'fa-2026' => ROOT_PATH . 'data' . DS . 'addon-public-2026.pem'
    ],
    //【安全】已吊销的 keyid 列表，私钥泄露时在此加入对应 keyid 即可让全站立即拒绝该密钥签发的包
    'addon_sign_revoked_keyids'  => [],
    //【安全】允许的时钟偏差（秒），用于校验清单 issued_at/expires_at，默认 300
    'addon_sign_clock_skew'      => 300,
    //【安全】是否允许安装低于站点已装版本的插件包（默认拒绝，防止旧版漏洞包被重放）
    'addon_sign_allow_downgrade' => false,
    //【安全】本地安装签名：['插件名' => '官网签发的签名信封', ...]，仅对上传安装生效。
    //本地安装会先调用官方 API 验证（POST /addon/valid），服务端在 data 段回传签名信封；
    //未回传时才回落到此项，因此本地安装与远程安装共用同一套清单验签
    //（keyid 信任、吊销、sha256、有效期、防降级）。
    //值必须是从官网申请并下载的完整信封，支持三种写法：
    //  'demo' => '<信封 JSON>'
    //  'demo' => ['signature' => '...', 'keyid' => '...', 'manifest' => 'base64(清单)']
    //  'demo' => [ <上述任意形式>, ... ]   // 同一插件的多个版本
    //manifest 与接口传输一致，必须是 base64_encode 后的清单原文（不要填明文多行清单）。
    //不接受裸签名：裸签名没有清单，无法约束版本与有效期。留空时本地安装只能在申请成功时通过。
    'addon_sign_local_pins' => [],
    //【安全】关闭调试模式（生产环境）时禁止卸载插件，避免误删插件文件与数据表；
    //如需在生产环境卸载，请临时开启调试模式，或把该项设为 false
    'addon_uninstall_require_debug' => true,
    //【安全】允许插件包下载的额外域名（默认仅信任 api_url 所在域名及其子域）
    // 该白名单同时约束 /addon/download 的 3xx 重定向目标；CDN 在不信任的域名上时需在此登记
    'addon_download_hosts'  => [],
];
