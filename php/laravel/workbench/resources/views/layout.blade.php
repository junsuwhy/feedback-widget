<!doctype html>
<html lang="zh-TW">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', '首頁') | feedback-widget 範例站</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; font: 16px/1.6 system-ui, "Noto Sans TC", sans-serif; color: #1f2933; background: #f5f7fa; }
        header { background: #102a43; color: #fff; padding: 12px 24px; display: flex; gap: 16px; align-items: center; flex-wrap: wrap; }
        header a { color: #bcccdc; text-decoration: none; }
        header a:hover { color: #fff; }
        header .spacer { flex: 1; }
        main { max-width: 960px; margin: 0 auto; padding: 24px 16px 96px; }
        .card { background: #fff; border: 1px solid #d9e2ec; border-radius: 8px; padding: 20px; margin-bottom: 20px; }
        .notice { background: #fffbea; border-color: #f0b429; }
        label { display: block; margin: 12px 0 4px; font-weight: 600; }
        input, select, textarea { width: 100%; padding: 8px 10px; border: 1px solid #9fb3c8; border-radius: 6px; font: inherit; }
        button { padding: 8px 16px; border: 0; border-radius: 6px; background: #186faf; color: #fff; font: inherit; cursor: pointer; }
        button.secondary { background: #627d98; }
        table { width: 100%; border-collapse: collapse; }
        th, td { text-align: left; padding: 8px 10px; border-bottom: 1px solid #d9e2ec; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px; }
        .tag { display: inline-block; padding: 0 8px; border-radius: 999px; background: #e3f8ff; color: #0b69a3; font-size: 13px; }
    </style>
</head>
<body>
<header>
    <strong>feedback-widget 範例站</strong>
    <a href="/">首頁</a>
    <a href="/orders">訂單管理</a>
    <span class="spacer"></span>
    @auth
        <span data-testid="current-user">{{ auth()->user()->name }}@if(auth()->user()->is_admin)（管理員）@endif</span>
        <a href="/logout">登出</a>
    @else
        <span data-testid="current-user">未登入</span>
    @endauth
    <a href="/login-as-admin">以管理員登入</a>
    <a href="/login-as-member">以一般會員登入</a>
</header>
<main>
    @yield('content')
</main>

{{-- 宿主唯一要放的東西：沒有回報權限時這一行不會輸出任何內容。 --}}
@feedbackWidget
</body>
</html>
