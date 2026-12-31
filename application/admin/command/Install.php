<?php

namespace app\admin\command;

use fast\Random;
use PDO;
use think\Config;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\Db;
use think\Exception;
use think\Lang;
use think\Request;
use think\View;

class Install extends Command
{
    /**
     * 最低PHP版本
     * @var string
     */
    protected $minPhpVersion = '8.2.0';

    protected $model = null;
    /**
     * @var \think\View 视图类实例
     */
    protected $view;

    /**
     * @var \think\Request Request 实例
     */
    protected $request;

    protected function configure()
    {
        $config = Config::get('database');
        $this
            ->setName('install')
            ->addOption('hostname', 'a', Option::VALUE_OPTIONAL, 'mysql hostname', $config['hostname'])
            ->addOption('hostport', 'o', Option::VALUE_OPTIONAL, 'mysql hostport', $config['hostport'])
            ->addOption('database', 'd', Option::VALUE_OPTIONAL, 'mysql database', $config['database'])
            ->addOption('prefix', 'r', Option::VALUE_OPTIONAL, 'table prefix', $config['prefix'])
            ->addOption('username', 'u', Option::VALUE_OPTIONAL, 'mysql username', $config['username'])
            ->addOption('password', 'p', Option::VALUE_OPTIONAL, 'mysql password', $config['password'])
            ->addOption('force', 'f', Option::VALUE_OPTIONAL, 'force override', false)
            ->setDescription('New installation of FastAdmin');
    }

    /**
     * 命令行安装
     */
    protected function execute(Input $input, Output $output)
    {
        define('INSTALL_PATH', APP_PATH . 'admin' . DS . 'command' . DS . 'Install' . DS);
        // 覆盖安装
        $force = $input->getOption('force');
        $hostname = $input->getOption('hostname');
        $hostport = $input->getOption('hostport');
        $database = $input->getOption('database');
        $prefix = $input->getOption('prefix');
        $username = $input->getOption('username');
        $password = $input->getOption('password');

        $installLockFile = INSTALL_PATH . 'install.lock';
        if (is_file($installLockFile) && !$force) {
            throw new Exception("\nFastAdmin already installed!\nIf you need to reinstall again, use the parameter --force=true ");
        }

        $adminUsername = 'admin';
        $adminPassword = Random::alnum(10);
        $adminEmail = 'admin@admin.com';
        $siteName = __('My Website');

        $adminName = $this->installation($hostname, $hostport, $database, $username, $password, $prefix, $adminUsername, $adminPassword, $adminEmail, $siteName);
        if ($adminName) {
            $output->highlight("Admin url:https://www.example.com/{$adminName}");
        }

        $output->highlight("Admin username:{$adminUsername}");
        $output->highlight("Admin password:{$adminPassword}");

        \think\Cache::rm('__menu__');

        $output->info('Install Successed!');
    }

