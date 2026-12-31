<?php

namespace app\admin\command;

use app\admin\command\Api\library\Builder;
use think\Config;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\Exception;

class Api extends Command
{
    protected function configure()
    {
        $site = Config::get('site');
        $this
            ->setName('api')
            ->addOption('url', 'u', Option::VALUE_OPTIONAL, 'default api url', '')
            ->addOption('cdnurl', 'd', Option::VALUE_OPTIONAL, 'default cdn url', '')
            ->addOption('module', 'm', Option::VALUE_OPTIONAL, 'module name(index/api)', 'api')
            ->addOption('output', 'o', Option::VALUE_OPTIONAL, 'output index file name', '')
            ->addOption('template', 'e', Option::VALUE_OPTIONAL, '', 'index.html')
            ->addOption('force', 'f', Option::VALUE_OPTIONAL, 'force override general file', false)
            ->addOption('title', 't', Option::VALUE_OPTIONAL, 'document title', $site['name'] ?? '')
            ->addOption('class', 'c', Option::VALUE_OPTIONAL | Option::VALUE_IS_ARRAY, 'extend class', null)
            ->addOption('language', 'l', Option::VALUE_OPTIONAL, 'language', 'zh-cn')
            ->addOption('addon', 'a', Option::VALUE_OPTIONAL, 'addon name', null)
            ->addOption('controller', 'r', Option::VALUE_REQUIRED | Option::VALUE_IS_ARRAY, 'controller name', null)
            ->setDescription('Build Api document from controller');
    }

