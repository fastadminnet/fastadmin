<?php

namespace app\admin\command;

use think\addons\AddonException;
use think\addons\Service;
use think\Config;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\Db;
use think\Exception;
use think\exception\PDOException;

class Addon extends Command
{
    protected function configure()
    {
        $this
            ->setName('addon')
            ->addOption('name', 'a', Option::VALUE_REQUIRED, 'addon name', null)
            ->addOption('action', 'c', Option::VALUE_REQUIRED, 'action(create/enable/disable/install/uninstall/upgrade/refresh/package/move)', 'create')
            ->addOption('force', 'f', Option::VALUE_OPTIONAL, 'force override', null)
            ->addOption('release', 'r', Option::VALUE_OPTIONAL, 'addon release version', null)
            ->addOption('uid', 'u', Option::VALUE_OPTIONAL, 'fastadmin uid', null)
            ->addOption('token', 't', Option::VALUE_OPTIONAL, 'fastadmin token', null)
            ->addOption('domain', 'd', Option::VALUE_OPTIONAL, 'domain', null)
            ->addOption('local', 'l', Option::VALUE_OPTIONAL, 'local package', null)
            ->setDescription('Addon manager');
    }

    protected function execute(Input $input, Output $output)
    {
        \think\Config::load(dirname(dirname(__FILE__)) . DS . 'config.php');
        $name = str_replace('\\', '/', trim((string)($input->getOption('name') ?: '')));
        $action = $input->getOption('action') ?: '';
        if (stripos($name, 'addons/') === 0) {
            $name = substr($name, 7);
        }
        $name = rtrim($name, '/');
        //强制覆盖
        $force = $input->getOption('force');
        //版本
        $release = $input->getOption('release') ?: '';
        //uid
        $uid = $input->getOption('uid') ?: '';
        //token
        $token = $input->getOption('token') ?: '';
        //domain
        $domain = $input->getOption('domain') ?: '';
        //本地安装包路径
        $local = $input->getOption('local');

        include_once dirname(__DIR__) . DS . 'common.php';

        if (!$action || !in_array($action, ['create', 'disable', 'enable', 'install', 'uninstall', 'refresh', 'upgrade', 'package', 'move'], true)) {
            throw new Exception('Please input correct action name');
        }
        if (!$name && $action !== 'refresh') {
            throw new Exception('Addon name could not be empty');
        }
        if ($name && !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $name)) {
            throw new Exception('Addon name is incorrect');
        }

        $extend = [];
        if ($uid !== '') {
            $extend['uid'] = $uid;
        }
        if ($token !== '') {
            $extend['token'] = $token;
        }
        if ($domain !== '') {
            $extend['domain'] = $domain;
        }
        if ($release !== '') {
            $extend['release'] = $release;
        }

        // 查询一次SQL,判断连接是否正常
        Db::execute('SELECT 1');