    /**
     * PC端安装
     */
    public function index()
    {
        $this->view = View::instance(array_merge(Config::get('template'), ['tpl_cache' => false]));
        $this->request = Request::instance();

        define('INSTALL_PATH', APP_PATH . 'admin' . DS . 'command' . DS . 'Install' . DS);

        $lang = $this->request->langset();
        $lang = preg_match("/^([a-zA-Z\-_]{2,10})\$/i", $lang) ? $lang : 'zh-cn';

        if (!$lang || in_array($lang, ['zh-cn', 'zh-hans-cn'])) {
            Lang::load(INSTALL_PATH . 'zh-cn.php');
        }

        $installLockFile = INSTALL_PATH . 'install.lock';

        if (is_file($installLockFile)) {
            $installedMsg = __('The system has been installed. If you need to reinstall, please remove %s first', 'install.lock');
            if ($this->request->isPost()) {
                return json(['code' => 0, 'msg' => $installedMsg, 'url' => null, 'data' => null]);
            }
            echo $installedMsg;
            exit;
        }
        $output = function ($code, $msg, $url = null, $data = null) {
            return json(['code' => $code, 'msg' => $msg, 'url' => $url, 'data' => $data]);
        };

        if ($this->request->isPost()) {
            $mysqlHostname = trim((string)$this->request->post('mysqlHostname', '127.0.0.1'));
            $mysqlHostport = trim((string)$this->request->post('mysqlHostport', '3306'));
            if (preg_match('/^\[(.+)\]:(\d+)$/', $mysqlHostname, $matches)) {
                $mysqlHostname = $matches[1];
                $mysqlHostport = $matches[2];
            } elseif (substr_count($mysqlHostname, ':') === 1) {
                $hostArr = explode(':', $mysqlHostname);
                $mysqlHostname = $hostArr[0];
                $mysqlHostport = $hostArr[1];
            }
            $mysqlUsername = trim((string)$this->request->post('mysqlUsername', 'root'));
            $mysqlPassword = (string)$this->request->post('mysqlPassword', '');
            $mysqlDatabase = trim((string)$this->request->post('mysqlDatabase', ''));
            $mysqlPrefix = trim((string)$this->request->post('mysqlPrefix', 'fa_'));
            $adminUsername = trim((string)$this->request->post('adminUsername', 'admin'));
            $adminPassword = (string)$this->request->post('adminPassword', '');
            $adminPasswordConfirmation = (string)$this->request->post('adminPasswordConfirmation', '');
            $adminEmail = trim((string)$this->request->post('adminEmail', 'admin@admin.com'));
            $siteName = trim((string)$this->request->post('siteName', __('My Website')));

            if ($mysqlHostport === '' || !ctype_digit($mysqlHostport) || (int)$mysqlHostport < 1 || (int)$mysqlHostport > 65535) {
                return $output(0, __('Please input correct port'));
            }
            if ($adminPassword !== $adminPasswordConfirmation) {
                return $output(0, __('The two passwords you entered did not match'));
            }

            $adminName = '';
            try {
                $adminName = $this->installation($mysqlHostname, $mysqlHostport, $mysqlDatabase, $mysqlUsername, $mysqlPassword, $mysqlPrefix, $adminUsername, $adminPassword, $adminEmail, $siteName);
            } catch (\Throwable $e) {
                // AJAX 安装接口统一返回 JSON，避免框架异常页（含堆栈）被当作纯文本插入页面
                return $output(0, $e->getMessage());
            }
            return $output(1, __('Install Successed'), null, ['adminName' => $adminName]);
        }
        $errInfo = '';
        try {
            $this->checkenv();
        } catch (\Exception $e) {
            $errInfo = $e->getMessage();
        }

        $dbConfig = [];
        $envFile = ROOT_PATH . '.env';
        $pdoOk = extension_loaded('PDO') && extension_loaded('pdo_mysql');
        $permOk = is_really_writable(CONF_PATH . 'config.php') && (!file_exists($envFile) || is_really_writable($envFile));
        $resOk = is_dir(ROOT_PATH . 'thinkphp') && is_dir(ROOT_PATH . 'vendor') && is_dir(ROOT_PATH . 'public' . DS . 'assets' . DS . 'libs');
        $checks = [
            ['label' => __('PHP version'), 'value' => PHP_VERSION, 'ok' => version_compare(PHP_VERSION, $this->minPhpVersion, '>=')],
            ['label' => __('PDO / MySQL extension'), 'value' => $pdoOk ? __('Pass') : __('Abnormal'), 'ok' => $pdoOk],
            ['label' => __('Config permission'), 'value' => $permOk ? __('Writable') : __('Not writable'), 'ok' => $permOk],
            ['label' => __('Core resources'), 'value' => $resOk ? __('Complete') : __('Missing'), 'ok' => $resOk],
        ];

        return $this->view->fetch(INSTALL_PATH . 'install.html', [
            'errInfo'    => $errInfo,
            'checks'     => $checks,
            'dbConfig'   => $dbConfig,
            'version'    => (string)config('fastadmin.version'),
        ]);
    }

