<?php

namespace fast;

/**
 * 版本检测和对比
 */
class Version
{

    /**
     * 检测版本是否的版本要求的数据中
     *
     * @param string $version
     * @param array  $data
     * @return bool
     */
    public static function check($version, $data = [])
    {
        $version = (string)$version;
        //版本号以.分隔
        $data = is_array($data) ? $data : explode(',', (string)$data);
        $data = array_values(array_filter(array_map(function ($item) {
            return trim((string)$item);
        }, $data), function ($item) {
            return $item !== '';
        }));
        if ($data) {
            if (in_array("*", $data, true) || in_array($version, $data, true)) {
                return true;
            }
            $ver = explode('.', $version);
            if ($ver) {
                $versize = count($ver);
                //验证允许的版本
                foreach ($data as $m) {
                    $c = explode('.', (string)$m);
                    if (!$c || $versize != count($c)) {
                        continue;
                    }
                    $i = 0;
                    foreach ($c as $a => $k) {
                        if (!self::compare($ver[$a], $k)) {
                            continue 2;
                        } else {
                            $i++;
                        }
                    }
                    if ($i == $versize) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * 比较两个版本号
     *
     * @param string $v1
     * @param string $v2
     * @return boolean
     */
    public static function compare($v1, $v2)
    {
        $v1 = (string)$v1;
        $v2 = (string)$v2;
        if ($v2 === "*" || $v1 === $v2) {
            return true;
        }
        foreach (explode(',', $v2) as $v) {
            $v = trim($v);
            // 仅将 "a-b" 形式且两端均为数字的片段识别为区间，避免 "-1" 等畸形值死循环
            if (strpos($v, '-') > 0) {
                [$start, $stop] = explode('-', $v, 2);
                if (is_numeric($start) && is_numeric($stop)) {
                    if (is_numeric($v1) && (float)$v1 >= (float)$start && (float)$v1 <= (float)$stop) {
                        return true;
                    }
                    continue;
                }
            }
            if ($v1 == $v) {
                return true;
            }
        }
        return false;
    }
}
