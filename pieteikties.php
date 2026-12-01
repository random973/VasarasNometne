<?php
// Sākotnējā nometnes pieteikšanās forma (bez e-pasta un maksājumiem).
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

function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function len(string $v): int {
    return function_exists('mb_strlen') ? mb_strlen($v, 'UTF-8') : (int)preg_match_all('/./us', $v);
}
function validName(string $v): bool {
    return len($v) >= 2 && len($v) <= 120 &&
        preg_match('/\p{L}/u', $v) === 1 &&
        !preg_match('/[\x00-\x1F\x7F]/', $v);
}
function fieldError(array $errors, string $key): string {
    return isset($errors[$key]) ? '<small class="field-error" id="err_'.e($key).'">'.e($errors[$key]).'</small>' : '';
}
function invalidAttr(array $errors, string $key): string {
    return isset($errors[$key]) ? ' aria-invalid="true" aria-describedby="err_'.e($key).'"' : '';
}

$campId = filter_var($_GET['camp'] ?? null, FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]);
if ($campId === false || $campId === null) {
    http_response_code(404);
    exit('Nometne nav atrasta. <a href="index.php#nometnes">Atpakaļ</a>');
}

try {
    $stmt = mysqli_prepare($conn,
        'SELECT id,title,age_min,age_max,start_date,end_date,price,capacity,is_published
         FROM mm_camps WHERE id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $campId);
    mysqli_stmt_execute($stmt);
    $camp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
} catch (Throwable $ex) {
    error_log('Pieteikuma nometnes datu nolasīšana neizdevās.');
    http_response_code(503);
    exit('Nometnes dati pašlaik nav pieejami.');
}
if (!$camp || !(int)$camp['is_published']) {
    http_response_code(404);
    exit('Nometne nav pieejama. <a href="index.php#nometnes">Atpakaļ</a>');
}

