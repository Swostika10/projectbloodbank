<?php
$footerYear = date('Y');
?>
<style>
    html {
        min-height: 100%;
    }

    body {
        min-height: 100vh;
        display: flex;
        flex-direction: column;
    }

    body > .site-header,
    body > header {
        flex-shrink: 0;
    }

    body > main,
    body > .container {
        width: 100%;
        flex: 1 0 auto;
    }

    .site-footer {
        position: relative;
        z-index: 2;
        margin-top: auto;
        padding: 16px 20px;
        width: 100%;
        background: linear-gradient(135deg, #5a3030 0%, #8f3c3c 100%);
        color: #ffffff;
        box-shadow: 0 -10px 30px rgba(90, 48, 48, 0.18);
        font-family: inherit;
        flex-shrink: 0;
    }

    .site-footer__inner {
        max-width: 1200px;
        margin: 0 auto;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        flex-wrap: wrap;
        text-align: center;
        font-size: 0.95rem;
        line-height: 1.6;
    }

    .site-footer__brand {
        font-weight: 700;
    }

    @media (max-width: 640px) {
        .site-footer {
            padding: 14px 16px;
        }

        .site-footer__inner {
            font-size: 0.9rem;
        }
    }
</style>
<footer class="site-footer">
    <div class="site-footer__inner">
        <span>&copy; <?php echo $footerYear; ?></span>
        <span class="site-footer__brand">Blood Bank Management System</span>
        <span>All rights reserved.</span>
    </div>
</footer>
