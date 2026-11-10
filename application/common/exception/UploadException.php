<?php

namespace app\common\exception;

use think\Exception;
use Throwable;

class UploadException extends Exception
{
    /**
     * 附加数据（显式声明，避免 PHP 8.2 动态属性废弃）
     * @var mixed
     */
    public $data;

    public function __construct($message = "", $code = 0, $data = [])
    {
        $this->message = $message;
        $this->code = $code;
        $this->data = $data;
    }

}
