<?php

namespace app\common\library;

use think\db\Query;
use think\Exception;
use think\Loader;
use think\Model;
use think\Request;

/**
 * 查询参数构建器
 * 用于构建后台列表查询的条件、排序、分页等参数
 */
class QueryParamBuilder
{
    /**
     * 请求对象
     * @var Request
     */
    protected $request;

    /**
     * 模型对象
     * @var Model
     */
    protected $model;

    /**
     * 快速搜索字段
     * @var string|array
     */
    protected $searchFields = 'id';

    /**
     * 是否关联查询
     * @var bool
     */
    protected $relationSearch = false;

    /**
     * 数据限制模式
     * @var bool|string
     */
    protected $dataLimit = false;

    /**
     * 数据限制字段
     * @var string
     */
    protected $dataLimitField = 'admin_id';

    /**
     * 数据限制的ID集合
     * @var array
     */
    protected $dataLimitIds = [];

    /**
     * 允许的字段列表（小写）
     * @var array
     */
    protected $allowedFields = [];

    /**
     * 允许的操作符
     * @var array
     */
    protected static $allowedOperators = [
        '=', '<>', 'LIKE', 'NOT LIKE', 'LIKE %...%', 'NOT LIKE %...%',
        '>', '>=', '<', '<=', 'FINDIN', 'FINDINSET', 'FIND_IN_SET',
        'IN', 'IN(...)', 'NOT IN', 'NOT IN(...)',
        'BETWEEN', 'NOT BETWEEN', 'RANGE', 'NOT RANGE',
        'NULL', 'IS NULL', 'NOT NULL', 'IS NOT NULL',
    ];

    /**
     * 构造函数
     * @param Model|Query  $model   模型对象或Query对象
     * @param Request|null $request 请求对象
     */
    public function __construct($model = null, ?Request $request = null)
    {
        $this->model = $model;
        $this->request = $request;
        $this->allowedFields = array_map('strtolower', $model ? $model->getTableFields() : []);
    }

    /**
     * 设置搜索字段
     * @param string|array $fields 搜索字段
     * @return $this
     */
    public function setSearchFields($fields)
    {
        $this->searchFields = $fields;
        return $this;
    }

    /**
     * 设置是否关联查询
     * @param bool $relationSearch 是否关联查询
     * @return $this
     */
    public function setRelationSearch($relationSearch)
    {
        $this->relationSearch = $relationSearch;
        return $this;
    }

    /**
     * 设置数据限制
     * @param bool|string $dataLimit         auth/personal/false
     * @param string      $dataLimitField    限制字段
     * @param array       $dataLimitFieldIds 允许的管理员ID列表
     * @return $this
     */
    public function setDataLimit($dataLimit, $dataLimitField = 'admin_id', array $dataLimitFieldIds = [])
    {
        $this->dataLimit = $dataLimit;
        $this->dataLimitField = $dataLimitField;
        $this->dataLimitIds = $dataLimitFieldIds;

        return $this;
    }

    /**
     * 添加允许的字段
     * @param string|array $fields 允许的字段
     * @return $this
     */
    public function setAllowedFields($fields)
    {
        $fields = is_array($fields) ? $fields : explode(',', $fields);
        $fields = array_map('strtolower', $fields);
        $this->allowedFields = array_merge($this->allowedFields, $fields);
        return $this;
    }

