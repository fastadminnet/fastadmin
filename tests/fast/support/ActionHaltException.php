<?php

declare(strict_types=1);

namespace tests\support;

use RuntimeException;

/**
 * 捕获控制器 error/success 跳转响应以便断言
 */
final class ActionHaltException extends RuntimeException
{
    public string $kind;
    public mixed $url;
    public mixed $data;

    public function __construct(string $kind, string $msg, mixed $url = null, mixed $data = '')
    {
        parent::__construct($msg);
        $this->kind = $kind;
        $this->url = $url;
        $this->data = $data;
    }
}
