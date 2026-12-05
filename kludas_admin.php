<?php
// Administrācijas kļūdu ziņojumu saraksts (H3).
ini_set('display_errors', '0');
header('Cache-Control: private, no-store, max-age=0');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
session_start();
if (empty($_SESSION['lietotajs'])) {
    header('Location: login.php');
    exit;
}
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
require __DIR__ . '/db.php';

function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function validId($value): int {
    $id=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    return ($id===false || $id===null) ? 0 : $id;
}
function textLength(string $s): int {
    return function_exists('mb_strlen') ? mb_strlen($s,'UTF-8') : (int)preg_match_all('/./us',$s);
}
$statuses = ['jauns'=>'Jauns','izskatisana'=>'Izskatīšanā','atrisinats'=>'Atrisināts'];
$categories = [
    'funkcionalitate'=>'Funkcionalitāte','izskats'=>'Dizains',
    'pieejamiba'=>'Pieejamība','cits'=>'Cits'
];
$filter = is_string($_GET['status'] ?? null) &&
    (in_array($_GET['status'], ['visi','neatrisinati'], true) || isset($statuses[$_GET['status']]))
    ? $_GET['status'] : 'visi';
if (empty($_SESSION['mm_bug_admin_csrf'])) {
    $_SESSION['mm_bug_admin_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['mm_bug_admin_csrf'];
$errors=[];
$message = $_SESSION['mm_bug_admin_flash'] ?? '';
unset($_SESSION['mm_bug_admin_flash']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        exit('Nederīgs CSRF tokens. Pārlādē lapu.');
    }
    $id = validId($_POST['report_id'] ?? null);
    $action = $_POST['action'] ?? '';
    if (!$id || !is_string($action) || !in_array($action, ['save','delete'],true)) {
        $errors[]='Nederīgs ziņojums vai darbība.';
    } else {
        try {
            $stmt=mysqli_prepare($conn,'SELECT id FROM mm_bug_reports WHERE id=?');
            mysqli_stmt_bind_param($stmt,'i',$id);
            mysqli_stmt_execute($stmt);
            $found=mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            if (!$found) throw new DomainException('Ziņojums vairs nav pieejams.');

            if ($action === 'delete') {
                $stmt=mysqli_prepare($conn,'DELETE FROM mm_bug_reports WHERE id=?');
                mysqli_stmt_bind_param($stmt,'i',$id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $_SESSION['mm_bug_admin_flash']='Ziņojums #'.$id.' dzēsts.';
            } else {
                $status=$_POST['new_status'] ?? null;
                $note=is_string($_POST['admin_note'] ?? null) ? trim($_POST['admin_note']) : '';
                if (!is_string($status) || !isset($statuses[$status])) {
                    throw new DomainException('Nederīgs statuss.');
                }
                if (textLength($note)>1200 || strlen($note)>4800) {
                    throw new DomainException('Administratora piezīmes ir pārāk garas (maks. 1200 rakstzīmes).');
                }
                $noteValue = $note === '' ? null : $note;
                $stmt=mysqli_prepare($conn,
                    "UPDATE mm_bug_reports
                     SET status=?, admin_note=?,
                         resolved_at=CASE
                             WHEN ?='atrisinats' THEN COALESCE(resolved_at,NOW())
                             ELSE NULL
                         END
                     WHERE id=?");
                mysqli_stmt_bind_param($stmt,'sssi',$status,$noteValue,$status,$id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                $_SESSION['mm_bug_admin_flash']='Ziņojums #'.$id.' saglabāts.';
            }
            $returnFilter = is_string($_POST['return_status'] ?? null) &&
                (in_array($_POST['return_status'], ['visi','neatrisinati'], true) ||
                 isset($statuses[$_POST['return_status']]))
                ? $_POST['return_status'] : 'visi';
            header('Location: kludas_admin.php?status='.rawurlencode($returnFilter),true,303);
            exit;
        } catch (DomainException $ex) {
            $errors[]=$ex->getMessage();
        } catch (Throwable $ex) {
            error_log('Bug report admin operation failed: '.get_class($ex));
            $errors[]='Darbība neizdevās. Pārbaudi datubāzi.';
        }
    }
}

$counts=['jauns'=>0,'izskatisana'=>0,'atrisinats'=>0];
$reports=[];$dbReady=true;
try {
    $result=mysqli_query($conn,'SELECT status,COUNT(*) AS n FROM mm_bug_reports GROUP BY status');
    while ($row=mysqli_fetch_assoc($result)) {
        if (array_key_exists($row['status'],$counts)) $counts[$row['status']]=(int)$row['n'];
    }
    $stmt=mysqli_prepare($conn,
        "SELECT id,category,page_path,description,steps_to_reproduce,
                contact_email,status,admin_note,created_at,updated_at,resolved_at
         FROM mm_bug_reports
         WHERE (?='visi' OR (?='neatrisinati' AND status<>'atrisinats') OR status=?)
         ORDER BY FIELD(status,'jauns','izskatisana','atrisinats'),created_at DESC,id DESC
         LIMIT 200");
    mysqli_stmt_bind_param($stmt,'sss',$filter,$filter,$filter);
    mysqli_stmt_execute($stmt);
    $result=mysqli_stmt_get_result($stmt);
    while ($row=mysqli_fetch_assoc($result)) $reports[]=$row;
    mysqli_stmt_close($stmt);
} catch (Throwable $ex) {
    $dbReady=false;
    error_log('Bug reports list unavailable: '.get_class($ex));
}
?>
<!doctype html>
<html lang="lv">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Kļūdu ziņojumi | Nometņu administrācija</title>
<style>
:root{--ink:#24242b;--muted:#626773;--line:#e7e2dc;--bg:#faf7f3;--orange:#f97316;--red:#c92b26}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 system-ui,"Segoe UI",Arial,sans-serif}
header{background:#191b23;color:#fff;padding:18px 0}header a{color:#fff}.wrap{width:min(1160px,calc(100% - 32px));margin:auto}
header .wrap{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:16px}
main{padding:32px 0 70px}h1{font-size:clamp(1.7rem,4vw,2.5rem);margin:0 0 8px}h2{font-size:1.3rem}
.panel,.card,.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px}
.muted{color:var(--muted);font-size:.92rem}.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:20px 0}
.stat strong{display:block;font-size:2rem}.filters{display:flex;gap:12px;align-items:end;flex-wrap:wrap}
label{display:block;font-size:.88rem;font-weight:700;margin-bottom:6px}
input,select,textarea,button{font:inherit}
select,textarea{width:100%;border:1px solid #c9c9d0;border-radius:9px;padding:10px;background:#fff;color:var(--ink)}
select{min-width:170px}textarea{resize:vertical;min-height:75px}
button{border:0;border-radius:9px;padding:10px 15px;cursor:pointer;background:linear-gradient(120deg,var(--red),var(--orange));color:#fff;font-weight:750}
button:disabled{background:#eee9e4;color:#746b65;cursor:not-allowed}
button.is-ready{box-shadow:0 5px 16px rgba(205,78,35,.18)}
.danger{background:#fff0ee;color:#aa2d25}
.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,360px),1fr));gap:16px;margin-top:18px}
.card{min-width:0}.card h3{margin:0 0 12px}.card p{margin:8px 0;overflow-wrap:anywhere}
.card .content{white-space:pre-wrap;overflow-wrap:anywhere;background:#fffaf6;border-radius:9px;padding:12px;margin:8px 0 14px}
.badge{font-size:.83rem;font-weight:750;border-radius:7px;padding:4px 8px;display:inline-block}
.jauns{background:#fff1dd;color:#85500f}.izskatisana{background:#e5f0ff;color:#275d8c}.atrisinats{background:#e6f8ea;color:#1f713e}
.form-group{margin:16px 0}.save-status{display:block;color:var(--muted);font-size:.8rem;margin-top:7px}
.notice{padding:12px 15px;margin:14px 0;border-radius:10px;background:#eff9f1;color:#20663c}
.notice.error{background:#fff0ef;color:#a52a21}.delete{margin-top:12px}
a:focus-visible,button:focus-visible,textarea:focus-visible,select:focus-visible{outline:3px solid var(--orange);outline-offset:3px}
@media(max-width:700px){.stats{grid-template-columns:repeat(2,1fr)}}
</style>
</head>
<body>
<header><div class="wrap"><strong>☀ Kļūdu ziņojumi</strong><nav aria-label="Administrācijas navigācija"><a href="administracija.php">Administrācija</a> · <a href="pieteikumi_admin.php">Pieteikumi</a> · <a href="index.php">Publiskā lapa</a> · <a href="login.php?logout=1">Iziet</a></nav></div></header>
<main class="wrap">
    <h1>Lietotāju ziņojumi 🐛</h1>
    <p class="muted">Lietotāju iesūtītie kļūdu ziņojumi. Šī lapa ir pieejama tikai administratoram; e-pasti netiek sūtīti.</p>
    <?php if ($message): ?><div class="notice" role="status"><?= h($message) ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="notice error" role="alert"><?= h($error) ?></div><?php endforeach; ?>
    <?php if (!$dbReady): ?>
        <div class="notice error" role="alert">Kļūdu ziņojumu tabula vēl nav pieejama. Izpildi <code>database/003_bug_reports.sql</code> phpMyAdmin.</div>
    <?php else: ?>
        <section class="stats" aria-label="Ziņojumu statistika">
            <div class="stat"><span>Kopā</span><strong><?= array_sum($counts) ?></strong></div>
            <div class="stat"><span>Jauni</span><strong><?= $counts['jauns'] ?></strong></div>
            <div class="stat"><span>Izskatīšanā</span><strong><?= $counts['izskatisana'] ?></strong></div>
            <div class="stat"><span>Atrisināti</span><strong><?= $counts['atrisinats'] ?></strong></div>
        </section>

        <section class="panel">
            <h2>Filtrēt ziņojumus</h2>
            <form class="filters" method="get">
                <div><label for="status">Statuss</label><select name="status" id="status">
                    <option value="visi" <?= $filter==='visi'?'selected':'' ?>>Visi</option>
                    <option value="neatrisinati" <?= $filter==='neatrisinati'?'selected':'' ?>>Neatrisināti</option>
                    <?php foreach ($statuses as $key=>$label): ?>
                        <option value="<?= h($key) ?>" <?= $filter===$key?'selected':'' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select></div>
                <button type="submit">Filtrēt</button>
            </form>
        </section>

        <h2>Ziņojumu saraksts</h2>
        <p class="muted">Rādīti līdz 200 ziņojumiem atbilstoši filtram (jaunie pirmie). Pilnais skaits redzams statistikā.</p>
        <?php if (!$reports): ?><div class="panel muted">Šobrīd nav šādu ziņojumu.</div><?php endif; ?>
        <div class="cards">
            <?php foreach ($reports as $report): $id=(int)$report['id']; ?>
                <article class="card">
                    <h3>#<?= $id ?> · <?= h($categories[$report['category']] ?? 'Cits') ?></h3>
                    <p><span class="badge <?= h($report['status']) ?>"><?= h($statuses[$report['status']] ?? 'Nezināms') ?></span></p>
                    <p class="muted">Iesniegts: <?= h($report['created_at']) ?> · Atjaunots: <?= h($report['updated_at']) ?></p>
                    <p><strong>Lapa:</strong> <?= h($report['page_path']) ?></p>
                    <p><strong>Problēma:</strong></p>
                    <div class="content"><?= h($report['description']) ?></div>
                    <?php if ($report['steps_to_reproduce']): ?>
                        <details><summary>Atkārtošanas soļi</summary><div class="content"><?= h($report['steps_to_reproduce']) ?></div></details>
                    <?php endif; ?>
                    <?php if ($report['contact_email']): ?>
                        <p><strong>Saziņas e-pasts:</strong>
                            <a href="mailto:<?= h($report['contact_email']) ?>"><?= h($report['contact_email']) ?></a></p>
                    <?php else: ?><p class="muted">Saziņas e-pasts nav norādīts.</p><?php endif; ?>

                    <form class="report-edit" method="post">
                        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="report_id" value="<?= $id ?>">
                        <input type="hidden" name="return_status" value="<?= h($filter) ?>">
                        <div class="form-group">
                            <label for="report_status_<?= $id ?>">Statuss</label>
                            <select name="new_status" id="report_status_<?= $id ?>">
                                <?php foreach ($statuses as $key=>$label): ?>
                                    <option value="<?= h($key) ?>" <?= $report['status']===$key?'selected':'' ?>><?= h($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="report_note_<?= $id ?>">Administratora piezīme (neobligāti)</label>
                            <textarea name="admin_note" id="report_note_<?= $id ?>" maxlength="1200"
                                      placeholder="Piemēram: salabots 2026-12-01; pārbaudīts mobilajā skatā"><?= h($report['admin_note'] ?? '') ?></textarea>
                        </div>
                        <button class="report-save" type="submit">Saglabāt izmaiņas</button>
                        <small class="save-status" role="status" aria-live="polite"></small>
                    </form>
                    <form class="delete" method="post"
                          onsubmit="return confirm('Neatgriezeniski dzēst kļūdas ziņojumu #<?= $id ?>?');">
                        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="report_id" value="<?= $id ?>">
                        <input type="hidden" name="return_status" value="<?= h($filter) ?>">
                        <button class="danger" type="submit">Dzēst ziņojumu</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
<script>
(() => {
    document.querySelectorAll('.report-edit').forEach(form => {
        const status = form.elements.namedItem('new_status');
        const note = form.elements.namedItem('admin_note');
        const button = form.querySelector('.report-save');
        const caption = form.querySelector('.save-status');
        const initial = {status:status.value,note:note.value.trim()};
        function update() {
            const changed=status.value!==initial.status || note.value.trim()!==initial.note;
            const ready=changed && note.value.length<=1200;
            button.disabled=!ready;
            button.classList.toggle('is-ready',ready);
            caption.textContent=ready?'Izmaiņas gatavas saglabāšanai.':'Nav nesaglabātu izmaiņu.';
        }
        form.addEventListener('input',update);
        form.addEventListener('change',update);
        update();
    });
})();
</script>
</body>
</html>
