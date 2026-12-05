<?php
// Publiskais kļūdu ziņošanas kanāls. Darbojas neatkarīgi no pieteikšanās sistēmas.
ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-store');
session_set_cookie_params([
    'httponly' => true,
    'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'samesite' => 'Lax'
]);
session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require __DIR__ . '/db.php';

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function textLength(string $text): int {
    return function_exists('mb_strlen') ?
        mb_strlen($text, 'UTF-8') : (int)preg_match_all('/./us', $text);
}
// Pielaižam tikai šī projekta zināmās publiskās lapas; ne glabājam
// neparakstītus ārējus URL, atgriezeniskās saites un query-string sensitīvus datus.
function safePage($value): string {
    if (!is_string($value)) return 'index.php';
    return preg_match('/\A(?:index\.php|privatums\.php|login\.php|pieteikties\.php(?:\?camp=[1-9][0-9]{0,9})?)\z/D', $value)
        ? $value : 'index.php';
}
function errorFor(array $errors, string $field): string {
    return isset($errors[$field])
        ? '<small class="error-field" id="err_'.h($field).'">'.h($errors[$field]).'</small>' : '';
}
function invalidAttr(array $errors, string $field): string {
    return isset($errors[$field])
        ? ' aria-invalid="true" aria-describedby="err_'.h($field).'"' : '';
}

$page = safePage($_GET['page'] ?? 'index.php');
$categories = [
    'funkcionalitate' => 'Kaut kas nedarbojas',
    'izskats' => 'Izkārtojums vai dizains',
    'pieejamiba' => 'Pieejamība vai lietojamība',
    'cits' => 'Cits'
];
$errors = [];
$values = ['category'=>'funkcionalitate','description'=>'',
    'steps_to_reproduce'=>'','contact_email'=>''];
$csrf = $_SESSION['mm_bug_csrf'] ?? '';
if (!is_string($csrf) || strlen($csrf) !== 64) {
    $csrf = bin2hex(random_bytes(32));
    $_SESSION['mm_bug_csrf'] = $csrf;
}
$success = $_SESSION['mm_bug_flash'] ?? null;
unset($_SESSION['mm_bug_flash']);

$dbReady = true;
try {
    mysqli_query($conn, 'SELECT id FROM mm_bug_reports LIMIT 0');
} catch (Throwable $ex) {
    $dbReady = false;
    error_log('Bug reports table unavailable: ' . get_class($ex));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $success = null;
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        exit('Nederīgs drošības tokens. Pārlādē lapu un mēģini vēlreiz.');
    }
    $page = safePage($_POST['page_path'] ?? '');
    foreach (array_keys($values) as $key) {
        $values[$key] = is_string($_POST[$key] ?? null)
            ? trim($_POST[$key]) : '';
    }
    $values['contact_email'] = strtolower($values['contact_email']);

    if (!$dbReady) {
        $errors['general'] = 'Ziņošanas sistēma pašlaik nav pieejama. Mēģini vēlāk.';
    }
    if (!array_key_exists($values['category'], $categories)) {
        $errors['category'] = 'Izvēlies kļūdas veidu.';
    }
    if (textLength($values['description']) < 15 ||
        textLength($values['description']) > 2000 ||
        strlen($values['description']) > 8000) {
        $errors['description'] = 'Apraksti problēmu vismaz 15 un ne vairāk kā 2000 rakstzīmēs.';
    }
    if (textLength($values['steps_to_reproduce']) > 1200 ||
        strlen($values['steps_to_reproduce']) > 4800) {
        $errors['steps_to_reproduce'] = 'Atkārtošanas soļi drīkst būt līdz 1200 rakstzīmēm.';
    }
    if ($values['contact_email'] !== '' &&
        (textLength($values['contact_email']) > 254 ||
         !filter_var($values['contact_email'], FILTER_VALIDATE_EMAIL))) {
        $errors['contact_email'] = 'Ievadi derīgu e-pasta adresi vai atstāj lauku tukšu.';
    }
    if (!empty($_POST['website'] ?? '')) {
        // Slēpts pretspama lauks; neatklājam precīzu aizsardzības iemeslu.
        $errors['general'] = 'Ziņojumu neizdevās apstrādāt.';
    }

    $now = time();
    $last = (int)($_SESSION['mm_bug_last_post'] ?? 0);
    $windowStart = (int)($_SESSION['mm_bug_window'] ?? 0);
    $windowCount = (int)($_SESSION['mm_bug_window_count'] ?? 0);
    if ($windowStart <= 0 || $windowStart < $now - 3600) {
        $windowStart = $now;
        $windowCount = 0;
    }
    if ($last > $now - 45) {
        $errors['general'] = 'Pagaidi vismaz 45 sekundes pirms nākamā ziņojuma.';
    } elseif ($windowCount >= 5) {
        $errors['general'] = 'Vienā stundā var iesniegt līdz pieciem ziņojumiem.';
    }
    if (!$errors) {
        try {
            $stmt = mysqli_prepare($conn,
                'INSERT INTO mm_bug_reports
                 (category,page_path,description,steps_to_reproduce,contact_email)
                 VALUES (?,?,?,?,?)');
            $steps = $values['steps_to_reproduce'] === '' ? null : $values['steps_to_reproduce'];
            $email = $values['contact_email'] === '' ? null : $values['contact_email'];
            mysqli_stmt_bind_param($stmt, 'sssss',
                $values['category'], $page, $values['description'], $steps, $email);
            mysqli_stmt_execute($stmt);
            $newId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            $_SESSION['mm_bug_last_post'] = $now;
            $_SESSION['mm_bug_window'] = $windowStart;
            $_SESSION['mm_bug_window_count'] = $windowCount + 1;
            $_SESSION['mm_bug_csrf'] = bin2hex(random_bytes(32));
            $_SESSION['mm_bug_flash'] = ['number'=>$newId];
            header('Location: zinot_kludu.php?page=' . rawurlencode($page), true, 303);
            exit;
        } catch (Throwable $ex) {
            error_log('Bug report insert failed: '.get_class($ex));
            $errors['general'] = 'Ziņojumu neizdevās saglabāt. Mēģini vēlreiz vēlāk.';
        }
    }
}

