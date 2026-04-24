<?php
require_once __DIR__ . '/app_path.php';

$currentPage = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$sessionActive = session_status() === PHP_SESSION_ACTIVE;
$isLoggedIn = $sessionActive && (isset($_SESSION['user_id']) || isset($_SESSION['username']));
$currentRole = strtolower(trim((string) ($_SESSION['role'] ?? '')));
$adminPages = ['dashboard.php', 'donors.php', 'requests.php', 'find_donors.php', 'expired_requests.php'];
$isAdminArea = in_array($currentPage, $adminPages, true);
$isAdmin = $isAdminArea || $currentRole === 'admin';

if (!function_exists('shared_navigation_is_active')) {
    function shared_navigation_is_active($pages, $currentPage)
    {
        return in_array($currentPage, (array) $pages, true);
    }
}

$publicLinks = [
    ['label' => 'Home', 'href' => app_url('index.php'), 'pages' => ['index.php'], 'kind' => 'public'],
    ['label' => 'Donate Blood', 'href' => app_url('donate.php'), 'pages' => ['donate.php'], 'kind' => 'public'],
    ['label' => 'Request Blood', 'href' => app_url('request.php'), 'pages' => ['request.php'], 'kind' => 'public'],
    ['label' => 'Donor Hub', 'href' => app_url('donor_hub.php'), 'pages' => ['donor_hub.php'], 'kind' => 'public'],
];

$adminLinks = $isAdmin
    ? [
        ['label' => 'Dashboard', 'href' => app_url('dashboard.php'), 'pages' => ['dashboard.php'], 'kind' => 'admin'],
        ['label' => 'Donors', 'href' => app_url('donors.php'), 'pages' => ['donors.php'], 'kind' => 'admin'],
        ['label' => 'Requests', 'href' => app_url('requests.php'), 'pages' => ['requests.php'], 'kind' => 'admin'],
        ['label' => 'Find Donors', 'href' => app_url('find_donors.php'), 'pages' => ['find_donors.php'], 'kind' => 'admin'],
        ['label' => 'Expired Requests', 'href' => app_url('expired_requests.php'), 'pages' => ['expired_requests.php'], 'kind' => 'admin'],
    ]
    : [];

$accountLinks = $isLoggedIn
    ? [
        ['label' => 'Profile', 'href' => app_url('profile.php'), 'pages' => ['profile.php'], 'kind' => 'account'],
        ['label' => 'Logout', 'href' => app_url('logout.php'), 'pages' => ['logout.php'], 'kind' => 'account'],
    ]
    : [
        ['label' => 'Register', 'href' => app_url('register.php'), 'pages' => ['register.php'], 'kind' => 'account'],
        ['label' => 'Login', 'href' => app_url('login.php'), 'pages' => ['login.php', 'forgot_password.php', 'reset_password.php'], 'kind' => 'account'],
    ];

$navigationLinks = $isAdmin
    ? array_merge($adminLinks, $accountLinks)
    : array_merge($publicLinks, $accountLinks);
