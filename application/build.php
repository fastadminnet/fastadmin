<?php

/**
 * 应用构建配置
 *
 * 定义 `php think build` 自动生成模块时使用的目录与文件结构。
 */

return [
    // 生成应用公共文件
    '__file__' => [],
    // 定义 demo 模块的自动生成（按照实际定义的文件名生成）
    'demo'     => [
        '__file__'   => ['common.php'],
        '__dir__'    => ['behavior', 'controller', 'model', 'view'],
        'controller' => ['Index', 'Test', 'UserType'],
        'model'      => ['User', 'UserType'],
        'view'       => ['index/index'],
    ],
    // 其他更多的模块定义
];
