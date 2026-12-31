<?php

// 锁定的 dev 依赖 sebastian/diff 9.x 要求 PHP >= 8.4，低版本加载会直接报语法错误
if (PHP_VERSION_ID < 80400) {
    fwrite(STDERR, sprintf("[php-cs-fixer] 需要 PHP >= 8.4，当前 PHP %s；请使用 PHP 8.4 或设置 PHP_BIN 后重试。\n", PHP_VERSION));
    exit(1);
}

require __DIR__ . '/bootstrap-constants.php';
require __DIR__ . '/../vendor/friendsofphp/php-cs-fixer/php-cs-fixer';
