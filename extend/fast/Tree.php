<?php

namespace fast;

use think\Config;

/**
 * 通用的树型类
 * @author   XiaoYao <476552238li@gmail.com>
 * @modified 优化了索引结构，提升大批量数据下的递归性能
 */
class Tree
{
    /** @var Tree */
    protected static $instance;

    /** @var array 默认配置 */
    protected $config = [];

    /** @var array 合并后的配置 */
    public $options = [];

    /**
     * @var array 原始数据源
     */
    public $arr = [];

    /**
     * @var array ID为Key的数据索引 [id => data]
     */
    protected $data = [];

    /**
     * @var array 父子关系索引 [pid => [id1, id2...]]
     */
    protected $childrenMap = [];

    /**
     * @var array 树结构修饰符 [前导符, 节点符, 尾节点符]
     */
    public $icon = ['│', '├', '└'];

    public $nbsp = '&nbsp;';
    public $pidname = 'pid';

    public function __construct($options = [])
    {
        if ($config = Config::get('tree')) {
            $this->config = array_merge($this->config, $config);
        }
        $this->options = array_merge($this->config, $options);
    }

    /**
     * 单例模式初始化
     * @param array $options
     * @return Tree
     */
    public static function instance($options = [])
    {
        if (is_null(self::$instance)) {
            self::$instance = new static($options);
        }
        return self::$instance;
    }

    /**
     * 初始化数据并构建索引
     * 核心优化：在此处构建索引，避免后续递归中频繁遍历数组
     *
     * @param array  $arr     2维数组
     * @param string $pidname 父字段名称
     * @param string $nbsp    空格占位符
     * @return Tree
     */
    public function init($arr = [], $pidname = null, $nbsp = null)
    {
        // 重置状态，确保多次调用互不干扰
        $this->arr = $arr;
        $this->data = [];
        $this->childrenMap = [];

        if (!is_null($pidname)) {
            $this->pidname = $pidname;
        }
        if (!is_null($nbsp)) {
            $this->nbsp = $nbsp;
        }

        foreach ($arr as $item) {
            if (!is_array($item) || !isset($item['id'])) {
                continue;
            }
            $id = $item['id'];
            if (isset($this->data[$id])) {
                // 忽略重复 ID，避免同一节点被输出多次
                continue;
            }
            $pid = $item[$this->pidname] ?? 0;

            // 建立 ID => Data 映射
            $this->data[$id] = $item;

            // 建立 PID => ChildrenIDs 映射
            if (!isset($this->childrenMap[$pid])) {
                $this->childrenMap[$pid] = [];
            }
            $this->childrenMap[$pid][] = $id;
        }

        return $this;
    }

    /**
     * 得到直接子级数组
     * 优化：直接从索引读取，O(1) 复杂度
     * @param int|string $myid
     * @return array
     */
    public function getChild($myid)
    {
        if (!isset($this->childrenMap[$myid])) {
            return [];
        }

        $childIds = $this->childrenMap[$myid];
        $newarr = [];
        foreach ($childIds as $id) {
            if (isset($this->data[$id])) {
                $newarr[$id] = $this->data[$id];
            }
        }
        return $newarr;
    }

    /**
     * 读取指定节点的所有后代节点
     * @param int|string $myid
     * @param bool       $withself 是否包含自身
     * @return array
     */
    public function getChildren($myid, $withself = false)
    {
        $newarr = [];
        $visited = [$myid => true];

        // 如果包含自身
        if ($withself && isset($this->data[$myid])) {
            $newarr[] = $this->data[$myid];
        }

        // 使用栈模拟深度优先遍历，保持原有顺序并防止环形数据无限递归
        $stack = [];
        $children = $this->childrenMap[$myid] ?? [];
        foreach (array_reverse($children) as $childId) {
            if (!isset($visited[$childId])) {
                $stack[] = $childId;
            }
        }

        while ($stack) {
            $id = array_pop($stack);
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;
            if (!isset($this->data[$id])) {
                continue;
            }
            $newarr[] = $this->data[$id];
            $childIds = $this->childrenMap[$id] ?? [];
            foreach (array_reverse($childIds) as $childId) {
                if (!isset($visited[$childId])) {
                    $stack[] = $childId;
                }
            }
        }

        return $newarr;
    }