$sourceLabel = $page === 'index.php' ? 'Sākumlapa'
    : ($page === 'privatums.php' ? 'Privātuma politika'
    : ($page === 'login.php' ? 'Administratora pieslēgšanās' : 'Nometnes pieteikšanās'));
?>
<!doctype html>
<html lang="lv">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Ziņot par kļūdu | Vasaras nometnes</title>
<style>
:root{--ink:#24242b;--muted:#626773;--line:#e8e2dd;--red:#cf3e27;--orange:#f97316;--bg:#fffaf6}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 system-ui,"Segoe UI",Arial,sans-serif}
a{color:#a73524}header{background:#fff;border-bottom:1px solid var(--line)}
.wrap{width:min(780px,calc(100% - 32px));margin:auto}
header .wrap{padding:18px 0;display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap}
.brand{font-weight:800;text-decoration:none;color:var(--ink)}.brand span{color:var(--red)}
main{padding:40px 0 70px}h1{font-size:clamp(1.9rem,4vw,2.7rem);line-height:1.2;margin:0 0 10px}
h2{font-size:1.22rem;margin:0 0 14px}p{margin-top:0}.muted{color:var(--muted)}
.panel{padding:clamp(20px,4vw,36px);background:#fff;border:1px solid var(--line);border-radius:18px;margin:20px 0}
.field{margin:0 0 20px}label{display:block;font-weight:700;font-size:.9rem;margin-bottom:7px}
input:not([type=hidden]),select,textarea{width:100%;max-width:100%;font:inherit;border:1px solid #c9cace;border-radius:10px;padding:12px;background:#fff;color:var(--ink)}
textarea{min-height:110px;resize:vertical}input[aria-invalid=true],textarea[aria-invalid=true],select[aria-invalid=true]{border-color:#b52f29}
.error-field{display:block;margin-top:5px;color:#a52a21}
.context{background:#fff2e9;border-radius:10px;padding:12px 14px;margin-bottom:22px}
.notice{padding:14px 18px;border:1px solid #e8c1a8;border-radius:12px;background:#fff2e9;margin:18px 0}
.notice.error{background:#fff0ef;color:#902f24;border-color:#dfa3a0}
.notice.success{background:#eef9f0;color:#216438;border-color:#9bd7a9}
.actions{display:flex;align-items:center;gap:16px;flex-wrap:wrap}
button{border:0;border-radius:11px;padding:12px 20px;font:inherit;font-weight:750;background:linear-gradient(115deg,var(--red),var(--orange));color:#fff;cursor:pointer}
button:disabled{background:#d5d0cb;color:#535057;cursor:not-allowed}
button.is-ready{box-shadow:0 6px 18px rgba(206,57,38,.22)}
.status{display:block;color:var(--muted);font-size:.87rem;margin-top:10px}
.honeypot{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}
footer{padding:16px 0 30px;text-align:center;color:var(--muted);font-size:.9rem}
a:focus-visible,button:focus-visible,select:focus-visible,input:focus-visible,textarea:focus-visible{outline:3px solid var(--orange);outline-offset:3px}
</style>
</head>
<body>
<header><div class="wrap"><a class="brand" href="index.php"><span>☀</span> Vasaras nometnes</a><a href="<?= h($page) ?>">← Atpakaļ uz iepriekšējo lapu</a></div></header>
<main class="wrap">
    <p class="muted">Palīdzi uzlabot mūsu vietni</p>
    <h1>Ziņot par kļūdu 🐛</h1>
    <p class="muted">Kaut kas nedarbojas, izskatās nepareizi vai ir grūti lietojams? Apraksti to, un administrators varēs ziņojumu izskatīt.</p>
    <?php if ($success && is_array($success) && isset($success['number'])): ?>
        <div class="notice success" role="status">
            <h2>Paldies par ziņojumu!</h2>
            <p>Ziņojums <strong>#<?= (int)$success['number'] ?></strong> ir saņemts. Tas gaida administratora izskatīšanu.</p>
            <p>Šobrīd automātisks e-pasts netiek sūtīts.</p>
            <a href="<?= h($page) ?>">Atgriezties uz iepriekšējo lapu</a>
        </div>
    <?php else: ?>
        <?php if (!$dbReady): ?><div class="notice error" role="alert">Kļūdu ziņošanas sistēma vēl nav uzstādīta. Administratoram jāizpilda <code>database/003_bug_reports.sql</code>.</div><?php endif; ?>
        <?php if ($errors): ?><div class="notice error" role="alert">
            <strong>Ziņojumā ir kļūdas.</strong>
            <?php if (isset($errors['general'])): ?><p><?= h($errors['general']) ?></p><?php endif; ?>
            <p>Pārbaudi zemāk norādītos laukus.</p>
        </div><?php endif; ?>
        <?php if ($dbReady): ?>
        <form id="bug-report-form" method="post" action="zinot_kludu.php?page=<?= rawurlencode($page) ?>">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="page_path" value="<?= h($page) ?>">
            <div class="honeypot" aria-hidden="true">
                <label for="website">Neaizpildi šo lauku</label>
                <input id="website" name="website" tabindex="-1" autocomplete="off">
            </div>
            <div class="panel">
                <div class="context"><strong>Lapa, kur pamanīji kļūdu:</strong>
                    <?= h($sourceLabel) ?> <small>(<?= h($page) ?>)</small>
                </div>
                <div class="field">
                    <label for="category">Kļūdas veids *</label>
                    <select id="category" name="category" required<?= invalidAttr($errors,'category') ?>>
                        <?php foreach ($categories as $key=>$label): ?>
                            <option value="<?= h($key) ?>" <?= $values['category']===$key ? 'selected' : '' ?>><?= h($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?= errorFor($errors,'category') ?>
                </div>
                <div class="field">
                    <label for="description">Kas notika? *</label>
                    <textarea id="description" name="description" required minlength="15" maxlength="2000"
                              placeholder="Piemēram: nometnes detaļu logs neatveras, kad nospiežu pogu..."<?= invalidAttr($errors,'description') ?>><?= h($values['description']) ?></textarea>
                    <?= errorFor($errors,'description') ?>
                    <small class="muted">Vismaz 15 rakstzīmes. Neievadi paroles vai sensitīvus personas datus.</small>
                </div>
                <div class="field">
                    <label for="steps_to_reproduce">Kā šo kļūdu atkārtot? (neobligāti)</label>
                    <textarea id="steps_to_reproduce" name="steps_to_reproduce" maxlength="1200"
                              placeholder="1. Atveru nometni. 2. Spiežu pieteikties. 3. ... "<?= invalidAttr($errors,'steps_to_reproduce') ?>><?= h($values['steps_to_reproduce']) ?></textarea>
                    <?= errorFor($errors,'steps_to_reproduce') ?>
                </div>
                <div class="field">
                    <label for="contact_email">E-pasts saziņai (neobligāti)</label>
                    <input type="email" id="contact_email" name="contact_email"
                           maxlength="254" value="<?= h($values['contact_email']) ?>"
                           autocomplete="email" placeholder="tavs@epasts.lv"<?= invalidAttr($errors,'contact_email') ?>>
                    <?= errorFor($errors,'contact_email') ?>
                </div>
                <p class="muted">Ziņojums tiek glabāts datubāzē un ir redzams administratoram. E-pasts ir neobligāts. Papildu informācija <a href="privatums.php#privatuma-politika" target="_blank" rel="noopener">privātuma politikā</a>.</p>
                <div class="actions">
                    <button id="bug-submit" type="submit">Nosūtīt ziņojumu</button>
                    <a href="<?= h($page) ?>">Atcelt</a>
                </div>
                <small class="status" id="bug-submit-status" role="status" aria-live="polite"></small>
            </div>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
<footer><div class="wrap">☀ Vasaras nometnes · Skolas projekts</div></footer>
<script>
(() => {
    const form = document.getElementById('bug-report-form');
    if (!form) return;
    const button = document.getElementById('bug-submit');
    const status = document.getElementById('bug-submit-status');
    const description = document.getElementById('description');
    function update() {
        const ready = description.value.trim().length >= 15 && form.checkValidity();
        button.disabled = !ready;
        button.classList.toggle('is-ready', ready);
        status.textContent = ready ? 'Ziņojums ir gatavs nosūtīšanai.' :
            'Apraksti problēmu vismaz 15 rakstzīmēs.';
    }
    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
})();
</script>
</body>
</html>