    /**
     * 构建查询参数
     * @return array [$where, $sort, $order, $offset, $limit, $page, $alias, $bind]
     */
    public function build()
    {
        $search = $this->request->get("search", '');
        $filter = $this->request->get("filter", '');
        $op = $this->request->get("op", '', 'trim');
        $sort = $this->request->get("sort", $this->model ? ($this->model->getPk() ?: 'id') : 'id');
        $order = $this->request->get("order", "DESC");
        $offset = max(0, $this->request->get("offset/d", 0));
        $limit = max(0, $this->request->get("limit/d", 0));
        $limit = $limit ?: 999999;
        // 自动计算页码
        $page = $limit ? intval($offset / $limit) + 1 : 1;
        if ($this->request->has("page")) {
            $page = max(0, $this->request->get("page/d", 1));
        }
        $this->request->get([config('paginate.var_page') => $page]);

        //加强 $sort 和 $order 校验
        // 验证 field 为合法字段名（只允许字母、数字、下划线、点号，且不能有连续点或首尾点）
        if (!preg_match('/^[a-zA-Z0-9_]+(\.[a-zA-Z0-9_]+)*$/', $sort)) {
            //throw new Exception('invalid sort field: ' . $sort);
        }
        // 验证 $order 是否是ASC或DESC
        if (!in_array(strtoupper($order), ['ASC', 'DESC'])) {
            throw new Exception('invalid order field: ' . $order);
        }

        $filter = (array)json_decode($filter, true);
        $op = (array)json_decode($op, true);
        $filter = $filter ?: [];

        $where = [];
        $alias = [];
        $bind = [];
        $aliasName = '';

        if ($this->model && $this->relationSearch) {
            $name = $this->model->getTable();
            $alias[$name] = Loader::parseName(basename(str_replace('\\', '/', get_class($this->model))));
            $aliasName = $alias[$name] . '.';
        }

        // 处理排序字段
        $sort = $this->parseSort($sort, $aliasName);

        // 数据权限限制
        if ($this->dataLimit && is_array($this->dataLimitIds)) {
            $where[] = [$aliasName . $this->dataLimitField, 'in', $this->dataLimitIds];
        }

        // 快速搜索
        if ($search) {
            $searchArr = is_array($this->searchFields) ? $this->searchFields : explode(',', $this->searchFields);
            $validSearchFields = [];
            foreach ($searchArr as $field) {
                // 验证搜索字段是否合法
                if ($this->validateField($field, $alias)) {
                    $validSearchField = stripos($field, ".") === false ? $aliasName . $field : $field;
                    $validSearchFields[] = $validSearchField;
                }
            }
            if (!empty($validSearchFields)) {
                $where[] = [implode("|", $validSearchFields), "LIKE", "%{$search}%"];
            }
        }

        // 处理过滤条件
        $index = 0;
        foreach ($filter as $field => $value) {
            // 验证字段是否在允许列表中
            if (!$this->validateField($field, $alias)) {
                continue;
            }

            $sym = strtoupper($op[$field] ?? '=');
            // 验证操作符是否合法
            if (!in_array($sym, self::$allowedOperators)) {
                continue;
            }

            if (stripos($field, ".") === false) {
                $field = $aliasName . $field;
            }
            $value = !is_array($value) ? trim($value) : $value;

            // null和空字符串特殊处理
            if (!is_array($value)) {
                if (in_array(strtoupper($value), ['NULL', 'NOT NULL'])) {
                    $sym = strtoupper($value);
                }
                if (in_array($value, ['""', "''"])) {
                    $value = '';
                    $sym = '=';
                }
            }

            $this->handleOperator($sym, $field, $value, $bind, $index, $where);
            $index++;
        }

        if ($this->model) {
            $this->model->alias($alias);

            $model = $this->model;
            $where = function ($query) use ($where, $alias, $bind, $model) {
                $model->alias($alias);
                $model->bind($bind);
                foreach ($where as $k => $v) {
                    if (is_array($v)) {
                        call_user_func_array([$query, 'where'], $v);
                    } else {
                        $query->where($v);
                    }
                }
            };
        }

        return [$where, $sort, $order, $offset, $limit, $page, $alias, $bind];
    }

    /**
     * 验证字段是否合法
     * @param string $field 字段名（可能带表别名，如 user.username）
     * @return bool
     */
    protected function validateField($field, &$alias)
    {
        if (in_array($field, $this->allowedFields)) {
            return true;
        }

        // 转换为小写
        $checkField = strtolower($field);

        // 字段名格式校验：只允许 a-z0-9_-.
        if (!preg_match('/^[a-z0-9_\-\.]+$/i', $checkField)) {
            return false;
        }

        // 如果字段包含表别名（如 user.username）
        if (strpos($checkField, '.') !== false && !preg_match('/^[a-z0-9]+\.[a-z0-9_-]+$/i', $checkField)) {
            return false;
        }

        return true;
    }

