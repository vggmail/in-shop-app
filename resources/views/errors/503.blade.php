<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>503 - Back in a moment</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: "Outfit", sans-serif; background-color: #f8f9fa; }
        .fw-800 { font-weight: 800; }
    </style>
</head>
<body>
{{-- Shown while the database is unreachable: must not query it (no @auth, no tenant data). --}}
<div class="container d-flex flex-column align-items-center justify-content-center" style="min-height: 100vh;">
    <div class="text-center">
        <div class="display-1 fw-800 text-warning mb-0" style="font-size: 8rem;">503</div>
        <div class="h3 fw-bold text-dark mb-3">We'll be right back</div>
        <p class="text-muted mb-2 px-md-5">
            {{ $exception->getMessage() ?: 'The service is temporarily unavailable. Please try again in a moment.' }}
        </p>
        <p class="text-muted small mb-5 px-md-5">Please wait a few seconds and try again. If you were placing an order, check its status before placing it again.</p>

        <div class="d-flex gap-3 justify-content-center flex-wrap">
            <a href="javascript:location.reload()" class="btn btn-primary px-5 rounded-pill py-3 fw-bold shadow-sm">
                <i class="fas fa-rotate-right me-2"></i> Try Again
            </a>
        </div>
    </div>

    <div class="mt-5 opacity-25">
        <i class="fas fa-mug-hot fa-5x text-muted"></i>
    </div>
</div>
</body>
</html>