        $addonDir = ADDON_PATH . $name . DS;
        switch ($action) {
            case 'create':
                //非覆盖模式时如果存在则报错
                if (is_dir($addonDir) && !$force) {
                    throw new Exception("addon already exists!\nIf you need to create again, use the parameter --force=true ");
                }
                //如果存在先移除
                if (is_dir($addonDir)) {
                    rmdirs($addonDir);
                }
                mkdir($addonDir, 0755, true);
                mkdir($addonDir . DS . 'controller', 0755, true);
                $menuList = \app\common\library\Menu::export($name);
                $createMenu = $this->getCreateMenu($menuList);
                $prefix = Config::get('database.prefix');
                $createTableSql = '';
                try {
                    $result = Db::query('SHOW CREATE TABLE `' . $prefix . $name . '`;');
                    if (isset($result[0]) && isset($result[0]['Create Table'])) {
                        $createTableSql = $result[0]['Create Table'];
                    }
                } catch (PDOException $e) {
                }

                $data = [
                    'name'               => $name,
                    'addon'              => $name,
                    'addonClassName'     => ucfirst($name),
                    'addonInstallMenu'   => $createMenu ? '$menu = ' . var_export_short($createMenu) . ";\n\tMenu::create(\$menu);" : '',
                    'addonUninstallMenu' => $menuList ? 'Menu::delete("' . $name . '");' : '',
                    'addonEnableMenu'    => $menuList ? 'Menu::enable("' . $name . '");' : '',
                    'addonDisableMenu'   => $menuList ? 'Menu::disable("' . $name . '");' : '',
                ];
                $this->writeToFile('addon', $data, $addonDir . ucfirst($name) . '.php');
                $this->writeToFile('config', $data, $addonDir . 'config.php');
                $this->writeToFile('info', $data, $addonDir . 'info.ini');
                $this->writeToFile('controller', $data, $addonDir . 'controller' . DS . 'Index.php');
                if ($createTableSql) {
                    $createTableSql = str_replace('`' . $prefix, '`__PREFIX__', $createTableSql);
                    file_put_contents($addonDir . 'install.sql', $createTableSql);
                }

                $output->info('Create Successed!');
                break;
            case 'disable':
            case 'enable':
                try {
                    //调用启用、禁用的方法
                    Service::$action($name, $force ? 1 : 0);
                } catch (AddonException $e) {
                    if ($e->getCode() != -3) {
                        throw new Exception($e->getMessage());
                    }
                    if (!$force) {
                        $this->confirmConflictList($e, $output, $action == 'enable' ? 'override' : 'delete');
                    }
                    //调用启用、禁用的方法
                    Service::$action($name, 1);
                } catch (Exception $e) {
                    throw new Exception($e->getMessage());
                }
                $output->info(ucfirst($action) . ' Successed!');
                break;
            case 'install':
            case 'upgrade':
                try {
                    if ($action === 'upgrade' && !is_dir($addonDir)) {
                        throw new Exception('Addon is not installed');
                    }
                    if ($local) {
                        $this->installLocalPackage($local, $extend, $force);
                    } elseif ($action === 'install') {
                        Service::install($name, $force ? 1 : 0, $extend);
                    } else {
                        Service::upgrade($name, $extend);
                    }
                } catch (AddonException $e) {
                    if ($e->getCode() != -3 || $action === 'upgrade') {
                        throw new Exception($e->getMessage());
                    }
                    if (!$force) {
                        $this->confirmConflictList($e, $output, 'override');
                    }
                    if ($local) {
                        $this->installLocalPackage($local, $extend, 1);
                    } else {
                        Service::install($name, 1, $extend);
                    }
                } catch (Exception $e) {
                    throw new Exception($e->getMessage());
                }
                $output->info(ucfirst($action) . ' Successed!');
                break;
            case 'uninstall':
                //非覆盖模式时如果存在则报错
                if (!$force) {
                    throw new Exception('If you need to uninstall addon, use the parameter --force=true ');
                }
                try {
                    Service::uninstall($name, 0);
                } catch (AddonException $e) {
                    if ($e->getCode() != -3) {
                        throw new Exception($e->getMessage());
                    }
                    if (!$force) {
                        //如果有冲突文件则提醒
                        $data = $e->getData();
                        $conflictList = is_array($data) && isset($data['conflictlist']) && is_array($data['conflictlist']) ? $data['conflictlist'] : [];
                        foreach ($conflictList as $k => $v) {
                            $output->warning($v);
                        }
                        $output->info("Are you sure you want to delete all those files?  Type 'yes' to continue: ");
                        $line = fgets(defined('STDIN') ? STDIN : fopen('php://stdin', 'r'));
                        if (trim($line) != 'yes') {
                            throw new Exception('Operation is aborted!');
                        }
                    }
                    Service::uninstall($name, 1);
                } catch (Exception $e) {
                    throw new Exception($e->getMessage());
                }

                $output->info('Uninstall Successed!');
                break;
            case 'refresh':
                Service::refresh();
                $output->info('Refresh Successed!');
                break;
            case 'package':
                $infoFile = $addonDir . 'info.ini';
                if (!is_file($infoFile)) {
                    throw new Exception(__('Addon info file was not found'));
                }

                $info = get_addon_info($name);
                if (!$info) {
                    throw new Exception(__('Addon info file data incorrect'));
                }
                $infoname = $info['name'] ?? '';
                if (!$infoname || !preg_match('/^[a-zA-Z][a-zA-Z0-9_]*$/', $infoname) || $infoname !== $name) {
                    throw new Exception(__('Addon info name incorrect'));
                }

                $infoversion = $info['version'] ?? '';
                if (!$infoversion || !preg_match("/^\d+\.\d+\.\d+$/i", $infoversion)) {
                    throw new Exception(__('Addon info version incorrect'));
                }

                $addonTmpDir = RUNTIME_PATH . 'addons' . DS;
                if (!is_dir($addonTmpDir) && !@mkdir($addonTmpDir, 0755, true) && !is_dir($addonTmpDir)) {
                    throw new Exception('Unable to create temporary directory');
                }
                $addonFile = $addonTmpDir . $infoname . '-' . $infoversion . '.zip';
                if (!class_exists('ZipArchive')) {
                    throw new Exception(__('ZinArchive not install'));
                }
                $zip = new \ZipArchive();
                if ($zip->open($addonFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                    throw new Exception('Unable to create package archive:' . $addonFile);
                }

                $files = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($addonDir, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::LEAVES_ONLY
                );

                $addonDir = rtrim(str_replace(DS, '/', $addonDir), '/') . '/';
                $excludeDirRegex = "/\/(\.git|\.svn|\.vscode|\.idea|unpackage)\//i";
                foreach ($files as $key => $file) {
                    $filePath = str_replace(DS, '/', $file->getPathname());
                    if ($file->isDir() || preg_match($excludeDirRegex, $filePath)) {
                        continue;
                    }
                    $relativePath = substr($filePath, strlen($addonDir));
                    if (!in_array($file->getFilename(), ['.DS_Store', 'Thumbs.db'])) {
                        $zip->addFile($filePath, $relativePath);
                    }
                }

                $zip->close();
                $output->info('Package Resource Path:' . $addonFile);
                $output->info('Package Successed!');
                break;
            case 'move':
                $movePath = [
                    'adminOnlySelfDir' => ['admin/behavior', 'admin/controller', 'admin/library', 'admin/model', 'admin/validate', 'admin/view'],
                    'adminAllSubDir'   => ['admin/lang'],
                    'publicDir'        => ['public/assets/addons', 'public/assets/js/backend']
                ];
                $paths = [];
                $appPath = str_replace('/', DS, APP_PATH);
                $rootPath = str_replace('/', DS, ROOT_PATH);
                foreach ($movePath as $k => $items) {
                    switch ($k) {
                        case 'adminOnlySelfDir':
                            foreach ($items as $v) {
                                $v = str_replace('/', DS, $v);
                                $oldPath = $appPath . $v . DS . $name;
                                $newPath = $rootPath . 'addons' . DS . $name . DS . 'application' . DS . $v . DS . $name;
                                $paths[$oldPath] = $newPath;
                            }
                            break;
                        case 'adminAllSubDir':
                            foreach ($items as $v) {
                                $v = str_replace('/', DS, $v);
                                $vPath = $appPath . $v;
                                if (!is_dir($vPath)) {
                                    continue;
                                }
                                $list = scandir($vPath);
                                foreach ($list as $_v) {
                                    if (!in_array($_v, ['.', '..']) && is_dir($vPath . DS . $_v)) {
                                        $oldPath = $appPath . $v . DS . $_v . DS . $name;
                                        $newPath = $rootPath . 'addons' . DS . $name . DS . 'application' . DS . $v . DS . $_v . DS . $name;
                                        $paths[$oldPath] = $newPath;
                                    }
                                }
                            }
                            break;
                        case 'publicDir':
                            foreach ($items as $v) {
                                $v = str_replace('/', DS, $v);
                                $oldPath = $rootPath . $v . DS . $name;
                                $newPath = $rootPath . 'addons' . DS . $name . DS . $v . DS . $name;
                                $paths[$oldPath] = $newPath;
                            }
                            break;
                    }
                }
                foreach ($paths as $oldPath => $newPath) {
                    if (is_dir($oldPath)) {
                        if ($force && is_dir($newPath)) {
                            rmdirs($newPath);
                        }
                        copydirs($oldPath, $newPath);
                    }
                }
                $output->info('Move Successed!');
                break;
            default:
                break;
        }
    }

