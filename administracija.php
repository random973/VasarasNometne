<?php
session_start();

if (empty($_SESSION['lietotajs'])) {
    header('Location: login.php');
    exit;
}

// Esošais pieslēgšanās lietotājs
$user = $_SESSION['lietotajs'];

require __DIR__ . '/db.php';
mysqli_set_charset($conn, 'utf8mb4');

// Droša teksta attēlošana HTML
function h($value): string {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

function textLength(string $value): int {
    return function_exists('mb_strlen')
        ? mb_strlen($value, 'UTF-8')
        : (int)preg_match_all('/./us', $value);
}

function validDate(string $date): bool {
    if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date)) {
        return false;
    }

    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    return $d !== false && $d->format('Y-m-d') === $date;
}

// CSRF aizsardzība
if (empty($_SESSION['mm_admin_csrf'])) {
    $_SESSION['mm_admin_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['mm_admin_csrf'];

// Rediģējamie mājaslapas lauki
$fields = [
    'site_name' => ['Mājaslapas nosaukums', 'text', 100],
    'hero_title' => ['Sākumlapas virsraksts', 'text', 150],
    'hero_intro' => ['Sākumlapas apraksts', 'textarea', 900],
    'about_intro' => ['Par mums — ievads', 'textarea', 500],
    'about_text' => ['Par mums — galvenais teksts', 'textarea', 3000],
    'contact_intro' => ['Kontaktu sadaļas ievads', 'textarea', 500],
    'contact_text' => ['Kontaktu informācija', 'textarea', 1500],
    'faq_1_q' => ['FAQ — 1. jautājums', 'text', 250],
    'faq_1_a' => ['FAQ — 1. atbilde', 'textarea', 1500],
    'faq_2_q' => ['FAQ — 2. jautājums', 'text', 250],
    'faq_2_a' => ['FAQ — 2. atbilde', 'textarea', 1500]
];

$errors = [];
$draftContent = null;
$draftCamp = null;
$today = date('Y-m-d');
$maxDate = (date('Y') + 15) . '-12-31';

// POST pieprasījumu apstrāde
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('Nederīgs drošības tokens. Pārlādē lapu.');
    }

    $action = $_POST['action'] ?? '';

    // Saglabā mājaslapas saturu
    if ($action === 'save_content') {

        $draftContent = [];

        foreach ($fields as $key => [$label, $type, $maxLength]) {
            $value = trim((string)($_POST[$key] ?? ''));
            $draftContent[$key] = $value;

            if ($value === '') {
                $errors[] = "Lauks “$label” nedrīkst būt tukšs.";
            } elseif (textLength($value) > $maxLength) {
                $errors[] = "Lauks “$label” ir pārāk garš.";
            }
        }

        if (!$errors) {
            $stmt = mysqli_prepare(
                $conn,
                'INSERT INTO mm_site_content
                 (content_key, content_value)
                 VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE
                 content_value = VALUES(content_value)'
            );

            foreach ($draftContent as $key => $value) {
                mysqli_stmt_bind_param($stmt, 'ss', $key, $value);
                mysqli_stmt_execute($stmt);
            }

            mysqli_stmt_close($stmt);

            header('Location: administracija.php?msg=content#saturs');
            exit;
        }
    }

    // Izveido vai rediģē nometni
    if ($action === 'save_camp') {

        $campId = filter_var(
            $_POST['camp_id'] ?? '0',
            FILTER_VALIDATE_INT
        );
        $campId = ($campId && $campId > 0) ? $campId : 0;

        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));

        $ageMin = filter_var(
            $_POST['age_min'] ?? '',
            FILTER_VALIDATE_INT
        );
        $ageMax = filter_var(
            $_POST['age_max'] ?? '',
            FILTER_VALIDATE_INT
        );
        
        $startDate = is_string($_POST['start_date'] ?? null) ? $_POST['start_date'] : '';
        $endDate = is_string($_POST['end_date'] ?? null) ? $_POST['end_date'] : '';

        $price = str_replace(
            ',',
            '.',
            trim((string)($_POST['price'] ?? ''))
        );

        $capacity = filter_var(
            $_POST['capacity'] ?? '',
            FILTER_VALIDATE_INT
        );
        $published = isset($_POST['is_published']) ? 1 : 0;

        $draftCamp = [
            'id' => $campId,
            'title' => $title,
            'description' => $description,
            'age_min' => $ageMin,
            'age_max' => $ageMax,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'price' => $price,
            'capacity' => $capacity,
            'is_published' => $published
        ];

        // Datu pārbaude
        if ($title === '' || textLength($title) > 150) {
            $errors[] = 'Ievadi nometnes nosaukumu (līdz 150 rakstzīmēm).';
        }

        if ($description === '' || textLength($description) > 3000) {
            $errors[] = 'Ievadi nometnes aprakstu (līdz 3000 rakstzīmēm).';
        }

        if (
            $ageMin === false ||
            $ageMax === false ||
            $ageMin < 1 ||
            $ageMax > 120 ||
            $ageMin > $ageMax
        ) {
            $errors[] = 'Pārbaudi vecuma robežas.';
        }

        if (
            !validDate($startDate) ||
            !validDate($endDate) ||
            $startDate > $endDate
        ) {
            $errors[] = 'Pārbaudi nometnes sākuma un beigu datumu.';
        }

        if (
            validDate($startDate) &&
            $startDate < $today
        ) {
            $errors[] = 'Nometnes sākuma datums nevar būt pagātnē.';
        }

        if (
            (validDate($startDate) && $startDate > $maxDate) ||
            (validDate($endDate) && $endDate > $maxDate)
        ) {
            $errors[] = 'Nometnes datums ir pārāk tālu nākotnē.';
        }

        if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price)) {
            $errors[] = 'Norādi derīgu cenu, piemēram, 125.00.';
        }

        if (
            $capacity === false ||
            $capacity < 1 ||
            $capacity > 65535
        ) {
            $errors[] = 'Vietu skaitam jābūt no 1 līdz 65535.';
        }

        // Nometnes vietu limitu nedrīkst samazināt zem jau aizņemto vietu skaita.
        // Bloķējam to pašu nometnes rindu, kuru bloķē pieteikšanās.
        $campEditLocked = false;
        if (!$errors && $campId > 0) {
            try {
                mysqli_begin_transaction($conn);
                $stmt = mysqli_prepare($conn, 'SELECT id FROM mm_camps WHERE id=? FOR UPDATE');
                mysqli_stmt_bind_param($stmt, 'i', $campId);
                mysqli_stmt_execute($stmt);
                $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);
                if (!$existing) {
                    $errors[] = 'Rediģējamā nometne vairs neeksistē.';
                } else {
                    $stmt = mysqli_prepare($conn,
                        "SELECT COUNT(*) AS occupied FROM mm_applications
                         WHERE camp_id=? AND status IN ('jauns','apstiprinats')");
                    mysqli_stmt_bind_param($stmt, 'i', $campId);
                    mysqli_stmt_execute($stmt);
                    $occupied = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['occupied'];
                    mysqli_stmt_close($stmt);
                    if ($capacity < $occupied) {
                        $errors[] = 'Vietu limitu nevar samazināt zem aizņemto vietu skaita (' . $occupied . ').';
                    }
                }
                if ($errors) {
                    mysqli_rollback($conn);
                } else {
                    $campEditLocked = true;
                }
            } catch (Throwable $ex) {
                try { mysqli_rollback($conn); } catch (Throwable $ignored) {}
                error_log('Nometnes vietu limita pārbaude neizdevās.');
                $errors[] = 'Neizdevās pārbaudīt vietu limitu. Vai izveidota mm_applications tabula?';
            }
        }

        if (!$errors) {

            if ($campId > 0) {
                // Rediģē esošu nometni
                $stmt = mysqli_prepare(
                    $conn,
                    'UPDATE mm_camps SET
                     title=?, description=?,
                     age_min=?, age_max=?,
                     start_date=?, end_date=?,
                     price=?, capacity=?, is_published=?
                     WHERE id=?'
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    'ssiisssiii',
                    $title,
                    $description,
                    $ageMin,
                    $ageMax,
                    $startDate,
                    $endDate,
                    $price,
                    $capacity,
                    $published,
                    $campId
                );

            } else {
                // Pievieno jaunu nometni
                $stmt = mysqli_prepare(
                    $conn,
                    'INSERT INTO mm_camps
                     (title, description, age_min, age_max,
                      start_date, end_date, price,
                      capacity, is_published)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    'ssiisssii',
                    $title,
                    $description,
                    $ageMin,
                    $ageMax,
                    $startDate,
                    $endDate,
                    $price,
                    $capacity,
                    $published
                );
            }

            try {
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                if ($campEditLocked) mysqli_commit($conn);
            } catch (Throwable $ex) {
                if ($campEditLocked) {
                    try { mysqli_rollback($conn); } catch (Throwable $ignored) {}
                }
                error_log('Nometnes saglabāšana neizdevās.');
                $errors[] = 'Neizdevās saglabāt nometni.';
            }

            if (!$errors) {
                header('Location: administracija.php?msg=camp#nometnes');
                exit;
            }
        }

    }

    // Publicē, paslēpj vai dzēš nometni
    if ($action === 'toggle_camp' || $action === 'delete_camp') {

        $campId = filter_var(
            $_POST['camp_id'] ?? '',
            FILTER_VALIDATE_INT
        );

        if ($campId === false || $campId < 1) {
            $errors[] = 'Nederīgs nometnes ID.';
        } else {

            if ($action === 'toggle_camp') {
                $stmt = mysqli_prepare(
                    $conn,
                    'UPDATE mm_camps
                     SET is_published = 1 - is_published
                     WHERE id = ?'
                );
                $msg = 'status';
            } else {
                $stmt = mysqli_prepare(
                    $conn,
                    'DELETE FROM mm_camps WHERE id = ?'
                );
                $msg = 'deleted';
            }

            // Pieteikumi netiek dzēsti kopā ar nometni; FK ON DELETE RESTRICT.
            // Pirms DELETE sniedzam skaidru kļūdu, nevis MySQL izņēmumu.
            if ($action === 'delete_camp') {
                try {
                    $check = mysqli_prepare($conn, 'SELECT COUNT(*) AS n FROM mm_applications WHERE camp_id=?');
                    mysqli_stmt_bind_param($check, 'i', $campId);
                    mysqli_stmt_execute($check);
                    $n = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($check))['n'];
                    mysqli_stmt_close($check);
                    if ($n > 0) $errors[] = 'Nometnei ir ' . $n .
                        ' pieteikumi. Datu saglabāšanai to nevar dzēst.';
                } catch (mysqli_sql_exception $ex) {
                    if ((int)$ex->getCode() !== 1146) {
                        $errors[] = 'Neizdevās pārbaudīt nometnes pieteikumus.';
                    }
                }
            }
            if (!$errors) {
                try {
                    mysqli_stmt_bind_param($stmt, 'i', $campId);
                    mysqli_stmt_execute($stmt);
                    mysqli_stmt_close($stmt);
                    header('Location: administracija.php?msg=' . $msg . '#nometnes');
                    exit;
                } catch (Throwable $ex) {
                    error_log('Nometnes statusa/dzēšanas darbība neizdevās.');
                    $errors[] = 'Darbību nevar pabeigt. Pārbaudi nometnes pieteikumus.';
                }
            } else {
                mysqli_stmt_close($stmt);
            }
        }
    }
}

