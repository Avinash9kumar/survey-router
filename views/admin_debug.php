<?php
/**
 * Admin Debug View — compact single-page layout
 *
 * Variables: $surveyId, $sguid, $respondent, $redirectUrl, $adminRedirectUrl, $admin
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Debug — Survey <?= e($surveyId) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root {
            --admin-navy: #1a2a4a;
            --admin-blue: #2d4a7a;
            --admin-accent: #3b82f6;
        }
        body {
            background: #f0f2f5;
            font-size: .875rem;
        }
        .admin-header {
            background: linear-gradient(135deg, var(--admin-navy) 0%, var(--admin-blue) 100%);
            color: #fff;
            padding: .85rem 0;
            box-shadow: 0 2px 12px rgba(26, 42, 74, .25);
        }
        .admin-header h1 { font-size: 1.1rem; font-weight: 600; margin: 0; }
        .badge-aer { background: var(--admin-accent); }
        .badge-aq { background: #7c3aed; }
        .btn-duplicates {
            border: 1px solid rgba(255,255,255,.45);
            color: #fff;
            font-size: .78rem;
            padding: .35rem .75rem;
        }
        .btn-duplicates:hover {
            background: rgba(255,255,255,.12);
            border-color: #fff;
            color: #fff;
        }
        .main-card {
            border: none;
            border-radius: .5rem;
            box-shadow: 0 1px 8px rgba(0,0,0,.06);
            margin-bottom: .75rem;
        }
        .main-card .card-header {
            background: #fff;
            border-bottom: 1px solid #e9ecef;
            padding: .5rem .85rem;
            font-weight: 600;
            font-size: .82rem;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: var(--admin-navy);
        }
        .info-table { margin: 0; font-size: .8125rem; }
        .info-table th {
            width: 130px;
            background: #f8f9fb;
            font-weight: 600;
            color: #495057;
            padding: .4rem .75rem;
            vertical-align: middle;
            white-space: nowrap;
        }
        .info-table td {
            padding: .4rem .75rem;
            vertical-align: middle;
            font-family: Consolas, Monaco, ui-monospace, monospace;
            word-break: break-all;
        }
        .redirect-url {
            font-size: .75rem;
            line-height: 1.45;
            color: #334155;
            font-family: Consolas, Monaco, ui-monospace, monospace;
        }
        .redirect-row {
            display: flex;
            align-items: flex-start;
            gap: .5rem;
        }
        .btn-copy {
            font-size: .75rem;
            padding: .25rem .55rem;
            white-space: nowrap;
        }
        .btn-copy.copied {
            color: #198754;
            border-color: #198754;
        }
        .forsta-actions {
            display: flex;
            align-items: center;
            gap: .75rem;
            flex-wrap: wrap;
            padding: .65rem .85rem;
            background: #fafbfc;
            border-top: 1px solid #e9ecef;
        }
        .flag-yes { color: #dc3545; font-weight: 700; }
        .flag-no { color: #198754; font-weight: 600; }
        .page-wrap { max-width: 920px; padding-bottom: 1rem; }
    </style>
</head>
<body>
    <div class="admin-header">
        <div class="container page-wrap">
            <div class="d-flex align-items-center justify-content-between gap-2">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <h1>Survey Router — Admin Debug</h1>
                    <span class="badge <?= $admin['mode'] === 'AER' ? 'badge-aer' : 'badge-aq' ?>">
                        <?= e($admin['mode']) ?> Admin
                    </span>
                </div>
                <a href="duplicates.php?admin=<?= e(rawurlencode($admin['key'])) ?>"
                   class="btn btn-sm btn-duplicates">
                    View Duplicate Attempts
                </a>
            </div>
        </div>
    </div>

    <div class="container page-wrap pt-3">
        <!-- Forsta Redirect -->
        <div class="card main-card">
            <div class="card-header">Forsta Redirect</div>
            <div class="card-body py-2 px-3">
                <div class="redirect-row">
                    <div class="redirect-url flex-grow-1"><?= e($redirectUrl) ?></div>
                    <button type="button" class="btn btn-outline-secondary btn-sm btn-copy flex-shrink-0" id="copy-redirect-btn">
                        Copy
                    </button>
                </div>
            </div>
            <?php if ($admin['mode'] === 'AER'): ?>
            <div class="forsta-actions">
                <a href="<?= e($adminRedirectUrl) ?>" class="btn btn-primary btn-sm">
                    Redirect To Survey
                </a>
            </div>
            <?php endif; ?>
        </div>

        <!-- Respondent data -->
        <div class="card main-card">
            <div class="card-body p-0">
                <table class="table table-sm info-table mb-0">
                    <tbody>
                        <tr>
                            <th>Survey ID</th>
                            <td><?= e($surveyId) ?></td>
                        </tr>
                        <tr>
                            <th>SGUID</th>
                            <td><?= e($sguid) ?></td>
                        </tr>
                        <tr>
                            <th>IP Address</th>
                            <td><?= e($respondent['ip'] ?? '—') ?></td>
                        </tr>
                        <tr>
                            <th>Country</th>
                            <td><?= e($respondent['country'] ?? '—') ?> (<?= e($respondent['country_code'] ?? '—') ?>)</td>
                        </tr>
                        <tr>
                            <th>Region / City</th>
                            <td><?= e($respondent['region_name'] ?? '—') ?>, <?= e($respondent['city'] ?? '—') ?></td>
                        </tr>
                        <tr>
                            <th>Postal</th>
                            <td><?= e($respondent['postal'] ?? '—') ?></td>
                        </tr>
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
                        <tr>
                            <th>Timezone</th>
                            <td><?= e($respondent['timezone'] ?? '—') ?></td>
                        </tr>
                        <tr>
                            <th>ISP</th>
                            <td><?= e($respondent['isp'] ?? '—') ?></td>
                        </tr>
                        <tr>
                            <th>Connection</th>
                            <td><?= e($respondent['connection_type'] ?? '—') ?></td>
                        </tr>
                        <tr>
                            <th>VPN / Proxy / TOR</th>
                            <td>
                                <span class="<?= ($respondent['vpn_flag'] ?? 0) ? 'flag-yes' : 'flag-no' ?>">
                                    VPN: <?= ($respondent['vpn_flag'] ?? 0) ? 'YES' : 'No' ?>
                                </span>
                                &nbsp;·&nbsp;
                                <span class="<?= ($respondent['proxy_flag'] ?? 0) ? 'flag-yes' : 'flag-no' ?>">
                                    Proxy: <?= ($respondent['proxy_flag'] ?? 0) ? 'YES' : 'No' ?>
                                </span>
                                &nbsp;·&nbsp;
                                <span class="<?= ($respondent['tor_flag'] ?? 0) ? 'flag-yes' : 'flag-no' ?>">
                                    TOR: <?= ($respondent['tor_flag'] ?? 0) ? 'YES' : 'No' ?>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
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
                    btn.textContent = 'Copy';
                    btn.classList.remove('copied');
                }, 2000);
            }

            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(showCopied).catch(function () {
                    fallbackCopy();
                });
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
