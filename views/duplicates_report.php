<?php
/**
 * Duplicate Attempts Report View
 *
 * Variables: $admin, $duplicates, $summary, $filters, $filtersActive, $surveyOptions
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Duplicate Report — AER Survey Router</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #eef1f5; }
        .page-header { background: linear-gradient(135deg, #4a1a2a 0%, #7a2d4a 100%); color: #fff; }
        .stat-card { border: none; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
        .stat-value { font-size: 1.75rem; font-weight: 700; }
        .table-duplicates { font-size: .875rem; }
        .table-duplicates th { background: #f8f9fa; white-space: nowrap; vertical-align: middle; }
        .table-duplicates td { vertical-align: middle; }
        .mono { font-family: Consolas, Monaco, monospace; }
        .flag-yes { color: #dc3545; font-weight: 700; }
        .flag-no { color: #198754; }
        .filter-label { font-size: .7rem; text-transform: uppercase; letter-spacing: .04em; font-weight: 600; color: #6c757d; }
    </style>
</head>
<body>
    <div class="page-header py-4 mb-4">
        <div class="container">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div>
                    <h1 class="h4 mb-1">Duplicate Attempts Report</h1>
                    <span class="badge bg-light text-dark"><?= e($admin['mode']) ?> Admin</span>
                    <?php if ($filtersActive): ?>
                        <span class="badge bg-warning text-dark ms-1">Filtered</span>
                    <?php else: ?>
                        <span class="badge bg-secondary ms-1">All Records</span>
                    <?php endif; ?>
                </div>
                <div class="text-end opacity-75">
                    <small><?= date('Y-m-d H:i:s T') ?></small>
                </div>
            </div>
        </div>
    </div>

    <div class="container pb-5">
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="text-muted small">Total Duplicate Attempts</div>
                        <div class="stat-value text-danger"><?= number_format($summary['total_attempts']) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="text-muted small">Unique IPs</div>
                        <div class="stat-value"><?= number_format($summary['unique_ips']) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card stat-card">
                    <div class="card-body">
                        <div class="text-muted small">Surveys Affected</div>
                        <div class="stat-value"><?= number_format($summary['unique_surveys']) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header bg-white"><strong>Filters</strong></div>
            <div class="card-body">
                <form method="get">
                    <input type="hidden" name="admin" value="<?= e($admin['key']) ?>">
                    <div class="row g-3 align-items-end">
                        <div class="col-md-6 col-lg">
                            <label class="filter-label">IP Address</label>
                            <input type="text" name="filter_ip" class="form-control form-control-sm mono"
                                   value="<?= e($filters['ip']) ?>" placeholder="e.g. 192.168 or full IP">
                        </div>
                        <div class="col-md-6 col-lg">
                            <label class="filter-label">Survey ID</label>
                            <select name="filter_surveyid" class="form-select form-select-sm mono">
                                <option value="all" <?= ($filters['surveyid'] ?? null) === null ? 'selected' : '' ?>>All</option>
                                <?php foreach ($surveyOptions as $sid): ?>
                                    <option value="<?= e($sid) ?>" <?= ($filters['surveyid'] ?? null) === $sid ? 'selected' : '' ?>>
                                        <?= e($sid) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 col-lg">
                            <label class="filter-label">Location</label>
                            <input type="text" name="filter_location" class="form-control form-control-sm"
                                   value="<?= e($filters['location']) ?>" placeholder="Country, city, region…">
                        </div>
                        <div class="col-md-6 col-lg">
                            <label class="filter-label">Fraud Flags</label>
                            <select name="filter_fraud" class="form-select form-select-sm">
                                <option value="" <?= $filters['fraud'] === '' ? 'selected' : '' ?>>All</option>
                                <option value="vpn" <?= $filters['fraud'] === 'vpn' ? 'selected' : '' ?>>VPN = Yes</option>
                                <option value="proxy" <?= $filters['fraud'] === 'proxy' ? 'selected' : '' ?>>Proxy = Yes</option>
                                <option value="tor" <?= $filters['fraud'] === 'tor' ? 'selected' : '' ?>>TOR = Yes</option>
                                <option value="any" <?= $filters['fraud'] === 'any' ? 'selected' : '' ?>>Any flag = Yes</option>
                            </select>
                        </div>
                        <div class="col-md-6 col-lg">
                            <label class="filter-label">Original Participation (SGUID)</label>
                            <input type="text" name="filter_participation" class="form-control form-control-sm mono"
                                   value="<?= e($filters['participation']) ?>" placeholder="sg_…">
                        </div>
                        <div class="col-12 col-lg-auto d-flex gap-2">
                            <button type="submit" class="btn btn-sm btn-primary">Apply Filters</button>
                            <a href="duplicates.php?admin=<?= e(rawurlencode($admin['key'])) ?>"
                               class="btn btn-sm btn-outline-secondary">Clear All</a>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <?php if (empty($duplicates)): ?>
            <div class="alert alert-success">No duplicate attempts match your filters.</div>
        <?php else: ?>
            <div class="card">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <strong>Duplicate Log</strong>
                    <span class="text-muted small">Showing <?= count($duplicates) ?> most recent</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover table-duplicates mb-0">
                            <thead>
                                <tr>
                                    <th>IP Address</th>
                                    <th>Survey ID</th>
                                    <th>Location</th>
                                    <th>Fraud Flags</th>
                                    <th>Original Participation</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($duplicates as $row): ?>
                                <tr>
                                    <td class="mono"><?= e($row['ip']) ?></td>
                                    <td class="mono"><?= e($row['surveyid']) ?></td>
                                    <td>
                                        <div><strong><?= e($row['country'] ?? '—') ?></strong> (<?= e($row['country_code'] ?? '—') ?>)</div>
                                        <div><?= e($row['region_name'] ?? '—') ?>, <?= e($row['city'] ?? '—') ?></div>
                                        <div class="text-muted small"><?= e($row['postal'] ?? '—') ?></div>
                                        <?php if ($row['latitude'] !== null && $row['longitude'] !== null): ?>
                                        <div class="text-muted small"><?= e((string) $row['latitude']) ?>, <?= e((string) $row['longitude']) ?></div>
                                        <?php endif; ?>
                                        <div class="text-muted small"><?= e($row['timezone'] ?? '—') ?></div>
                                    </td>
                                    <td>
                                        <div>VPN: <span class="<?= ($row['vpn_flag'] ?? 0) ? 'flag-yes' : 'flag-no' ?>"><?= ($row['vpn_flag'] ?? 0) ? 'YES' : 'No' ?></span></div>
                                        <div>Proxy: <span class="<?= ($row['proxy_flag'] ?? 0) ? 'flag-yes' : 'flag-no' ?>"><?= ($row['proxy_flag'] ?? 0) ? 'YES' : 'No' ?></span></div>
                                        <div>TOR: <span class="<?= ($row['tor_flag'] ?? 0) ? 'flag-yes' : 'flag-no' ?>"><?= ($row['tor_flag'] ?? 0) ? 'YES' : 'No' ?></span></div>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['original_sguid'])): ?>
                                            <div class="mono small"><?= e($row['original_sguid']) ?></div>
                                            <div class="text-muted small"><?= e($row['first_participation_at'] ?? '—') ?></div>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
