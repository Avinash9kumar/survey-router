<?php
/**
 * Duplicate Attempts Report View
 *
 * Variables: $reportUser, $duplicates, $filters, $filtersActive, $surveyOptions, $exportUrl
 */

$pageTitle = 'Duplicate Report — AE Research';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/partials/head.php'; ?>
    <style>
        .report-main { padding: 28px 0 48px; }
        .report-meta { font-size: 12px; color: rgba(255,255,255,.75); margin-top: 6px; }
        .table-sub { color: var(--text-muted); font-size: 12px; margin-top: 2px; }
        .table-sub strong { color: var(--text); }
    </style>
</head>
<body class="aer-bg-admin aer-page-top">
    <header class="aer-admin-header">
        <div class="aer-container" style="padding-top:0;padding-bottom:0;">
            <div class="aer-admin-header-inner">
                <div class="aer-admin-header-left">
                    <div class="aer-brand-mark" style="width:34px;height:34px;font-size:12px;">AE</div>
                    <div>
                        <h1>Duplicate Attempts Report</h1>
                        <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            <span class="aer-badge brand" style="background:rgba(255,255,255,.15);color:#fff;border:none;">
                                <?= e($reportUser) ?>
                            </span>
                            <?php if ($filtersActive): ?>
                                <span class="aer-badge warning" style="background:rgba(251,191,36,.25);color:#fde68a;border:none;">Filtered</span>
                            <?php else: ?>
                                <span class="aer-badge neutral" style="background:rgba(255,255,255,.1);color:rgba(255,255,255,.8);border-color:rgba(255,255,255,.2);">All Records</span>
                            <?php endif; ?>
                            <span class="report-meta"><?= date('M j, Y · H:i T') ?></span>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="reports.php" class="aer-btn aer-btn-ghost aer-btn-sm">All Reports</a>
                    <a href="landing_report.php" class="aer-btn aer-btn-ghost aer-btn-sm">Landing Report</a>
                    <a href="logout.php" class="aer-btn aer-btn-ghost aer-btn-sm">Sign Out</a>
                </div>
            </div>
        </div>
    </header>

    <div class="aer-container report-main">
        <div class="aer-card-flat" style="margin-bottom:24px;">
            <div class="aer-section-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
                <span>Filters</span>
                <a href="<?= e($exportUrl) ?>" class="aer-btn aer-btn-secondary aer-btn-sm">Download Excel</a>
            </div>
            <div class="aer-filters">
                <form method="get">
                    <div class="aer-filter-grid">
                        <div>
                            <label class="aer-filter-label">Survey ID</label>
                            <select name="filter_surveyid" class="aer-select aer-mono">
                                <option value="all" <?= ($filters['surveyid'] ?? null) === null ? 'selected' : '' ?>>All surveys</option>
                                <?php foreach ($surveyOptions as $sid): ?>
                                    <option value="<?= e($sid) ?>" <?= ($filters['surveyid'] ?? null) === $sid ? 'selected' : '' ?>>
                                        <?= e($sid) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="aer-filter-label">IP Address</label>
                            <input type="text" name="filter_ip" class="aer-input aer-mono"
                                   value="<?= e($filters['ip']) ?>" placeholder="e.g. 192.168 or full IP">
                        </div>
                        <div>
                            <label class="aer-filter-label">Fraud Flags</label>
                            <select name="filter_fraud" class="aer-select">
                                <option value="" <?= $filters['fraud'] === '' ? 'selected' : '' ?>>All</option>
                                <option value="vpn" <?= $filters['fraud'] === 'vpn' ? 'selected' : '' ?>>VPN = Yes</option>
                                <option value="proxy" <?= $filters['fraud'] === 'proxy' ? 'selected' : '' ?>>Proxy = Yes</option>
                                <option value="tor" <?= $filters['fraud'] === 'tor' ? 'selected' : '' ?>>TOR = Yes</option>
                                <option value="any" <?= $filters['fraud'] === 'any' ? 'selected' : '' ?>>Any flag = Yes</option>
                            </select>
                        </div>
                        <div>
                            <label class="aer-filter-label">Original SGUID</label>
                            <input type="text" name="filter_participation" class="aer-input aer-mono"
                                   value="<?= e($filters['participation']) ?>" placeholder="sg_…">
                        </div>
                        <div class="aer-filter-actions">
                            <button type="submit" class="aer-btn aer-btn-primary aer-btn-sm">Apply Filters</button>
                            <a href="duplicates.php" class="aer-btn aer-btn-secondary aer-btn-sm">Clear All</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <?php if (empty($duplicates)): ?>
            <div class="aer-card-flat">
                <div class="aer-empty">
                    <div class="aer-empty-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                        </svg>
                    </div>
                    <h2 class="aer-title-sm" style="margin-bottom:8px;">No duplicates found</h2>
                    <p style="margin:0;color:var(--text-muted);font-size:14px;">No duplicate attempts match your current filters.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="aer-card-flat">
                <div class="aer-section-header" style="display:flex;justify-content:space-between;align-items:center;">
                    <span>Duplicate Log</span>
                    <span style="font-weight:500;text-transform:none;letter-spacing:0;color:var(--text-muted);">
                        <?= count($duplicates) ?> most recent
                    </span>
                </div>
                <div class="aer-table-wrap">
                    <table class="aer-report-table">
                        <thead>
                            <tr>
                                <th>IP Address</th>
                                <th>Survey</th>
                                <th>Location</th>
                                <th>Fraud Flags</th>
                                <th>Original Participation</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($duplicates as $row): ?>
                            <tr>
                                <td class="aer-mono"><?= e($row['ip']) ?></td>
                                <td class="aer-mono"><?= e($row['surveyid']) ?></td>
                                <td>
                                    <div class="table-sub"><strong><?= e($row['country'] ?? '—') ?></strong> (<?= e($row['country_code'] ?? '—') ?>)</div>
                                    <div class="table-sub"><?= e($row['region_name'] ?? '—') ?>, <?= e($row['city'] ?? '—') ?></div>
                                </td>
                                <td>
                                    <div class="table-sub">VPN: <span class="<?= ($row['vpn_flag'] ?? 0) ? 'aer-flag-yes' : 'aer-flag-no' ?>"><?= ($row['vpn_flag'] ?? 0) ? 'YES' : 'No' ?></span></div>
                                    <div class="table-sub">Proxy: <span class="<?= ($row['proxy_flag'] ?? 0) ? 'aer-flag-yes' : 'aer-flag-no' ?>"><?= ($row['proxy_flag'] ?? 0) ? 'YES' : 'No' ?></span></div>
                                    <div class="table-sub">TOR: <span class="<?= ($row['tor_flag'] ?? 0) ? 'aer-flag-yes' : 'aer-flag-no' ?>"><?= ($row['tor_flag'] ?? 0) ? 'YES' : 'No' ?></span></div>
                                </td>
                                <td>
                                    <?php if (!empty($row['original_sguid'])): ?>
                                        <div class="aer-mono" style="font-size:12px;"><?= e($row['original_sguid']) ?></div>
                                        <div class="table-sub"><?= e($row['first_participation_at'] ?? '—') ?></div>
                                    <?php else: ?>
                                        <span style="color:var(--text-light);">—</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div class="aer-container report-main" style="padding-top:0;">
        <?php require __DIR__ . '/partials/assistance_contact.php'; ?>
        <p class="aer-footer-note">&copy; <?= date('Y') ?> AE Research. All responses are confidential.</p>
    </div>
</body>
</html>
