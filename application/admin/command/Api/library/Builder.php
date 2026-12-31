<?php

namespace app\admin\command\Api\library;

use think\Config;

/**
 * @website https://github.com/calinrada/php-apidoc
 * @author  Calin Rada <rada.calin@gmail.com>
 * @author  Karson <karson@fastadmin.net>
 */
class Builder
{
    /**
     * @var \think\View
     */
    public $view = null;

    /**
     * parse classes
     * @var array
     */
    protected $classes = [];

    /**
     * @param array $classes
     */
    public function __construct($classes = [])
    {
        $this->classes = array_merge($this->classes, $classes);
        $this->view = new \think\View(Config::get('template'), Config::get('view_replace_str'));
    }

    protected function extractAnnotations()
    {
        $allClassAnnotation = [];
        $allClassMethodAnnotation = [];
        foreach ($this->classes as $class) {
            $classAnnotation = Extractor::getClassAnnotations($class);
            // 如果忽略
            if (isset($classAnnotation['ApiInternal'])) {
                continue;
            }
            $allClassAnnotation[$class] = $classAnnotation;
            $allClassMethodAnnotation[$class] = Extractor::getClassMethodAnnotations($class);
            //Extractor::getClassPropertyValues($class);
        }
        //$allClassPropertyValue = Extractor::getAllClassPropertyValues();

        //        foreach ($allClassMethodAnnotation as $className => &$methods) {
        //            foreach ($methods as &$method) {
        //                //权重判断
        //                if ($method && !isset($method['ApiWeigh']) && isset($allClassAnnotation[$className]['ApiWeigh'])) {
        //                    $method['ApiWeigh'] = $allClassAnnotation[$className]['ApiWeigh'];
        //                }
        //            }
        //        }
        //        unset($methods);
        return [$allClassAnnotation, $allClassMethodAnnotation];
    }

    protected function generateHeadersTemplate($docs)
    {
        if (!isset($docs['ApiHeaders'])) {
            return [];
        }

        $headerslist = [];
        foreach ($docs['ApiHeaders'] as $params) {
            $tr = [
                'name'        => $params['name'] ?? '',
                'type'        => $params['type'] ?? 'string',
                'sample'      => $params['sample'] ?? '',
                'required'    => $params['required'] ?? false,
                'description' => $params['description'] ?? '',
            ];
            $headerslist[] = $tr;
        }

        return $headerslist;
    }

    protected function generateParamsTemplate($docs)
    {
        if (!isset($docs['ApiParams'])) {
            return [];
        }

        $typeArr = [
            'integer' => 'number',
            'file'    => 'file',
        ];
        $paramslist = [];
        foreach ($docs['ApiParams'] as $params) {
            $type = strtolower($params['type'] ?? 'string');
            $inputtype = $typeArr[$type] ?? ($params['name'] == 'password' ? 'password' : 'text');
            $tr = [
                'name'        => $params['name'],
                'type'        => $type,
                'inputtype'   => $inputtype,
                'sample'      => $params['sample'] ?? '',
                'required'    => $params['required'] ?? true,
                'description' => $params['description'] ?? '',
            ];
            $paramslist[] = $tr;
        }

        return $paramslist;
    }

    protected function generateReturnHeadersTemplate($docs)
    {
        if (!isset($docs['ApiReturnHeaders'])) {
            return [];
        }

        $headerslist = [];
        foreach ($docs['ApiReturnHeaders'] as $params) {
            $tr = [
                'name'        => $params['name'] ?? '',
                'type'        => 'string',
                'sample'      => $params['sample'] ?? '',
                'required'    => isset($params['required']) && $params['required'] ? 'Yes' : 'No',
                'description' => $params['description'] ?? '',
            ];
            $headerslist[] = $tr;
        }

        return $headerslist;
    }

    protected function generateReturnParamsTemplate($st_params)
    {
        if (!isset($st_params['ApiReturnParams'])) {
            return [];
        }

        $paramslist = [];
        foreach ($st_params['ApiReturnParams'] as $params) {
            $tr = [
                'name'        => $params['name'] ?? '',
                'type'        => $params['type'] ?? 'string',
                'sample'      => $params['sample'] ?? '',
                'description' => $params['description'] ?? '',
            ];
            $paramslist[] = $tr;
        }

        return $paramslist;
    }

    /**
     * 提取注解参数值（兼容位置参数、命名参数与嵌套数组）
     * @param mixed $value
     * @param mixed $default
     * @return mixed
     */
    protected function getAnnotationValue($value, $default = '')
    {
        if (is_scalar($value)) {
            return $value;
        }
        if (is_array($value)) {
            if (isset($value['data']) && is_scalar($value['data'])) {
                return $value['data'];
            }
            foreach ($value as $item) {
                if (is_scalar($item)) {
                    return $item;
                }
            }
        }
        return $default;
    }