// Nolasa mājaslapas saturu
$content = [];

$result = mysqli_query(
    $conn,
    'SELECT content_key, content_value FROM mm_site_content'
);

while ($row = mysqli_fetch_assoc($result)) {
    $content[$row['content_key']] = $row['content_value'];
}

if ($draftContent !== null) {
    $content = array_merge($content, $draftContent);
}

// Nolasa visas nometnes
$camps = [];

$result = mysqli_query(
    $conn,
    'SELECT * FROM mm_camps ORDER BY start_date ASC, id DESC'
);

while ($row = mysqli_fetch_assoc($result)) {
    $camps[] = $row;
}

$publishedCount = count(array_filter(
    $camps,
    fn($camp) => (int)$camp['is_published'] === 1
));

// Vadības paneļa nelasītie darbi; katra funkcija var būt vēl neuzstādīta.
// Tāpēc vienas tabulas trūkums nedrīkst sabojāt visu administrācijas paneli.
$newApplicationsCount = null;
$unresolvedReportsCount = null;
try {
    $countResult = mysqli_query($conn,
        "SELECT COUNT(*) AS n FROM mm_applications WHERE status = 'jauns'");
    $newApplicationsCount = (int)mysqli_fetch_assoc($countResult)['n'];
    mysqli_free_result($countResult);
} catch (mysqli_sql_exception $e) {
    error_log('Jauno pieteikumu statistika nav pieejama.');
}
try {
    $countResult = mysqli_query($conn,
        "SELECT COUNT(*) AS n FROM mm_bug_reports WHERE status <> 'atrisinats'");
    $unresolvedReportsCount = (int)mysqli_fetch_assoc($countResult)['n'];
    mysqli_free_result($countResult);
} catch (mysqli_sql_exception $e) {
    error_log('Kļūdu ziņojumu statistika nav pieejama.');
}

