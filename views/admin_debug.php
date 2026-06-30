<?php
/**
 * Admin Debug View
 *
 * Variables: $surveyId, $sguid, $respondent, $redirectUrl, $adminRedirectUrl, $admin
 */

$pageTitle = 'Admin Debug — Survey ' . ($surveyId ?? '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/partials/head.php'; ?>
    <style>
        .admin-main { padding: 24px 0 40px; max-width: 920px; }
        .admin-grid-label {
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            color: var(--text-light);
            margin-bottom: 14px;
        }
    </style>
</head>
<body class="aer-bg-admin aer-page-top">
    <header class="aer-admin-header">
        <div class="aer-container admin-main" style="padding-top:0;padding-bottom:0;">
            <div class="aer-admin-header-inner">
                <div class="aer-admin-header-left">
                    <div class="aer-brand-mark" style="width:34px;height:34px;font-size:12px;">AE</div>
                    <div>
                        <h1>Survey Router — Admin Debug</h1>
                        <div style="margin-top:4px;display:flex;gap:8px;flex-wrap:wrap;">
                            <span class="aer-badge <?= $admin['mode'] === 'AER' ? 'brand' : 'neutral' ?>" style="background:rgba(255,255,255,.15);color:#fff;border:none;">
                                <?= e($admin['mode']) ?> Admin<?= !empty($admin['skip_region']) ? ' · NIP' : '' ?>
                            </span>
                            <span class="aer-badge neutral" style="background:rgba(255,255,255,.1);color:rgba(255,255,255,.85);border-color:rgba(255,255,255,.2);">
                                Survey <?= e($surveyId) ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <div class="aer-container admin-main">
        <p class="admin-grid-label">Forsta redirect</p>
        <div class="aer-section aer-card-flat">
            <div class="aer-url-row">
                <div class="aer-url-text" id="redirect-url-text"><?= e($redirectUrl) ?></div>
                <button type="button" class="aer-btn aer-btn-secondary aer-btn-sm" id="copy-redirect-btn">Copy URL</button>
            </div>
            <?php if ($admin['mode'] === 'AER'): ?>
            <div class="aer-action-bar">
                <a href="<?= e($adminRedirectUrl) ?>" class="aer-btn aer-btn-primary aer-btn-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/></svg>
                    Redirect To Survey
                </a>
            </div>
            <?php endif; ?>
        </div>

        <p class="admin-grid-label" style="margin-top:28px;">Respondent profile</p>
        <div class="aer-section aer-card-flat">
            <div class="aer-section-body">
                <table class="aer-data-table">
                    <tbody>
                        <tr><th>Survey ID</th><td><?= e($surveyId) ?></td></tr>
                        <tr><th>SGUID</th><td><?= e($sguid) ?></td></tr>
                        <tr><th>IP Address</th><td><?= e($respondent['ip'] ?? '—') ?></td></tr>
                        <tr><th>Country</th><td><?= e($respondent['country'] ?? '—') ?> (<?= e($respondent['country_code'] ?? '—') ?>)</td></tr>
                        <tr><th>Region / City</th><td><?= e($respondent['region_name'] ?? '—') ?>, <?= e($respondent['city'] ?? '—') ?></td></tr>
                        <tr><th>Postal</th><td><?= e($respondent['postal'] ?? '—') ?></td></tr>
                        <tr>
                            <th>Coordinates</th>
                            <td>
                                <?php if (isset($respondent['latitude'], $respondent['longitude'])): ?>
                                    <?= e((string) $respondent['latitude']) ?>, <?= e((string) $respondent['longitude']) ?>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr><th>Timezone</th><td><?= e($respondent['timezone'] ?? '—') ?></td></tr>
                        <tr><th>ISP</th><td><?= e($respondent['isp'] ?? '—') ?></td></tr>
                        <tr><th>Connection</th><td><?= e($respondent['connection_type'] ?? '—') ?></td></tr>
                        <tr>
                            <th>VPN / Proxy / TOR</th>
                            <td style="font-family:var(--font);">
                                <span class="<?= ($respondent['vpn_flag'] ?? 0) ? 'aer-flag-yes' : 'aer-flag-no' ?>">
                                    VPN: <?= ($respondent['vpn_flag'] ?? 0) ? 'YES' : 'No' ?>
                                </span>
                                &nbsp;·&nbsp;
                                <span class="<?= ($respondent['proxy_flag'] ?? 0) ? 'aer-flag-yes' : 'aer-flag-no' ?>">
                                    Proxy: <?= ($respondent['proxy_flag'] ?? 0) ? 'YES' : 'No' ?>
                                </span>
                                &nbsp;·&nbsp;
                                <span class="<?= ($respondent['tor_flag'] ?? 0) ? 'aer-flag-yes' : 'aer-flag-no' ?>">
                                    TOR: <?= ($respondent['tor_flag'] ?? 0) ? 'YES' : 'No' ?>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="aer-container admin-main" style="padding-top:0;">
            <?php require __DIR__ . '/partials/assistance_contact.php'; ?>
            <p class="aer-footer-note">&copy; <?= date('Y') ?> AE Research. All responses are confidential.</p>
        </div>
    </div>

    <script>
    (function () {
        var btn = document.getElementById('copy-redirect-btn');
        var url = <?= json_encode($redirectUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var resetTimer;

        btn.addEventListener('click', function () {
            function showCopied() {
                clearTimeout(resetTimer);
                btn.textContent = 'Copied!';
                btn.classList.add('copied');
                resetTimer = setTimeout(function () {
                    btn.textContent = 'Copy URL';
                    btn.classList.remove('copied');
                }, 2000);
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(showCopied).catch(fallbackCopy);
            } else {
                fallbackCopy();
            }

            function fallbackCopy() {
                var ta = document.createElement('textarea');
                ta.value = url;
                ta.setAttribute('readonly', '');
                ta.style.position = 'fixed';
                ta.style.left = '-9999px';
                document.body.appendChild(ta);
                ta.select();
                try {
                    document.execCommand('copy');
                    showCopied();
                } catch (e) { /* ignore */ }
                document.body.removeChild(ta);
            }
        });
    })();
    </script>
</body>
</html>
