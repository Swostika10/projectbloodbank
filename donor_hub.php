<?php
session_start();
require_once __DIR__ . '/includes/app_path.php';
require_once __DIR__ . '/includes/blood_compatibility_helper.php';

$redCellBloodGroups = blood_compatibility_all_groups();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Donor Hub</title>
    <link rel="stylesheet" href="<?php echo htmlspecialchars(app_url('styles.css')); ?>">
    <style>
        .hub-body {
            background:
                radial-gradient(circle at top left, rgba(14, 116, 144, 0.14), transparent 28%),
                radial-gradient(circle at top right, rgba(207, 61, 60, 0.12), transparent 26%),
                linear-gradient(180deg, #f6fbfc 0%, #ffffff 220px, #f8fafc 100%);
        }

        .hub-page {
            max-width: 1220px;
            margin: 28px auto 48px;
            padding: 0 20px;
        }

        .hub-hero,
        .hub-layout {
            animation: hubRise 0.7s ease both;
        }

        .hub-layout {
            animation-delay: 0.1s;
        }

        @keyframes hubRise {
            from {
                opacity: 0;
                transform: translateY(18px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .hub-hero {
            position: relative;
            overflow: hidden;
            padding: 38px;
            border-radius: 34px;
            background:
                linear-gradient(135deg, #0f2f40 0%, #15556d 42%, #17748a 70%, #c84a4a 100%);
            color: #ffffff;
            box-shadow: 0 32px 70px rgba(17, 54, 72, 0.22);
        }

        .hub-hero::before {
            content: "";
            position: absolute;
            right: -80px;
            top: -80px;
            width: 260px;
            height: 260px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.08);
        }

        .hub-hero::after {
            content: "";
            position: absolute;
            left: -110px;
            bottom: -150px;
            width: 360px;
            height: 360px;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.08);
        }

        .hub-hero__inner {
            position: relative;
            z-index: 1;
            display: grid;
            grid-template-columns: minmax(0, 1.18fr) minmax(300px, 0.82fr);
            gap: 28px;
            align-items: end;
        }

        .hub-kicker {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 12px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.14);
            font-size: 0.84rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .hub-hero h1 {
            margin: 18px 0 14px;
            color: #ffffff;
            font-size: clamp(2.2rem, 4.3vw, 3.8rem);
            line-height: 1.02;
        }

        .hub-hero__lead {
            max-width: 700px;
            margin: 0;
            color: rgba(255, 255, 255, 0.9);
            font-size: 1.05rem;
            line-height: 1.75;
        }

        .hub-stats {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-top: 28px;
        }

        .hub-stat {
            padding: 18px 16px;
            border-radius: 22px;
            background: rgba(255, 255, 255, 0.12);
            backdrop-filter: blur(8px);
        }

        .hub-stat strong {
            display: block;
            margin-bottom: 6px;
            font-size: 1.8rem;
            line-height: 1;
        }

        .hub-stat span {
            display: block;
            color: rgba(255, 255, 255, 0.84);
            line-height: 1.45;
        }

        .hub-hero__panel {
            padding: 24px;
            border-radius: 28px;
            background: rgba(255, 255, 255, 0.14);
            backdrop-filter: blur(8px);
        }

        .hub-hero__panel h2 {
            margin: 0 0 14px;
            color: #ffffff;
            text-align: left;
            font-size: 1.24rem;
        }

        .hub-hero__checklist {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            gap: 12px;
        }

        .hub-hero__checklist li {
            position: relative;
            padding-left: 22px;
            color: rgba(255, 255, 255, 0.88);
            line-height: 1.58;
        }

        .hub-hero__checklist li::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0.62em;
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #ffd37f;
            transform: translateY(-50%);
        }

        .hub-layout {
            display: grid;
            grid-template-columns: 280px minmax(0, 1fr);
            gap: 24px;
            margin-top: 24px;
            align-items: start;
        }

        .hub-nav {
            position: sticky;
            top: 24px;
            padding: 22px;
            border-radius: 28px;
            background: #ffffff;
            border: 1px solid #dde8ec;
            box-shadow: 0 20px 46px rgba(17, 54, 72, 0.08);
        }

        .hub-nav h2 {
            margin: 0 0 14px;
            text-align: left;
            color: #173042;
            font-size: 1.08rem;
        }

        .hub-nav__list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: grid;
            gap: 8px;
        }

        .hub-nav__list a {
            display: block;
            padding: 10px 12px;
            border-radius: 12px;
            color: #365267;
            line-height: 1.45;
            transition: background-color 0.2s ease, color 0.2s ease, transform 0.2s ease;
        }

        .hub-nav__list a:hover,
        .hub-nav__list a:focus-visible {
            background: #edf6f8;
            color: #0f5068;
            transform: translateX(2px);
            outline: none;
        }

        .hub-content {
            display: grid;
            gap: 20px;
        }

        .hub-section {
            scroll-margin-top: 92px;
            padding: 28px;
            border-radius: 30px;
            background: #ffffff;
            border: 1px solid #e5edf0;
            box-shadow: 0 20px 46px rgba(17, 54, 72, 0.08);
        }

        .hub-section__eyebrow {
            margin: 0 0 6px;
            color: #0f6b84;
            font-size: 0.83rem;
            font-weight: 700;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .hub-section h2 {
            margin: 0;
            text-align: left;
            color: #173042;
            font-size: 1.9rem;
        }

        .hub-section__intro {
            margin: 10px 0 0;
            color: #5d6c79;
            line-height: 1.72;
        }

        .hub-flow {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
            margin-top: 22px;
        }

        .hub-step {
            padding: 20px;
            border-radius: 24px;
            background: linear-gradient(180deg, #f6fbfc 0%, #ffffff 100%);
            border: 1px solid #dbe9ee;
        }

        .hub-step__number {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 38px;
            height: 38px;
            margin-bottom: 14px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0f6b84 0%, #1792a7 100%);
            color: #ffffff;
            font-weight: 800;
        }

        .hub-step h3,
        .hub-card h3,
        .hub-type-card h3,
        .hub-benefit h3,
        .hub-concern h3,
        .hub-mini-card h3 {
            margin: 0 0 10px;
            text-align: left;
            color: #173042;
            font-size: 1.06rem;
        }

        .hub-step p,
        .hub-card p,
        .hub-type-card p,
        .hub-benefit p,
        .hub-concern p,
        .hub-mini-card p {
            margin: 0;
            color: #5d6c79;
            line-height: 1.68;
        }

        .hub-columns {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-top: 22px;
        }

        .hub-card {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #fffdfb 0%, #ffffff 100%);
            border: 1px solid #ece6e1;
        }

        .hub-card--accent {
            background: linear-gradient(180deg, #eef8fb 0%, #ffffff 100%);
            border-color: #d6e7ed;
        }

        .hub-list {
            list-style: none;
            margin: 14px 0 0;
            padding: 0;
            display: grid;
            gap: 10px;
        }

        .hub-list li {
            position: relative;
            padding-left: 22px;
            color: #344054;
            line-height: 1.6;
        }

        .hub-list li::before {
            content: "";
            position: absolute;
            left: 0;
            top: 0.62em;
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background: #c84a4a;
            transform: translateY(-50%);
        }

        .hub-grid-two {
            display: grid;
            grid-template-columns: minmax(0, 1.2fr) minmax(280px, 0.8fr);
            gap: 18px;
            margin-top: 22px;
        }

        .hub-types {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 16px;
        }

        .hub-type-card {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #fff9f7 0%, #ffffff 100%);
            border: 1px solid #f0dfda;
        }

        .hub-type-card__tag {
            display: inline-flex;
            align-items: center;
            min-height: 32px;
            margin-bottom: 12px;
            padding: 0 12px;
            border-radius: 999px;
            background: #fee2e2;
            color: #a32c2c;
            font-size: 0.82rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }

        .hub-compat {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #f5fbfd 0%, #ffffff 100%);
            border: 1px solid #d9e9ee;
        }

        .hub-compat h3 {
            margin: 0 0 14px;
            text-align: left;
            color: #173042;
        }

        .hub-compat__intro {
            margin: 0 0 14px;
            color: #5d6c79;
            line-height: 1.68;
        }

        .hub-table-wrap {
            overflow-x: auto;
        }

        .hub-compat table {
            min-width: 680px;
            margin: 0;
        }

        .hub-compat th {
            background: #17667c;
        }

        .hub-yes {
            color: #157347;
            font-weight: 800;
        }

        .hub-no {
            color: #b42318;
            font-weight: 800;
        }

        .hub-compat__legend {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 14px;
        }

        .hub-compat__legend span {
            display: inline-flex;
            align-items: center;
            min-height: 34px;
            padding: 0 12px;
            border-radius: 999px;
            background: #eef6f8;
            color: #365267;
            font-size: 0.9rem;
            line-height: 1.4;
        }

        .hub-mini-card {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #fff8ef 0%, #ffffff 100%);
            border: 1px solid #efe1c9;
        }

        .hub-benefits {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-top: 22px;
        }

        .hub-benefit {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #f7fbff 0%, #ffffff 100%);
            border: 1px solid #deebf5;
        }

        .hub-concerns {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-top: 22px;
        }

        .hub-concern {
            padding: 22px;
            border-radius: 24px;
            background: linear-gradient(180deg, #fffaf6 0%, #ffffff 100%);
            border: 1px solid #f1e6d8;
        }

        .hub-timeline {
            display: grid;
            gap: 14px;
            margin-top: 22px;
        }

        .hub-timeline__item {
            display: grid;
            grid-template-columns: 52px minmax(0, 1fr);
            gap: 16px;
            align-items: start;
            padding: 18px 20px;
            border-radius: 22px;
            background: linear-gradient(180deg, #f7fbfc 0%, #ffffff 100%);
            border: 1px solid #dfeaec;
        }

        .hub-timeline__icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 52px;
            height: 52px;
            border-radius: 18px;
            background: linear-gradient(135deg, #0f6b84 0%, #c84a4a 100%);
            color: #ffffff;
            font-size: 1.1rem;
            font-weight: 800;
        }

        @media (max-width: 1080px) {
            .hub-hero__inner,
            .hub-layout,
            .hub-grid-two {
                grid-template-columns: 1fr;
            }

            .hub-nav {
                position: static;
            }

            .hub-flow {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .hub-columns,
            .hub-benefits,
            .hub-concerns {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 720px) {
            .hub-page {
                margin: 20px auto 36px;
                padding: 0 14px;
            }

            .hub-hero,
            .hub-nav,
            .hub-section {
                padding: 24px 18px;
                border-radius: 24px;
            }

            .hub-stats,
            .hub-flow,
            .hub-columns,
            .hub-types,
            .hub-benefits,
            .hub-concerns {
                grid-template-columns: 1fr;
            }

            .hub-timeline__item {
                grid-template-columns: 1fr;
            }

            .hub-timeline__icon {
                width: 46px;
                height: 46px;
                border-radius: 14px;
            }
        }
    </style>
</head>
<body class="hub-body">

<?php include __DIR__ . '/includes/navigation.php'; ?>

<main class="hub-page">
    <section class="hub-hero">
        <div class="hub-hero__inner">
            <div>
                <span class="hub-kicker">Donor Hub</span>
                <h1>Everything donors need before, during, and after giving blood.</h1>
                <p class="hub-hero__lead">
                    This hub brings the full donor journey into one place: how the process works, how to prepare,
                    what staff check for, what happens to your blood, and why each donation matters.
                </p>

                <div class="hub-stats">
                    <div class="hub-stat">
                        <strong>8-10 min</strong>
                        <span>Typical whole blood collection time</span>
                    </div>
                    <div class="hub-stat">
                        <strong>Up to 3</strong>
                        <span>Patients that one donation may help</span>
                    </div>
                    <div class="hub-stat">
                        <strong>24 hrs</strong>
                        <span>Best window to take it easy after donation</span>
                    </div>
                </div>
            </div>

            <aside class="hub-hero__panel">
                <h2>Quick Read Before You Donate</h2>
                <ul class="hub-hero__checklist">
                    <li>Eat well, hydrate, and bring a valid contactable profile.</li>
                    <li>Speak up during donation if you feel uncomfortable or lightheaded.</li>
                    <li>Rest afterward and avoid heavy lifting for the remainder of the day.</li>
                </ul>
            </aside>
        </div>
    </section>

    <div class="hub-layout">
        <aside class="hub-nav">
            <h2>Jump To Section</h2>
            <ul class="hub-nav__list">
                <li><a href="#donation-process-overview">Donation Process Overview</a></li>
                <li><a href="#before-during-after">What to Do Before, During, and After</a></li>
                <li><a href="#health-assessment">Health Assessment</a></li>
                <li><a href="#types-of-blood-donation">Types of Blood Donation</a></li>
                <li><a href="#eligibility-requirements">Eligibility Requirements</a></li>
                <li><a href="#common-concerns">Common Concerns</a></li>
                <li><a href="#what-happens-to-donated-blood">What Happens to Donated Blood</a></li>
                <li><a href="#benefits-of-donating-blood">Benefits of Donating Blood</a></li>
            </ul>
        </aside>

        <div class="hub-content">
            <section class="hub-section" id="donation-process-overview">
                <p class="hub-section__eyebrow">Process</p>
                <h2>Donation Process Overview</h2>
                <p class="hub-section__intro">
                    From arrival to recovery, the full visit is usually around an hour. The blood draw itself is only one
                    part of the experience. You will check in, go through a short health review, complete the donation,
                    and spend a few minutes recovering before leaving.
                </p>

                <div class="hub-flow">
                    <article class="hub-step">
                        <span class="hub-step__number">1</span>
                        <h3>Check-In</h3>
                        <p>Staff confirm your details and guide you through the donation paperwork.</p>
                    </article>
                    <article class="hub-step">
                        <span class="hub-step__number">2</span>
                        <h3>Screening</h3>
                        <p>A quick health check helps make sure donation is safe for you and the recipient.</p>
                    </article>
                    <article class="hub-step">
                        <span class="hub-step__number">3</span>
                        <h3>Collection</h3>
                        <p>A sterile single-use needle is used. Whole blood donation usually takes about 8-10 minutes.</p>
                    </article>
                    <article class="hub-step">
                        <span class="hub-step__number">4</span>
                        <h3>Recovery</h3>
                        <p>You rest briefly, hydrate, and make sure you feel steady before heading out.</p>
                    </article>
                </div>
            </section>

            <section class="hub-section" id="before-during-after">
                <p class="hub-section__eyebrow">Preparation</p>
                <h2>What to Do Before, During, and After</h2>
                <p class="hub-section__intro">
                    A smoother donation starts with simple preparation and a calm recovery plan. These steps help donors
                    feel more comfortable and reduce the chance of dizziness or fatigue.
                </p>

                <div class="hub-columns">
                    <article class="hub-card hub-card--accent">
                        <h3>Before Donation</h3>
                        <ul class="hub-list">
                            <li>Drink extra water or other non-alcoholic fluids before your appointment.</li>
                            <li>Eat a healthy meal and avoid very fatty foods just beforehand.</li>
                            <li>Wear clothing with sleeves that can be rolled up easily.</li>
                            <li>Tell staff if one arm or vein has worked better for you in the past.</li>
                        </ul>
                    </article>

                    <article class="hub-card">
                        <h3>During Donation</h3>
                        <ul class="hub-list">
                            <li>Relax, listen to music, chat, or read to stay comfortable.</li>
                            <li>Speak up immediately if you feel faint, warm, or uncomfortable.</li>
                            <li>Applied muscle tension can help keep your blood pressure steady.</li>
                            <li>Tense large muscles for 5 seconds, then relax for 5 seconds and repeat.</li>
                        </ul>
                    </article>

                    <article class="hub-card">
                        <h3>After Donation</h3>
                        <ul class="hub-list">
                            <li>Rest for a few minutes and keep your bandage on for several hours.</li>
                            <li>Avoid heavy lifting and intense exercise for the rest of the day.</li>
                            <li>If the needle site bleeds, raise your arm and apply pressure.</li>
                            <li>Keep hydrating and continue eating iron-rich foods.</li>
                        </ul>
                    </article>
                </div>
            </section>

            <section class="hub-section" id="health-assessment">
                <p class="hub-section__eyebrow">Screening</p>
                <h2>Health Assessment</h2>
                <p class="hub-section__intro">
                    A short screening helps confirm that donation is safe for both you and the patient receiving the blood.
                    The goal is not to make donation difficult. It is to protect everybody involved.
                </p>

                <div class="hub-grid-two">
                    <article class="hub-card hub-card--accent">
                        <h3>What Staff Usually Review</h3>
                        <ul class="hub-list">
                            <li>Recent illnesses, fever, infections, or medical treatment</li>
                            <li>Current medications and ongoing health conditions</li>
                            <li>Travel history and recent procedures or vaccinations</li>
                            <li>Previous donation timing and how you felt afterward</li>
                        </ul>
                    </article>

                    <article class="hub-mini-card">
                        <h3>Best Rule of Thumb</h3>
                        <p>
                            If you feel unwell, overly tired, or unsure whether donation is appropriate that day, it is
                            better to postpone and return when you are fully ready.
                        </p>
                    </article>
                </div>
            </section>

            <section class="hub-section" id="types-of-blood-donation">
                <p class="hub-section__eyebrow">Donation Types</p>
                <h2>Types of Blood Donation</h2>
                <p class="hub-section__intro">
                    Different donation formats support different clinical needs. Whole blood is the most common, but some
                    centers may also collect specific components such as plasma, platelets, or double red cells.
                </p>

                <div class="hub-grid-two">
                    <div class="hub-types">
                        <article class="hub-type-card">
                            <span class="hub-type-card__tag">Whole Blood</span>
                            <h3>Standard Donation</h3>
                            <p>The most common option and often the best starting point for first-time donors.</p>
                        </article>
                        <article class="hub-type-card">
                            <span class="hub-type-card__tag">Power Red</span>
                            <h3>Double Red Cells</h3>
                            <p>A device collects two units of red cells and returns plasma and saline to you.</p>
                        </article>
                        <article class="hub-type-card">
                            <span class="hub-type-card__tag">Plasma</span>
                            <h3>Fluid Component</h3>
                            <p>Useful in trauma and other emergencies where plasma support is needed.</p>
                        </article>
                        <article class="hub-type-card">
                            <span class="hub-type-card__tag">Platelets</span>
                            <h3>Clotting Support</h3>
                            <p>Often used for patients undergoing cancer treatment or major procedures.</p>
                        </article>
                    </div>

                    <aside class="hub-mini-card">
                        <h3>Which One Should You Choose?</h3>
                        <p>
                            If you are new to donating, whole blood is usually the simplest starting point. Donation staff
                            can help determine whether another option is suitable based on your health and local needs.
                        </p>
                    </aside>
                </div>

                <div class="hub-compat">
                    <h3>Red Cell Compatibility Snapshot</h3>
                    <p class="hub-compat__intro">
                        Rows show the donor red cell type and columns show the recipient blood type. This snapshot now
                        follows the ABO and Rh compatibility rules directly.
                    </p>
                    <div class="hub-table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Donor \ Recipient</th>
                                    <?php foreach ($redCellBloodGroups as $recipientGroup): ?>
                                        <th><?php echo htmlspecialchars($recipientGroup); ?></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($redCellBloodGroups as $donorGroup): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($donorGroup); ?></strong></td>
                                        <?php foreach ($redCellBloodGroups as $recipientGroup): ?>
                                            <?php $isCompatible = blood_compatibility_is_red_cell_compatible($donorGroup, $recipientGroup); ?>
                                            <td class="<?php echo $isCompatible ? 'hub-yes' : 'hub-no'; ?>">
                                                <?php echo $isCompatible ? 'Yes' : 'No'; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <div class="hub-compat__legend">
                        <span>Rows = donor red cells</span>
                        <span>Columns = recipient blood type</span>
                        <span>Quick fact: O- donates to all, AB+ receives from all</span>
                    </div>
                </div>
            </section>

            <section class="hub-section" id="eligibility-requirements">
                <p class="hub-section__eyebrow">Eligibility</p>
                <h2>Eligibility Requirements</h2>
                <p class="hub-section__intro">
                    Donation eligibility varies by country and blood center, but the same core idea applies almost everywhere:
                    donors should be healthy enough for donation and far enough from any previous donation interval.
                </p>

                <div class="hub-columns">
                    <article class="hub-card">
                        <h3>Common Eligibility Factors</h3>
                        <ul class="hub-list">
                            <li>Age and body weight requirements</li>
                            <li>Current health and absence of active illness</li>
                            <li>Hemoglobin or iron-related screening</li>
                            <li>Enough time since the last donation</li>
                        </ul>
                    </article>

                    <article class="hub-card hub-card--accent">
                        <h3>When to Postpone</h3>
                        <ul class="hub-list">
                            <li>If you are recovering from sickness or fever</li>
                            <li>If you recently donated and the interval is too short</li>
                            <li>If staff advise a temporary pause based on screening</li>
                        </ul>
                    </article>

                    <article class="hub-mini-card">
                        <h3>Best Mindset</h3>
                        <p>
                            Being temporarily ineligible is normal. It does not mean you cannot donate later. It simply
                            means the safest choice today is to wait and come back when the timing is right.
                        </p>
                    </article>
                </div>
            </section>

            <section class="hub-section" id="common-concerns">
                <p class="hub-section__eyebrow">Concerns</p>
                <h2>Common Concerns</h2>
                <p class="hub-section__intro">
                    First-time donors often imagine the experience will be more painful or draining than it actually is.
                    Most concerns are manageable once you know what to expect.
                </p>

                <div class="hub-concerns">
                    <article class="hub-concern">
                        <h3>Will it hurt?</h3>
                        <p>The needle pinch is brief. After that, most donors describe the experience as more awkward than painful.</p>
                    </article>
                    <article class="hub-concern">
                        <h3>Will I feel weak?</h3>
                        <p>Most donors feel fine after rest, hydration, and a snack, especially if they prepared well beforehand.</p>
                    </article>
                    <article class="hub-concern">
                        <h3>Is too much blood taken?</h3>
                        <p>No. Donation volumes are carefully controlled, and your body quickly replaces the fluid component.</p>
                    </article>
                </div>
            </section>

            <section class="hub-section" id="what-happens-to-donated-blood">
                <p class="hub-section__eyebrow">Impact Flow</p>
                <h2>What Happens to Donated Blood</h2>
                <p class="hub-section__intro">
                    Donation does not end when the collection bag is filled. Each unit moves through a careful process so
                    it can be used safely and efficiently for patients who need it.
                </p>

                <div class="hub-timeline">
                    <article class="hub-timeline__item">
                        <div class="hub-timeline__icon">1</div>
                        <div>
                            <h3>Testing</h3>
                            <p>Samples are checked to help confirm safety before the blood is cleared for use.</p>
                        </div>
                    </article>
                    <article class="hub-timeline__item">
                        <div class="hub-timeline__icon">2</div>
                        <div>
                            <h3>Processing</h3>
                            <p>The donation is prepared and often separated into red cells, plasma, and platelets.</p>
                        </div>
                    </article>
                    <article class="hub-timeline__item">
                        <div class="hub-timeline__icon">3</div>
                        <div>
                            <h3>Storage and Distribution</h3>
                            <p>Components are stored under specific conditions and supplied where clinical demand exists.</p>
                        </div>
                    </article>
                    <article class="hub-timeline__item">
                        <div class="hub-timeline__icon">4</div>
                        <div>
                            <h3>Patient Care</h3>
                            <p>One donation can support multiple patients depending on how the blood is processed and used.</p>
                        </div>
                    </article>
                </div>
            </section>

            <section class="hub-section" id="benefits-of-donating-blood">
                <p class="hub-section__eyebrow">Why It Matters</p>
                <h2>Benefits of Donating Blood</h2>
                <p class="hub-section__intro">
                    Blood donation is one of the most practical ways for ordinary people to help strangers during surgeries,
                    emergencies, childbirth complications, cancer treatment, and many other situations.
                </p>

                <div class="hub-benefits">
                    <article class="hub-benefit">
                        <h3>Immediate Community Impact</h3>
                        <p>Your donation helps hospitals respond to urgent and routine patient needs alike.</p>
                    </article>
                    <article class="hub-benefit">
                        <h3>Support During Emergencies</h3>
                        <p>Reliable donor networks make a major difference when shortages or sudden demand appear.</p>
                    </article>
                    <article class="hub-benefit">
                        <h3>A Simple Way to Contribute</h3>
                        <p>Donating gives people a clear, direct way to help others without needing special training.</p>
                    </article>
                </div>
            </section>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

</body>
</html>
