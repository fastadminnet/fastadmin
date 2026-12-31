<?php

declare(strict_types=1);

ob_start();
error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Asia/Shanghai');

define('FAST_TEST_ROOT', dirname(__DIR__, 2));
if (!defined('APP_PATH')) {
    define('APP_PATH', FAST_TEST_ROOT . '/application/');
}

if (!class_exists(\think\Loader::class, false)) {
    // 子进程 fixture 直接引入本文件时，尚未加载 Composer autoload，走原生 TP5 引导
    require_once FAST_TEST_ROOT . '/thinkphp/base.php';
} else {
    // PHPUnit 启动时已先加载 vendor/autoload.php，think\Loader 已由 Composer 加载；
    // 此处不重复 require thinkphp/base.php（其内部非幂等地 require Loader.php 与 define DS），
    // 而是按 base.php 的常量与初始化顺序补齐运行环境。
    $loaderFile = (new ReflectionClass(\think\Loader::class))->getFileName();
    $thinkPath = dirname((string)$loaderFile, 3) . DS;

    defined('THINK_VERSION') or define('THINK_VERSION', '5.0.30');
    defined('THINK_START_TIME') or define('THINK_START_TIME', microtime(true));
    defined('THINK_START_MEM') or define('THINK_START_MEM', memory_get_usage());
    defined('EXT') or define('EXT', '.php');
    defined('THINK_PATH') or define('THINK_PATH', $thinkPath);
    defined('LIB_PATH') or define('LIB_PATH', THINK_PATH . 'library' . DS);
    defined('CORE_PATH') or define('CORE_PATH', LIB_PATH . 'think' . DS);
    defined('TRAIT_PATH') or define('TRAIT_PATH', LIB_PATH . 'traits' . DS);
    defined('ROOT_PATH') or define('ROOT_PATH', dirname(realpath(APP_PATH)) . DS);
    defined('EXTEND_PATH') or define('EXTEND_PATH', ROOT_PATH . 'extend' . DS);
    defined('VENDOR_PATH') or define('VENDOR_PATH', ROOT_PATH . 'vendor' . DS);
    defined('RUNTIME_PATH') or define('RUNTIME_PATH', ROOT_PATH . 'runtime' . DS);
    defined('LOG_PATH') or define('LOG_PATH', RUNTIME_PATH . 'log' . DS);
    defined('CACHE_PATH') or define('CACHE_PATH', RUNTIME_PATH . 'cache' . DS);
    defined('TEMP_PATH') or define('TEMP_PATH', RUNTIME_PATH . 'temp' . DS);
    defined('CONF_PATH') or define('CONF_PATH', APP_PATH);
    defined('CONF_EXT') or define('CONF_EXT', EXT);
    defined('ENV_PREFIX') or define('ENV_PREFIX', 'PHP_');
    defined('IS_CLI') or define('IS_CLI', PHP_SAPI === 'cli');
    defined('IS_WIN') or define('IS_WIN', strpos(PHP_OS, 'WIN') !== false);

    if (is_file(ROOT_PATH . '.env')) {
        $env = parse_ini_file(ROOT_PATH . '.env', true);
        foreach ($env ?: [] as $key => $val) {
            if (is_array($val)) {
                foreach ($val as $k => $v) {
                    putenv(ENV_PREFIX . strtoupper($key) . '_' . strtoupper((string)$k) . '=' . $v);
                }
            } else {
                putenv(ENV_PREFIX . strtoupper($key) . '=' . $val);
            }
        }
    }

    \think\Loader::addNamespace([
        'think'    => LIB_PATH . 'think' . DS,
        'behavior' => LIB_PATH . 'behavior' . DS,
        'traits'   => LIB_PATH . 'traits' . DS,
    ]);
    $fallbackProp = new ReflectionProperty(\think\Loader::class, 'fallbackDirsPsr4');
    $fallbackDirs = (array)$fallbackProp->getValue();
    $fallbackDirs[] = rtrim(EXTEND_PATH, DS);
    $fallbackProp->setValue(null, $fallbackDirs);

    spl_autoload_register('think\\Loader::autoload', true, true);
    \think\Error::register();
    \think\Config::set(include THINK_PATH . 'convention' . EXT);

    \think\App::initCommon();
}

// 确保 extend/fast 下所有类都已加载（不依赖运行环境的自动加载配置）
foreach (glob(FAST_TEST_ROOT . '/extend/fast/*.php') ?: [] as $file) {
    require_once $file;
}

// 加载测试支撑类（含 PHPUnit 基类、测试桩与自定义模型/验证器映射）
foreach (glob(__DIR__ . '/support/*.php') ?: [] as $file) {
    require_once $file;
}
require_once __DIR__ . '/support/model/CrudItem.php';
require_once __DIR__ . '/support/validate/CrudItem.php';

/**
 * 数据库是否可用
 */
function fast_test_db_available(): bool
{
    static $available = null;
    if ($available !== null) {
        return $available;
    }
    try {
        \think\Db::query('SELECT 1');
        $available = true;
    } catch (\Throwable $e) {
        $available = false;
    }
    return $available;
}
