{__NOLAYOUT__}<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title>{:__('Warning')}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="shortcut icon" href="__CDN__/assets/img/favicon.ico" />
    <style type="text/css">
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { min-height: 100%; }
        body {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            padding: 40px 20px;
            background: #f5f7fb;
            color: #0f172a;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", "PingFang SC", "Hiragino Sans GB", "Microsoft YaHei", sans-serif;
            font-size: 14px;
            font-weight: 400;
            line-height: 1.6;
            -webkit-font-smoothing: antialiased;
            -webkit-text-size-adjust: 100%;
        }
        body::before {
            position: fixed;
            inset: 0;
            z-index: 0;
            background:
                radial-gradient(560px circle at 18% 18%, rgba(79, 70, 229, .07), transparent 65%),
                radial-gradient(520px circle at 84% 80%, rgba(14, 165, 233, .07), transparent 65%);
            content: "";
            pointer-events: none;
        }
        a { color: inherit; text-decoration: none; outline: none; }
        .system-message {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 560px;
            margin: 0 auto;
            padding: 60px 52px 44px;
            background: #fff;
            border: 1px solid #eaeef6;
            border-radius: 24px;
            box-shadow: 0 24px 64px -24px rgba(15, 23, 42, .14), 0 4px 16px -8px rgba(15, 23, 42, .05);
            text-align: center;
        }
        .system-message .image {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 116px;
            height: 116px;
            margin: 0 auto 30px;
            padding: 18px;
            background: #f0fdf4;
            border-radius: 50%;
            animation: pop-in .45s cubic-bezier(.2, .8, .2, 1) both;
        }
        .system-message.error .image { background: #fff1f2; }
        .system-message.info .image { background: #eff6ff; }
        .system-message .image img {
            display: block;
            width: 80px;
            height: 80px;
        }
        .system-message h1 {
            margin: 0 0 14px;
            color: #0f172a;
            font-size: 24px;
            font-weight: 600;
            line-height: 1.5;
            word-break: break-word;
        }
        .system-message .jump {
            margin: 0 0 36px;
            color: #64748b;
            font-size: 15px;
            line-height: 1.7;
        }
        .system-message #wait {
            display: inline-block;
            min-width: 28px;
            margin: 0 2px;
            padding: 1px 9px;
            color: #4f46e5;
            font-weight: 600;
            font-size: 14px;
            line-height: 1.6;
            background: #eef2ff;
            border-radius: 999px;
            font-variant-numeric: tabular-nums;
            vertical-align: middle;
        }
        .system-message .actions {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 12px;
        }
        .system-message .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 148px;
            height: 46px;
            margin: 0;
            padding: 0 26px;
            border: 1px solid transparent;
            border-radius: 11px;
            font-size: 15px;
            font-weight: 500;
            line-height: 1;
            cursor: pointer;
            transition: background-color .2s ease, border-color .2s ease, box-shadow .2s ease, transform .15s ease;
        }
        .system-message .btn:active { transform: translateY(1px); }
        .system-message .btn:focus-visible { box-shadow: 0 0 0 3px rgba(79, 70, 229, .22); }
        .system-message .btn-grey,
        .system-message .btn.btn-grey {
            background: #fff;
            border-color: #dfe5ef;
            color: #475569;
        }
        .system-message .btn-grey:hover {
            background: #f8fafc;
            border-color: #cbd5e1;
            color: #0f172a;
        }
        .system-message .btn-primary,
        .system-message .btn.btn-primary {
            background: #4f46e5;
            border-color: #4f46e5;
            color: #fff;
            box-shadow: 0 8px 18px -8px rgba(79, 70, 229, .55);
        }
        .system-message .btn-primary:hover {
            background: #4338ca;
            border-color: #4338ca;
            color: #fff;
        }
        .system-message.success .btn-primary,
        .system-message.success .btn.btn-primary { background: #10b981; border-color: #10b981; box-shadow: 0 8px 18px -8px rgba(16, 185, 129, .5); }
        .system-message.success .btn-primary:hover,
        .system-message.success .btn.btn-primary:hover { background: #059669; border-color: #059669; }
        .clearfix:after { clear: both; display: block; visibility: hidden; height: 0; content: "."; }
        @keyframes pop-in {
            from { opacity: 0; transform: scale(.82) translateY(8px); }
            to { opacity: 1; transform: scale(1) translateY(0); }
        }
        @media (max-width: 560px) {
            body { padding: 24px 16px; }
            .system-message { padding: 44px 26px 32px; border-radius: 20px; }
            .system-message .image { width: 100px; height: 100px; margin-bottom: 24px; padding: 16px; }
            .system-message .image img { width: 68px; height: 68px; }
            .system-message h1 { font-size: 21px; }
            .system-message .jump { font-size: 14px; margin-bottom: 28px; }
            .system-message .actions { flex-direction: column-reverse; gap: 10px; }
            .system-message .btn { width: 100%; }
        }
    </style>
</head>
<body>
{php}$codeText=$code == 1 ? 'success' : ($code == 0 ? 'error' : 'info');{/php}
<div class="system-message {$codeText}">
    <div class="image">
        <img src="__CDN__/assets/img/{$codeText}.svg" alt="" width="80" />
    </div>
    <h1>{$msg|htmlentities}</h1>
    {if $url}
        <p class="jump">
            {:__('This page will be re-directed in %s seconds', '<span id="wait">' . $wait . '</span>')}
        </p>
    {/if}
    <p class="actions clearfix">
        <a href="__PUBLIC__" class="btn btn-grey">{:__('Go back')}</a>
        {if $url}
            <a id="href" href="{$url|htmlentities}" class="btn btn-primary">{:__('Jump now')}</a>
        {/if}
    </p>
</div>
{if $url}
    <script type="text/javascript">
        (function () {
            var wait = document.getElementById('wait'),
                time = parseInt(wait.innerHTML, 10),
                href = document.getElementById('href').href;
            var interval = setInterval(function () {
                time--;
                wait.innerHTML = time;
                if (time <= 0) {
                    clearInterval(interval);
                    location.href = href;
                }
            }, 1000);
        })();
    </script>
{/if}
</body>
</html>