    /**
     * 执行安装
     */
    protected function installation($mysqlHostname, $mysqlHostport, $mysqlDatabase, $mysqlUsername, $mysqlPassword, $mysqlPrefix, $adminUsername, $adminPassword, $adminEmail = null, $siteName = null)
    {
        // 先校验参数，避免非法输入先触发环境或权限错误
        $this->validateInstallationParams(
            $mysqlHostname,
            $mysqlHostport,
            $mysqlDatabase,
            $mysqlUsername,
            $mysqlPassword,
            $mysqlPrefix,
            $adminUsername,
            $adminPassword,
            $adminEmail,
            $siteName
        );

        $this->checkenv();

        $sql = file_get_contents(INSTALL_PATH . 'fastadmin.sql');

        $sql = str_replace('`fa_', "`{$mysqlPrefix}", $sql);

        // 先尝试能否自动创建数据库
        $config = Config::get('database');
        try {
            $pdo = new PDO("{$config['type']}:host={$mysqlHostname}" . ($mysqlHostport ? ";port={$mysqlHostport}" : ''), $mysqlUsername, $mysqlPassword);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->query("CREATE DATABASE IF NOT EXISTS `{$mysqlDatabase}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;");

            // 连接install命令中指定的数据库
            $instance = Db::connect([
                'type'     => "{$config['type']}",
                'hostname' => "{$mysqlHostname}",
                'hostport' => "{$mysqlHostport}",
                'database' => "{$mysqlDatabase}",
                'username' => "{$mysqlUsername}",
                'password' => "{$mysqlPassword}",
                'prefix'   => "{$mysqlPrefix}",
            ]);

            // 查询一次SQL,判断连接是否正常
            $instance->execute('SELECT 1');

            // 调用原生PDO对象进行批量查询
            $instance->getPdo()->exec($sql);
        } catch (\PDOException $e) {
            throw new Exception($e->getMessage());
        }
        // 后台入口文件
        $adminFile = ROOT_PATH . 'public' . DS . 'admin.php';

        // 数据库配置文件
        $envSampleFile = ROOT_PATH . '.env.sample';
        $envFile = ROOT_PATH . '.env';
        if (!file_exists($envFile)) {
            if (!copy($envSampleFile, $envFile)) {
                throw new Exception(__('Failed to copy %s to %s', '.env.sample', '.env'));
            }
        }

        $envText = (string)@file_get_contents($envFile);
        $envText = $this->buildDatabaseEnvContent($envText, [
            'hostname' => $mysqlHostname,
            'hostport' => $mysqlHostport,
            'database' => $mysqlDatabase,
            'username' => $mysqlUsername,
            'password' => $mysqlPassword,
            'prefix'   => $mysqlPrefix,
        ]);

        // 检测能否成功写入数据库配置
        $result = @file_put_contents($envFile, $envText);
        if ($result === false) {
            throw new Exception(__('The current permissions are insufficient to write the file %s', '.env'));
        }

        // 设置新的Token随机密钥key
        $oldTokenKey = config('token.key');
        $newTokenKey = \fast\Random::alnum(32);
        $coreConfigFile = CONF_PATH . 'config.php';
        $coreConfigText = @file_get_contents($coreConfigFile);
        if ($coreConfigText === false) {
            throw new Exception(__('The current permissions are insufficient to write the file %s', 'application/config.php'));
        }
        $coreConfigText = $this->buildCoreConfigWithTokenKey($coreConfigText, $oldTokenKey, $newTokenKey);

        $result = @file_put_contents($coreConfigFile, $coreConfigText);
        if ($result === false) {
            throw new Exception(__('The current permissions are insufficient to write the file %s', 'application/config.php'));
        }

        $avatar = '/assets/img/avatar.png';
        // 变更默认管理员密码
        $adminPassword = $adminPassword ?: Random::alnum(8);
        $adminEmail = $adminEmail ?: 'admin@example.com';
        $newSalt = substr(md5(uniqid(true)), 0, 6);
        $newPassword = md5(md5($adminPassword) . $newSalt);
        $data = ['username' => $adminUsername, 'email' => $adminEmail, 'avatar' => $avatar, 'password' => $newPassword, 'salt' => $newSalt];
        $instance->name('admin')->where('username', 'admin')->update($data);

        // 变更前台默认用户的密码,随机生成
        $newSalt = substr(md5(uniqid(true)), 0, 6);
        $newPassword = md5(md5(Random::alnum(8)) . $newSalt);
        $instance->name('user')->where('username', 'admin')->update(['avatar' => $avatar, 'password' => $newPassword, 'salt' => $newSalt]);

        // 修改后台入口
        $adminName = '';
        if (is_file($adminFile)) {
            $candidate = Random::alpha(10) . '.php';
            if (rename($adminFile, ROOT_PATH . 'public' . DS . $candidate)) {
                $adminName = $candidate;
            }
        }

        //修改站点名称
        if ($siteName != config('site.name')) {
            $instance->name('config')->where('name', 'name')->update(['value' => $siteName]);
            $siteConfigFile = CONF_PATH . 'extra' . DS . 'site.php';
            $siteConfig = include $siteConfigFile;
            $configList = $instance->name('config')->select();
            foreach ($configList as $k => $value) {
                if (in_array($value['type'], ['selects', 'checkbox', 'images', 'files'])) {
                    $value['value'] = is_array($value['value']) ? $value['value'] : explode(',', $value['value']);
                }
                if ($value['type'] == 'array') {
                    $value['value'] = (array)json_decode($value['value'], true);
                }
                $siteConfig[$value['name']] = $value['value'];
            }
            $siteConfig['name'] = $siteName;
            file_put_contents($siteConfigFile, '<?php' . "\n\nreturn " . var_export_short($siteConfig) . ";\n");
        }

        $installLockFile = INSTALL_PATH . 'install.lock';
        //检测能否成功写入lock文件
        $result = @file_put_contents($installLockFile, 1);
        if (!$result) {
            throw new Exception(__('The current permissions are insufficient to write the file %s', 'application/admin/command/Install/install.lock'));
        }

        try {
            //删除安装脚本
            @unlink(ROOT_PATH . 'public' . DS . 'install.php');
        } catch (\Exception $e) {
        }

        return $adminName;
    }

