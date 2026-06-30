<?php
/**
 * Landing View — Forsta Return Page
 */

if (!function_exists('e')) {
    function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$surveyId          = (string) ($surveyId ?? '');
$sguid             = (string) ($sguid ?? '');
$status            = (string) ($status ?? 'term');
$isValidSguid      = (bool) ($isValidSguid ?? false);
$sguidLabel        = (string) ($sguidLabel ?? 'Unknown');
$showIncentiveForm = (bool) ($showIncentiveForm ?? false);
$emailSubmitted    = (bool) ($emailSubmitted ?? false);
$emailError        = isset($emailError) && $emailError !== null && $emailError !== ''
    ? (string) $emailError
    : null;

$statusConfig = [
    'comp' => [
        'title'   => 'Survey Complete',
        'message' => 'You have successfully completed the survey. Your responses have been recorded.',
    ],
    'term' => [
        'title'      => 'Survey Ended',
        'paragraphs' => [
            'The survey has ended. We appreciate your participation.',
            'Sorry you do not qualify for this survey. We would get in touch with you again if we have another survey opportunity that fits your profile/role.',
            'If you feel you are seeing this in error, i.e. you have got terminated due to some mistake or error, please respond to the survey invitation you received and we will be happy to help you.',
        ],
    ],
    'quotafull' => [
        'title'      => 'Survey Ended',
        'paragraphs' => [
            'The survey has ended. We appreciate your participation.',
            'Sorry, this survey has reached its response quota and is no longer accepting participants. We would get in touch with you again if we have another survey opportunity that fits your profile/role.',
            'If you feel you are seeing this in error, i.e. you have got terminated due to some mistake or error, please respond to the survey invitation you received and we will be happy to help you.',
        ],
    ],
];

$page = $statusConfig[$status] ?? $statusConfig['term'];
$isEndedStyle = in_array($status, ['term', 'quotafull'], true);

if ($showIncentiveForm && !$emailSubmitted) {
    $pageTitle = 'Claim Your Reward — AE Research';
    $viewState = 'form';
} elseif ($showIncentiveForm && $emailSubmitted) {
    $pageTitle = 'Thank You — AE Research';
    $viewState = 'success';
} elseif (!$isValidSguid) {
    $pageTitle = 'Link Not Verified — AE Research';
    $viewState = 'invalid';
} else {
    $pageTitle = ($page['title'] ?? 'Survey') . ' — AE Research';
    $viewState = 'status';
}

$formEmailValue = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['incentive_email']) && is_string($_POST['incentive_email'])) {
    $formEmailValue = $_POST['incentive_email'];
}

