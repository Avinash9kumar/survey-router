<?php
/**
 * Router Loading View — shown to live respondents before redirect processing.
 *
 * Variable: $routerProceedUrl
 */

$pageTitle = 'Loading Survey — AE Research';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/partials/head.php'; ?>
    <style>
        .step-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--brand);
            background: var(--brand-light);
            padding: 5px 12px;
            border-radius: 999px;
            margin-bottom: 14px;
        }
        .step-label .dot { width: 6px; height: 6px; border-radius: 50%; background: var(--accent); animation: routerDotPulse 1.2s ease-in-out infinite; }
        @keyframes routerDotPulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.35; }
        }
    </style>
</head>
<body class="aer-bg">
    <div class="aer-page router-loading-page" id="router-loading-page">
        <div class="aer-brand">
            <div class="aer-brand-mark">AE</div>
            <div class="aer-brand-text">AE Research <span>· Survey Panel</span></div>
        </div>

        <div class="aer-card aer-container-narrow">
            <div class="aer-card-accent"></div>
            <div class="aer-card-body">
                <div class="step-label"><span class="dot"></span> Please wait</div>

                <div class="aer-icon-wrap brand">
                    <div class="router-dots" aria-hidden="true">
                        <span></span><span></span><span></span>
                    </div>
                </div>

                <h1 class="aer-title">Connecting to your survey</h1>
                <p class="aer-lead" style="margin-bottom:0;" role="status" aria-live="polite">
                    We're securely redirecting you now. This usually takes just a moment.
                </p>

                <div class="router-shimmer" aria-hidden="true"></div>
            </div>
        </div>

        <?php require __DIR__ . '/partials/page_footer.php'; ?>
    </div>
    <script>
        (function () {
            var proceedUrl = <?= json_encode($routerProceedUrl ?? 'router.php', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
            var pageEl = document.getElementById('router-loading-page');

            window.setTimeout(function () {
                pageEl.classList.add('is-leaving');
                window.setTimeout(function () {
                    window.location.replace(proceedUrl);
                }, 280);
            }, 750);
        })();
    </script>
</body>
</html>
