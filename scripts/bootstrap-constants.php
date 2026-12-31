<?php

/**
 * PHP 规范工具（PHP-CS-Fixer / PHPCS）专用引导
 *
 * 工具直接引入 vendor/autoload.php 时，fastadmin-addons 会因缺少 ThinkPHP 常量报错，
 * 这里提前补齐（与 thinkphp/base.php 定义保持一致），避免影响正常 Web/CLI 启动流程。
 */
if (!defined('DS')) {
    define('DS', DIRECTORY_SEPARATOR);
}
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', dirname(__DIR__) . DS);
}
if (!defined('APP_PATH')) {
    define('APP_PATH', ROOT_PATH . 'application' . DS);
}
