<?php
/**
 * Report Portal Login View
 *
 * Variables: $loginError
 */

$pageTitle = 'Sign In — AE Research';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?php require __DIR__ . '/partials/head.php'; ?>
    <style>
        .login-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 32px 20px;
            background: #1a0a14;
            background-image:
                radial-gradient(ellipse 90% 70% at 15% 10%, rgba(196, 75, 106, 0.35), transparent 55%),
                radial-gradient(ellipse 80% 60% at 85% 90%, rgba(96, 26, 74, 0.45), transparent 50%),
                radial-gradient(ellipse 50% 40% at 50% 50%, rgba(122, 36, 86, 0.2), transparent 60%),
                linear-gradient(160deg, #2d0f22 0%, #1a0a14 40%, #120810 100%);
            position: relative;
            overflow: hidden;
        }

        .login-page::before,
        .login-page::after {
            content: '';
            position: absolute;
            border-radius: 50%;
            pointer-events: none;
            filter: blur(80px);
            opacity: 0.4;
        }

        .login-page::before {
            width: 420px;
            height: 420px;
            background: rgba(196, 75, 106, 0.25);
            top: -120px;
            right: -80px;
        }

        .login-page::after {
            width: 360px;
            height: 360px;
            background: rgba(96, 26, 74, 0.35);
            bottom: -100px;
            left: -60px;
        }

        .login-shell {
            width: 100%;
            max-width: 440px;
            position: relative;
            z-index: 1;
            animation: aerFadeUp 0.6s ease both;
        }

        .login-brand {
            text-align: center;
            margin-bottom: 28px;
        }

        .login-brand-mark {
            width: 56px;
            height: 56px;
            margin: 0 auto 16px;
            border-radius: 16px;
            background: linear-gradient(135deg, #601a4a 0%, #c44b6a 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-weight: 700;
            font-size: 18px;
            letter-spacing: -0.03em;
            box-shadow: 0 12px 40px rgba(96, 26, 74, 0.45);
        }

        .login-brand h1 {
            margin: 0 0 8px;
            font-size: 1.65rem;
            font-weight: 700;
            letter-spacing: -0.03em;
            color: #fff;
        }

        .login-brand p {
            margin: 0;
            font-size: 14px;
            color: rgba(255, 255, 255, 0.65);
            line-height: 1.5;
        }

        .login-card {
            background: rgba(255, 255, 255, 0.97);
            border-radius: 24px;
            box-shadow:
                0 32px 80px rgba(0, 0, 0, 0.35),
                0 0 0 1px rgba(255, 255, 255, 0.08);
            padding: 36px 32px 32px;
            backdrop-filter: blur(12px);
        }

        .login-card-title {
            margin: 0 0 6px;
            font-size: 1.15rem;
            font-weight: 700;
            color: var(--text);
            letter-spacing: -0.02em;
        }

        .login-card-sub {
            margin: 0 0 28px;
            font-size: 13px;
            color: var(--text-muted);
        }

        .login-field {
            margin-bottom: 20px;
        }

        .login-field label {
            display: block;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            color: var(--text-muted);
            margin-bottom: 8px;
        }

        .login-field input {
            width: 100%;
            height: 48px;
            padding: 0 16px;
            border: 1.5px solid var(--border);
            border-radius: 12px;
            font-family: var(--font);
            font-size: 15px;
            color: var(--text);
            background: var(--surface);
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
        }

        .login-field input:focus {
            border-color: var(--brand);
            background: #fff;
            box-shadow: 0 0 0 4px rgba(96, 26, 74, 0.12);
        }

        .login-error {
            margin-bottom: 20px;
            padding: 12px 14px;
            border-radius: 12px;
            background: var(--danger-bg);
            border: 1px solid var(--danger-border);
            color: var(--danger);
            font-size: 13px;
            font-weight: 500;
        }

        .login-submit {
            width: 100%;
            height: 50px;
            margin-top: 8px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--brand-dark) 0%, var(--brand) 50%, #7a2456 100%);
            color: #fff;
            font-family: var(--font);
            font-size: 15px;
            font-weight: 700;
            letter-spacing: 0.01em;
            cursor: pointer;
            box-shadow: 0 8px 28px rgba(96, 26, 74, 0.35);
            transition: transform 0.15s, box-shadow 0.2s;
        }

        .login-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 36px rgba(96, 26, 74, 0.42);
        }

        .login-submit:active {
            transform: translateY(0);
        }

        .login-footer {
            margin-top: 24px;
            text-align: center;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.45);
        }
    </style>
</head>
<body class="login-page">
    <div class="login-shell">
        <div class="login-brand">
            <div class="login-brand-mark">AE</div>
            <h1>AE Research</h1>
            <p>Survey panel reports portal</p>
        </div>

        <div class="login-card">
            <h2 class="login-card-title">Welcome back</h2>
            <p class="login-card-sub">Sign in to access duplicate and landing reports.</p>

            <?php if ($loginError !== null): ?>
                <div class="login-error"><?= e($loginError) ?></div>
            <?php endif; ?>

            <form method="post" autocomplete="off">
                <div class="login-field">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required
                           placeholder="Enter your username" autofocus
                           value="<?= e((string) ($_POST['username'] ?? '')) ?>">
                </div>
                <div class="login-field">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required
                           placeholder="Enter your password">
                </div>
                <button type="submit" class="login-submit">Sign In</button>
            </form>
        </div>

        <div class="login-footer">
            <?php require __DIR__ . '/partials/assistance_contact.php'; ?>
            <p style="margin:16px 0 0;font-size:12px;color:rgba(255,255,255,.45);">&copy; <?= date('Y') ?> AE Research</p>
        </div>
    </div>
</body>
</html>
