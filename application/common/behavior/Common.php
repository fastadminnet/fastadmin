<?php

namespace app\common\behavior;

use think\Config;
use think\Lang;

class Common
{
    public function appInit()
    {
        $allowLangList = Config::get('allow_lang_list') ?? ['zh-cn', 'en'];
        Lang::setAllowLangList($allowLangList);
    }

    public function appDispatch(&$dispatch)
    {
        // 域名部署模式不做干预
        if (Config::get('url_domain_deploy')) {
            return;
        }

        $request     = request();
        $pathinfo    = $request->pathinfo();
        if (!$pathinfo) {
            return;
        }

        $pathinfoArr = explode('/', $pathinfo);
        $first       = $pathinfoArr[0];

        // 只针对以 index 或 api 开始的 URL 做兼容处理
        if (!in_array($first, ['index', 'api'])) {
            return;
        }

        // 1. 手动执行一次路由检测
        $depr   = Config::get('pathinfo_depr') ?: '/';
        $result = \think\Route::check($request, $request->path(), $depr);

        if (false !== $result) {
            // 提取路由解析出的变量
            $routeParams = !empty($result['params']) ? $result['params'] : $request->route();
            $isGreedyCatch = false;

            if (!empty($routeParams)) {
                // 获取解析出的第一个路由变量的值
                reset($routeParams);
                $firstParamVal = current($routeParams);

                // 如果第一个变量的值正好等于 'api' 或 'index'，
                // 说明第一段被当成了通配变量（如 :category 捕获了 api），属于伪静态误伤
                if ($firstParamVal === $first) {
                    $isGreedyCatch = true;
                }
            }

            // 如果是开发者显式定义的路由（非通配误伤），采纳路由调度结果并返回
            if (!$isGreedyCatch) {
                $dispatch = $result;
                return;
            }
        }

        // 2. 如果没有匹配到路由，或者是被通配伪静态误抓的请求：
        // 关闭路由检测，强制退回到 TP 默认的 模块/控制器/方法 调度机制
        \think\App::route(false);
    }

    public function moduleInit(&$request)
    {
        // 设置mbstring字符编码
        mb_internal_encoding('UTF-8');

        // 如果修改了index.php入口地址，则需要手动修改cdnurl的值
        $url = preg_replace("/\/(\w+)\.php$/i", '', $request->root());
        // 如果未设置__CDN__则自动匹配得出
        if (!Config::get('view_replace_str.__CDN__')) {
            Config::set('view_replace_str.__CDN__', $url);
        }
        // 如果未设置__PUBLIC__则自动匹配得出
        if (!Config::get('view_replace_str.__PUBLIC__')) {
            Config::set('view_replace_str.__PUBLIC__', $url . '/');
        }
        // 如果未设置__ROOT__则自动匹配得出
        if (!Config::get('view_replace_str.__ROOT__')) {
            Config::set('view_replace_str.__ROOT__', preg_replace("/\/public\/$/", '', $url . '/'));
        }
        // 如果未设置cdnurl则自动匹配得出
        if (!Config::get('site.cdnurl')) {
            Config::set('site.cdnurl', $url);
        }
        // 如果未设置cdnurl则自动匹配得出
        if (!Config::get('upload.cdnurl')) {
            Config::set('upload.cdnurl', $url);
        }
        if (Config::get('app_debug')) {
            // 如果是调试模式将version置为当前的时间戳可避免缓存
            Config::set('site.version', time());
            // 如果是开发模式那么将异常模板修改成官方的
            Config::set('exception_tmpl', THINK_PATH . 'tpl' . DS . 'think_exception.tpl');
        }
        // 如果是trace模式且Ajax的情况下关闭trace
        if (Config::get('app_trace') && $request->isAjax()) {
            Config::set('app_trace', false);
        }
        // 切换多语言
        if (Config::get('lang_switch_on')) {
            $lang = $request->get('lang', '');
            if (preg_match("/^([a-zA-Z\-_]{2,10})\$/i", $lang)) {
                \think\Cookie::set('think_var', $lang);
            }
        }
        // Form别名
        if (!class_exists('Form')) {
            class_alias('fast\\Form', 'Form');
        }
    }

    public function addonBegin(&$request)
    {
        // 加载插件语言包
        $lang = request()->langset();
        $lang = preg_match("/^([a-zA-Z\-_]{2,10})\$/i", $lang) ? $lang : 'zh-cn';
        Lang::load([
            APP_PATH . 'common' . DS . 'lang' . DS . $lang . DS . 'addon' . EXT,
        ]);
        $this->moduleInit($request);
    }
}
