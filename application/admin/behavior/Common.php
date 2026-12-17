<?php

namespace app\admin\behavior;

class Common
{

    public function moduleInit(&$request)
    {
        $primaryColor = $request->cookie('primaryColor');
        if ($primaryColor && preg_match('/^#[0-9a-z]{6}$/i', $primaryColor)) {
            \think\Config::set('fastadmin.admin_primary_color', $primaryColor);
        }
    }

}