    protected function generateBadgeForMethod($data)
    {
        $method = strtoupper((string)$this->getAnnotationValue($data['ApiMethod'][0] ?? null, 'get'));
        $labes = [
            'POST'    => 'label-primary',
            'GET'     => 'label-success',
            'PUT'     => 'label-warning',
            'DELETE'  => 'label-danger',
            'PATCH'   => 'label-default',
            'OPTIONS' => 'label-info'
        ];

        return $labes[$method] ?? $labes['GET'];
    }

    public function parse()
    {
        list($allClassAnnotations, $allClassMethodAnnotations) = $this->extractAnnotations();

        $sectorArr = [];
        foreach ($allClassAnnotations as $index => &$allClassAnnotation) {
            // 如果设置隐藏，则不显示在文档
            if (isset($allClassAnnotation['ApiInternal'])) {
                continue;
            }
            $sector = isset($allClassAnnotation['ApiSector'][0])
                ? (string)$this->getAnnotationValue($allClassAnnotation['ApiSector'][0])
                : (string)$this->getAnnotationValue($allClassAnnotation['ApiTitle'][0] ?? '');
            if ($sector === '') {
                continue;
            }
            $sectorArr[$sector] = isset($allClassAnnotation['ApiWeigh'][0]) ? $this->getAnnotationValue($allClassAnnotation['ApiWeigh'][0], 0) : 0;
        }
        unset($allClassAnnotation);

        arsort($sectorArr);
        $routes = include CONF_PATH . 'route.php';
        $routes = is_array($routes) ? $routes : [];
        $subdomain = false;
        if (config('url_domain_deploy') && isset($routes['__domain__']) && isset($routes['__domain__']['api']) && $routes['__domain__']['api']) {
            $subdomain = true;
        }
        $counter = 0;
        $section = null;
        $docsList = [];
        foreach ($allClassMethodAnnotations as $class => $methods) {
            foreach ($methods as $name => $docs) {
                if (0 === count($docs)) {
                    continue;
                }
                $section = isset($docs['ApiSector'][0])
                    ? (string)$this->getAnnotationValue($docs['ApiSector'][0], (string)$class)
                    : $class;
                if ($section === '') {
                    $section = $class;
                }
                $route = (string)$this->getAnnotationValue($docs['ApiRoute'][0] ?? '', '');
                if ($subdomain) {
                    $route = preg_replace('#^/api(?=/|$)#', '', $route);
                }
                $route = str_replace('.', '/', $route);
                $docsList[$section][$name] = [
                    'id'                => $counter,
                    'method'            => $this->getAnnotationValue($docs['ApiMethod'][0] ?? null, 'get'),
                    'methodLabel'       => $this->generateBadgeForMethod($docs),
                    'section'           => $section,
                    'route'             => $route,
                    'title'             => $this->getAnnotationValue($docs['ApiTitle'][0] ?? null, ''),
                    'summary'           => $this->getAnnotationValue($docs['ApiSummary'][0] ?? null, ''),
                    'body'              => isset($docs['ApiBody'][0]) ? $this->getAnnotationValue($docs['ApiBody'][0], '') : '',
                    'headersList'       => $this->generateHeadersTemplate($docs),
                    'paramsList'        => $this->generateParamsTemplate($docs),
                    'returnHeadersList' => $this->generateReturnHeadersTemplate($docs),
                    'returnParamsList'  => $this->generateReturnParamsTemplate($docs),
                    'weigh'             => $this->getAnnotationValue($docs['ApiWeigh'][0] ?? null, 0),
                    'return'            => isset($docs['ApiReturn'][0]) ? $this->getAnnotationValue($docs['ApiReturn'][0], '') : '',
                    'needLogin'         => $docs['ApiPermissionLogin'][0] ?? false,
                    'needRight'         => $docs['ApiPermissionRight'][0] ?? false,
                ];
                $counter++;
            }
        }

        //重建排序
        foreach ($docsList as $index => &$methods) {
            $methodSectorArr = [];
            foreach ($methods as $name => $method) {
                $methodSectorArr[$name] = $method['weigh'] ?? 0;
            }
            arsort($methodSectorArr);
            $methods = array_merge(array_flip(array_keys($methodSectorArr)), $methods);
        }
        $docsList = array_merge(array_flip(array_keys($sectorArr)), $docsList);
        return $docsList;
    }

    public function getView()
    {
        return $this->view;
    }

    /**
     * 渲染
     * @param string $template
     * @param array  $vars
     * @return string
     */
    public function render($template, $vars = [])
    {
        $docsList = $this->parse();
        return $this->view->display(file_get_contents($template), array_merge($vars, ['docsList' => $docsList]));
    }
}
