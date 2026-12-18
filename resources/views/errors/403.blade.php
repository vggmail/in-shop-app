<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 - Access Denied</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: "Outfit", sans-serif; background-color: #f8f9fa; }
        .fw-800 { font-weight: 800; }
    </style>
</head>
<body>
<div class="container d-flex flex-column align-items-center justify-content-center" style="min-height: 100vh;">
    <div class="text-center">
        <div class="display-1 fw-800 text-warning mb-0" style="font-size: 8rem;">403</div>
        <div class="h3 fw-bold text-dark mb-3">This area is off the menu for you</div>
        <p class="text-muted mb-2 px-md-5">
            {{ $exception->getMessage() ?: 'You do not have permission to open this page.' }}
        </p>
        <p class="text-muted small mb-5 px-md-5">If you need access, please ask your store admin.</p>

        <div class="d-flex gap-3 justify-content-center flex-wrap">
            @auth
                <a href="{{ url('/cp/dashboard') }}" class="btn btn-primary px-5 rounded-pill py-3 fw-bold shadow-sm">
                    <i class="fas fa-gauge me-2"></i> Back to Dashboard
                </a>
            @else
                <a href="/" class="btn btn-primary px-5 rounded-pill py-3 fw-bold shadow-sm">
                    <i class="fas fa-home me-2"></i> Take Me Home
                </a>
            @endauth
        </div>
    </div>

    <div class="mt-5 opacity-25">
        <i class="fas fa-lock fa-5x text-muted"></i>
    </div>
</div>
</body>
</html>
