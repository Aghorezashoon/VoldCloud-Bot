<?php
/**
 * VoldCloud — Standalone Minimal Coming Soon Page
 * Displayed on https://example.com (GET requests) while keeping /app, /api, /panel, /payment, /sub, and Telegram webhook operational.
 */
if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Cache-Control: public, max-age=300');
}
?><!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>VoldCloud — Coming Soon</title>
    <meta name="description" content="سایت VoldCloud در حال توسعه و به‌روزرسانی است. در حال حاضر خدمات ما از طریق مینی‌اپ VoldCloud در دسترس هستند.">
    <meta name="robots" content="index, follow">
    <meta property="og:title" content="VoldCloud — Coming Soon">
    <meta property="og:description" content="سایت ما در حال توسعه و به‌روزرسانی است. در حال حاضر خدمات ما از طریق مینی‌اپ VoldCloud در دسترس هستند.">
    <meta property="og:type" content="website">
    <meta property="og:url" content="https://example.com">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --bg-primary: #07070C;
            --bg-secondary: #0D0B16;
            --card-bg: rgba(18, 16, 29, 0.72);
            --purple: #7C3AED;
            --violet: #9333EA;
            --lavender: #C4B5FD;
            --silver: #C0C0CC;
            --text-primary: #F8FAFC;
            --text-secondary: #A1A1AA;
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html, body {
            height: 100%;
            width: 100%;
            overflow-x: hidden;
            background-color: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Vazirmatn', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        body {
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
            min-height: 100dvh;
            padding: 24px;
            position: relative;
            background:
                radial-gradient(640px circle at 20% 18%, rgba(124, 58, 237, 0.16), transparent 65%),
                radial-gradient(560px circle at 82% 84%, rgba(147, 51, 234, 0.13), transparent 65%),
                linear-gradient(160deg, var(--bg-primary) 0%, var(--bg-secondary) 100%);
        }

        .ambient-grid {
            position: fixed;
            inset: 0;
            pointer-events: none;
            background-image:
                linear-gradient(rgba(192, 192, 204, 0.03) 1px, transparent 1px),
                linear-gradient(90deg, rgba(192, 192, 204, 0.03) 1px, transparent 1px);
            background-size: 48px 48px;
            mask-image: radial-gradient(circle at center, rgba(0, 0, 0, 0.75) 15%, transparent 80%);
            -webkit-mask-image: radial-gradient(circle at center, rgba(0, 0, 0, 0.75) 15%, transparent 80%);
        }

        .card {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 520px;
            padding: 48px 36px 42px;
            border-radius: 28px;
            background: var(--card-bg);
            border: 1px solid rgba(192, 192, 204, 0.14);
            box-shadow:
                0 24px 70px rgba(0, 0, 0, 0.55),
                inset 0 1px 0 rgba(255, 255, 255, 0.09),
                0 0 0 1px rgba(124, 58, 237, 0.12);
            text-align: center;
            animation: fadeUp 0.7s cubic-bezier(0.16, 1, 0.3, 1) both;
        }

        @supports ((backdrop-filter: blur(18px)) or (-webkit-backdrop-filter: blur(18px))) {
            .card {
                backdrop-filter: blur(18px);
                -webkit-backdrop-filter: blur(18px);
            }
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 18%;
            right: 18%;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(196, 181, 253, 0.65), transparent);
        }

        .logo-wrap {
            width: 72px;
            height: 72px;
            margin: 0 auto 22px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(145deg, rgba(124, 58, 237, 0.22), rgba(18, 16, 29, 0.9));
            border: 1px solid rgba(196, 181, 253, 0.26);
            box-shadow: 0 10px 30px rgba(124, 58, 237, 0.22);
        }

        .brand {
            font-size: clamp(1.75rem, 4vw, 2.25rem);
            font-weight: 800;
            letter-spacing: 0.04em;
            background: linear-gradient(135deg, #FFFFFF 0%, var(--silver) 55%, var(--lavender) 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent;
            margin-bottom: 18px;
            direction: ltr;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 16px;
            border-radius: 999px;
            background: rgba(124, 58, 237, 0.14);
            border: 1px solid rgba(196, 181, 253, 0.26);
            color: var(--lavender);
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            margin-bottom: 26px;
            direction: ltr;
        }

        .status-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: var(--lavender);
            box-shadow: 0 0 10px var(--purple);
            animation: pulse 2.4s ease-in-out infinite;
        }

        .headline {
            font-size: clamp(1.08rem, 2.6vw, 1.25rem);
            font-weight: 700;
            color: var(--text-primary);
            line-height: 1.85;
            margin-bottom: 12px;
        }

        .desc {
            font-size: clamp(0.92rem, 2.2vw, 1rem);
            font-weight: 400;
            color: var(--text-secondary);
            line-height: 1.95;
            margin-bottom: 24px;
        }

        .divider {
            width: 56px;
            height: 1px;
            margin: 0 auto 20px;
            background: linear-gradient(90deg, transparent, rgba(192, 192, 204, 0.35), transparent);
        }

        .thanks {
            font-size: 0.9rem;
            font-weight: 500;
            color: var(--silver);
        }

        @keyframes fadeUp {
            from {
                opacity: 0;
                transform: translateY(14px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes pulse {
            0%, 100% {
                opacity: 1;
                transform: scale(1);
            }
            50% {
                opacity: 0.45;
                transform: scale(0.85);
            }
        }

        @media (max-width: 480px) {
            .card {
                padding: 36px 22px 32px;
                border-radius: 22px;
            }
            .logo-wrap {
                width: 62px;
                height: 62px;
                border-radius: 16px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .card, .status-dot {
                animation: none;
            }
        }
    </style>
</head>
<body>
    <div class="ambient-grid" aria-hidden="true"></div>
    <main class="card" role="main">
        <div class="logo-wrap" aria-hidden="true">
            <svg width="40" height="40" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <linearGradient id="vcGrad" x1="0%" y1="0%" x2="100%" y2="100%">
                        <stop offset="0%" stop-color="#C4B5FD"/>
                        <stop offset="50%" stop-color="#9333EA"/>
                        <stop offset="100%" stop-color="#7C3AED"/>
                    </linearGradient>
                    <linearGradient id="vcSilver" x1="0%" y1="100%" x2="100%" y2="0%">
                        <stop offset="0%" stop-color="#7C3AED"/>
                        <stop offset="60%" stop-color="#C0C0CC"/>
                        <stop offset="100%" stop-color="#FFFFFF"/>
                    </linearGradient>
                </defs>
                <path d="M14 17 L26 45 C27.8 49 33.2 49 35 45 L41 31" stroke="url(#vcGrad)" stroke-width="5.2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M32 17 L38.5 32 L50 17" stroke="url(#vcSilver)" stroke-width="4.6" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M21 16 C23.5 13 27.5 12 31 14 C33.5 12 38.5 12 42 15.5" stroke="#C4B5FD" stroke-width="2.2" stroke-linecap="round" opacity="0.85"/>
            </svg>
        </div>

        <h1 class="brand">VoldCloud</h1>

        <div class="status-pill">
            <span class="status-dot" aria-hidden="true"></span>
            <span>Coming Soon</span>
        </div>

        <p class="headline">سایت ما در حال توسعه و به‌روزرسانی است.</p>
        <p class="desc">در حال حاضر خدمات ما از طریق مینی‌اپ VoldCloud در دسترس هستند.</p>

        <div class="divider" aria-hidden="true"></div>
        <p class="thanks">از همراهی شما سپاسگزاریم.</p>
    </main>
</body>
</html>
