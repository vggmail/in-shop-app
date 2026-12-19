<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $tenant_info->name ?? 'Menu' }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; font-family: Inter, 'Segoe UI', Arial, sans-serif; color: #1e293b; background: #f8fafc; text-align: center; }
        main { max-width: 340px; }
        h1 { font-size: 20px; margin: 0 0 8px; }
        p { margin: 0; color: #475569; line-height: 1.5; }
    </style>
</head>
<body>
    <main>
        <h1>{{ $tenant_info->name ?? '' }}</h1>
        <p>{{ $message }}</p>
        @isset($link)<p style="margin-top: 20px;"><a href="{{ $link }}" style="color: inherit; font-weight: 600;">Open the menu</a></p>@endisset
    </main>
</body>
</html>
