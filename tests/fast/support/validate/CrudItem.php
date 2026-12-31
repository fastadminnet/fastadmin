<?php

declare(strict_types=1);

namespace tests\validate;

use think\Validate;

/**
 * Backend CRUD trait 模型验证测试验证器（区分 add/edit 场景字段）
 */
class CrudItem extends Validate
{
    protected $rule = [
        'name'   => 'require|min:3',
        'status' => 'in:0,1',
    ];

    protected $scene = [
        'add'  => 'name',
        'edit' => 'status',
    ];
}