    /**
     * 读取指定节点的所有后代节点ID
     */
    public function getChildrenIds($myid, $withself = false)
    {
        $children = $this->getChildren($myid, $withself);
        return array_column($children, 'id');
    }

    /**
     * 得到当前位置的直接父级
     * 优化：直接从索引读取
     */
    public function getParent($myid)
    {
        if (!isset($this->data[$myid])) {
            return [];
        }

        $pid = $this->data[$myid][$this->pidname] ?? 0;
        if (isset($this->data[$pid])) {
            return [$this->data[$pid]];
        }

        return [];
    }

    /**
     * 得到当前位置所有父辈数组
     */
    public function getParents($myid, $withself = false)
    {
        if (!isset($this->data[$myid])) {
            return [];
        }

        $chain = [];
        $visited = [];
        $current = $myid;
        while (isset($this->data[$current]) && !isset($visited[$current])) {
            $visited[$current] = true;
            $chain[] = $this->data[$current];
            $pid = $this->data[$current][$this->pidname] ?? 0;
            if ($pid == $current) {
                break;
            }
            $current = $pid;
        }

        $chain = array_reverse($chain); // 保持层级顺序（根在前）
        if (!$withself) {
            array_pop($chain);
        }

        return $chain;
    }

    public function getParentsIds($myid, $withself = false)
    {
        $parents = $this->getParents($myid, $withself);
        return array_column($parents, 'id');
    }

    /**
     * 生成树型结构 Option (用于Select)
     */
    public function getTree($myid, $itemtpl = '<option value=@id @selected @disabled>@spacer@name</option>', $selectedids = '', $disabledids = '', $itemprefix = '', $toptpl = '', $visited = [])
    {
        if (isset($visited[$myid])) {
            return '';
        }
        $path = $visited;
        $path[$myid] = true;

        $ret = '';
        $childs = $this->getChild($myid);

        if (!$childs) {
            return $ret;
        }

        [$selectedArr, $hasSelected] = $this->normalizeIds($selectedids);
        [$disabledArr, $hasDisabled] = $this->normalizeIds($disabledids);

        $total = count($childs);
        $number = 1;

        foreach ($childs as $value) {
            $id = $value['id'];
            if (isset($path[$id])) {
                continue;
            }
            $isLast = ($number === $total);
            $prefixIcon = $isLast ? $this->icon[2] : $this->icon[1];
            $suffixIcon = $itemprefix ? ($isLast ? $this->nbsp : $this->icon[0]) : '';

            $spacer = $itemprefix ? $itemprefix . $prefixIcon : '';

            $isTopNode = (($value[$this->pidname] ?? 0) == 0 || !empty($this->childrenMap[$id]));
            $tpl = ($isTopNode && $toptpl) ? $toptpl : $itemtpl;

            $tempValue = $this->escapeTemplateVars($this->buildTemplateVars($value));
            $tempValue['@selected'] = ($hasSelected && in_array($id, $selectedArr)) ? 'selected' : '';
            $tempValue['@disabled'] = ($hasDisabled && in_array($id, $disabledArr)) ? 'disabled' : '';
            $tempValue['@spacer'] = $spacer;

            $ret .= strtr($tpl, $tempValue);
            $ret .= $this->getTree($id, $itemtpl, $selectedids, $disabledids, $itemprefix . $suffixIcon . $this->nbsp, $toptpl, $path);
            $number++;
        }
        return $ret;
    }