    /**
     * 检测环境
     */
    protected function checkenv()
    {
        // 检测目录是否存在
        $checkDirs = [
            'thinkphp',
            'vendor',
            'public' . DS . 'assets' . DS . 'libs'
        ];

        if (version_compare(PHP_VERSION, $this->minPhpVersion, '<')) {
            throw new Exception(__('The current PHP %s is too low, please use PHP %s or higher', PHP_VERSION, $this->minPhpVersion));
        }
        if (!extension_loaded('PDO') || !extension_loaded('pdo_mysql')) {
            throw new Exception(__('PDO is not currently installed and cannot be installed'));
        }
        $envFile = ROOT_PATH . '.env';
        if (!is_really_writable($envFile) && !(!file_exists($envFile) && is_really_writable(ROOT_PATH))) {
            throw new Exception(__('The current permissions are insufficient to write the file %s', '.env'));
        }
        if (!is_really_writable(CONF_PATH . 'config.php')) {
            throw new Exception(__('The current permissions are insufficient to write the file %s', 'application/config.php'));
        }
        foreach ($checkDirs as $k => $v) {
            if (!is_dir(ROOT_PATH . $v)) {
                throw new Exception(__('Please go to the official website to download the full package or resource package and try to install'));
            }
        }
        return true;
    }

