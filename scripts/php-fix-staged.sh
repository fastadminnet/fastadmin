#!/usr/bin/env bash
# 提交前仅修复暂存区中的 PHP 文件；未安装工具或找不到兼容的 PHP 解释器时跳过并提示。
set -euo pipefail

if [ "$#" -eq 0 ]; then
    exit 0
fi

FIXER="scripts/php-cs-fixer.php"
if [ ! -f "$FIXER" ] || [ ! -f "vendor/friendsofphp/php-cs-fixer/php-cs-fixer" ]; then
    echo "[lint-staged] 未安装 PHP-CS-Fixer，跳过 PHP 代码风格自动修复（可执行 composer install 后重试）" >&2
    exit 0
fi

# php-cs-fixer 的传递依赖 sebastian/diff 9.x 要求 PHP >= 8.4，低版本解释器会报语法错误
PHP_REQUIRED="8.4.0"

php_is_compatible() {
    local bin="$1"
    [ -n "$bin" ] || return 1
    command -v "$bin" >/dev/null 2>&1 || return 1
    "$bin" -r 'exit(version_compare(PHP_VERSION, "8.4.0", ">=") ? 0 : 1);' >/dev/null 2>&1
}

PHP_BIN="${PHP_BIN:-}"
if [ -n "$PHP_BIN" ] && ! php_is_compatible "$PHP_BIN"; then
    FOUND_VERSION="$("$PHP_BIN" -r 'echo PHP_VERSION;' 2>/dev/null || echo '未知')"
    echo "[lint-staged] PHP_BIN=${PHP_BIN}（PHP ${FOUND_VERSION}）低于 PHP ${PHP_REQUIRED}，跳过 PHP 代码风格自动修复" >&2
    exit 0
fi

if [ -z "$PHP_BIN" ]; then
    for candidate in /opt/homebrew/opt/php@8.4/bin/php /usr/local/opt/php@8.4/bin/php php8.4 php84 php; do
        if php_is_compatible "$candidate"; then
            PHP_BIN="$candidate"
            break
        fi
    done
fi

if [ -z "$PHP_BIN" ]; then
    echo "[lint-staged] 找不到 PHP >= ${PHP_REQUIRED} 的可执行文件，跳过 PHP 代码风格自动修复（可通过 PHP_BIN 指定，如 PHP_BIN=/opt/homebrew/opt/php@8.4/bin/php）" >&2
    exit 0
fi

"$PHP_BIN" "$FIXER" fix \
    --sequential \
    --path-mode=intersection \
    --config=.php-cs-fixer.dist.php \
    --diff \
    -- "$@"