$ready = true;
$occupied = 0;
try {
    $stmt = mysqli_prepare($conn,
        "SELECT COUNT(*) AS occupied FROM mm_applications
         WHERE camp_id = ? AND status IN ('jauns','apstiprinats')");
    mysqli_stmt_bind_param($stmt, 'i', $campId);
    mysqli_stmt_execute($stmt);
    $occupied = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['occupied'];
    mysqli_stmt_close($stmt);
} catch (Throwable $ex) {
    error_log('Pieteikumu tabulas nolasīšana neizdevās.');
    $ready = false;
}
$remaining = max(0, (int)$camp['capacity'] - $occupied);
$open = $ready && $remaining > 0 && $camp['start_date'] >= date('Y-m-d');

if (empty($_SESSION['mm_signup_csrf'])) {
    $_SESSION['mm_signup_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['mm_signup_csrf'];
$flash = $_SESSION['mm_signup_done'] ?? null;
unset($_SESSION['mm_signup_done']);
$success = is_array($flash) && (int)($flash['camp_id'] ?? 0) === (int)$campId && 
    !empty($flash['reference']) && $_SERVER['REQUEST_METHOD'] === 'GET';

$keys = ['guardian_name','guardian_email','guardian_phone','child_name','child_age','care_notes'];
$values = array_fill_keys($keys, '');
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        exit('Drošības tokens nav derīgs. Pārlādē lapu un mēģini vēlreiz.');
    }
    if (!$open) {
        $errors['general'] = 'Pieteikšanās šai nometnei nav pieejama vai nav brīvu vietu.';
    } else {
        foreach ($keys as $key) {
            $values[$key] = is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
        }
        $values['guardian_email'] = strtolower($values['guardian_email']);
        if (!validName($values['guardian_name'])) {
            $errors['guardian_name'] = 'Ievadi vecāka vai aizbildņa vārdu un uzvārdu (2–120 rakstzīmes).';
        }
        if (!filter_var($values['guardian_email'], FILTER_VALIDATE_EMAIL) ||
            len($values['guardian_email']) > 254) {
            $errors['guardian_email'] = 'Ievadi derīgu e-pasta adresi.';
        }
        $phone = $values['guardian_phone'];
        $digits = preg_replace('/\D/', '', $phone);
        if (len($phone) > 40 || !preg_match('/^\+?[0-9 ()-]{8,40}$/D', $phone) ||
            strlen($digits) < 8 || strlen($digits) > 15) {
            $errors['guardian_phone'] = 'Ievadi derīgu tālruņa numuru (8–15 cipari).';
        }
        if (!validName($values['child_name'])) {
            $errors['child_name'] = 'Ievadi bērna vārdu un uzvārdu (2–120 rakstzīmes).';
        }
        $age = filter_var($values['child_age'], FILTER_VALIDATE_INT);
        if ($age === false || $age < (int)$camp['age_min'] ||
            $age > (int)$camp['age_max'] || $age > 120) {
            $errors['child_age'] = 'Bērna vecumam jābūt '.$camp['age_min'].'–'.$camp['age_max'].' gadi.';
        }
        if (len($values['care_notes']) > 600 ||
            preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $values['care_notes'])) {
            $errors['care_notes'] = 'Norādi ne vairāk kā 600 rakstzīmes bez vadības simboliem.';
        }
        if (($_POST['guardian_confirm'] ?? '') !== '1') {
            $errors['guardian_confirm'] = 'Apstiprini, ka esi bērna likumiskais pārstāvis.';
        }
        if (($_POST['privacy_ack'] ?? '') !== '1') {
            $errors['privacy_ack'] = 'Iepazīsties ar privātuma informāciju.';
        }
        if (!empty($_POST['website'] ?? '')) { // slēpts pretspama lauks
            $errors['general'] = 'Neizdevās apstrādāt pieteikumu.';
        }
        if ((int)($_SESSION['mm_signup_last_submit'] ?? 0) > time() - 20) {
            $errors['general'] = 'Pirms nākamā pieteikuma uzgaidi dažas sekundes.';
        }

        if (!$errors) {
            try {
                mysqli_begin_transaction($conn);
                // Camp row lock serializes concurrent signups and admin status changes.
                $stmt = mysqli_prepare($conn,
                    'SELECT capacity,age_min,age_max,start_date,is_published
                     FROM mm_camps WHERE id = ? FOR UPDATE');
                mysqli_stmt_bind_param($stmt, 'i', $campId);
                mysqli_stmt_execute($stmt);
                $lockedCamp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                mysqli_stmt_close($stmt);

                if (!$lockedCamp || !(int)$lockedCamp['is_published'] ||
                    $lockedCamp['start_date'] < date('Y-m-d') ||
                    $age < (int)$lockedCamp['age_min'] || $age > (int)$lockedCamp['age_max']) {
                    throw new DomainException('Šai nometnei pieteikšanās ir slēgta.');
                }

                $stmt = mysqli_prepare($conn,
                    "SELECT COUNT(*) AS used FROM mm_applications
                     WHERE camp_id = ? AND status IN ('jauns','apstiprinats')");
                mysqli_stmt_bind_param($stmt, 'i', $campId);
                mysqli_stmt_execute($stmt);
                $used = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['used'];
                mysqli_stmt_close($stmt);
                if ($used >= (int)$lockedCamp['capacity']) {
                    throw new DomainException('Diemžēl visas nometnes vietas jau ir aizņemtas.');
                }

                $stmt = mysqli_prepare($conn,
                    'INSERT INTO mm_applications
                     (camp_id,guardian_name,guardian_email,guardian_phone,
                      child_name,child_age,care_notes)
                     VALUES (?,?,?,?,?,?,?)');
                $notes = $values['care_notes'] === '' ? null : $values['care_notes'];
                mysqli_stmt_bind_param($stmt,'issssis',
                    $campId,$values['guardian_name'],$values['guardian_email'],
                    $values['guardian_phone'],$values['child_name'],$age,$notes);
                mysqli_stmt_execute($stmt);
                $newId = mysqli_insert_id($conn);
                mysqli_stmt_close($stmt);
                mysqli_commit($conn);

                $_SESSION['mm_signup_last_submit'] = time();
                $_SESSION['mm_signup_done'] = ['camp_id' => $campId, 'reference' => $newId];
                $_SESSION['mm_signup_csrf'] = bin2hex(random_bytes(32));
                header('Location: pieteikties.php?camp='.$campId, true, 303);
                exit;
            } catch (DomainException $ex) {
                mysqli_rollback($conn);
                $errors['general'] = $ex->getMessage();
            } catch (mysqli_sql_exception $ex) {
                mysqli_rollback($conn);
                $errors['general'] = (int)$ex->getCode() === 1062 ?
                    'Šim bērnam ar norādīto e-pastu pieteikums šajā nometnē jau ir reģistrēts.' :
                    'Pieteikumu neizdevās saglabāt. Mēģini vēlreiz vēlāk.';
                error_log('Nometnes pieteikuma saglabāšana neizdevās: '.$ex->getCode());
            } catch (Throwable $ex) {
                mysqli_rollback($conn);
                $errors['general'] = 'Pieteikumu neizdevās saglabāt. Mēģini vēlreiz vēlāk.';
                error_log('Nometnes pieteikuma kļūda: '.get_class($ex));
            }
        }
        // Atjauno atlikumu pēc nesekmīgas vai paralēlas iesniegšanas.
        try {
            $stmt = mysqli_prepare($conn,
                "SELECT COUNT(*) AS occupied FROM mm_applications
                 WHERE camp_id=? AND status IN ('jauns','apstiprinats')");
            mysqli_stmt_bind_param($stmt,'i',$campId);
            mysqli_stmt_execute($stmt);
            $occupied = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['occupied'];
            mysqli_stmt_close($stmt);
            $remaining = max(0,(int)$camp['capacity']-$occupied);
            $open = $remaining > 0 && $camp['start_date'] >= date('Y-m-d');
        } catch (Throwable $ex) {
            $open = false;
        }
    }
}
?>
<!doctype html>
<html lang="lv">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pieteikties — <?= e($camp['title']) ?> | Vasaras nometnes</title>
<style>
:root{--red:#ce3926;--orange:#f97316;--ink:#24242b;--line:#e8e2dd;--muted:#626773;--bg:#fffaf6}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.6 system-ui,"Segoe UI",Arial,sans-serif}
a{color:#a83222}header{background:#fff;border-bottom:1px solid var(--line)}.wrap{width:min(860px,calc(100% - 32px));margin:auto}
header .wrap{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;padding:18px 0}
.brand{font-weight:800;color:var(--ink);text-decoration:none}.brand span{color:var(--red)}
main{padding:32px 0 60px}h1{font-size:clamp(1.75rem,4vw,2.5rem);line-height:1.2;margin:0 0 12px}
h2{font-size:1.25rem;margin:0 0 16px}.muted{color:var(--muted);margin:0 0 18px}
.panel{background:#fff;border:1px solid var(--line);padding:clamp(18px,4vw,32px);border-radius:18px;margin-top:20px}
.facts{display:flex;flex-wrap:wrap;gap:10px;margin-bottom:6px}.fact{background:#fff0e7;border-radius:8px;padding:7px 11px;font-size:.9rem}
.grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.field{margin-bottom:18px}label{display:block;font-weight:700;font-size:.91rem;margin-bottom:6px}
input:not([type=checkbox]),textarea{font:inherit;width:100%;max-width:100%;border:1px solid #c9cace;border-radius:10px;padding:11px;background:#fff;color:var(--ink)}
textarea{min-height:100px;resize:vertical}input[aria-invalid=true],textarea[aria-invalid=true]{border-color:#bd2d24}
.field-error{color:#a2211a;font-size:.85rem;display:block;margin-top:5px}
.checkbox{display:flex;align-items:flex-start;gap:9px;font-weight:500;margin:12px 0}
.checkbox input{margin:5px 0 0;flex-shrink:0;accent-color:var(--orange)}
button{font:inherit;cursor:pointer;font-weight:750;border:0;color:white;background:linear-gradient(115deg,var(--red),var(--orange));border-radius:11px;padding:12px 20px}
button:disabled{background:#bdbdbd;cursor:not-allowed}
/* Pieteikuma pogai ir īsta gatavības indikācija: pelēka, kamēr forma nav derīga. */
.application-submit{background:#d5d0cb;color:#535057;cursor:default;transition:background .16s,box-shadow .16s}
.application-submit.is-ready{background:linear-gradient(115deg,var(--red),var(--orange));color:#fff;cursor:pointer;box-shadow:0 6px 18px rgba(206,57,38,.22)}
.application-submit.is-ready:hover{filter:brightness(1.05)}
.application-submit:disabled{background:#d5d0cb;color:#535057;cursor:not-allowed;box-shadow:none}
.application-submit-status{display:block;color:var(--muted);font-size:.87rem;max-width:530px}
.application-submit-status.is-ready{color:#267348}
a:focus-visible,button:focus-visible,input:focus-visible,textarea:focus-visible{outline:3px solid var(--orange);outline-offset:3px}
.notice{padding:14px 18px;border-radius:10px;background:#fff0e7;border:1px solid #e7b99f;margin:15px 0}
.notice.error{background:#fff2f1;border-color:#d7918e;color:#8f211c}
.notice.success{background:#ecf9f0;border-color:#95d3ab;color:#225e37}
.honeypot{position:absolute;left:-10000px;width:1px;height:1px;overflow:hidden}
.actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap;margin-top:20px}
@media(max-width:600px){.grid{grid-template-columns:1fr}}
</style>
<noscript><style>.application-submit:not(:disabled){background:linear-gradient(115deg,var(--red),var(--orange));color:#fff;cursor:pointer}</style></noscript>
</head>
<body>
<header><div class="wrap"><a class="brand" href="index.php#nometnes"><span>☀</span> Vasaras nometnes</a><a href="index.php#nometnes">← Atpakaļ uz nometnēm</a><a href="zinot_kludu.php?page=pieteikties.php%3Fcamp%3D<?= (int)$campId ?>">🐛 Ziņot par kļūdu</a></div></header>
<main class="wrap">
    <p class="muted">Pieteikšanās nometnei</p>
    <h1><?= e($camp['title']) ?></h1>
    <div class="facts">
        <span class="fact"><?= e(date('d.m.Y',strtotime($camp['start_date']))) ?>–<?= e(date('d.m.Y',strtotime($camp['end_date']))) ?></span>
        <span class="fact"><?= (int)$camp['age_min'] ?>–<?= (int)$camp['age_max'] ?> gadi</span>
        <span class="fact"><?= e(number_format((float)$camp['price'],2,',',' ')) ?> €</span>
        <span class="fact"><?= $ready ? $remaining.' brīvas vietas' : 'Vietu skaits nav pieejams' ?></span>
    </div>

    <div class="notice"><strong>Skolas projekta prototips.</strong> Kamēr nav apstiprināta datu pārziņa, glabāšanas termiņi un droša izvietošana, izmanto tikai izdomātus testa personas un veselības datus. Šī nav galīga dalībnieka anketa vai līgums.</div>

    <?php if ($success): ?>
        <div class="notice success" role="status">
            <strong>Pieteikums saņemts!</strong>
            <p>Numurs: #<?= (int)$flash['reference'] ?>. Statuss: <strong>Jauns (gaida izskatīšanu)</strong>.</p>
            <p>Administrators izvērtēs pieteikumu. Automātisks e-pasts vai rēķins šobrīd netiek sūtīts.</p>
        </div>
    <?php else: ?>
        <?php if (!$ready): ?><div class="notice error" role="alert">Pieteikšanās sistēma vēl nav uzstādīta. Administratoram jāizpilda database/002_applications.sql.</div><?php endif; ?>
        <?php if ($ready && !$open): ?><div class="notice error" role="status">Pieteikšanās nav pieejama: nometne ir sākusies vai visas vietas aizņemtas.</div><?php endif; ?>
        <?php if ($errors): ?><div class="notice error" role="alert">
            <strong>Pārbaudi pieteikumu:</strong>
            <?php if (isset($errors['general'])): ?><p><?= e($errors['general']) ?></p><?php endif; ?>
            <p>Kļūdas ir norādītas arī pie attiecīgajiem laukiem.</p>
        </div><?php endif; ?>

        <?php if ($open): ?>
        <form method="post" action="pieteikties.php?camp=<?= (int)$campId ?>">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
            <div class="honeypot" aria-hidden="true"><label for="website">Atstāj tukšu</label><input tabindex="-1" autocomplete="off" id="website" name="website"></div>
            <section class="panel">
                <h2>1. Vecāks vai aizbildnis</h2>
                <div class="field"><label for="guardian_name">Vārds un uzvārds *</label>
                    <input id="guardian_name" name="guardian_name" maxlength="120" autocomplete="name" required value="<?= e($values['guardian_name']) ?>"<?= invalidAttr($errors,'guardian_name') ?>>
                    <?= fieldError($errors,'guardian_name') ?></div>
                <div class="grid">
                    <div class="field"><label for="guardian_email">E-pasts *</label>
                        <input id="guardian_email" type="email" name="guardian_email" maxlength="254" autocomplete="email" required value="<?= e($values['guardian_email']) ?>"<?= invalidAttr($errors,'guardian_email') ?>>
                        <?= fieldError($errors,'guardian_email') ?></div>
                    <div class="field"><label for="guardian_phone">Tālrunis *</label>
                        <input id="guardian_phone" type="tel" name="guardian_phone" maxlength="40" autocomplete="tel" required value="<?= e($values['guardian_phone']) ?>"<?= invalidAttr($errors,'guardian_phone') ?>>
                        <?= fieldError($errors,'guardian_phone') ?></div>
                </div>
            </section>

            <section class="panel">
                <h2>2. Bērns</h2>
                <div class="grid">
                    <div class="field"><label for="child_name">Bērna vārds un uzvārds *</label>
                        <input id="child_name" name="child_name" maxlength="120" required value="<?= e($values['child_name']) ?>"<?= invalidAttr($errors,'child_name') ?>>
                        <?= fieldError($errors,'child_name') ?></div>
                    <div class="field"><label for="child_age">Vecums nometnes sākumā *</label>
                        <input type="number" id="child_age" name="child_age" min="<?= (int)$camp['age_min'] ?>" max="<?= (int)$camp['age_max'] ?>" required value="<?= e($values['child_age']) ?>"<?= invalidAttr($errors,'child_age') ?>>
                        <?= fieldError($errors,'child_age') ?></div>
                </div>
                <div class="field"><label for="care_notes">Alerģijas, uztura vai citi būtiski aprūpes nosacījumi (neobligāti)</label>
                    <textarea id="care_notes" name="care_notes" maxlength="600" placeholder="Ja nav, atstāj tukšu."<?= invalidAttr($errors,'care_notes') ?>><?= e($values['care_notes']) ?></textarea>
                    <p class="muted">Ieraksti tikai to, kas nometnes organizētājam nepieciešams bērna drošībai. Šie dati būs redzami tikai autorizētam administratoram.</p>
                    <?= fieldError($errors,'care_notes') ?></div>
            </section>

            <section class="panel">
                <h2>3. Apstiprinājumi</h2>
                <label class="checkbox"><input type="checkbox" name="guardian_confirm" value="1" required <?= ($_POST['guardian_confirm'] ?? '') === '1' ? 'checked' : '' ?>>
                    Apliecinu, ka esmu bērna likumiskais pārstāvis un informācija ir pareiza.</label>
                <?= fieldError($errors,'guardian_confirm') ?>
                <label class="checkbox"><input type="checkbox" name="privacy_ack" value="1" required <?= ($_POST['privacy_ack'] ?? '') === '1' ? 'checked' : '' ?>>
                    Esmu iepazinies ar <a href="privatums.php#privatuma-politika" target="_blank" rel="noopener">privātuma informāciju</a>.</label>
                <?= fieldError($errors,'privacy_ack') ?>
                <p class="muted">Pēc iesniegšanas pieteikums gaida apstiprināšanu. E-pasts un maksājuma informācija pagaidām netiek nosūtīti.</p>
                <div class="actions">
                    <button class="application-submit" type="submit" id="application-submit"
                            aria-describedby="application-submit-status">
                        Iesniegt pieteikumu
                    </button>
                    <a href="index.php#nometnes">Atcelt</a>
                </div>
                <small class="application-submit-status" id="application-submit-status" role="status" aria-live="polite">
                    Aizpildi obligātos laukus un apstiprini abas izvēles.
                </small>
                <noscript><p class="muted">JavaScript nav ieslēgts. Formu joprojām vari nosūtīt; nepieciešamie lauki tiks pārbaudīti serverī.</p></noscript>
            </section>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
<script>
(() => {
    const form = document.querySelector('form[action^="pieteikties.php?camp="]');
    if (!form) return;

    const submit = document.getElementById('application-submit');
    const status = document.getElementById('application-submit-status');
    const input = name => form.elements.namedItem(name);
    const guardian = input('guardian_confirm');
    const privacy = input('privacy_ack');
    const requiredNames = [
        'guardian_name', 'guardian_email', 'guardian_phone',
        'child_name', 'child_age'
    ];

    function updateSubmitState() {
        const required = requiredNames.map(input);
        const filled = required.every(field => field && field.value.trim().length > 0);
        const basicValidity = required.every(field => field && field.checkValidity());
        const guardianName = input('guardian_name').value.trim();
        const childName = input('child_name').value.trim();
        const namesValid = guardianName.length >= 2 && childName.length >= 2;
        const phone = input('guardian_phone').value.trim();
        const digits = phone.replace(/\D/g, '');
        const phoneValid = /^\+?[0-9 ()-]{8,40}$/.test(phone) &&
            digits.length >= 8 && digits.length <= 15;
        const care = input('care_notes');
        const careValid = care && care.checkValidity();
        const checked = guardian.checked && privacy.checked;
        const valid = filled && basicValidity && namesValid && phoneValid && careValid;
        const ready = valid && checked && form.checkValidity();

        submit.disabled = !ready;
        submit.classList.toggle('is-ready', ready);
        status.classList.toggle('is-ready', ready);

        if (!filled) {
            status.textContent = 'Aizpildi visus obligātos laukus, lai iesniegtu pieteikumu.';
        } else if (!valid) {
            status.textContent = 'Pārbaudi ievadītos datus (vārdi, e-pasts, tālrunis un vecums).';
        } else if (!guardian.checked && !privacy.checked) {
            status.textContent = 'Atzīmē abas apstiprinājuma izvēles.';
        } else if (!guardian.checked) {
            status.textContent = 'Apstiprini, ka esi bērna likumiskais pārstāvis.';
        } else if (!privacy.checked) {
            status.textContent = 'Apstiprini, ka esi iepazinies ar privātuma informāciju.';
        } else {
            status.textContent = 'Pieteikums ir gatavs iesniegšanai.';
        }
    }

    form.addEventListener('input', updateSubmitState);
    form.addEventListener('change', updateSubmitState);
    updateSubmitState();
})();
</script>
</body>
</html>