    /**
     * 提示并确认冲突文件覆盖/删除
     * @param AddonException $e
     * @param Output $output
     * @param string $verb
     * @throws Exception
     */
    protected function confirmConflictList(AddonException $e, Output $output, $verb)
    {
        $data = $e->getData();
        $conflictList = is_array($data) && isset($data['conflictlist']) && is_array($data['conflictlist']) ? $data['conflictlist'] : [];
        foreach ($conflictList as $v) {
            $output->warning($v);
        }
        $output->info('Are you sure you want to ' . $verb . " all those files?  Type 'yes' to continue: ");
        $line = fgets(defined('STDIN') ? STDIN : fopen('php://stdin', 'r'));
        if (trim((string)$line) != 'yes') {
            throw new Exception('Operation is aborted!');
        }
    }

    /**
     * 从本地 zip/fastaddon 包安装或升级插件
     * @param string $localFile
     * @param array  $extend
     * @param bool   $force
     * @return array
     * @throws Exception
     */
    protected function installLocalPackage($localFile, $extend = [], $force = false)
    {
        $localFile = (string)$localFile;
        if (!is_file($localFile) || !is_readable($localFile)) {
            throw new Exception('Local package file not found:' . $localFile);
        }
        $extension = strtolower(pathinfo($localFile, PATHINFO_EXTENSION));
        if (!in_array($extension, ['zip', 'fastaddon'], true)) {
            throw new Exception('Local package must be a zip or fastaddon file');
        }
        // Service::local 内部使用 move(rename) 移动文件，先复制到独立临时目录以保护原包
        $tempDir = RUNTIME_PATH . 'addons' . DS . 'local_' . md5(uniqid('', true)) . DS;
        if (!is_dir($tempDir) && !@mkdir($tempDir, 0755, true) && !is_dir($tempDir)) {
            throw new Exception('Unable to create temporary directory');
        }
        $tempFile = $tempDir . basename($localFile);
        try {
            if (!copy($localFile, $tempFile)) {
                throw new Exception('Unable to copy local package');
            }
            $file = (new \think\File($tempFile))->isTest(true)->setUploadInfo([
                'name'     => basename($localFile),
                'type'     => '',
                'size'     => filesize($tempFile),
                'tmp_name' => $tempFile,
                'error'    => 0,
            ]);
            return Service::local($file, $extend, (bool)$force);
        } finally {
            if (is_file($tempFile)) {
                @unlink($tempFile);
            }
            if (is_dir($tempDir)) {
                @rmdir($tempDir);
            }
        }
    }

