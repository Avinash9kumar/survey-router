<?php
/**
 * Landing Return Report View
 *
 * Variables: $reportUser, $returns, $filters, $filtersActive, $surveyOptions, $exportUrl
 */

$pageTitle = 'Landing Report — AE Research';

/**
 * @param array<string,mixed> $row
 */
function formatLandingLocation(array $row): string
{
    $country = trim((string) ($row['country'] ?? ''));
    $code    = trim((string) ($row['country_code'] ?? ''));
    $region  = trim((string) ($row['region_name'] ?? ''));
    $city    = trim((string) ($row['city'] ?? ''));

    $parts = [];

    if ($country !== '' && $code !== '') {
        $parts[] = $country . ' (' . $code . ')';
    } elseif ($country !== '') {
        $parts[] = $country;
    } elseif ($code !== '') {
        $parts[] = '(' . $code . ')';
    }

    $area = array_values(array_filter([$region, $city], static fn(string $v): bool => $v !== ''));
    if ($area !== []) {
        $parts[] = implode(', ', $area);
    }

    return $parts !== [] ? implode(' ', $parts) : '—';
}

function formatLandingStatus(?string $status): string
{
    return match ($status) {
        'comp'      => 'Complete',
        'term'      => 'Terminate',
        'quotafull' => 'Quota Full',
        default     => ($status !== null && $status !== '') ? $status : 'Pending',
    };
}

/**
 * @param array<string,mixed> $row
 */
function formatLandingTime(array $row): string
{
    $time = $row['returned_at'] ?? $row['sent_at'] ?? null;
    if ($time === null || trim((string) $time) === '') {
        return '—';
    }

    $timestamp = strtotime((string) $time);

    return $timestamp !== false ? date('M j, Y · H:i', $timestamp) : (string) $time;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/partials/head.php'; ?>
    <style>
        .report-main { padding: 28px 0 48px; }
        .report-meta { font-size: 12px; color: rgba(255,255,255,.75); margin-top: 6px; }
    </style>
</head>
<body class="aer-bg-admin aer-page-top">
    <header class="aer-admin-header">
        <div class="aer-container" style="padding-top:0;padding-bottom:0;">
            <div class="aer-admin-header-inner">
                <div class="aer-admin-header-left">
                    <div class="aer-brand-mark" style="width:34px;height:34px;font-size:12px;">AE</div>
                    <div>
                        <h1>Landing Page Report</h1>
                        <div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                            <span class="aer-badge brand" style="background:rgba(255,255,255,.15);color:#fff;border:none;">
                                <?= e($reportUser) ?>
                            </span>
                            <?php if ($filtersActive): ?>
                                <span class="aer-badge warning" style="background:rgba(251,191,36,.25);color:#fde68a;border:none;">Filtered</span>
                            <?php else: ?>
                                <span class="aer-badge neutral" style="background:rgba(255,255,255,.1);color:rgba(255,255,255,.85);border-color:rgba(255,255,255,.2);">All Records</span>
                            <?php endif; ?>
                            <span class="report-meta"><?= date('M j, Y · H:i T') ?></span>
                        </div>
                    </div>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap;">
                    <a href="reports.php" class="aer-btn aer-btn-ghost aer-btn-sm">All Reports</a>
                    <a href="duplicates.php" class="aer-btn aer-btn-ghost aer-btn-sm">Duplicates</a>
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
                                    <option value="<?= e($sid) ?>" <?= ($filters['surveyid'] ?? null) === $sid ? 'selected' : '' ?>><?= e($sid) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="aer-filter-label">Status</label>
                            <select name="filter_status" class="aer-select">
                                <option value="" <?= ($filters['status'] ?? '') === '' ? 'selected' : '' ?>>All</option>
                                <option value="pending" <?= ($filters['status'] ?? '') === 'pending' ? 'selected' : '' ?>>Pending</option>
                                <option value="comp" <?= ($filters['status'] ?? '') === 'comp' ? 'selected' : '' ?>>Complete</option>
                                <option value="term" <?= ($filters['status'] ?? '') === 'term' ? 'selected' : '' ?>>Terminate</option>
                                <option value="quotafull" <?= ($filters['status'] ?? '') === 'quotafull' ? 'selected' : '' ?>>Quota Full</option>
                            </select>
                        </div>
                        <div>
                            <label class="aer-filter-label">IP Address</label>
                            <input type="text" name="filter_ip" class="aer-input aer-mono"
                                   value="<?= e($filters['ip']) ?>" placeholder="Filter by IP only">
                        </div>
                        <div>
                            <label class="aer-filter-label">SGUID</label>
                            <input type="text" name="filter_sguid" class="aer-input aer-mono"
                                   value="<?= e($filters['sguid']) ?>" placeholder="Filter by SGUID only">
                        </div>
                        <div>
                            <label class="aer-filter-label">Email</label>
                            <input type="text" name="filter_email" class="aer-input"
                                   value="<?= e($filters['email']) ?>" placeholder="Filter by email only">
                        </div>
                        <div class="aer-filter-actions">
                            <button type="submit" class="aer-btn aer-btn-primary aer-btn-sm">Apply Filters</button>
                            <a href="landing_report.php" class="aer-btn aer-btn-secondary aer-btn-sm">Clear All</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <?php if (empty($returns)): ?>
            <div class="aer-card-flat">
                <div class="aer-empty">
                    <div class="aer-empty-icon">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                        </svg>
                    </div>
                    <h2 class="aer-title-sm" style="margin-bottom:8px;">No records found</h2>
                    <p style="margin:0;color:var(--text-muted);font-size:14px;">No landing page activity matches your filters.</p>
                </div>
            </div>
        <?php else: ?>
            <div class="aer-card-flat">
                <div class="aer-section-header" style="display:flex;justify-content:space-between;align-items:center;">
                    <span>Return Log</span>
                    <span style="font-weight:500;text-transform:none;letter-spacing:0;color:var(--text-muted);">
                        <?= count($returns) ?> most recent
                    </span>
                </div>
                <div class="aer-table-wrap">
                    <table class="aer-report-table">
                        <thead>
                            <tr>
                                <th>IP Address</th>
                                <th>Survey ID</th>
                                <th>SGUID</th>
                                <th>Status</th>
                                <th>Time</th>
                                <th>Location</th>
                                <th>Email</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($returns as $row): ?>
                            <tr>
                                <td class="aer-mono"><?= e($row['ip']) ?></td>
                                <td class="aer-mono"><?= e($row['surveyid']) ?></td>
                                <td class="aer-mono"><?= e($row['sguid']) ?></td>
                                <td><?= e(formatLandingStatus($row['status'] ?? null)) ?></td>
                                <td><?= e(formatLandingTime($row)) ?></td>
                                <td><?= e(formatLandingLocation($row)) ?></td>
                                <td>
                                    <?php if (!empty($row['incentive_email'])): ?>
                                        <div><?= e($row['incentive_email']) ?></div>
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
