<?php

namespace app\admin\command;

use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;
use think\Exception;

class Min extends Command
{
    /**
     * 路径和文件名配置
     */
    protected $options = [
        'cssBaseUrl'  => 'public/assets/css/',
        'cssBaseName' => '{module}',
        'jsBaseUrl'   => 'public/assets/js/',
        'jsBaseName'  => 'require-{module}',
    ];

    protected function configure()
    {
        $this
                ->setName('min')
                ->addOption('module', 'm', Option::VALUE_REQUIRED, 'module name(frontend or backend),use \'all\' when build all modules', null)
                ->addOption('resource', 'r', Option::VALUE_REQUIRED, 'resource name(js or css),use \'all\' when build all resources', null)
                ->addOption('optimize', 'o', Option::VALUE_OPTIONAL, 'optimize type(uglify|closure|none)', 'none')
                ->setDescription('Compress js and css file');
    }

    protected function execute(Input $input, Output $output)
    {
        $module = $input->getOption('module') ?: '';
        $resource = $input->getOption('resource') ?: '';
        $optimize = $input->getOption('optimize') ?: 'none';

        if (!$module || !in_array($module, ['frontend', 'backend', 'all'])) {
            throw new Exception('Please input correct module name');
        }
        if (!$resource || !in_array($resource, ['js', 'css', 'all'])) {
            throw new Exception('Please input correct resource name');
        }
        if (!in_array($optimize, ['uglify', 'closure', 'none'], true)) {
            throw new Exception('Please input correct optimize type');
        }

        $moduleArr = $module == 'all' ? ['frontend', 'backend'] : [$module];
        $resourceArr = $resource == 'all' ? ['js', 'css'] : [$resource];

        $minPath = __DIR__ . DS . 'Min' . DS;
        $publicPath = ROOT_PATH . 'public' . DS;

        if (IS_WIN) {
            // Windows下默认安装路径不存在时回退到环境变量中的 node.exe
            $defaultNodeExec = 'C:\Program Files\nodejs\node.exe';
            $nodeExec = file_exists($defaultNodeExec) ? $defaultNodeExec : 'node.exe';
        } else {
            $nodeExec = exec('which node');
            if (!$nodeExec) {
                throw new Exception('node environment not found!please install node first!');
            }
        }

        foreach ($moduleArr as $mod) {
            foreach ($resourceArr as $res) {
                $data = [
                    'publicPath'  => $publicPath,
                    'jsBaseName'  => str_replace('{module}', $mod, $this->options['jsBaseName']),
                    'jsBaseUrl'   => $this->options['jsBaseUrl'],
                    'cssBaseName' => str_replace('{module}', $mod, $this->options['cssBaseName']),
                    'cssBaseUrl'  => $this->options['cssBaseUrl'],
                    'jsBasePath'  => str_replace(DS, '/', ROOT_PATH . $this->options['jsBaseUrl']),
                    'cssBasePath' => str_replace(DS, '/', ROOT_PATH . $this->options['cssBaseUrl']),
                    'optimize'    => $optimize,
                    'ds'          => DS,
                ];

                //源文件
                $from = $data["{$res}BasePath"] . $data["{$res}BaseName"] . '.' . $res;
                if (!is_file($from)) {
                    throw new Exception("{$res} source file not found!file:{$from}");
                }
                if ($res == 'js') {
                    $content = file_get_contents($from);
                    preg_match("/require\.config\(\{[\r\n]?[\n]?+(.*?)[\r\n]?[\n]?}\);/is", $content, $matches);
                    if (!isset($matches[1])) {
                        throw new Exception("js config not found in file:{$from}");
                    }
                    $config = preg_replace("/(urlArgs|baseUrl):(.*)\n/", '', $matches[1]);
                    $config = preg_replace("/('tableexport'):(.*)\,\n/", "'tableexport': 'empty:',\n", $config);
                    $data['config'] = $config;
                }

                $output->info('Compress ' . $data["{$res}BaseName"] . ".{$res}");

                // 每次使用独立临时文件并在结束后清理，避免并发冲突与源码目录残留
                $tempFile = sys_get_temp_dir() . DS . 'fa_min_' . md5(uniqid('', true)) . '.js';
                try {
                    $this->writeToFile($res, $data, $tempFile);
                    $command = escapeshellarg($nodeExec) . ' ' . escapeshellarg($minPath . 'r.js') . ' -o ' . escapeshellarg($tempFile);
                    if ($output->isDebug()) {
                        $output->warning($command);
                    }
                    $cmdOutput = [];
                    $exitCode = $this->runMinifierCommand($command, $cmdOutput);
                    if ($cmdOutput) {
                        $output->writeln($cmdOutput);
                    }
                    if ($exitCode !== 0) {
                        throw new Exception("Build failed with exit code {$exitCode}: " . implode("\n", $cmdOutput));
                    }
                } finally {
                    if (is_file($tempFile)) {
                        @unlink($tempFile);
                    }
                }
            }
        }

        $output->info('Build Successed!');
    }

    /**
     * 执行压缩子进程并返回退出码
     * @param string $command
     * @param array  $cmdOutput
     * @return int
     */
    protected function runMinifierCommand($command, &$cmdOutput = [])
    {
        exec($command . ' 2>&1', $cmdOutput, $exitCode);
        return (int)$exitCode;
    }

    /**
     * 写入到文件
     * @param string $name
     * @param array $data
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
        return __DIR__ . DS . 'Min' . DS . 'stubs' . DS . $name . '.stub';
    }
}