    /**
     * 获取创建菜单的数组
     * @param array $menu
     * @return array
     */
    protected function getCreateMenu($menu)
    {
        $result = [];
        foreach ($menu as $k => & $v) {
            $arr = [
                'name'  => $v['name'],
                'title' => $v['title'],
            ];
            if ($v['icon'] != 'fa fa-circle-o') {
                $arr['icon'] = $v['icon'];
            }
            if ($v['ismenu']) {
                $arr['ismenu'] = $v['ismenu'];
            }
            if (isset($v['childlist']) && $v['childlist']) {
                $arr['sublist'] = $this->getCreateMenu($v['childlist']);
            }
            $result[] = $arr;
        }
        return $result;
    }

    /**
     * 写入到文件
     * @param string $name
     * @param array  $data
     * @param string $pathname
     * @return mixed
     */
    protected function writeToFile($name, $data, $pathname)
    {
        $search = $replace = [];
        foreach ($data as $k => $v) {
            $search[] = "{%{$k}%}";
            $replace[] = $v;
        }
        $stub = file_get_contents($this->getStub($name));
        $content = str_replace($search, $replace, $stub);

        if (!is_dir(dirname($pathname)) && !mkdir(dirname($pathname), 0755, true) && !is_dir(dirname($pathname))) {
            throw new Exception('Unable to create directory:' . dirname($pathname));
        }
        $result = file_put_contents($pathname, $content);
        if ($result === false) {
            throw new Exception('Unable to write file:' . $pathname);
        }
        return $result;
    }

    /**
     * 获取基础模板
     * @param string $name
     * @return string
     */
    protected function getStub($name)
    {
        return __DIR__ . '/Addon/stubs/' . $name . '.stub';
    }
}