    protected function execute(Input $input, Output $output)
    {
        $apiDir = __DIR__ . DS . 'Api' . DS;

        $force = $input->getOption('force');
        $url = $input->getOption('url');
        $cdnurl = $input->getOption('cdnurl');
        $language = $input->getOption('language');
        $template = $input->getOption('template');
        if (!preg_match("/^([a-z0-9]+)\.html\$/i", $template)) {
            throw new Exception('template file not correct');
        }
        $language = $language ?: 'zh-cn';
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_-]*$/', $language)) {
            throw new Exception('language name not correct');
        }
        $langFile = $apiDir . 'lang' . DS . $language . '.php';
        if (!is_file($langFile)) {
            throw new Exception('language file not found');
        }
        $lang = include $langFile;
        if (!is_array($lang)) {
            throw new Exception('language file invalid');
        }

        // 目标目录
        $outputDir = ROOT_PATH . 'runtime' . DS . 'docs' . DS;
        if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
            throw new Exception('Cannot create output directory ' . $outputDir);
        }
        $outputFilename = $input->getOption('output') ?: 'doc_' . date('Ymd_') . strtolower(\fast\Random::alnum(6)) . '.html';
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]*\.html$/', $outputFilename) || strpos($outputFilename, '..') !== false) {
            throw new Exception('output file name not correct');
        }
        if (strtolower($outputFilename) === 'api.html') {
            throw new Exception('api.html cannot be used as the output file name');
        }
        $outputFile = $outputDir . $outputFilename;
        if (is_file($outputFile) && !$force) {
            throw new Exception("api index file already exists!\nIf you need to rebuild again, use the parameter --force=true ");
        }
        // 模板文件
        $templateDir = $apiDir . 'template' . DS;
        $templateFile = $templateDir . $template;
        if (!is_file($templateFile)) {
            throw new Exception('template file not found');
        }
        // 额外的类
        $classes = $input->getOption('class');
        // 标题
        $title = $input->getOption('title');
        // 模块
        $module = strtolower((string)($input->getOption('module') ?: 'api'));
        if (!preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $module)) {
            throw new Exception('module name not correct');
        }
        if (in_array($module, ['admin', 'common'], true)) {
            throw new Exception('module not allowed');
        }
        // 插件
        $addon = $input->getOption('addon');

        if ($addon) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $addon)) {
                throw new Exception('addon name not correct');
            }
            $addonInfo = get_addon_info($addon);
            if (!$addonInfo) {
                throw new Exception('addon not found');
            }
            $moduleDir = ADDON_PATH . $addon . DS;
        } else {
            $moduleDir = APP_PATH . $module . DS;
        }
        if (!is_dir($moduleDir)) {
            throw new Exception('module not found');
        }

        //控制器名
        $controller = $input->getOption('controller') ?: [];
        $classes = is_array($classes) ? $classes : [];
        $controllerLayer = Config::get('url_controller_layer') . DS;
        if (!$controller) {
            $controllerDir = $moduleDir . $controllerLayer;
            if (!is_dir($controllerDir)) {
                throw new Exception('controller directory not found');
            }
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($controllerDir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );

            foreach ($files as $name => $file) {
                if (!$file->isDir() && $file->getExtension() == 'php') {
                    $filePath = $file->getRealPath();
                    $className = $this->getClassFromFile($filePath);
                    if ($className) {
                        $classes[] = $className;
                    }
                }
            }
        } else {
            foreach ($controller as $index => $item) {
                $itemPath = str_replace('\\', '/', (string)$item);
                $segments = explode('/', $itemPath);
                foreach ($segments as $segment) {
                    if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $segment)) {
                        throw new Exception('controller name not correct:' . $item);
                    }
                }
                $filePath = $moduleDir . $controllerLayer . implode(DS, $segments) . '.php';
                if (!is_file($filePath)) {
                    throw new Exception('controller not found:' . $item);
                }
                $className = $this->getClassFromFile($filePath);
                if ($className) {
                    $classes[] = $className;
                }
            }
        }

        $classes = array_values(array_unique(array_filter($classes)));
        sort($classes, SORT_STRING);

        $cdnurl = $cdnurl ?: Config::get('site.cdnurl');

        $config = [
            'sitename'    => config('site.name'),
            'title'       => $title,
            'author'      => config('site.name'),
            'description' => '',
            'apiurl'      => $url,
            'cdnurl'      => $cdnurl,
            'language'    => $language,
        ];

        Config::set('view_replace_str.__CDN__', $cdnurl);
        $builder = new Builder($classes);
        $content = $builder->render($templateFile, ['config' => $config, 'lang' => $lang]);

        if (!file_put_contents($outputFile, $content)) {
            throw new Exception('Cannot save the content to ' . $outputFile);
        }
        $output->info('Build Successed!');
        $output->info('Docs Location:' . $outputFile);
    }

    /**
     * 从文件获取命名空间和类名
     *
     * @param string $filename
     * @return string
     */
    protected function getClassFromFile($filename)
    {
        if (!is_file($filename) || !is_readable($filename)) {
            return '';
        }
        $getNext = null;
        $isNamespace = false;
        $skipNext = false;
        $namespace = '';
        $class = '';
        $prevName = '';
        foreach ($this->tokenizeSource((string)file_get_contents($filename)) as $token) {
            list($name, $text) = $token;
            switch ($name) {
                case 'T_NAMESPACE':
                    $isNamespace = true;
                    $namespace = '';
                    break;
                case 'T_EXTENDS':
                case 'T_USE':
                case 'T_IMPLEMENTS':
                    $skipNext = true;
                    break;
                case 'T_CLASS':
                    // 排除 Foo::class 常量与 new class 匿名类
                    if ($skipNext || $prevName === 'T_DOUBLE_COLON' || $prevName === 'T_NEW') {
                        $skipNext = false;
                    } else {
                        $getNext = 'class';
                    }
                    break;
                case 'T_NAME_QUALIFIED':
                case 'T_NS_SEPARATOR':
                case 'T_STRING':
                case ';':
                case '{':
                    if ($isNamespace) {
                        if ($name == ';' || $name == '{') {
                            $isNamespace = false;
                        } else {
                            $namespace .= $text;
                        }
                    } elseif ($skipNext) {
                        $skipNext = false;
                    } elseif ($getNext == 'class') {
                        $class = $text;
                        $getNext = null;
                        break 2;
                    }
                    break;
                default:
                    $getNext = null;
            }
            if ($name !== ';') {
                $prevName = $name;
            }
        }
        $className = $namespace . '\\' . $class;
        return preg_match('/([a-z0-9_\\]+)([a-z0-9_]+)$/i', $className) ? $className : '';
    }

    /**
     * 词法分析源码，返回 [token 名称, 文本] 列表
     *
     * PhpToken 是 PHP8.0 才引入的类，这里做统一封装以兼容 PHP7.4
     *
     * @param string $source
     * @return array
     */
    protected function tokenizeSource($source)
    {
        $result = [];
        if (class_exists('\PhpToken')) {
            foreach (\PhpToken::tokenize($source) as $token) {
                if ($token->isIgnorable()) {
                    continue;
                }
                $result[] = [$token->getTokenName(), $token->text];
            }
        } else {
            foreach (token_get_all($source) as $token) {
                if (is_array($token)) {
                    // 跳过空白与注释，与 PhpToken::isIgnorable() 行为一致
                    if (in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                        continue;
                    }
                    $result[] = [token_name($token[0]), $token[1]];
                } else {
                    // 单字符 token（如 ";") 名称与文本相同
                    $result[] = [$token, $token];
                }
            }
        }
        return $result;
    }
}
