<?php

declare(strict_types=1);

/**
 * PHP-CS-Fixer 配置
 *
 * 规范：PSR-12 + 项目约定（短数组、单引号、导入排序等）
 * 检查范围：application / extend / tests / patches
 *
 * 用法：
 *   composer cs:check  只检查不修改
 *   composer cs:fix    自动修复
 * 或：
 *   vendor/bin/php-cs-fixer fix --dry-run --diff
 */
$finder = PhpCsFixer\Finder::create()
    ->files()
    ->name('*.php')
    ->in([
        __DIR__ . '/application',
        __DIR__ . '/extend',
        __DIR__ . '/tests',
        __DIR__ . '/patches',
    ])
    ->ignoreDotFiles(true)
    ->ignoreVCS(true);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setUsingCache(true)
    ->setCacheFile(__DIR__ . '/runtime/.php-cs-fixer.cache')
    ->setRules([
        '@PSR12' => true,
        'array_syntax' => ['syntax' => 'short'],
        'ordered_imports' => [
            'sort_algorithm' => 'alpha',
            'imports_order' => ['class', 'function', 'const'],
        ],
        'no_unused_imports' => true,
        'single_quote' => true,
        'phpdoc_trim' => true,
        'no_empty_phpdoc' => true,
        'no_whitespace_in_blank_line' => true,
        'blank_line_after_opening_tag' => true,
        'encoding' => true,
    ])
    ->setFinder($finder);
