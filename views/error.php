<?php
/**
 * Error View — Survey Router
 * ==========================
 *
 * Variable: $errorMessage
 */

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$pageTitle = 'Unable to Continue — AE Research';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/partials/head.php'; ?>
</head>
<body class="aer-bg">
    <div class="aer-page">
        <div class="aer-brand">
            <div class="aer-brand-mark">AE</div>
            <div class="aer-brand-text">AE Research <span>· Survey Panel</span></div>
        </div>

        <div class="aer-card aer-container-narrow">
            <div class="aer-card-accent danger"></div>
            <div class="aer-card-body aer-text-center">
                <div class="aer-icon-wrap danger aer-animate-in" style="margin-left:auto;margin-right:auto;">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/>
                    </svg>
                </div>

                <h1 class="aer-title">Unable to Continue</h1>
                <p class="aer-lead" style="margin-bottom: 0;">
                    <?= e($errorMessage ?? 'An unexpected error occurred.') ?>
                </p>

                <div class="aer-info-box" style="margin-top: 28px; text-align: left;">
                    Need assistance? Contact
                    <a href="mailto:surveys@ae-research.com">surveys@ae-research.com</a>
                </div>
            </div>
        </div>

        <p class="aer-footer-note">&copy; <?= date('Y') ?> AE Research. All responses are confidential.</p>
    </div>
</body>
</html>