// Nosaka, vai rediģējam kādu nometni
$editCamp = null;

if ($draftCamp !== null) {
    $editCamp = $draftCamp;
} elseif (
    isset($_GET['edit']) &&
    ctype_digit((string)$_GET['edit'])
) {
    foreach ($camps as $camp) {
        if ((int)$camp['id'] === (int)$_GET['edit']) {
            $editCamp = $camp;
            break;
        }
    }
}

$messages = [
    'content' => 'Mājaslapas teksts saglabāts!',
    'camp' => 'Nometne saglabāta!',
    'status' => 'Nometnes publicēšanas statuss mainīts!',
    'deleted' => 'Nometne dzēsta!'
];

$message = $messages[$_GET['msg'] ?? ''] ?? '';
?>

<!DOCTYPE html>
<html lang="lv">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Administrācija | Vasaras nometnes</title>

<style>
:root {
    --ink:#24242b;
    --muted:#767783;
    --orange:#f97316;
    --red:#c92b26;
    --line:#e9e5e1;
    --bg:#faf7f3;
    --dark:#191b23;
}

* { box-sizing:border-box; }
html { scroll-behavior:smooth; }

body {
    margin:0;
    font-family:system-ui,"Segoe UI",Arial,sans-serif;
    color:var(--ink);
    background:var(--bg);
    line-height:1.5;
}