    /**
     * 生成树型结构 UL
     */
    public function getTreeUl($myid, $itemtpl, $selectedids = '', $disabledids = '', $wraptag = 'ul', $wrapattr = '', $visited = [])
    {
        if (isset($visited[$myid])) {
            return '';
        }
        $path = $visited;
        $path[$myid] = true;

        $str = '';
        $childs = $this->getChild($myid);

        if (!$childs) {
            return $str;
        }

        [$selectedArr, $hasSelected] = $this->normalizeIds($selectedids);
        [$disabledArr, $hasDisabled] = $this->normalizeIds($disabledids);

        foreach ($childs as $value) {
            $id = $value['id'];
            if (isset($path[$id])) {
                continue;
            }

            $tempValue = $this->escapeTemplateVars($this->buildTemplateVars($value));
            $tempValue['@selected'] = ($hasSelected && in_array($id, $selectedArr)) ? 'selected' : '';
            $tempValue['@disabled'] = ($hasDisabled && in_array($id, $disabledArr)) ? 'disabled' : '';

            $childdata = $this->getTreeUl($id, $itemtpl, $selectedids, $disabledids, $wraptag, $wrapattr, $path);
            $childlist = $childdata ? "<{$wraptag} {$wrapattr}>{$childdata}</{$wraptag}>" : '';

            $tempValue['@childlist'] = $childlist;

            $str .= strtr($itemtpl, $tempValue);
        }
        return $str;
    }

    /**
     * 生成菜单数据 (适配 FastAdmin 侧边栏逻辑)
     */
    public function getTreeMenu($myid, $itemtpl, $selectedids = '', $disabledids = '', $wraptag = 'ul', $wrapattr = '', $deeplevel = 0, $visited = [])
    {
        if (isset($visited[$myid])) {
            return '';
        }
        $path = $visited;
        $path[$myid] = true;

        $str = '';
        $childs = $this->getChild($myid);

        if (!$childs) {
            return $str;
        }

        [$selectedArr, $hasSelected] = $this->normalizeIds($selectedids);
        [$disabledArr, $hasDisabled] = $this->normalizeIds($disabledids);

        foreach ($childs as $value) {
            $id = $value['id'];
            if (isset($path[$id])) {
                continue;
            }

            $selected = $hasSelected && in_array($id, $selectedArr);
            $disabled = $hasDisabled && in_array($id, $disabledArr);

            $childdata = $this->getTreeMenu($id, $itemtpl, $selectedids, $disabledids, $wraptag, $wrapattr, $deeplevel + 1, $path);
            $childlist = $childdata ? "<{$wraptag} {$wrapattr}>{$childdata}</{$wraptag}>" : '';

            $hasChild = !empty($childdata);
            $url = isset($value['url']) ? (string)$value['url'] : '';

            $addtabs = '';
            if (!$hasChild && $url !== '' && stripos($url, '/') === 0 && !preg_match('/([?&])ref=/', $url)) {
                $addtabs = (stripos($url, '?') !== false ? '&' : '?') . 'ref=addtabs';
            }

            $caret = ($hasChild && (!isset($value['badge']) || $value['badge'] == '')) ? '<i class="fa fa-angle-left"></i>' : '';

            $classArr = [];
            if ($selected) {
                $classArr[] = 'active';
            }
            if ($disabled) {
                $classArr[] = 'disabled';
            }
            if ($hasChild) {
                $classArr[] = 'treeview';
                $isActive = preg_match('/class="[^"]*\bactive\b[^"]*"/i', $childlist) === 1;
                if (config('fastadmin.show_submenu') || $isActive) {
                    $classArr[] = 'treeview-open';
                    if ($isActive) {
                        $classArr[] = 'active';
                    }
                }
            }

            $tempValue = $this->escapeTemplateVars($this->buildTemplateVars($value), ['@extend', '@menutabs', '@menuclass', '@icon', '@badge']);
            $tempValue['@selected'] = $selected ? 'selected' : '';
            $tempValue['@disabled'] = $disabled ? 'disabled' : '';
            $tempValue['@childlist'] = $childlist;
            $tempValue['@url'] = ($hasChild || !$url) ? 'javascript:;' : htmlspecialchars($url, ENT_QUOTES, 'UTF-8', false);
            $tempValue['@addtabs'] = $addtabs;
            $tempValue['@caret'] = $caret;
            $tempValue['@badge'] = isset($value['badge']) && is_scalar($value['badge']) ? (string)$value['badge'] : '';
            $tempValue['@class'] = implode(' ', $classArr);

            $str .= strtr($itemtpl, $tempValue);
        }
        return $str;
    }

