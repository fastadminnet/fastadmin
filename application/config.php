<?php

// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006~2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------
use think\Env;

return [
    // +----------------------------------------------------------------------
    // | 应用设置
    // +----------------------------------------------------------------------
    // 应用命名空间
    'app_namespace'           => 'app',
    // 应用调试模式
    'app_debug'               => Env::get('app.debug', false),
    // 应用Trace
    'app_trace'               => Env::get('app.trace', false),
    // 应用模式状态
    'app_status'              => '',
    // 是否支持多模块
    'app_multi_module'        => true,
    // 入口自动绑定模块
    'auto_bind_module'        => false,
    // 注册的根命名空间
    'root_namespace'          => [],
    // 扩展函数文件
    'extra_file_list'         => [THINK_PATH . 'helper' . EXT],
    // 默认输出类型
    'default_return_type'     => 'html',
    // 默认AJAX 数据返回格式,可选json xml ...
    'default_ajax_return'     => 'json',
    // 默认JSONP格式返回的处理方法
    'default_jsonp_handler'   => 'jsonpReturn',
    // 默认JSONP处理方法
    'var_jsonp_handler'       => 'callback',
    // 默认时区
    'default_timezone'        => 'PRC',
    // 是否开启多语言
    'lang_switch_on'          => false,
    // 默认全局过滤方法 用逗号分隔多个
    'default_filter'          => '',
    // 默认语言
    'default_lang'            => 'zh-cn',
    // 允许的语言列表
    'allow_lang_list'         => ['zh-cn', 'en'],
    // 应用类库后缀
    'class_suffix'            => false,
    // 控制器类后缀
    'controller_suffix'       => false,
    // 获取IP的变量
    'http_agent_ip'           => 'REMOTE_ADDR',
    // +----------------------------------------------------------------------
    // | 模块设置
    // +----------------------------------------------------------------------
    // 默认模块名
    'default_module'          => 'index',
    // 禁止访问模块
    'deny_module_list'        => ['common', 'admin'],
    // 默认控制器名
    'default_controller'      => 'Index',
    // 默认操作名
    'default_action'          => 'index',
    // 默认验证器
    'default_validate'        => '',
    // 默认的空控制器名
    'empty_controller'        => 'Error',
    // 操作方法后缀
    'action_suffix'           => '',
    // 自动搜索控制器
    'controller_auto_search'  => true,
    // +----------------------------------------------------------------------
    // | URL设置
    // +----------------------------------------------------------------------
    // PATHINFO变量名 用于兼容模式
    'var_pathinfo'            => 's',
    // 兼容PATH_INFO获取
    'pathinfo_fetch'          => ['ORIG_PATH_INFO', 'REDIRECT_PATH_INFO', 'REDIRECT_URL'],
    // pathinfo分隔符
    'pathinfo_depr'           => '/',
    // URL伪静态后缀
    'url_html_suffix'         => 'html',
    // URL普通方式参数 用于自动生成
    'url_common_param'        => false,
    // URL参数方式 0 按名称成对解析 1 按顺序解析
    'url_param_type'          => 0,
    // 是否开启路由
    'url_route_on'            => true,
    // 路由使用完整匹配
    'route_complete_match'    => false,
    // 路由配置文件（支持配置多个）
    'route_config_file'       => ['route'],
    // 是否强制使用路由
    'url_route_must'          => false,
    // 域名部署
    'url_domain_deploy'       => false,
    // 域名根，如thinkphp.cn
    'url_domain_root'         => '',
    // 是否自动转换URL中的控制器和操作名
    'url_convert'             => true,
    // 默认的访问控制器层
    'url_controller_layer'    => 'controller',
    // 表单请求类型伪装变量
    'var_method'              => '_method',
    // 表单ajax伪装变量
    'var_ajax'                => '_ajax',
    // 表单pjax伪装变量
    'var_pjax'                => '_pjax',
    // 是否开启请求缓存 true自动缓存 支持设置请求缓存规则
    'request_cache'           => false,
    // 请求缓存有效期
    'request_cache_expire'    => null,
    // +----------------------------------------------------------------------
    // | 模板设置
    // +----------------------------------------------------------------------
    'template'                => [
        // 模板引擎类型 支持 php think 支持扩展
        'type'           => 'Think',
        // 模板路径
        'view_path'      => '',
        // 模板后缀
        'view_suffix'    => 'html',
        // 模板文件名分隔符
        'view_depr'      => DS,
        // 模板引擎普通标签开始标记
        'tpl_begin'      => '{',
        // 模板引擎普通标签结束标记
        'tpl_end'        => '}',
        // 标签库标签开始标记
        'taglib_begin'   => '{',
        // 标签库标签结束标记
        'taglib_end'     => '}',
        'tpl_cache'      => true,
        'default_filter' => '',
    ],
    // 视图输出字符串内容替换,留空则会自动进行计算
    'view_replace_str'        => [
        '__PUBLIC__' => '',
        '__ROOT__'   => '',
        '__CDN__'    => '',
    ],
    // 默认跳转页面对应的模板文件
    'dispatch_success_tmpl'   => APP_PATH . 'common' . DS . 'view' . DS . 'tpl' . DS . 'dispatch_jump.tpl',
    'dispatch_error_tmpl'     => APP_PATH . 'common' . DS . 'view' . DS . 'tpl' . DS . 'dispatch_jump.tpl',
    // +----------------------------------------------------------------------
    // | 异常及错误设置
    // +----------------------------------------------------------------------
    // 异常页面的模板文件
    'exception_tmpl'          => APP_PATH . 'common' . DS . 'view' . DS . 'tpl' . DS . 'think_exception.tpl',
    // 自定义错误码模板
    'http_exception_template' => [
        // 定义404错误的模板渲染
        // 404 =>  APP_PATH . 'common/view/tpl/404.tpl',
    ],
    // 错误显示信息,非调试模式有效
    'error_message'           => '你所浏览的页面暂时无法访问',
    // 显示错误信息
    'show_error_msg'          => false,
    // 异常处理handle类 留空使用 \think\exception\Handle
    'exception_handle'        => '',
    // +----------------------------------------------------------------------
    // | 日志设置
    // +----------------------------------------------------------------------
    'log'                     => [
        // 日志记录方式，内置 file socket 支持扩展
        'type'  => 'File',
        // 日志保存目录
        'path'  => LOG_PATH,
        // 日志记录级别
        'level' => [],
    ],
    // +----------------------------------------------------------------------
    // | Trace设置 开启 app_trace 后 有效
    // +----------------------------------------------------------------------
    'trace'                   => [
        // 内置Html Console 支持扩展
        'type' => 'Html',
    ],
    // +----------------------------------------------------------------------
    // | 缓存设置
    // +----------------------------------------------------------------------
    'cache'                   => [
        // 驱动方式
        'type'   => 'Redis',
        // 缓存保存目录
        'path'   => CACHE_PATH,
        // 缓存前缀
        'prefix' => '',
        // 缓存有效期 0表示永久缓存
        'expire' => 0,
    ],
    // +----------------------------------------------------------------------
    // | 会话设置
    // +----------------------------------------------------------------------
    'session'                 => [
        'id'             => '',
        // SESSION_ID的提交变量,解决flash上传跨域
        'var_session_id' => '',
        // SESSION 前缀
        'prefix'         => 'think',
        // 驱动方式 支持redis memcache memcached
        'type'           => 'redis',
        // 是否自动开启 SESSION
        'auto_start'     => true,
        //'cache_limiter'=>''
    ],
    // +----------------------------------------------------------------------
    // | Cookie设置
    // +----------------------------------------------------------------------
    'cookie'                  => [
        // cookie 名称前缀
        'prefix'    => '',
        // cookie 保存时间
        'expire'    => 0,
        // cookie 保存路径
        'path'      => '/',
        // cookie 有效域名
        'domain'    => '',
        //  cookie 启用安全传输
        'secure'    => false,
        // httponly设置
        'httponly'  => '',
        // 是否使用 setcookie
        'setcookie' => true,
    ],
    //分页配置
    'paginate'                => [
        'type'      => 'bootstrap',
        'var_page'  => 'page',
        'list_rows' => 15,
    ],
    //验证码配置
    'captcha'                 => [
        // 验证码字符集合
        'codeSet'  => '2345678abcdefhijkmnpqrstuvwxyzABCDEFGHJKLMNPQRTUVWXY',
        // 验证码字体大小(px)
        'fontSize' => 18,
        // 是否画混淆曲线
        'useCurve' => false,
        //使用中文验证码
        'useZh'    => false,
        // 验证码图片高度
        'imageH'   => 40,
        // 验证码图片宽度
        'imageW'   => 130,
        // 验证码位数
        'length'   => 4,
        // 验证成功后是否重置
        'reset'    => true
    ],
    // +----------------------------------------------------------------------
    // | Token设置
    // +----------------------------------------------------------------------
    'token'                   => [
        // 驱动方式
        'type'     => 'Mysql',
        // 缓存前缀
        'key'      => 'cyHMBVCTnvO4x7ij5wFIm9qeNJogkQGA',
        // 加密方式
        'hashalgo' => 'ripemd160',
        // 缓存有效期 0表示永久缓存
        'expire'   => 0,
    ],
    //FastAdmin配置
    'fastadmin'               => [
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
        //后台是否同一账号同一时间只能在一个地方登录
        'login_unique'            => false,
        //后台是否开启IP变动检测
        'loginip_check'           => true,
        //后台登录页默认背景图
        'login_background'      => "",
        //短信验证码长度
        'sms_captcha_length'    => 6,
        //邮件验证码长度
        'ems_captcha_length'    => 6,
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
        //版本号
        'version'               => '1.6.11.20261211',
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
    ],
];