a { color:inherit; text-decoration:none; }
button,input,textarea { font:inherit; }
button { cursor:pointer; }
h1,h2,h3,p { margin-top:0; }

.layout {
    display:grid;
    grid-template-columns:240px minmax(0,1fr);
    min-height:100vh;
}

aside {
    background:var(--dark);
    color:#fff;
    padding:25px 17px;
    position:sticky;
    top:0;
    height:100vh;
    display:flex;
    flex-direction:column;
    gap:20px;
}

.brand {
    font-weight:850;
    font-size:1.15rem;
    padding:8px 10px;
}
.brand span { color:#ff9955; }

.side-nav { display:grid; gap:6px; }

.side-nav a {
    padding:11px 13px;
    border-radius:11px;
    color:#d0d0d9;
    font-size:.91rem;
    font-weight:650;
}
.side-nav a:hover {
    background:#33303a;
    color:#fff;
}

.side-note {
    margin-top:auto;
    border-top:1px solid #3c3c47;
    padding:17px 10px 0;
    color:#b9b9c3;
    font-size:.8rem;
}

main {
    width:min(1120px,100%);
    margin:0 auto;
    padding:36px clamp(20px,4vw,54px) 72px;
}

.top {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:16px;
    flex-wrap:wrap;
    margin-bottom:28px;
}

.eyebrow {
    font-size:.75rem;
    letter-spacing:.13em;
    text-transform:uppercase;
    font-weight:800;
    color:var(--red);
}

h1 {
    font-size:clamp(1.8rem,4vw,2.5rem);
    margin-bottom:3px;
}
h2 { font-size:1.35rem; margin-bottom:5px; }

.muted { color:var(--muted); font-size:.9rem; }

.back-link {
    padding:10px 16px;
    border:1px solid #dcd7d1;
    border-radius:10px;
    background:#fff;
    font-weight:700;
    font-size:.87rem;
}

.stats {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:15px;
    margin-bottom:29px;
}

.stat {
    background:#fff;
    border:1px solid var(--line);
    border-radius:14px;
    padding:21px;
}

.stat strong {
    display:block;
    font-size:2rem;
    margin-top:8px;
}
.stat span { font-size:.84rem; color:var(--muted); }

.attention-title { margin:0 0 12px; font-size:1.13rem; }
.attention-grid {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:15px;
    margin-bottom:28px;
}
.attention-card {
    display:flex;
    flex-direction:column;
    gap:7px;
    min-width:0;
    padding:20px;
    background:#fff;
    border:1px solid var(--line);
    border-radius:14px;
    color:var(--ink);
    text-decoration:none;
    transition:border-color .15s,transform .15s,box-shadow .15s;
}
.attention-card:hover {
    border-color:#eaa78d;
    transform:translateY(-2px);
    box-shadow:0 10px 24px rgba(40,25,20,.08);
}
.attention-card:focus-visible { outline:3px solid var(--orange); outline-offset:3px; }
.attention-card strong { display:block; font-size:2rem; line-height:1.1; }
.attention-card .attention-label { font-weight:750; }
.attention-card .attention-link { color:var(--red); font-size:.88rem; font-weight:750; }
.attention-card .attention-info { font-size:.81rem; color:var(--muted); }
.attention-card.has-work { border-left:4px solid var(--orange); }

.panel {
    background:#fff;
    border:1px solid var(--line);
    border-radius:17px;
    padding:24px;
    margin-bottom:25px;
    box-shadow:0 12px 32px rgba(20,20,30,.035);
    scroll-margin-top:24px;
}

.panel-header { margin-bottom:22px; }
.panel-header p { margin:0; }

.field { margin-bottom:16px; }

label {
    display:block;
    font-weight:700;
    font-size:.87rem;
    margin-bottom:6px;
}

input[type=text],
input[type=date],
input[type=number],
select,
textarea {
    display:block;
    width:100%;
    border:1px solid #d6d7da;
    border-radius:10px;
    background:#fff;
    padding:11px 12px;
    color:var(--ink);
}

input[type=date] {
    min-width:0;
    max-width:100%;
}

textarea { resize:vertical; min-height:96px; }

input:focus,textarea:focus {
    outline:none;
    border-color:var(--orange);
    box-shadow:0 0 0 3px rgba(249,115,22,.13);
}

.fields-2 {
    display:grid;
    grid-template-columns:repeat(2,minmax(0,1fr));
    gap:0 16px;
}

.fields-3 {
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:0 16px;
}

.section-head {
    font-weight:800;
    color:#9b3523;
    padding-top:12px;
    margin:19px 0 14px;
    border-top:1px solid var(--line);
}

.btn {
    border:0;
    border-radius:10px;
    padding:11px 17px;
    font-weight:750;
    font-size:.9rem;
    display:inline-flex;
    align-items:center;
    justify-content:center;
    gap:8px;
}

.primary {
    color:#fff;
    background:linear-gradient(120deg,#b91c1c,#f97316);
}
.primary:hover { filter:brightness(1.07); }
.secondary { background:#f3eee9; color:#50342b; }
.danger { background:#fff0ee; color:#ad2c21; }
.small { padding:8px 11px; font-size:.8rem; }

.actions {
    display:flex;
    gap:10px;
    align-items:center;
    flex-wrap:wrap;
    margin-top:18px;
}

.notice {
    border:1px solid #b5dbc4;
    background:#f0faf3;
    color:#195a35;
    padding:12px 15px;
    border-radius:11px;
    margin-bottom:20px;
}

.notice.error {
    border-color:#f1bbb6;
    background:#fff1ef;
    color:#a22a20;
}

.notice ul { margin:4px 0 0; padding-left:22px; }

.camp-row {
    display:grid;
    grid-template-columns:minmax(0,1fr) auto;
    gap:14px;
    padding:17px 0;
    border-top:1px solid var(--line);
}

.camp-row h3 { font-size:1rem; margin:0 0 4px; }
.camp-row p { font-size:.85rem; color:var(--muted); margin:0; }

.camp-controls {
    display:flex;
    align-items:center;
    justify-content:flex-end;
    gap:8px;
    flex-wrap:wrap;
}

.pill {
    display:inline-block;
    font-size:.73rem;
    font-weight:750;
    border-radius:30px;
    padding:4px 9px;
    margin-left:8px;
}

.live { background:#e5f7e9; color:#1d7a42; }
.draft { background:#f2f0ee; color:#756b63; }

.checkline {
    display:flex;
    align-items:center;
    gap:9px;
    margin:7px 0;
    font-weight:650;
}

.checkline input {
    width:17px;
    height:17px;
    accent-color:var(--orange);
}

.empty {
    background:#fcf8f3;
    border:1px dashed #e6d7c9;
    border-radius:11px;
    padding:20px;
    color:var(--muted);
}

.footer-note {
    font-size:.8rem;
    color:var(--muted);
    padding:3px 5px;
}

@media(max-width:900px) {
    .layout { grid-template-columns:1fr; }
    aside { height:auto; position:static; padding:13px 18px; }
    .side-nav { display:flex; flex-wrap:wrap; }
    .side-note { display:none; }
    main { padding-top:25px; }
}

@media(max-width:650px) {
    .stats,.attention-grid,.fields-2,.fields-3 { grid-template-columns:1fr; }
    .panel { padding:18px; }
    .camp-row { grid-template-columns:1fr; }
    .camp-controls { justify-content:flex-start; }
}
</style>
</head>

<body>
<div class="layout">

<aside>
    <a class="brand" href="index.php">
        <span>☀</span> Nometņu administrācija
    </a>

    <nav class="side-nav">
        <a href="#sakums">⌂ Pārskats</a>
        <a href="#saturs">✎ Lapas saturs</a>
        <a href="#nometnes">⛺ Nometnes</a>
        <a href="#camp-form">＋ Pievienot nometni</a>
        <a href="gallery_admin.php">▣ Galerija</a>
        <a href="pieteikumi_admin.php">☷ Pieteikumi un statistika</a>
        <a href="kludas_admin.php">🐛 Kļūdu ziņojumi</a>
        <a href="index.php">↗ Publiskā lapa</a>
    </nav>

    <div class="side-note">
        Pieslēdzies: <strong><?= h($user) ?></strong>
        <br>
        Testa administrācijas panelis
    </div>
</aside>

<main id="sakums">
    <div class="top">
        <div>
            <div class="eyebrow">Pārvaldības panelis</div>
            <h1>Sveiks, <?= h($user) ?>!</h1>
            <div class="muted">
                Pārvaldi mājaslapas tekstus un nometnes vienuviet.
            </div>
        </div>

        <a class="back-link" href="index.php" target="_blank" rel="noopener">
            ↗ Apskatīt lapu
        </a>
    </div>

    <?php if ($message): ?>
        <div class="notice">✓ <?= h($message) ?></div>
    <?php endif; ?>
    <?php if ($errors && in_array($_POST['action'] ?? '', ['delete_camp','toggle_camp'], true)): ?>
        <div class="notice error" role="alert">
            <?php foreach ($errors as $error): ?><p><?= h($error) ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat">
            <span>Kopā nometnes</span>
            <strong><?= count($camps) ?></strong>
        </div>

        <div class="stat">
            <span>Publicētas nometnes</span>
            <strong><?= $publishedCount ?></strong>
        </div>

        <div class="stat">
            <span>Melnraksti</span>
            <strong><?= count($camps)-$publishedCount ?></strong>
        </div>
    </div>

    <section aria-labelledby="attention-heading">
        <h2 class="attention-title" id="attention-heading">Nepieciešama uzmanība</h2>
        <div class="attention-grid">
            <a class="attention-card <?= $newApplicationsCount !== null && $newApplicationsCount > 0 ? 'has-work' : '' ?>"
               href="pieteikumi_admin.php?status=jauns"
               aria-label="Jaunie pieteikumi — <?= $newApplicationsCount === null ? 'skaits nav pieejams' : (int)$newApplicationsCount ?>. Atvērt pieteikumus.">
                <span class="attention-label">Jauni pieteikumi</span>
                <strong><?= $newApplicationsCount === null ? '—' : (int)$newApplicationsCount ?></strong>
                <span class="attention-link">Apskatīt pieteikumus →</span>
                <?php if ($newApplicationsCount === null): ?>
                    <span class="attention-info">Statistika nav pieejama. Pārbaudi pieteikumu tabulu.</span>
                <?php endif; ?>
            </a>
            <a class="attention-card <?= $unresolvedReportsCount !== null && $unresolvedReportsCount > 0 ? 'has-work' : '' ?>"
               href="kludas_admin.php?status=neatrisinati"
               aria-label="Neatrisināti kļūdu ziņojumi — <?= $unresolvedReportsCount === null ? 'skaits nav pieejams' : (int)$unresolvedReportsCount ?>. Atvērt kļūdu ziņojumus.">
                <span class="attention-label">Neatrisinātas kļūdas</span>
                <strong><?= $unresolvedReportsCount === null ? '—' : (int)$unresolvedReportsCount ?></strong>
                <span class="attention-link">Apskatīt ziņojumus →</span>
                <?php if ($unresolvedReportsCount === null): ?>
                    <span class="attention-info">Statistika nav pieejama. Pārbaudi kļūdu ziņojumu tabulu.</span>
                <?php endif; ?>
            </a>
        </div>
    </section>

    <!-- MĀJASLAPAS SATURS -->
    <section class="panel" id="saturs">
        <div class="panel-header">
            <h2>✎ Mājaslapas tekstu redaktors</h2>
            <p class="muted">
                Maini mājaslapas tekstus bez PHP failu rediģēšanas.
            </p>
        </div>

        <form method="post" action="administracija.php#saturs">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="save_content">

            <?php foreach ($fields as $key => [$label, $type, $maxLength]): ?>

                <?php if (in_array($key, ['about_intro','contact_intro','faq_1_q'])): ?>
                    <div class="section-head">
                        <?= $key === 'about_intro' ? 'Par mums' :
                            ($key === 'contact_intro' ? 'Kontakti' : 'FAQ') ?>
                    </div>
                <?php endif; ?>

                <div class="field">
                    <label for="<?= h($key) ?>"><?= h($label) ?></label>

                    <?php if ($type === 'textarea'): ?>
                        <textarea
                            id="<?= h($key) ?>"
                            name="<?= h($key) ?>"
                            maxlength="<?= $maxLength ?>"
                            required><?= h($content[$key] ?? '') ?></textarea>
                    <?php else: ?>
                        <input
                            type="text"
                            id="<?= h($key) ?>"
                            name="<?= h($key) ?>"
                            maxlength="<?= $maxLength ?>"
                            value="<?= h($content[$key] ?? '') ?>"
                            required>
                    <?php endif; ?>
                </div>

            <?php endforeach; ?>

            <button class="btn primary" type="submit">
                Saglabāt mājaslapas saturu
            </button>
        </form>
    </section>

    <!-- NOMETŅU SARAKSTS -->
    <section class="panel" id="nometnes">
        <div class="panel-header">
            <h2>⛺ Nometņu pārvaldība</h2>
            <p class="muted">
                Publicētās nometnes būs redzamas publiskajā mājaslapā.
            </p>
        </div>

        <?php if (!$camps): ?>
            <div class="empty">
                Vēl nav pievienota neviena nometne.
                Izveido pirmo zemāk!
            </div>
        <?php else: ?>

            <?php foreach ($camps as $camp): ?>
                <div class="camp-row">
                    <div>
                        <h3>
                            <?= h($camp['title']) ?>
                            <span class="pill <?= (int)$camp['is_published'] ? 'live' : 'draft' ?>">
                                <?= (int)$camp['is_published'] ? 'Publicēta' : 'Melnraksts' ?>
                            </span>
                        </h3>

                        <p>
                            <?= h($camp['start_date']) ?> –
                            <?= h($camp['end_date']) ?> ·
                            <?= h($camp['price']) ?> € ·
                            <?= (int)$camp['capacity'] ?> vietas
                        </p>
                    </div>

                    <div class="camp-controls">
                        <a class="btn secondary small"
                           href="?edit=<?= (int)$camp['id'] ?>#camp-form">
                            Labot
                        </a>
                        <a class="btn secondary small" href="gallery_admin.php?camp=<?= (int)$camp['id'] ?>">Attēli</a>

                        <form method="post" action="administracija.php#nometnes">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="toggle_camp">
                            <input type="hidden" name="camp_id" value="<?= (int)$camp['id'] ?>">

                            <button class="btn secondary small" type="submit">
                                <?= (int)$camp['is_published'] ? 'Paslēpt' : 'Publicēt' ?>
                            </button>
                        </form>

                        <form method="post" action="administracija.php#nometnes"
                              onsubmit="return confirm('Vai tiešām dzēst šo nometni?');">
                            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                            <input type="hidden" name="action" value="delete_camp">
                            <input type="hidden" name="camp_id" value="<?= (int)$camp['id'] ?>">

                            <button class="btn danger small" type="submit">
                                Dzēst
                            </button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>

        <?php endif; ?>
    </section>

    <!-- NOMETNES IZVEIDE / LABOŠANA -->
    <section class="panel" id="camp-form">
        <div class="panel-header">
            <h2>
                <?= $editCamp && !empty($editCamp['id'])
                    ? '✎ Labot nometni'
                    : '＋ Pievienot nometni' ?>
            </h2>
            <p class="muted">
                Ievadi nometnes pamatinformāciju.
            </p>
        </div>

        <?php if ($errors && ($_POST['action'] ?? '') === 'save_camp'): ?>
        <div class="notice error">
            <strong>Neizdevās saglabāt:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= h($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <form method="post" action="administracija.php#camp-form">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="action" value="save_camp">
            <input type="hidden" name="camp_id" value="<?= (int)($editCamp['id'] ?? 0) ?>">

            <div class="field">
                <label for="title">Nometnes nosaukums</label>
                <input type="text" id="title" name="title"
                       maxlength="150" required
                       value="<?= h($editCamp['title'] ?? '') ?>">
            </div>

            <div class="field">
                <label for="description">Apraksts</label>
                <textarea id="description" name="description"
                          maxlength="3000" required><?= h($editCamp['description'] ?? '') ?></textarea>
            </div>

            
            <div class="fields-2">
                <div class="field">
                    <label for="age_min">Vecums no</label>
                    <input type="number" id="age_min" name="age_min"
                        min="1" max="120" required
                        value="<?= h($editCamp['age_min'] ?? '') ?>">
                </div>

                <div class="field">
                    <label for="age_max">Vecums līdz</label>
                    <input type="number" id="age_max" name="age_max"
                        min="1" max="120" required
                        value="<?= h($editCamp['age_max'] ?? '') ?>">
                </div>
            </div>

            <div class="fields-2">
                <div class="field">
                    <label for="start_date">Sākuma datums</label>
                    <input type="date" id="start_date" name="start_date"
                           min="<?= h($today) ?>" max="<?= h($maxDate) ?>" required
                           value="<?= h($editCamp['start_date'] ?? '') ?>">
                </div>

                <div class="field">
                    <label for="end_date">Beigu datums</label>
                    <input type="date" id="end_date" name="end_date"
                           min="<?= h($today) ?>" max="<?= h($maxDate) ?>" required
                           value="<?= h($editCamp['end_date'] ?? '') ?>">
                </div>
            </div>

            <div class="fields-3">
                <div class="field">
                    <label for="price">Cena (€)</label>
                    <input type="number" id="price" name="price"
                           step="0.01" min="0" max="999999.99" required
                           value="<?= h($editCamp['price'] ?? '') ?>">
                </div>

                <div class="field">
                    <label for="capacity">Vietu skaits</label>
                    <input type="number" id="capacity" name="capacity"
                           min="1" max="65535" required
                           value="<?= h($editCamp['capacity'] ?? '') ?>">
                </div>

                <div class="field">
                    <label>Publicēšana</label>
                    <label class="checkline">
                        <input type="checkbox" name="is_published" value="1"
                            <?= !empty($editCamp['is_published']) ? 'checked' : '' ?>>
                        Publicēta
                    </label>
                </div>
            </div>

            <div class="actions">
                <button class="btn primary" type="submit">
                    <?= $editCamp && !empty($editCamp['id'])
                        ? 'Saglabāt izmaiņas'
                        : 'Izveidot nometni' ?>
                </button>

                <?php if ($editCamp && !empty($editCamp['id'])): ?>
                    <a class="btn secondary" href="administracija.php#camp-form">
                        Atcelt labošanu
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </section>

    <div class="footer-note">
        Pieteikumu izskatīšana pieejama sadaļā “Pieteikumi un statistika”.
        E-pasti un rēķini vēl nav ieviesti.
    </div>
</main>
</div>
<script>
(() => {
    const start = document.getElementById('start_date');
    const end = document.getElementById('end_date');
    const today = start.min;

    function updateEndMin() {
        end.min = start.value && start.value > today ? start.value : today;
    }

    start.addEventListener('input', updateEndMin);
    updateEndMin();
})();
</script>
</body>
</html>
