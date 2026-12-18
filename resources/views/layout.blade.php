<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    <style>
        * { box-sizing: border-box }
        body { margin: 0; color: #172f39; background: #f7f9f8; font: 1rem/1.55 system-ui, sans-serif }
        main { width: min(64rem, 92%); margin: clamp(1.5rem, 5vw, 4rem) auto; overflow-wrap: anywhere }
        a { color: #006452; text-underline-offset: .2em }
        a:focus-visible { outline: 3px solid #d88a26; outline-offset: .25rem }
        h1, h2 { margin: .6rem 0 1.25rem; line-height: 1.2 }
        h1 { font-size: clamp(1.8rem, 4vw, 2.7rem) }
        h2 { font-size: 1.3rem; margin-top: 0 }
        article { background: white; border: 1px solid #d6e0de; border-radius: .6rem; padding: clamp(1rem, 3vw, 2rem); margin: 1rem 0 }
        dl { display: flex; flex-wrap: wrap; gap: .75rem 2rem; margin: 0 }
        dt { color: #506773; font-size: .85rem }
        dd { margin: .15rem 0 0; font-weight: 550 }
        nav { display: flex; flex-wrap: wrap; gap: 1rem }
        .download { display: inline-block; padding: .7rem 1rem; margin-top: 1.4rem; border-radius: .35rem; background: #006452; color: white; font-weight: 600 }
        iframe { display: block; width: 100%; height: 75vh; border: 1px solid #d6e0de }
    </style>
</head>
<body>
    <main>
        @yield('content')
    </main>
</body>
</html>
