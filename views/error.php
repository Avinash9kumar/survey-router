<?php
/**
 * Error View — Survey Router
 * ==========================
 *
 * Generic error page included by router.php on validation failures,
 * country blocks, admin access denied, or unhandled exceptions.
 *
 * Variable provided by router.php:
 *   $errorMessage — Human-readable error text (always escaped with e())
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Survey Router — Error</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; min-height: 100vh; display: flex; align-items: center; }
        .error-card { max-width: 520px; margin: 0 auto; border: none; box-shadow: 0 4px 24px rgba(0,0,0,.08); }
    </style>
</head>
<body>
    <div class="container">
        <div class="card error-card">
            <div class="card-body p-4 p-md-5 text-center">
                <div class="text-danger mb-3">
                    <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/>
                        <path d="M7.002 11a1 1 0 1 1 2 0 1 1 0 0 1-2 0M7.1 4.995a.905.905 0 1 1 1.8 0l-.35 3.507a.552.552 0 0 1-1.1 0z"/>
                    </svg>
                </div>
                <h1 class="h4 mb-3">Unable to Continue</h1>
                <p class="text-muted mb-0"><?= e($errorMessage ?? 'An unexpected error occurred.') ?></p>
            </div>
        </div>
    </div>
</body>
</html>