$landingPageUrl = (string) ($landingPageUrl ?? buildCleanLandingPath());
$landingPageUrlJson = json_encode($landingPageUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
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
        .step-label .dot { width: 6px; height: 6px; border-radius: 50%; background: var(--accent); }
        .question-label { display: block; margin-bottom: 12px; font-size: 15px; font-weight: 500; line-height: 1.55; }
        .input-wrap { position: relative; margin-bottom: 8px; }
        .input-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--text-muted); pointer-events: none; display: flex; }
        .input-icon svg { width: 18px; height: 18px; }
        .field-input {
            width: 100%; height: 52px; padding: 0 16px 0 44px;
            border: 2px solid var(--border); border-radius: 12px;
            font-family: var(--font); font-size: 15px; color: var(--text);
            background: var(--surface); outline: none;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
        }
        .field-input:focus { border-color: var(--brand); background: #fff; box-shadow: 0 0 0 4px rgba(96, 26, 74, 0.1); }
        .field-input.is-invalid { border-color: var(--danger); box-shadow: 0 0 0 4px rgba(185, 28, 28, 0.08); }
        .field-error { display: flex; align-items: center; gap: 6px; margin: 0 0 20px; font-size: 13px; color: var(--danger); font-weight: 500; }
        .field-error svg { width: 16px; height: 16px; flex-shrink: 0; }
        .hint { margin: 0 0 28px; font-size: 13px; color: var(--text-muted); display: flex; align-items: flex-start; gap: 8px; }
        .hint svg { width: 16px; height: 16px; flex-shrink: 0; margin-top: 2px; opacity: 0.7; }
        .card-footer { display: flex; justify-content: flex-end; padding-top: 4px; }
        .btn-continue { min-width: 140px; height: 48px; }
        .btn-continue svg { transition: transform 0.15s; }
        .btn-continue:hover svg { transform: translateX(3px); }
        .meta-row { margin-top: 20px; padding-top: 20px; border-top: 1px solid var(--border); font-size: 12px; color: var(--text-muted); display: flex; flex-wrap: wrap; gap: 12px; }
        .timeline-box strong { display: block; font-size: 14px; font-weight: 600; color: var(--success); margin-bottom: 4px; }
        .timeline-box p { margin: 0; font-size: 14px; color: #047857; line-height: 1.5; }
    </style>
</head>
<body class="aer-bg">
    <div class="aer-page">
        <div class="aer-brand">
            <div class="aer-brand-mark">AE</div>
            <div class="aer-brand-text">AE Research <span>· Survey Rewards</span></div>
        </div>

        <div class="aer-card aer-container-narrow">
            <?php if ($viewState === 'form'): ?>
                <div class="aer-card-accent"></div>
                <div class="aer-card-body">
                    <div class="step-label"><span class="dot"></span> Reward details</div>
                    <div class="aer-icon-wrap brand">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M21 11.25v8.25a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 19.5v-8.25M12 4.875A2.25 2.25 0 0 0 9.75 2.25H8.25A2.25 2.25 0 0 0 6 4.5v.75m6-3A2.25 2.25 0 0 1 15.75 2.25h1.5A2.25 2.25 0 0 1 19.5 4.5v.75M6 7.5h12v3.75H6V7.5Z"/></svg>
                    </div>
                    <h1 class="aer-title">Claim your Amazon Gift Card</h1>
                    <p class="aer-lead">Thank you for completing the survey. Enter your email below and we'll send your incentive within 4–5 business days.</p>

                    <form method="post" action="<?= e($landingPageUrl) ?>" id="incentive-form">
                        <label for="incentive_email" class="question-label">
                            Please enter the email where you would like to receive your incentive (Amazon Gift Card):
                        </label>

                        <div class="input-wrap">
                            <span class="input-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/></svg>
                            </span>
                            <input type="email" class="field-input<?= $emailError !== null ? ' is-invalid' : '' ?>" id="incentive_email" name="incentive_email" value="<?= e($formEmailValue) ?>" placeholder="you@example.com" required autocomplete="email">
                        </div>

                        <?php if ($emailError !== null): ?>
                            <div class="field-error">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
                                <?= e($emailError) ?>
                            </div>
                        <?php else: ?>
                            <p class="hint">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/></svg>
                                Use the email address you check regularly — your gift card will be delivered there.
                            </p>
                        <?php endif; ?>

                        <div class="card-footer">
                            <button type="submit" class="aer-btn aer-btn-primary btn-continue">
                                Continue
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                            </button>
                        </div>
                    </form>
                </div>

            <?php elseif ($viewState === 'success'): ?>
                <div class="aer-card-accent success"></div>
                <div class="aer-card-body">
                    <div class="aer-icon-wrap success aer-animate-in">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                    </div>
                    <h1 class="aer-title">You're all set!</h1>
                    <p class="aer-lead" style="margin-bottom:0;">Thank you for providing your email. We will process your incentive in the next 4-5 business working days.</p>
                    <div class="aer-highlight-box success timeline-box">
                        <strong>What happens next</strong>
                        <p>Your Amazon Gift Card will be sent to the email you provided within 4–5 business working days.</p>
                    </div>
                </div>

            <?php elseif ($viewState === 'invalid'): ?>
                <div class="aer-card-accent danger"></div>
                <div class="aer-card-body">
                    <div class="aer-icon-wrap danger">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/></svg>
                    </div>
                    <h1 class="aer-title">Link could not be verified</h1>
                    <p class="aer-lead" style="margin-bottom:0;">This return link could not be verified. If you completed a survey and believe this is an error, please contact us for assistance.</p>
                </div>

            <?php else: ?>
                <div class="aer-card-accent"></div>
                <div class="aer-card-body">
                    <div class="aer-icon-wrap <?= $status === 'comp' ? 'brand' : 'info' ?>">
                        <?php if ($isEndedStyle): ?>
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/></svg>
                        <?php else: ?>
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        <?php endif; ?>
                    </div>
                    <h1 class="aer-title"><?= e($page['title']) ?></h1>
                    <?php if (!empty($page['paragraphs'])): ?>
                        <?php foreach ($page['paragraphs'] as $i => $paragraph): ?>
                            <p class="aer-lead" style="margin-bottom:<?= $i === count($page['paragraphs']) - 1 ? '0' : '16px' ?>;"><?= e($paragraph) ?></p>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="aer-lead" style="margin-bottom:0;"><?= e($page['message'] ?? '') ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php require __DIR__ . '/partials/page_footer.php'; ?>
    </div>
    <?php if ($viewState === 'form'): ?>
    <script>
        (function () {
            var landingUrl = <?= $landingPageUrlJson ?>;
            var form = document.getElementById('incentive-form');
            var input = document.getElementById('incentive_email');
            var button = form ? form.querySelector('button[type="submit"]') : null;

            if (!form || !input || !button) {
                return;
            }

            form.addEventListener('submit', function (event) {
                var email = input.value.trim();

                if (email === '') {
                    event.preventDefault();
                    input.focus();
                    return;
                }

                button.disabled = true;
                button.innerHTML = 'Saving&hellip;';
            });

            window.addEventListener('pageshow', function (event) {
                if (event.persisted) {
                    window.location.replace(landingUrl);
                }
            });
        })();
    </script>
    <?php elseif ($viewState === 'success'): ?>
    <script>
        (function () {
            var landingUrl = <?= $landingPageUrlJson ?>;

            if (window.history.replaceState) {
                history.replaceState(null, '', landingUrl);
            }

            window.addEventListener('popstate', function () {
                window.location.replace(landingUrl);
            });

            window.addEventListener('pageshow', function (event) {
                if (event.persisted) {
                    window.location.replace(landingUrl);
                }
            });
        })();
    </script>
    <?php endif; ?>
</body>
</html>
