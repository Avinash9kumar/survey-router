<?php
/**
 * Duplicate participation view
 */

$pageTitle = 'Already Participated — AE Research';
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
            <div class="aer-card-accent warning"></div>
            <div class="aer-card-body aer-text-center">
                <div class="aer-icon-wrap warning aer-animate-in" style="margin-left:auto;margin-right:auto;">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                    </svg>
                </div>

                <h1 class="aer-title">Already Participated</h1>
                <p class="aer-lead" style="margin-bottom: 28px;">
                    You have already completed this survey from this device. Each participant may only enter once.
                </p>

                <div class="aer-highlight-box warning" style="text-align:left;">
                    <strong style="display:block;margin-bottom:4px;">Why am I seeing this?</strong>
                    Our system detected a previous participation record for your IP address on this survey.
                </div>
            </div>
        </div>

        <?php require __DIR__ . '/partials/page_footer.php'; ?>
    </div>
</body>
</html>
