<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Temporarily unavailable · InvestingIQ</title>
    <style>
        body { margin: 0; background: #f8fafc; color: #0f172a; font: 1rem/1.55 system-ui, sans-serif; }
        main { max-width: 28rem; margin: 12vh auto; padding: 1.5rem; }
        strong { color: #4338ca; }
        h1 { margin: 1rem 0; font-size: 1.65rem; line-height: 1.25; }
        p { color: #475569; }
        a { display: inline-block; background: #4338ca; color: white; padding: .8rem 1.2rem; border-radius: .75rem; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <strong>InvestingIQ</strong>
        <h1>We’re having trouble connecting</h1>
        <p>{{ $message }}</p>
        @if($portfolio)
            <a href="{{ route('portfolio.index', [], false) }}">Check my portfolio</a>
        @else
            <a href="{{ route('home', [], false) }}">Return to InvestingIQ</a>
        @endif
    </main>
</body>
</html>