    /**
     * 获取树状数组 (嵌套结构)
     */
    public function getTreeArray($myid, $itemprefix = '', $visited = [])
    {
        if (isset($visited[$myid])) {
            return [];
        }
        $path = $visited;
        $path[$myid] = true;

        $childs = $this->getChild($myid);
        $data = [];

        $total = count($childs);
        $number = 1;

        foreach ($childs as $value) {
            $id = $value['id'];
            if (isset($path[$id])) {
                continue;
            }
            $isLast = ($number === $total);
            $prefixIcon = $isLast ? $this->icon[2] : $this->icon[1];
            $suffixIcon = $itemprefix ? ($isLast ? $this->nbsp : $this->icon[0]) : '';

            $value['spacer'] = $itemprefix ? $itemprefix . $prefixIcon : '';
            $value['childlist'] = $this->getTreeArray($id, $itemprefix . $suffixIcon . $this->nbsp, $path);

            $data[] = $value;
            $number++;
        }
        return $data;
    }

    /**
     * 将 getTreeArray 的结果扁平化为二维数组 (带Spacer)
     */
    public function getTreeList($data = [], $field = 'name')
    {
        $arr = [];
        foreach ($data as $v) {
            $childlist = $v['childlist'] ?? [];
            unset($v['childlist']);

            $spacer = $v['spacer'] ?? '';
            $v[$field] = $spacer . ' ' . ($v[$field] ?? '');
            $v['haschild'] = $childlist ? 1 : 0;

            if (isset($v['id'])) {
                $arr[] = $v;
            }

            if ($childlist) {
                $arr = array_merge($arr, $this->getTreeList($childlist, $field));
            }
        }
        return $arr;
    }

    /**
     * 现代化的树形转扁平化处理
     * @param int $pid
     * @return array
     */
    public function getTreeArrayList($pid = 0)
    {
        $items = [];
        foreach ($this->data as $id => $item) {
            $item['children'] = [];
            $items[$id] = $item;
        }

        $tree = [];
        foreach ($items as $id => &$item) {
            $itemPid = $item[$this->pidname] ?? 0;
            if ($itemPid == $pid || $itemPid == $id) {
                // 自身指向自身时视为根节点，避免引用成环
                $tree[] = &$item;
            } else {
                if (isset($items[$itemPid])) {
                    $items[$itemPid]['children'][] = &$item;
                }
            }
        }
        unset($item);

        return $this->getFlattenTree($tree);
    }

    /**
     * 递归扁平化
     */
    public function getFlattenTree($data, $level = 0, &$result = [])
    {
        if ($level > 1000) {
            return $result;
        }
        foreach ($data as $node) {
            $children = $node['children'] ?? [];
            unset($node['children']);

            $node['level'] = $level;
            $node['haschild'] = $children ? 1 : 0;

            $result[] = $node;

            if ($children) {
                $this->getFlattenTree($children, $level + 1, $result);
            }
        }
        return $result;
    }

    /**
     * 构建模板变量 (将 @key => value 映射)
     */
    protected function buildTemplateVars(array $value)
    {
        $tempValue = [];
        foreach ($value as $k => $v) {
            if ($v === null || is_scalar($v)) {
                $tempValue['@' . $k] = (string)$v;
            }
        }
        return $tempValue;
    }

    /**
     * 转义模板变量（跳过需要输出原始 HTML 的键）
     * @param array $vars
     * @param array $rawKeys
     * @return array
     */
    protected function escapeTemplateVars(array $vars, array $rawKeys = [])
    {
        foreach ($vars as $key => $value) {
            if (in_array($key, $rawKeys, true)) {
                continue;
            }
            if (is_string($value)) {
                $vars[$key] = htmlspecialchars($value, ENT_QUOTES, 'UTF-8', false);
            }
        }
        return $vars;
    }

    /**
     * 统一处理选中/禁用 ID 列表（兼容 '0' 与空值）
     * @param mixed $ids
     * @return array [ids数组, 是否启用]
     */
    protected function normalizeIds($ids)
    {
        if ($ids === null || $ids === '' || $ids === false) {
            return [[], false];
        }
        if (is_array($ids)) {
            return [$ids, !empty($ids)];
        }
        return [explode(',', (string)$ids), true];
    }
}