    /**
     * 解析排序字段
     * @param string $sort      排序字段
     * @param string $aliasName 表别名
     * @return string
     */
    protected function parseSort($sort, $aliasName)
    {
        $sortArr = explode(',', $sort);
        foreach ($sortArr as $index => &$item) {
            $item = stripos($item, ".") === false ? $aliasName . trim($item) : $item;
        }
        unset($item);
        return implode(',', $sortArr);
    }

    /**
     * 处理操作符
     * @param string $sym   操作符
     * @param string $k     字段名
     * @param mixed  $v     值
     * @param array  $bind  绑定参数
     * @param int    $index 索引
     * @param array  $where 条件数组
     */
    protected function handleOperator($sym, $k, $v, &$bind, &$index, &$where)
    {
        switch ($sym) {
            case '=':
            case '<>':
                $where[] = [$k, $sym, (string)$v];
                break;
            case 'LIKE':
            case 'NOT LIKE':
            case 'LIKE %...%':
            case 'NOT LIKE %...%':
                $where[] = [$k, trim(str_replace('%...%', '', $sym)), "%{$v}%"];
                break;
            case '>':
            case '>=':
            case '<':
            case '<=':
                $where[] = [$k, $sym, intval($v)];
                break;
            case 'FINDIN':
            case 'FINDINSET':
            case 'FIND_IN_SET':
                $v = is_array($v) ? $v : explode(',', str_replace(' ', ',', $v));
                $findArr = array_values($v);
                foreach ($findArr as $idx => $item) {
                    $bindName = "item_" . $index . "_" . $idx;
                    $bind[$bindName] = $item;
                    $where[] = "FIND_IN_SET(:{$bindName}, `" . str_replace('.', '`.`', $k) . "`)";
                }
                break;
            case 'IN':
            case 'IN(...)':
            case 'NOT IN':
            case 'NOT IN(...)':
                $where[] = [$k, str_replace('(...)', '', $sym), is_array($v) ? $v : explode(',', $v)];
                break;
            case 'BETWEEN':
            case 'NOT BETWEEN':
            case 'RANGE':
            case 'NOT RANGE':
                $isRange = in_array($sym, ['RANGE', 'NOT RANGE']);

                // 1. 统一处理分隔符
                $val = $isRange ? str_replace(' - ', ',', $v) : $v;
                $arr = array_slice(explode(',', $val), 0, 2);

                // 2. 验证：必须包含逗号，且至少有一侧有值
                if (strpos($val, ',') === false) {
                    return;
                }

                // 确保 $arr 拥有两个元素，防止 Undefined offset 错误
                $arr = array_pad($arr, 2, '');
                $hasLeft = $arr[0] !== '';
                $hasRight = $arr[1] !== '';

                if (!$hasLeft && !$hasRight) {
                    return;
                }

                // 3. 处理单侧为空的情况（降级为比较符 >, <, >=, <=）
                $isPositive = in_array($sym, ['BETWEEN', 'RANGE']);

                if (!$hasLeft) {
                    $sym = $isPositive ? '<=' : '>';
                    $arr = $arr[1];
                } elseif (!$hasRight) {
                    $sym = $isPositive ? '>=' : '<';
                    $arr = $arr[0];
                } elseif ($isRange) {
                    // 两侧都有值，且为 RANGE 类型，替换为 BETWEEN
                    $sym = str_replace('RANGE', 'BETWEEN', $sym);
                }

                // 4. RANGE 类型追加 TIME 后缀
                if ($isRange) {
                    $sym .= ' TIME';
                }

                $where[] = [$k, $sym, $arr];
                break;
            case 'NULL':
            case 'IS NULL':
            case 'NOT NULL':
            case 'IS NOT NULL':
                $where[] = [$k, strtolower(str_replace('IS ', '', $sym))];
                break;
            default:
                break;
        }
    }
}