$headerBadge = $isAdmin ? 'Admin' : ($isLoggedIn ? 'Member' : '');
$brandHref = $isAdmin ? app_url('dashboard.php') : app_url('index.php');
$headerClasses = ['site-header'];
if ($isAdmin) {
    $headerClasses[] = 'site-header--admin';
}
?>
<style>
    .site-header {
        position: sticky;
        top: 0;
        z-index: 1200;
        padding: 16px 20px 0;
        font-family: inherit;
    }

    .site-header__inner {
        max-width: 1240px;
        margin: 0 auto;
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 14px 18px;
        border: 1px solid rgba(148, 163, 184, 0.22);
        border-radius: 24px;
        background:
            linear-gradient(135deg, rgba(255, 255, 255, 0.94) 0%, rgba(255, 246, 246, 0.96) 100%);
        box-shadow: 0 20px 45px rgba(15, 23, 42, 0.12);
        backdrop-filter: blur(16px);
    }

    .site-header__brand {
        min-width: 0;
        text-decoration: none;
    }

    .site-header__brand:hover,
    .site-header__brand:focus-visible {
        text-decoration: none;
        outline: none;
    }

    .site-header__brand-mark {
        display: block;
        margin-bottom: 2px;
        color: #b91c1c;
        font-size: 0.72rem;
        font-weight: 700;
        letter-spacing: 0.18em;
        text-transform: uppercase;
    }

    .site-header__brand-text {
        display: block;
        color: #0f172a;
        font-size: 1.08rem;
        font-weight: 700;
        line-height: 1.2;
        white-space: nowrap;
    }

    .site-header__badge {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-height: 34px;
        padding: 0 12px;
        border-radius: 999px;
        background: rgba(127, 29, 29, 0.08);
        color: #991b1b;
        font-size: 0.84rem;
        font-weight: 700;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .site-header__badge--admin {
        background: rgba(185, 28, 28, 0.12);
        color: #991b1b;
    }

    .site-header__menu {
        flex: 1;
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: 10px;
        flex-wrap: wrap;
        min-width: 0;
    }

    .site-header__link {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: auto;
        min-height: 42px;
        padding: 0 16px;
        border-radius: 999px;
        color: #1f2937;
        text-decoration: none;
        font-size: 0.95rem;
        font-weight: 600;
        line-height: 1;
        white-space: nowrap;
        transition: transform 0.22s ease, background-color 0.22s ease, box-shadow 0.22s ease, color 0.22s ease;
    }

    .site-header__link:hover,
    .site-header__link:focus-visible {
        color: #991b1b;
        background: rgba(185, 28, 28, 0.08);
        text-decoration: none;
        outline: none;
        transform: translateY(-1px);
    }

    .site-header__link--admin {
        background: rgba(15, 23, 42, 0.05);
        color: #0f172a;
    }

    .site-header__link--account {
        background: rgba(255, 255, 255, 0.7);
        box-shadow: inset 0 0 0 1px rgba(148, 163, 184, 0.18);
    }

    .site-header__link.is-active {
        background: linear-gradient(135deg, #991b1b 0%, #dc2626 100%);
        color: #ffffff;
        box-shadow: 0 14px 30px rgba(153, 27, 27, 0.26);
    }

    .site-header__toggle {
        display: none;
        width: auto;
        min-height: 42px;
        padding: 0 16px;
        margin-left: auto;
        border: 0;
        border-radius: 999px;
        background: #0f172a;
        color: #ffffff;
        font: inherit;
        font-size: 0.92rem;
        font-weight: 700;
        cursor: pointer;
    }

    .site-header__toggle:hover,
    .site-header__toggle:focus-visible {
        outline: none;
        filter: brightness(1.05);
    }

    .site-header--admin .site-header__inner {
        max-width: 1280px;
        border-color: rgba(96, 165, 250, 0.16);
        background:
            linear-gradient(135deg, rgba(11, 18, 32, 0.98) 0%, rgba(15, 76, 129, 0.96) 48%, rgba(198, 40, 63, 0.92) 100%);
        box-shadow: 0 24px 56px rgba(15, 23, 42, 0.20);
    }

    .site-header--admin .site-header__brand-mark,
    .site-header--admin .site-header__brand-text,
    .site-header--admin .site-header__badge {
        color: #ffffff;
    }

    .site-header--admin .site-header__badge,
    .site-header--admin .site-header__badge--admin {
        background: rgba(255, 255, 255, 0.12);
    }

    .site-header--admin .site-header__link {
        color: rgba(255, 255, 255, 0.92);
    }

    .site-header--admin .site-header__link--admin,
    .site-header--admin .site-header__link--account {
        background: rgba(255, 255, 255, 0.08);
        color: #ffffff;
        box-shadow: inset 0 0 0 1px rgba(255, 255, 255, 0.08);
    }

    .site-header--admin .site-header__link:hover,
    .site-header--admin .site-header__link:focus-visible {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.14);
    }

    .site-header--admin .site-header__link.is-active {
        background: linear-gradient(135deg, #2563eb 0%, #c6283f 100%);
        color: #ffffff;
        box-shadow: 0 16px 32px rgba(15, 23, 42, 0.20);
    }

    .site-header--admin .site-header__toggle {
        background: #ffffff;
        color: #0f172a;
    }

    @media (max-width: 1380px) {
        .site-header__badge {
            display: none;
        }
    }

    @media (max-width: 1280px) {
        .site-header {
            padding: 14px 14px 0;
        }

        .site-header__inner {
            flex-wrap: wrap;
            padding: 14px;
        }

        .site-header__toggle {
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .site-header__menu {
            display: none;
            width: 100%;
            flex-direction: column;
            align-items: stretch;
            justify-content: flex-start;
            gap: 8px;
            padding-top: 8px;
        }

        .site-header__menu.is-open {
            display: flex;
        }

        .site-header__link {
            width: 100%;
            justify-content: center;
        }
    }

    @media (max-width: 640px) {
        .site-header__brand-mark {
            font-size: 0.68rem;
            letter-spacing: 0.14em;
        }

        .site-header__brand-text {
            font-size: 0.98rem;
            white-space: normal;
        }
    }
</style>
<header class="<?php echo htmlspecialchars(implode(' ', $headerClasses)); ?>" data-site-header>
    <div class="site-header__inner">
        <a class="site-header__brand" href="<?php echo htmlspecialchars($brandHref); ?>">
            <span class="site-header__brand-mark">Project Blood Bank</span>
            <span class="site-header__brand-text">Blood Bank Management System</span>
        </a>

        <?php if ($headerBadge !== ''): ?>
            <span class="site-header__badge<?php echo $isAdmin ? ' site-header__badge--admin' : ''; ?>">
                <?php echo htmlspecialchars($headerBadge); ?>
            </span>
        <?php endif; ?>

        <button
            class="site-header__toggle"
            type="button"
            data-site-header-toggle
            aria-expanded="false"
            aria-controls="site-header-menu"
        >
            Menu
        </button>

        <nav class="site-header__menu" id="site-header-menu" data-site-header-menu aria-label="Primary">
            <?php foreach ($navigationLinks as $link): ?>
                <?php
                $isActive = shared_navigation_is_active($link['pages'], $currentPage);
                $classes = ['site-header__link'];

                if (($link['kind'] ?? '') === 'admin') {
                    $classes[] = 'site-header__link--admin';
                } elseif (($link['kind'] ?? '') === 'account') {
                    $classes[] = 'site-header__link--account';
                }

                if ($isActive) {
                    $classes[] = 'is-active';
                }
                ?>
                <a
                    class="<?php echo htmlspecialchars(implode(' ', $classes)); ?>"
                    href="<?php echo htmlspecialchars($link['href']); ?>"
                    <?php echo $isActive ? 'aria-current="page"' : ''; ?>
                >
                    <?php echo htmlspecialchars($link['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var toggle = document.querySelector('[data-site-header-toggle]');
    var menu = document.querySelector('[data-site-header-menu]');

    if (!toggle || !menu) {
        return;
    }

    function closeMenu() {
        menu.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
    }

    toggle.addEventListener('click', function () {
        var isOpen = menu.classList.toggle('is-open');
        toggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
    });

    document.addEventListener('click', function (event) {
        if (window.innerWidth > 1280) {
            return;
        }

        if (menu.contains(event.target) || toggle.contains(event.target)) {
            return;
        }

        closeMenu();
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 1280) {
            closeMenu();
        }
    });
});
</script>
