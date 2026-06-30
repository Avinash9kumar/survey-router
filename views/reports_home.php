<?php
/**
 * Report Portal Home View
 *
 * Variables: $reportUser
 */

$pageTitle = 'Reports — AE Research';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/partials/head.php'; ?>
    <style>
        .portal-page {
            min-height: 100vh;
            padding-bottom: 48px;
            background: #eef1f6;
            background-image:
                radial-gradient(ellipse 60% 40% at 100% 0%, rgba(96, 26, 74, 0.08), transparent 50%),
                linear-gradient(180deg, #f4f6fa 0%, #eef1f6 100%);
        }

        .portal-header {
            background: linear-gradient(135deg, var(--brand-dark) 0%, var(--brand) 45%, #7a2456 100%);
            color: #fff;
            padding: 20px 0;
            box-shadow: 0 4px 24px rgba(96, 26, 74, 0.25);
        }

        .portal-header-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }

        .portal-header-left {
            display: flex;
            align-items: center;
            gap: 14px;
        }

        .portal-header h1 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 700;
            letter-spacing: -0.02em;
        }

        .portal-header-sub {
            margin: 4px 0 0;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.75);
        }

        .portal-main {
            padding: 36px 0 48px;
        }

        .portal-intro {
            margin-bottom: 28px;
        }

        .portal-intro h2 {
            margin: 0 0 8px;
            font-size: 1.35rem;
            font-weight: 700;
            letter-spacing: -0.02em;
            color: var(--text);
        }

        .portal-intro p {
            margin: 0;
            color: var(--text-muted);
            font-size: 14px;
        }

        .portal-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 20px;
        }

        @media (max-width: 720px) {
            .portal-grid { grid-template-columns: 1fr; }
        }

        .portal-card {
            display: block;
            text-decoration: none;
            color: inherit;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 28px 26px;
            box-shadow: var(--shadow-sm);
            transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s;
        }

        .portal-card:hover {
            transform: translateY(-3px);
            box-shadow: var(--shadow);
            border-color: var(--accent-soft);
        }

        .portal-card-icon {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 18px;
        }

        .portal-card-icon svg {
            width: 26px;
            height: 26px;
        }

        .portal-card-icon.duplicates {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            color: var(--danger);
        }

        .portal-card-icon.landing {
            background: linear-gradient(135deg, var(--brand-light) 0%, #fce7f3 100%);
            color: var(--brand);
        }

        .portal-card h3 {
            margin: 0 0 8px;
            font-size: 1.05rem;
            font-weight: 700;
            letter-spacing: -0.02em;
        }

        .portal-card p {
            margin: 0 0 18px;
            font-size: 13px;
            color: var(--text-muted);
            line-height: 1.55;
        }

        .portal-card-link {
            font-size: 13px;
            font-weight: 700;
            color: var(--brand);
        }
    </style>
</head>
<body class="portal-page">
    <header class="portal-header">
        <div class="aer-container" style="padding-top:0;padding-bottom:0;">
            <div class="portal-header-inner">
                <div class="portal-header-left">
                    <div class="aer-brand-mark" style="width:38px;height:38px;font-size:13px;">AE</div>
                    <div>
                        <h1>Reports Portal</h1>
                        <p class="portal-header-sub">Signed in as <?= e($reportUser) ?></p>
                    </div>
                </div>
                <a href="logout.php" class="aer-btn aer-btn-ghost aer-btn-sm">Sign Out</a>
            </div>
        </div>
    </header>

    <div class="aer-container portal-main">
        <div class="portal-intro">
            <h2>Choose a report</h2>
            <p>View and export survey duplicate attempts or landing page return activity.</p>
        </div>

        <div class="portal-grid">
            <a href="duplicates.php" class="portal-card">
                <div class="portal-card-icon duplicates">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                    </svg>
                </div>
                <h3>Duplicate Attempts</h3>
                <p>Blocked repeat entries — IP, survey, location, fraud flags, and original participation.</p>
                <span class="portal-card-link">Open report →</span>
            </a>

            <a href="landing_report.php" class="portal-card">
                <div class="portal-card-icon landing">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/>
                    </svg>
                </div>
                <h3>Landing Page Returns</h3>
                <p>Forsta return activity — status, incentive emails, SGUID validation, and GEO data.</p>
                <span class="portal-card-link">Open report →</span>
            </a>
        </div>
    </div>

    <div class="aer-container" style="padding-bottom:48px;">
        <?php require __DIR__ . '/partials/assistance_contact.php'; ?>
        <p class="aer-footer-note">&copy; <?= date('Y') ?> AE Research. All responses are confidential.</p>
    </div>
</body>
</html>
