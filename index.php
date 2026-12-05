
<?php
// Publiskā sākumlapa.
// Pieslēgšanās: login.php
// Pārvaldība: administracija.php

require __DIR__ . '/db.php';
mysqli_set_charset($conn, 'utf8mb4');

// Droša HTML attēlošana
function h($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Rezerves teksti, ja kāds ieraksts vēl nav datubāzē
$content = [
    'site_name' => 'Vasaras nometnes',
    'hero_title' => 'Piedzīvojumi sākas vasarā.',
    'hero_intro' => 'Šeit būs informācija par mūsu nometnēm, aktivitātēm un pieteikšanās iespējām.',
    'about_intro' => 'Kas organizē nometnes, kādas ir mūsu vērtības un pieredze?',
    'about_text' => 'Šeit vēlāk būs organizatora apraksts un cita informācija.',
    'contact_intro' => 'Vieta saziņas informācijai un vēlāk drošai kontaktu formai.',
    'contact_text' => 'E-pasts, tālrunis un kontaktforma — pievienosim vēlāk.',
    'faq_1_q' => 'Kā varēs pieteikties nometnei?',
    'faq_1_a' => 'Pieteikšanās sistēmu pievienosim nākamajos izstrādes posmos.',
    'faq_2_q' => 'Kur atradīšu nometņu datumus un cenas?',
    'faq_2_a' => 'Šī informācija parādīsies nometņu kartītēs.'
];

// Nolasa mājaslapas tekstus
$result = mysqli_query(
    $conn,
    'SELECT content_key, content_value FROM mm_site_content'
);

while ($row = mysqli_fetch_assoc($result)) {
    $content[$row['content_key']] = $row['content_value'];
}

// Nolasa tikai publicētās nometnes
$camps = [];

$result = mysqli_query(
    $conn,
    'SELECT * FROM mm_camps
     WHERE is_published = 1
     ORDER BY start_date ASC, id DESC'
);

while ($row = mysqli_fetch_assoc($result)) {
    $camps[] = $row;
}

// Vietas aizņem gan jauni, gan apstiprināti pieteikumi.
// Ja nav uzstādīta pieteikumu tabula, pieteikšanās nav pieejama.
$applicationsReady = false;
$occupiedByCamp = [];
try {
    $result = mysqli_query($conn,
        "SELECT camp_id,COUNT(*) AS occupied FROM mm_applications
         WHERE status IN ('jauns','apstiprinats') GROUP BY camp_id");
    while ($row = mysqli_fetch_assoc($result)) {
        $occupiedByCamp[(int)$row['camp_id']] = (int)$row['occupied'];
    }
    $applicationsReady = true;
} catch (mysqli_sql_exception $ex) {
    error_log('Pieteikumu skaita nolasīšana neizdevās.');
}

// Publiskie attēli: nelasa pašus BLOB datus, tikai to metadatus.
$gallery = [];
$campCovers = [];
$campPhotos = [];
try {
    $result = mysqli_query($conn, 'SELECT g.id, g.camp_id, g.alt_text, g.width, g.height
        FROM mm_gallery_images g LEFT JOIN mm_camps c ON c.id = g.camp_id
        WHERE g.is_published = 1 AND (g.camp_id IS NULL OR c.is_published = 1)
        ORDER BY g.id DESC LIMIT 60');
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $gallery[] = $row;
            if ($row['camp_id'] !== null) {
                $campId = (int)$row['camp_id'];
                if (!isset($campCovers[$campId])) {
                    $campCovers[$campId] = $row;
                }
                // Līdz trim publicētiem attēliem katras nometnes dialogam.
                if (count($campPhotos[$campId] ?? []) < 3) {
                    $campPhotos[$campId][] = $row;
                }
            }
        }
    }
} catch (mysqli_sql_exception $e) {
    // Sākumlapa darbojas arī pirms galerijas migrācijas.
    error_log('Galerijas metadatu nolasīšana neizdevās.');
}
?>

<!DOCTYPE html>
<html lang="lv">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="Informācija par vasaras nometnēm un pieteikšanos.">
<title><?= h($content['site_name']) ?> | Sākums</title>

<style>
:root {
    --background:#fffaf6;
    --surface:#ffffff;
    --text:#22232a;
    --muted:#626773;
    --border:#e8e2dd;
    --accent:#d83b24;
    --accent-light:#ff8a3c;
    --radius:16px;
}

* { box-sizing:border-box; }
html { scroll-behavior:smooth; }

body {
    margin:0;
    font-family:system-ui,"Segoe UI",Arial,sans-serif;
    background:var(--background);
    color:var(--text);
    line-height:1.6;
}

a { color:inherit; text-decoration:none; }
button,input,textarea { font:inherit; }

.container {
    width:min(1120px,calc(100% - 40px));
    margin:0 auto;
}

section {
    scroll-margin-top:120px;
    padding:60px 0;
}

h1,h2,h3,p { margin-top:0; }

h2 {
    font-size:clamp(1.6rem,3vw,2.2rem);
    margin-bottom:8px;
}

.section-intro {
    color:var(--muted);
    margin-bottom:26px;
}

/* Galvene un navigācija */
.header {
    position:sticky;
    top:0;
    z-index:10;
    background:rgba(255,255,255,.96);
    border-bottom:1px solid var(--border);
    box-shadow:0 4px 20px rgba(50,30,20,.04);
}

.header-inner {
    min-height:76px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:22px;
}

.brand {
    font-size:1.15rem;
    font-weight:800;
    white-space:nowrap;
}

.brand-icon {
    color:var(--accent);
    margin-right:6px;
}

.nav {
    display:flex;
    align-items:center;
    gap:18px;
}

.nav a {
    font-size:.9rem;
    font-weight:600;
    color:#3e424a;
    white-space:nowrap;
}

.nav a:hover,
.nav a:focus-visible {
    color:var(--accent);
}

.login-link {
    padding:10px 16px;
    border:1px solid var(--border);
    border-radius:10px;
    font-size:.9rem;
    font-weight:700;
    white-space:nowrap;
}

.login-link:hover {
    border-color:var(--accent);
    color:var(--accent);
}

/* Sākuma sadaļa */
.hero {
    padding:88px 0;
    background:linear-gradient(
        120deg,
        #fff1e6 0%,
        #fffaf6 65%,
        #ffe1d5 100%
    );
    border-bottom:1px solid var(--border);
}

.hero-grid {
    display:grid;
    grid-template-columns:1.2fr .8fr;
    gap:46px;
    align-items:center;
}

.eyebrow {
    font-size:.83rem;
    font-weight:800;
    text-transform:uppercase;
    letter-spacing:.12em;
    color:var(--accent);
}

h1 {
    font-size:clamp(2.25rem,5vw,4.1rem);
    line-height:1.12;
    letter-spacing:-.04em;
    margin-bottom:20px;
}

.hero p {
    color:var(--muted);
    font-size:1.07rem;
    max-width:560px;
}

.actions {
    display:flex;
    flex-wrap:wrap;
    gap:12px;
    margin-top:27px;
}

.btn {
    display:inline-block;
    border-radius:11px;
    padding:13px 20px;
    font-weight:750;
    transition:transform .15s,box-shadow .15s;
}

.btn:hover {
    transform:translateY(-2px);
}

.btn-primary {
    color:white;
    background:linear-gradient(
        110deg,
        var(--accent),
        var(--accent-light)
    );
    box-shadow:0 8px 24px rgba(216,59,36,.18);
}

.btn-secondary {
    background:white;
    border:1px solid var(--border);
}

.hero-placeholder {
    min-height:280px;
    border:2px dashed #e9ad91;
    border-radius:24px;
    background:rgba(255,255,255,.57);
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    text-align:center;
    padding:32px;
    color:var(--muted);
}

.hero-placeholder .symbol {
    font-size:4rem;
    margin-bottom:12px;
}

/* Nometņu kartītes */
.grid-3 {
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:20px;
}

.card {
    background:var(--surface);
    border:1px solid var(--border);
    border-radius:var(--radius);
    overflow:hidden;
    box-shadow:0 8px 24px rgba(45,30,25,.035);
}

.camp-image {
    display:block;
    width:100%;
    height:165px;
    object-fit:cover;
}
.gallery-photo {
    display:block;
    width:100%;
    height:auto;
    border:1px solid var(--border);
    border-radius:var(--radius);
    background:#fff;
}

/* Neliela galerija: 1–3 fotogrāfijas mierīgi stāv blakus. */
.gallery-still {
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    justify-content:center;
    gap:20px;
}
.gallery-still .gallery-photo {
    flex:none;
    width:min(340px,100%);
    height:auto;
    aspect-ratio:1;
    object-fit:cover;
}

/* 4+ publicēti attēli: lēna bezgalīga foto lente.
   Atkārtotā grupa ir identiska pirmajai un paslēpta ekrāna lasītājiem.
   Katrai grupai ir vienāds platums, ieskaitot pēdējo atstarpi:
   nobīde par -50% tādēļ neveido redzamu pārtraukumu. */
.gallery-belt-controls {
    display:flex;
    justify-content:flex-end;
    margin-bottom:12px;
}
.gallery-motion-toggle {
    border:1px solid #e6c6b5;
    border-radius:100px;
    background:#fff;
    color:#8d3c25;
    padding:8px 15px;
    font:inherit;
    font-size:.87rem;
    font-weight:750;
    cursor:pointer;
}
.gallery-motion-toggle:hover { background:#fff1e8; }
.gallery-motion-toggle:focus-visible,
.gallery-belt-window:focus-visible {
    outline:3px solid var(--accent);
    outline-offset:3px;
}
.gallery-motion-toggle[hidden] { display:none; }
.gallery-belt-window {
    overflow-x:auto;
    overflow-y:hidden;
    scrollbar-width:thin;
    border-radius:var(--radius);
}
.gallery-belt-track {
    display:flex;
    width:max-content;
}
.gallery-belt-group {
    display:flex;
    flex:none;
    gap:18px;
    padding-right:18px;
}
.gallery-belt-photo {
    display:block;
    flex:none;
    width:285px;
    height:285px;
    object-fit:cover;
    border:1px solid var(--border);
    border-radius:var(--radius);
    background:#fff;
}
.gallery-belt:not(.is-moving) .gallery-belt-group[aria-hidden="true"] {
    display:none;
}
.gallery-belt.is-moving .gallery-belt-window { overflow:hidden; }
.gallery-belt.is-moving .gallery-belt-track {
    animation:gallery-drift-right var(--gallery-duration, 42s) linear infinite;
    will-change:transform;
}
/* Pozitīva X kustība: lente slīd no kreisās uz labo pusi. */
@keyframes gallery-drift-right {
    from { transform:translateX(-50%); }
    to { transform:translateX(0); }
}
.gallery-belt.is-paused .gallery-belt-track,
.gallery-belt-window:hover .gallery-belt-track,
.gallery-belt-window:focus-within .gallery-belt-track {
    animation-play-state:paused;
}
@media (max-width:600px) {
    .gallery-belt-group { gap:14px; padding-right:14px; }
    .gallery-belt-photo { width:230px; height:230px; }
}
@media (prefers-reduced-motion:reduce) {
    .gallery-belt.is-moving .gallery-belt-track {
        animation:none;
        will-change:auto;
    }
    .gallery-belt.is-moving .gallery-belt-window { overflow-x:auto; }
}

.camp-card {
    position:relative;
    cursor:pointer;
    transition:transform .18s ease,box-shadow .18s ease;
}
.camp-card:hover { transform:translateY(-3px); box-shadow:0 15px 35px rgba(45,30,25,.12); }
.camp-card:focus-within { outline:3px solid var(--accent); outline-offset:3px; }
.camp-preview { display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:3; overflow:hidden; }
.camp-open {
    display:inline-flex; gap:8px; align-items:center;
    border:0; padding:0; margin-top:14px; background:transparent;
    font:inherit; font-weight:750; color:var(--accent); cursor:pointer;
}
.camp-open::after { content:""; position:absolute; inset:0; }
.camp-open:focus-visible { outline:none; }

/* Same-page camp details, with native keyboard and focus handling */
.camp-dialog {
    width:min(980px,calc(100% - 28px)); max-width:980px; max-height:90vh;
    padding:0; margin:auto; border:0; border-radius:22px;
    background:#fff; color:var(--text); box-shadow:0 25px 80px rgba(15,20,30,.28);
    overflow:auto;
}
.camp-dialog::backdrop { background:rgba(18,20,29,.72); }
.camp-dialog-layout { display:grid; grid-template-columns:minmax(0,1.1fr) minmax(0,.9fr); }
.camp-dialog-main { position:relative; min-width:0; padding:clamp(23px,4vw,40px); }
.camp-dialog-main h2 { padding-right:32px; margin:10px 0 20px; line-height:1.2; }
.camp-dialog-main h3 { font-size:1.08rem; margin:24px 0 9px; }
.camp-dialog-main .eyebrow { padding-right:40px; }
.camp-dialog-close {
    position:absolute; top:18px; right:20px;
    width:38px; height:38px; border:1px solid var(--border); border-radius:50%;
    background:#fff; font-size:1.6rem; line-height:1; cursor:pointer;
}
.camp-dialog-close:hover { background:#fff1e7; }
.camp-dialog button:focus-visible { outline:3px solid var(--accent); outline-offset:3px; }
.camp-modal-facts { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px; }
.camp-modal-fact {
    padding:12px; border:1px solid var(--border); border-radius:11px;
    background:#fffaf6; overflow-wrap:anywhere;
}
.camp-modal-fact strong { display:block; margin-bottom:3px; font-size:.78rem; color:var(--muted); }
.camp-modal-fact span { font-weight:750; }
.camp-modal-description { overflow-wrap:anywhere; }
.camp-modal-register { display:flex; flex-wrap:wrap; align-items:center; gap:12px; padding-top:10px; }
.camp-modal-register button {
    border:0; border-radius:11px; padding:12px 20px;
    font:inherit; font-weight:750; background:#c8c1bd; color:#454047;
    cursor:not-allowed;
}
.camp-modal-register .camp-apply-link {
    border-radius:11px;
    padding:12px 20px;
    background:linear-gradient(110deg,var(--accent),var(--accent-light));
    color:#fff;
    font-weight:750;
    text-decoration:none;
}
.camp-modal-register .camp-apply-link:hover { filter:brightness(1.05); }
.camp-modal-register .camp-apply-link:focus-visible {
    outline:3px solid var(--accent); outline-offset:3px;
}
.camp-modal-register small { color:var(--muted); }
.camp-dialog-media {
    display:grid; grid-template-columns:repeat(2,minmax(0,1fr));
    align-content:center; gap:12px; min-width:0; padding:clamp(16px,3vw,25px);
    background:linear-gradient(135deg,#fff0e6,#ffe2d5);
}
.camp-dialog-media img {
    display:block; width:100%; height:150px; object-fit:cover;
    border-radius:12px; background:#fff;
}
.camp-dialog-media img:first-child { grid-column:1 / -1; height:250px; }
.camp-dialog-media-empty {
    grid-column:1 / -1; padding:38px 16px; border:2px dashed #e9ad91;
    border-radius:14px; text-align:center; color:#854b33;
}
@media(max-width:730px) {
    .camp-dialog-layout { grid-template-columns:1fr; }
    .camp-dialog-media { order:-1; }
    .camp-dialog-media img { height:110px; }
    .camp-dialog-media img:first-child { height:175px; }
    .camp-modal-facts { gap:8px; }
}

.card-body { padding:22px; }
.card h3 { margin-bottom:8px; }

.card p {
    color:var(--muted);
    font-size:.94rem;
}

.image-placeholder {
    height:165px;
    display:grid;
    place-items:center;
    background:linear-gradient(135deg,#fff0e5,#ffe2d5);
    border-bottom:1px solid var(--border);
    color:#a75e40;
    font-size:.92rem;
}

.tag {
    display:inline-block;
    padding:5px 9px;
    border-radius:7px;
    background:#fff1e7;
    color:#93442a;
    font-size:.75rem;
    font-weight:700;
    margin:0 5px 7px 0;
}

/* Pārējās sadaļas */
.soft-section {
    background:#fff;
    border-top:1px solid var(--border);
    border-bottom:1px solid var(--border);
}

.plain-box {
    background:var(--background);
    padding:28px;
    border:1px dashed #d7c8bc;
    border-radius:var(--radius);
    color:var(--muted);
}

.gallery-placeholder {
    min-height:155px;
    display:grid;
    place-items:center;
    border:1px dashed #d7c8bc;
    border-radius:var(--radius);
    background:#fff3eb;
    color:#a75e40;
}

details {
    border:1px solid var(--border);
    border-radius:11px;
    padding:16px 18px;
    background:#fff;
    margin-bottom:10px;
}

summary {
    cursor:pointer;
    font-weight:700;
}

details p {
    color:var(--muted);
    margin:10px 0 0;
}

.footer {
    background:#22232a;
    color:#fff;
    padding:34px 0;
}

.footer-inner {
    display:flex;
    flex-wrap:wrap;
    align-items:center;
    justify-content:space-between;
    gap:12px;
}

.footer small { color:#c4c4cc; }
.footer a { color:#ffd0b6; text-decoration:underline; }
.footer .report-bug-link {
    display:inline-flex;align-items:center;gap:6px;
    padding:8px 12px;border:1px solid #ffc19c;border-radius:9px;
    color:#fff;background:#553329;text-decoration:none;font-weight:700;
}
.footer .report-bug-link:hover { background:#744331; }
.footer a:focus-visible,
.cookie-notice a:focus-visible,
.cookie-notice button:focus-visible {
    outline:2px solid #ff9955;
    outline-offset:3px;
}
.cookie-notice {
    position:fixed;
    bottom:16px;
    left:16px;
    right:16px;
    z-index:100;
    max-width:820px;
    margin:auto;
    padding:16px 20px;
    background:#22232a;
    color:#fff;
    border:1px solid #55515a;
    border-radius:14px;
    box-shadow:0 12px 35px rgba(0,0,0,.2);
    display:flex;
    align-items:center;
    gap:16px;
}
.cookie-notice[hidden] { display:none; }
.cookie-notice p { flex:1; margin:0; font-size:.9rem; }
.cookie-notice a { color:#ffd0b6; text-decoration:underline; }
.cookie-notice button {
    flex-shrink:0;
    border:0;
    border-radius:9px;
    background:#ff9955;
    color:#22232a;
    padding:10px 16px;
    font-weight:750;
    cursor:pointer;
}
@media(max-width:600px) {
    .cookie-notice { flex-direction:column; align-items:stretch; gap:10px; }
}

/* Mobilā versija */
@media(max-width:850px) {
    .header-inner {
        flex-wrap:wrap;
        padding:15px 0;
        gap:12px;
    }

    .nav {
        order:3;
        width:100%;
        overflow-x:auto;
        gap:18px;
        padding:5px 0;
    }

    .hero-grid { grid-template-columns:1fr; }
    .hero { padding:54px 0; }
    .hero-placeholder { min-height:190px; }
    .grid-3 { grid-template-columns:1fr; }
    section { padding:44px 0; }
}

@media(prefers-reduced-motion:reduce) {
    html { scroll-behavior:auto; }
    .btn { transition:none; }
}
</style>
</head>

<body>

<header class="header">
    <div class="container header-inner">

        <a class="brand" href="#sakums">
            <span class="brand-icon">☀</span>
            <?= h($content['site_name']) ?>
        </a>

        <nav class="nav" aria-label="Galvenā navigācija">
            <a href="#nometnes">Nometnes</a>
            <a href="#par-mums">Par mums</a>
            <a href="#galerija">Galerija</a>
            <a href="#atsauksmes">Atsauksmes</a>
            <a href="#faq">FAQ</a>
            <a href="#kontakti">Kontakti</a>
        </nav>

        <a class="login-link" href="login.php">
            Administrācija
        </a>

    </div>
</header>

<main id="sakums">

    <!-- SĀKUMS -->
    <div class="hero">
        <div class="container hero-grid">

            <div>
                <div class="eyebrow">Laipni lūgti!</div>

                <h1><?= h($content['hero_title']) ?></h1>

                <p>
                    <?= nl2br(h($content['hero_intro'])) ?>
                </p>

                <div class="actions">
                    <a class="btn btn-primary" href="#nometnes">
                        Apskatīt nometnes
                    </a>

                    <a class="btn btn-secondary" href="#par-mums">
                        Uzzināt vairāk
                    </a>
                </div>
            </div>

            <div class="hero-placeholder">
                <div class="symbol">⛺</div>
                <strong>Vieta lielajam attēlam vai banerim</strong>
                <span>Vēlāk pievienosim nometnes foto.</span>
            </div>

        </div>
    </div>

    <!-- NOMETNES -->
    <section id="nometnes">
        <div class="container">

            <h2>Pieejamās nometnes</h2>
            <p class="section-intro">
                Izpēti nometņu piedāvājumu un izvēlies piemērotāko!
            </p>

            <?php if (!$camps): ?>

                <div class="plain-box">
                    Pašlaik nav publicētu nometņu.
                    Ieskaties vēlāk!
                </div>

            <?php else: ?>

                <div class="grid-3">

                    <?php foreach ($camps as $camp): ?>

                        <article class="card camp-card">

                            <?php if (isset($campCovers[$camp['id']])): $cover = $campCovers[$camp['id']]; ?>
                                <img class="camp-image" src="attels.php?id=<?= (int)$cover['id'] ?>"
                                     alt="<?= h($cover['alt_text']) ?>" width="<?= (int)$cover['width'] ?>"
                                     height="<?= (int)$cover['height'] ?>" loading="lazy">
                            <?php else: ?>
                                <div class="image-placeholder">Nometnes attēls būs vēlāk</div>
                            <?php endif; ?>

                            <div class="card-body">

                                <h3><?= h($camp['title']) ?></h3>

                                <p class="camp-preview">
                                    <?= nl2br(h($camp['description'])) ?>
                                </p>

                                <span class="tag">
                                    <?= (int)$camp['age_min'] ?>–<?= (int)$camp['age_max'] ?> gadi
                                </span>

                                <span class="tag">
                                    <?= h(date('d.m.Y', strtotime($camp['start_date']))) ?>
                                    –
                                    <?= h(date('d.m.Y', strtotime($camp['end_date']))) ?>
                                </span>

                                <span class="tag">
                                    <?= h(number_format((float)$camp['price'], 2, ',', ' ')) ?> €
                                </span>

                                <span class="tag">
                                    <?php if ($applicationsReady): ?>
                                        <?= max(0,(int)$camp['capacity'] - ($occupiedByCamp[(int)$camp['id']] ?? 0)) ?> brīvas vietas
                                    <?php else: ?>
                                        <?= (int)$camp['capacity'] ?> kopējās vietas
                                    <?php endif; ?>
                                </span>

                                <button class="camp-open" type="button"
                                        aria-haspopup="dialog" aria-controls="camp-dialog-<?= (int)$camp['id'] ?>">
                                    Skatīt nometni <span aria-hidden="true">→</span>
                                </button>

                            </div>
                        </article>

                    <?php endforeach; ?>

                </div>

                <?php foreach ($camps as $camp): ?>
                    <?php
                        $photos = $campPhotos[(int)$camp['id']] ?? [];
                        $freePlaces = max(0,(int)$camp['capacity'] - ($occupiedByCamp[(int)$camp['id']] ?? 0));
                        $canApply = $applicationsReady && $freePlaces > 0 && $camp['start_date'] >= date('Y-m-d');
                    ?>
                    <dialog class="camp-dialog" id="camp-dialog-<?= (int)$camp['id'] ?>"
                            aria-labelledby="camp-dialog-title-<?= (int)$camp['id'] ?>">
                        <div class="camp-dialog-layout">
                            <div class="camp-dialog-main">
                                <button class="camp-dialog-close" type="button"
                                        aria-label="Aizvērt nometnes informāciju">×</button>
                                <div class="eyebrow">Vasaras nometne</div>
                                <h2 id="camp-dialog-title-<?= (int)$camp['id'] ?>"><?= h($camp['title']) ?></h2>
                                <div class="camp-modal-facts">
                                    <div class="camp-modal-fact">
                                        <strong>Datumi</strong>
                                        <span><?= h(date('d.m.Y', strtotime($camp['start_date']))) ?> –
                                            <?= h(date('d.m.Y', strtotime($camp['end_date']))) ?></span>
                                    </div>
                                    <div class="camp-modal-fact">
                                        <strong>Vecums</strong>
                                        <span><?= (int)$camp['age_min'] ?>–<?= (int)$camp['age_max'] ?> gadi</span>
                                    </div>
                                    <div class="camp-modal-fact">
                                        <strong>Cena</strong>
                                        <span><?= h(number_format((float)$camp['price'], 2, ',', ' ')) ?> €</span>
                                    </div>
                                    <div class="camp-modal-fact">
                                        <strong><?= $applicationsReady ? 'Brīvās vietas' : 'Kopējais vietu skaits' ?></strong>
                                        <span><?= $applicationsReady ? $freePlaces : (int)$camp['capacity'] ?></span>
                                    </div>
                                </div>
                                <h3>Par nometni</h3>
                                <p class="camp-modal-description"><?= nl2br(h($camp['description'])) ?></p>
                                <div class="camp-modal-register">
                                    <?php if ($canApply): ?>
                                        <a class="camp-apply-link" href="pieteikties.php?camp=<?= (int)$camp['id'] ?>">
                                            Pieteikties nometnei
                                        </a>
                                        <small>Nosūti pieteikumu administratora izskatīšanai.</small>
                                    <?php else: ?>
                                        <button type="button" disabled
                                                aria-describedby="camp-register-note-<?= (int)$camp['id'] ?>">
                                            Pieteikties nometnei
                                        </button>
                                        <small id="camp-register-note-<?= (int)$camp['id'] ?>">
                                            <?= !$applicationsReady ? 'Pieteikšanās sistēma vēl nav uzstādīta.' :
                                                ($freePlaces <= 0 ? 'Visas vietas ir aizņemtas.' : 'Pieteikšanās ir slēgta, jo nometne jau sākusies.') ?>
                                        </small>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <aside class="camp-dialog-media" aria-label="Nometnes fotoattēli">
                                <?php if (!$photos): ?>
                                    <div class="camp-dialog-media-empty">
                                        <strong>⛺ Attēli vēl nav pievienoti</strong>
                                        <p>Šīs nometnes fotoattēli šeit parādīsies vēlāk.</p>
                                    </div>
                                <?php else: ?>
                                    <?php foreach ($photos as $photo): ?>
                                        <img src="attels.php?id=<?= (int)$photo['id'] ?>"
                                             alt="<?= h($photo['alt_text']) ?>"
                                             width="<?= (int)$photo['width'] ?>"
                                             height="<?= (int)$photo['height'] ?>" loading="lazy">
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </aside>
                        </div>
                    </dialog>
                <?php endforeach; ?>

            <?php endif; ?>

        </div>
    </section>

    <!-- PAR MUMS -->
    <section id="par-mums" class="soft-section">
        <div class="container">

            <h2>Par mums</h2>

            <p class="section-intro">
                <?= nl2br(h($content['about_intro'])) ?>
            </p>

            <div class="plain-box">
                <?= nl2br(h($content['about_text'])) ?>
            </div>

        </div>
    </section>

    <!-- GALERIJA -->
    <section id="galerija">
        <div class="container">

            <h2>Galerija</h2>
            <p class="section-intro">
                Foto no nometņu piedzīvojumiem.
            </p>

            <?php if (!$gallery): ?>
                <div class="plain-box">Galerijā vēl nav publicētu attēlu.</div>
            <?php elseif (count($gallery) < 4): ?>
                <div class="gallery-still" aria-label="Nometņu fotoattēli">
                    <?php foreach ($gallery as $image): ?>
                        <img class="gallery-photo" src="attels.php?id=<?= (int)$image['id'] ?>"
                             alt="<?= h($image['alt_text']) ?>" width="<?= (int)$image['width'] ?>"
                             height="<?= (int)$image['height'] ?>" loading="lazy">
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="gallery-belt" data-gallery-belt
                     style="--gallery-duration:<?= count($gallery) * 7 ?>s">
                    <div class="gallery-belt-controls">
                        <button class="gallery-motion-toggle" type="button"
                                aria-controls="gallery-belt-window" hidden>⏸ Pauzēt</button>
                    </div>
                    <div class="gallery-belt-window" id="gallery-belt-window"
                         tabindex="0" role="region"
                         aria-label="Nometņu fotoattēlu lente. Lai apturētu kustību, fokusē šo laukumu vai izmanto pogu Pauzēt.">
                        <div class="gallery-belt-track">
                            <div class="gallery-belt-group">
                                <?php foreach ($gallery as $image): ?>
                                    <img class="gallery-belt-photo" src="attels.php?id=<?= (int)$image['id'] ?>"
                                         alt="<?= h($image['alt_text']) ?>"
                                         width="<?= (int)$image['width'] ?>"
                                         height="<?= (int)$image['height'] ?>" loading="lazy">
                                <?php endforeach; ?>
                            </div>
                            <div class="gallery-belt-group" aria-hidden="true">
                                <?php foreach ($gallery as $image): ?>
                                    <img class="gallery-belt-photo" src="attels.php?id=<?= (int)$image['id'] ?>"
                                         alt="" width="<?= (int)$image['width'] ?>"
                                         height="<?= (int)$image['height'] ?>" loading="lazy">
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </section>

    <!-- ATSAUKSMES -->
    <section id="atsauksmes" class="soft-section">
        <div class="container">

            <h2>Atsauksmes</h2>

            <p class="section-intro">
                Vēlāk šeit būs apstiprinātās vecāku atsauksmes.
            </p>

            <div class="plain-box">
                Atsauksmju sadaļu pievienosim vēlāk.
            </div>

        </div>
    </section>

    <!-- FAQ -->
    <section id="faq">
        <div class="container">

            <h2>Biežāk uzdotie jautājumi</h2>

            <p class="section-intro">
                Atbildes uz biežāk uzdotajiem jautājumiem.
            </p>

            <details>
                <summary><?= h($content['faq_1_q']) ?></summary>
                <p><?= nl2br(h($content['faq_1_a'])) ?></p>
            </details>

            <details>
                <summary><?= h($content['faq_2_q']) ?></summary>
                <p><?= nl2br(h($content['faq_2_a'])) ?></p>
            </details>

        </div>
    </section>

    <!-- KONTAKTI -->
    <section id="kontakti" class="soft-section">
        <div class="container">

            <h2>Kontakti</h2>

            <p class="section-intro">
                <?= nl2br(h($content['contact_intro'])) ?>
            </p>

            <div class="plain-box">
                <?= nl2br(h($content['contact_text'])) ?>
            </div>

        </div>
    </section>

</main>

<footer class="footer">
    <div class="container footer-inner">

        <strong>
            ☀ <?= h($content['site_name']) ?>
        </strong>

        <small>
            <a href="privatums.php#privatuma-politika">Privātuma politika</a>
            ·
            <a href="privatums.php#sikdatnes">Sīkdatņu politika</a>
        </small>
        <a class="report-bug-link" href="zinot_kludu.php?page=index.php">🐛 Ziņot par kļūdu</a>

    </div>
</footer>

<aside id="cookie-notice" class="cookie-notice" aria-label="Informācija par sīkdatnēm" hidden>
    <p><strong>Par sīkdatnēm</strong><br>
        Administrācijas pieslēgšanās izmanto tehniski nepieciešamās sesijas
        sīkdatnes. Vietnes kodā nav ieviesta reklāmas vai analītikas izsekošana.
        <a href="privatums.php#sikdatnes">Uzzināt vairāk</a>
    </p>
    <button id="cookie-dismiss" type="button">Sapratu</button>
</aside>
<script>
(() => {
    const notice = document.getElementById('cookie-notice');
    const dismiss = document.getElementById('cookie-dismiss');
    // Šis ir tikai informatīvs paziņojums, nevis izsekošanas piekrišana.
    // Neuzmācieties atkārtoti 180 dienas pēc nospiešanas “Sapratu”.
    const key = 'mm_cookie_notice_dismissed_until_v1';
    const durationMs = 180 * 24 * 60 * 60 * 1000;
    let dismissed = false;
    try {
        const until = Number(localStorage.getItem(key));
        dismissed = Number.isFinite(until) && until > Date.now();
    } catch (error) {
        // Ja pārlūks bloķē lokālo krātuvi, paziņojums joprojām darbojas.
    }
    notice.hidden = dismissed;
    dismiss.addEventListener('click', () => {
        notice.hidden = true;
        try {
            localStorage.setItem(key, String(Date.now() + durationMs));
        } catch (error) {
            // Atspējošana strādā šajā lapā arī bez localStorage.
        }
    });
})();

// Nometņu detaļas atveras šajā pašā lapā. Native <dialog> nodrošina Esc, fokusa atgriešanu.
document.querySelectorAll('.camp-open').forEach(button => {
    button.addEventListener('click', () => {
        const dialog = document.getElementById(button.getAttribute('aria-controls'));
        if (dialog && typeof dialog.showModal === 'function') dialog.showModal();
    });
});
document.querySelectorAll('.camp-dialog').forEach(dialog => {
    dialog.querySelector('.camp-dialog-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const rect = dialog.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right ||
            event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
    });
});

// Foto lente: kustība tikai pie 4+ attēliem un ja lietotājs nav
// izvēlējies samazinātu kustību. Bez JavaScript galerija ir ritināma.
(() => {
    const belt = document.querySelector('[data-gallery-belt]');
    if (!belt) return;
    const button = belt.querySelector('.gallery-motion-toggle');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    function refresh() {
        if (reducedMotion.matches) {
            belt.classList.remove('is-moving', 'is-paused');
            button.hidden = true;
            return;
        }
        belt.classList.add('is-moving');
        button.hidden = false;
        const paused = belt.classList.contains('is-paused');
        button.textContent = paused ? '▶ Turpināt' : '⏸ Pauzēt';
        button.setAttribute('aria-label', paused
            ? 'Atsākt galerijas kustību' : 'Apturēt galerijas kustību');
    }

    button.addEventListener('click', () => {
        belt.classList.toggle('is-paused');
        refresh();
    });
    if (typeof reducedMotion.addEventListener === 'function') {
        reducedMotion.addEventListener('change', refresh);
    } else if (typeof reducedMotion.addListener === 'function') {
        reducedMotion.addListener(refresh);
    }
    refresh();
})();
</script>
</body>
</html>