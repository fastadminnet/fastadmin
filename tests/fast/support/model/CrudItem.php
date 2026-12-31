<?php

declare(strict_types=1);

namespace tests\model;

use think\Model;
use traits\model\SoftDelete;

/**
 * Backend CRUD trait 测试专用模型（映射独立临时表，支持软删除）
 */
class CrudItem extends Model
{
    use SoftDelete;

    protected $name = 'trait_unit_crud';
    protected $autoWriteTimestamp = false;
    protected $deleteTime = 'deletetime';
}