    /**
     * 校验安装参数
     * @param mixed $mysqlHostname
     * @param mixed $mysqlHostport
     * @param mixed $mysqlDatabase
     * @param mixed $mysqlUsername
     * @param mixed $mysqlPassword
     * @param mixed $mysqlPrefix
     * @param mixed $adminUsername
     * @param mixed $adminPassword
     * @param mixed $adminEmail
     * @param mixed $siteName
     * @return bool
     * @throws Exception
     */
    protected function validateInstallationParams(
        $mysqlHostname,
        $mysqlHostport,
        $mysqlDatabase,
        $mysqlUsername,
        $mysqlPassword,
        $mysqlPrefix,
        $adminUsername,
        $adminPassword,
        $adminEmail,
        $siteName
    ) {
        if (!preg_match('/^[a-zA-Z0-9.\-\[\]:]+$/', (string)$mysqlHostname)) {
            throw new Exception(__('Please input correct hostname'));
        }
        if ($mysqlHostport !== '' && $mysqlHostport !== null && (!is_numeric($mysqlHostport) || (int)$mysqlHostport < 1 || (int)$mysqlHostport > 65535)) {
            throw new Exception(__('Please input correct port'));
        }
        if ($mysqlDatabase == '' || !preg_match('/^[a-zA-Z0-9_]{1,64}$/', (string)$mysqlDatabase)) {
            throw new Exception(__('Please input correct database'));
        }
        if (!preg_match('/^[a-zA-Z0-9_]{0,20}$/', (string)$mysqlPrefix)) {
            throw new Exception(__('Table prefix can only contain letters, numbers and underscores'));
        }
        if (!preg_match("/^\w{3,30}$/", (string)$adminUsername)) {
            throw new Exception(__('Please input correct username'));
        }
        if (!preg_match("/^[\S]{6,30}$/", (string)$adminPassword)) {
            throw new Exception(__('Please input correct password'));
        }
        if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
            throw new Exception(__('Please input correct email'));
        }
        $weakPasswordArr = ['123456', '12345678', '123456789', '654321', '111111', '000000', 'password', 'qwerty', 'abc123', '1qaz2wsx'];
        if (in_array($adminPassword, $weakPasswordArr, true)) {
            throw new Exception(__('Password is too weak'));
        }
        if ($siteName == '' || preg_match('/fast' . 'admin/i', (string)$siteName)) {
            throw new Exception(__('Please input correct website'));
        }
        return true;
    }

    /**
     * 构造更新后的 .env 内容（仅修改 [database] 段内的目标键，并保留原换行风格）
     * @param string $envText
     * @param array  $dbConfig 包含 hostname/hostport/database/username/password/prefix
     * @return string
     */
    protected function buildDatabaseEnvContent($envText, array $dbConfig)
    {
        $envText = (string)$envText;
        $eol = strpos($envText, "\r\n") !== false ? "\r\n" : "\n";
        $lines = explode("\n", str_replace("\r\n", "\n", $envText));
        $trailingNewline = end($lines) === '';
        if ($trailingNewline) {
            array_pop($lines);
        }

        $map = [];
        foreach (['hostname', 'database', 'username', 'password', 'hostport', 'prefix'] as $key) {
            if (array_key_exists($key, $dbConfig)) {
                $map[$key] = (string)$dbConfig[$key];
            }
        }
        $found = array_fill_keys(array_keys($map), false);
        $inDatabase = false;
        $hasDatabaseSection = false;
        $insertIndex = null;

        foreach ($lines as $i => $line) {
            $trimmed = trim($line);
            if ($trimmed !== '' && $trimmed[0] === '[') {
                if ($inDatabase && $insertIndex === null) {
                    $insertIndex = $i;
                }
                $inDatabase = (bool)preg_match('/^\[database\]$/i', $trimmed);
                if ($inDatabase) {
                    $hasDatabaseSection = true;
                }
                continue;
            }
            if (!$inDatabase) {
                continue;
            }
            if ($trimmed === '' || $trimmed[0] === '#' || $trimmed[0] === ';') {
                continue;
            }
            if (preg_match('/^([a-zA-Z_]+)\s*=/', $trimmed, $matches)) {
                $key = strtolower($matches[1]);
                if (isset($map[$key]) || array_key_exists($key, $map)) {
                    preg_match('/^\s*/', $line, $indent);
                    $lines[$i] = $indent[0] . $key . ' = "' . addcslashes($map[$key], '\\"') . '"';
                    $found[$key] = true;
                }
            }
        }

        $missingLines = [];
        foreach ($map as $key => $value) {
            if (empty($found[$key])) {
                $missingLines[] = $key . ' = "' . addcslashes($value, '\\"') . '"';
            }
        }
        if ($missingLines) {
            if ($insertIndex !== null) {
                array_splice($lines, $insertIndex, 0, $missingLines);
            } elseif ($hasDatabaseSection) {
                array_push($lines, ...$missingLines);
            } else {
                if ($lines) {
                    $lines[] = '';
                }
                $lines[] = '[database]';
                array_push($lines, ...$missingLines);
            }
        }

        return implode($eol, $lines) . ($trailingNewline || $missingLines ? $eol : '');
    }

    /**
     * 替换 application/config.php 中 token 的 key
     * @param string $configText
     * @param string $oldTokenKey
     * @param string $newTokenKey
     * @return string
     */
    protected function buildCoreConfigWithTokenKey($configText, $oldTokenKey, $newTokenKey)
    {
        $configText = (string)$configText;
        $newTokenKey = addcslashes((string)$newTokenKey, '\\"');
        if ((string)$oldTokenKey !== '') {
            $pattern = '/([\'"]key[\'"]\s*=>\s*[\'"])' . preg_quote((string)$oldTokenKey, '/') . '([\'"])/';
            $result = preg_replace($pattern, '$1' . $newTokenKey . '$2', $configText, 1, $count);
            if ($count > 0 && is_string($result)) {
                return $result;
            }
        }
        $result = preg_replace('/([\'"]key[\'"]\s*=>\s*[\'"])[^\'"]*([\'"])/', '$1' . $newTokenKey . '$2', $configText, 1);
        return is_string($result) ? $result : $configText;
    }
}
