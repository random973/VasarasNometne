<?php
// Administrācijas pieteikumu saraksts un izskatīšana (bez SMTP/rēķiniem).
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
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function positiveId($value): int {
    $v = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
    return $v === false || $v === null ? 0 : $v;
}
function statusLabel(string $status): string {
    return ['jauns'=>'Jauns','apstiprinats'=>'Apstiprināts','noraidits'=>'Noraidīts'][$status] ?? 'Nezināms';
}
if (empty($_SESSION['mm_app_admin_csrf'])) {
    $_SESSION['mm_app_admin_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['mm_app_admin_csrf'];
$allowedStatuses = ['visi','jauns','apstiprinats','noraidits'];
$filterStatus = is_string($_GET['status'] ?? null) && in_array($_GET['status'],$allowedStatuses,true)
    ? $_GET['status'] : 'visi';
$filterCamp = positiveId($_GET['camp'] ?? null);
$errors = [];
$message = $_SESSION['mm_app_admin_flash'] ?? '';
unset($_SESSION['mm_app_admin_flash']);
$ready = true;

// Statusa maiņas ir vienīgā šīs lapas rakstīšanas darbība.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!is_string($_POST['csrf'] ?? null) || !hash_equals($csrf, $_POST['csrf'])) {
        http_response_code(403);
        exit('Nederīgs CSRF tokens.');
    }
    $id = positiveId($_POST['application_id'] ?? null);
    $status = $_POST['new_status'] ?? null;
    if (!$id || !is_string($status) || !in_array($status,['jauns','apstiprinats','noraidits'],true)) {
        $errors[] = 'Nederīgs pieteikums vai statuss.';
    } else {
        try {
            // Pirmā nolasīšana tikai nometnes ID noskaidrošanai.
            // Katra izmaiņa bloķē nometnes rindu tāpat kā publiskā pieteikšanās.
            $stmt = mysqli_prepare($conn,'SELECT camp_id FROM mm_applications WHERE id=?');
            mysqli_stmt_bind_param($stmt,'i',$id);
            mysqli_stmt_execute($stmt);
            $ref = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            if (!$ref) throw new DomainException('Pieteikums nav atrasts.');

            mysqli_begin_transaction($conn);
            $campId = (int)$ref['camp_id'];
            $stmt = mysqli_prepare($conn,'SELECT capacity FROM mm_camps WHERE id=? FOR UPDATE');
            mysqli_stmt_bind_param($stmt,'i',$campId);
            mysqli_stmt_execute($stmt);
            $lockedCamp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            if (!$lockedCamp) throw new DomainException('Nometne nav atrasta.');

            $stmt = mysqli_prepare($conn,'SELECT camp_id,status FROM mm_applications WHERE id=? FOR UPDATE');
            mysqli_stmt_bind_param($stmt,'i',$id);
            mysqli_stmt_execute($stmt);
            $lockedApp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            if (!$lockedApp || (int)$lockedApp['camp_id'] !== $campId) {
                throw new DomainException('Pieteikums ir mainījies. Atjauno lapu.');
            }
            $old = $lockedApp['status'];
            if ($old === 'noraidits' && $status !== 'noraidits') {
                $stmt = mysqli_prepare($conn,
                    "SELECT COUNT(*) AS occupied FROM mm_applications
                     WHERE camp_id=? AND status IN ('jauns','apstiprinats')");
                mysqli_stmt_bind_param($stmt,'i',$campId);
                mysqli_stmt_execute($stmt);
                $occupied = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($stmt))['occupied'];
                mysqli_stmt_close($stmt);
                if ($occupied >= (int)$lockedCamp['capacity']) {
                    throw new DomainException('Nometne ir pilna. Noraidīto pieteikumu nevar atjaunot.');
                }
            }
            if ($old !== $status) {
                $decidedAt = $status === 'jauns' ? null : date('Y-m-d H:i:s');
                $stmt = mysqli_prepare($conn,
                    'UPDATE mm_applications SET status=?,decided_at=? WHERE id=?');
                mysqli_stmt_bind_param($stmt,'ssi',$status,$decidedAt,$id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            mysqli_commit($conn);
            $_SESSION['mm_app_admin_flash'] = $old === $status ?
                'Statuss nav mainīts.' : 'Pieteikuma #'.$id.' statuss mainīts uz: '.statusLabel($status).'. E-pasts netika nosūtīts.';
            $backStatus = is_string($_POST['return_status'] ?? null) &&
                in_array($_POST['return_status'],$allowedStatuses,true) ? $_POST['return_status'] : 'visi';
            $backCamp = positiveId($_POST['return_camp'] ?? null);
            header('Location: pieteikumi_admin.php?'.
                http_build_query(['camp'=>$backCamp,'status'=>$backStatus]),true,303);
            exit;
        } catch (DomainException $ex) {
            try { mysqli_rollback($conn); } catch (Throwable $ignored) {}
            $errors[] = $ex->getMessage();
        } catch (Throwable $ex) {
            try { mysqli_rollback($conn); } catch (Throwable $ignored) {}
            error_log('Pieteikuma statusa maiņa neizdevās: '.get_class($ex));
            $errors[] = 'Neizdevās saglabāt statusu. Pārbaudi datubāzi.';
        }
    }
}

$camps = [];
$applications = [];
$overall = ['jauns'=>0,'apstiprinats'=>0,'noraidits'=>0];
$totalCount = 0;
try {
    mysqli_query($conn,'SELECT id FROM mm_applications LIMIT 0');
    $result = mysqli_query($conn,
        "SELECT c.id,c.title,c.capacity,c.start_date,c.is_published,
         COALESCE(SUM(CASE WHEN a.status IN ('jauns','apstiprinats') THEN 1 ELSE 0 END),0) AS occupied,
         COALESCE(SUM(CASE WHEN a.status='jauns' THEN 1 ELSE 0 END),0) AS waiting
         FROM mm_camps c LEFT JOIN mm_applications a ON a.camp_id=c.id
         GROUP BY c.id,c.title,c.capacity,c.start_date,c.is_published
         ORDER BY c.start_date,c.id");
    while ($row=mysqli_fetch_assoc($result)) $camps[]=$row;

    $result = mysqli_query($conn,
        'SELECT status,COUNT(*) AS n FROM mm_applications GROUP BY status');
    while ($row=mysqli_fetch_assoc($result)) {
        if (array_key_exists($row['status'],$overall)) $overall[$row['status']] = (int)$row['n'];
    }
    $totalCount=array_sum($overall);

    $stmt = mysqli_prepare($conn,
        "SELECT a.id,a.camp_id,a.guardian_name,a.guardian_email,a.guardian_phone,
           a.child_name,a.child_age,a.care_notes,a.status,a.created_at,a.decided_at,
           c.title AS camp_title
         FROM mm_applications a JOIN mm_camps c ON c.id=a.camp_id
         WHERE (?=0 OR a.camp_id=?) AND (?='visi' OR a.status=?)
         ORDER BY FIELD(a.status,'jauns','apstiprinats','noraidits'),a.created_at DESC,a.id DESC
         LIMIT 250");
    mysqli_stmt_bind_param($stmt,'iiss',$filterCamp,$filterCamp,$filterStatus,$filterStatus);
    mysqli_stmt_execute($stmt);
    $result=mysqli_stmt_get_result($stmt);
    while ($row=mysqli_fetch_assoc($result)) $applications[]=$row;
    mysqli_stmt_close($stmt);
} catch (Throwable $ex) {
    error_log('Pieteikumu sarakstu neizdevās ielādēt: '.get_class($ex));
    $ready=false;
}
?>
<!doctype html>
<html lang="lv">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pieteikumu pārvaldība | Vasaras nometnes</title>
<style>
:root{--ink:#24242b;--muted:#626773;--line:#e7e2dc;--bg:#faf7f3;--orange:#f97316;--red:#c92b26}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 system-ui,"Segoe UI",Arial,sans-serif}
header{background:#191b23;color:#fff;padding:18px 0}header a{color:#fff}.wrap{width:min(1160px,calc(100% - 32px));margin:0 auto}
header .wrap{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:16px}
main{padding:32px 0 60px}h1{margin:0 0 8px;font-size:clamp(1.7rem,4vw,2.5rem)}h2{font-size:1.4rem}
.muted{color:var(--muted);font-size:.92rem}.panel,.card,.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:18px}
.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:20px 0}.stat strong{display:block;font-size:2rem}
.summary{overflow-x:auto;margin:20px 0}.summary table{width:100%;border-collapse:collapse;min-width:550px}
th,td{text-align:left;padding:10px;border-bottom:1px solid var(--line);vertical-align:top}
th{background:#fff8f3}.filters{display:flex;flex-wrap:wrap;gap:12px;align-items:end}
label{display:block;font-size:.85rem;font-weight:700;margin-bottom:6px}
select,input,button{font:inherit}select{max-width:100%;min-width:180px;padding:10px;background:#fff;border:1px solid #c9c9d0;border-radius:9px}
button,.button{border:0;border-radius:9px;padding:10px 14px;cursor:pointer;background:linear-gradient(120deg,var(--red),var(--orange));color:#fff;font-weight:750;text-decoration:none}
.cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,330px),1fr));gap:16px;margin:18px 0}
.card h3{margin:0 0 10px;font-size:1.1rem}.card p{margin:6px 0}.card .meta{color:var(--muted);font-size:.9rem}
.private{background:#fff9f0;border:1px solid #efdec8;border-radius:8px;padding:12px;margin:12px 0;overflow-wrap:anywhere;white-space:pre-wrap}
.status{border-radius:7px;padding:4px 8px;font-weight:700;font-size:.8rem}
.status-jauns{background:#fff1db;color:#85520e}.status-apstiprinats{background:#e4f7ea;color:#1e7042}
.status-noraidits{background:#f8e8e6;color:#9f2d22}
.notice{padding:12px 15px;border-radius:11px;margin:15px 0;background:#e6f6eb;color:#195e35}
.notice.error{background:#fff0ee;color:#a12c21}
.controls{display:flex;align-items:end;gap:10px;flex-wrap:wrap;margin-top:14px}.controls select{flex:1;min-width:130px}
.card a{overflow-wrap:anywhere}a:focus-visible,button:focus-visible,select:focus-visible{outline:3px solid var(--orange);outline-offset:3px}
@media(max-width:700px){.stats{grid-template-columns:repeat(2,1fr)}}
</style>
</head>
<body>
<header><div class="wrap"><strong>☀ Pieteikumu pārvaldība</strong><nav aria-label="Administrācijas navigācija"><a href="administracija.php">Nometnes</a> · <a href="gallery_admin.php">Galerija</a> · <a href="kludas_admin.php">Kļūdu ziņojumi</a> · <a href="index.php">Publiskā lapa</a> · <a href="login.php?logout=1">Iziet</a></nav></div></header>
<main class="wrap">
    <h1>Pieteikumi</h1>
    <p class="muted">Izskati nometņu pieteikumus. <strong>Automātiski e-pasti un rēķini vēl netiek sūtīti.</strong> Testēšanai izmanto tikai izdomātus personas un veselības datus.</p>
    <?php if ($message): ?><div class="notice" role="status"><?= e($message) ?></div><?php endif; ?>
    <?php foreach ($errors as $error): ?><div class="notice error" role="alert"><?= e($error) ?></div><?php endforeach; ?>

    <?php if (!$ready): ?>
        <div class="notice error">Pieteikumu tabula vēl nav uzstādīta vai nav pieejama. Izpildi <code>database/002_applications.sql</code> phpMyAdmin.</div>
    <?php else: ?>
        <section class="stats" aria-label="Pieteikumu statistika">
            <div class="stat"><span>Kopā pieteikumi</span><strong><?= $totalCount ?></strong></div>
            <div class="stat"><span>Jauni</span><strong><?= $overall['jauns'] ?></strong></div>
            <div class="stat"><span>Apstiprināti</span><strong><?= $overall['apstiprinats'] ?></strong></div>
            <div class="stat"><span>Noraidīti</span><strong><?= $overall['noraidits'] ?></strong></div>
        </section>

        <section class="panel summary">
            <h2>Vietu pārskats katrā nometnē</h2>
            <table>
                <thead><tr><th scope="col">Nometne</th><th scope="col">Vietu limits</th><th scope="col">Aizņemtas*</th><th scope="col">Brīvas</th><th scope="col">Jauni pieteikumi</th></tr></thead>
                <tbody>
                <?php foreach ($camps as $camp): ?>
                    <tr>
                        <td><?= e($camp['title']) ?> <span class="muted">(ID <?= (int)$camp['id'] ?>)</span></td>
                        <td><?= (int)$camp['capacity'] ?></td>
                        <td><?= (int)$camp['occupied'] ?></td>
                        <td><?= max(0,(int)$camp['capacity'] - (int)$camp['occupied']) ?></td>
                        <td><?= (int)$camp['waiting'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p class="muted">* Aizņemtas = jauni + apstiprināti pieteikumi. Noraidītie vietas neaizņem.</p>
        </section>

        <section class="panel">
            <h2>Filtrēt pieteikumus</h2>
            <form class="filters" method="get">
                <div><label for="camp_filter">Nometne</label><select name="camp" id="camp_filter">
                    <option value="0">Visas nometnes</option>
                    <?php foreach ($camps as $camp): ?><option value="<?= (int)$camp['id'] ?>" <?= (int)$camp['id'] === $filterCamp?'selected':'' ?>><?= e($camp['title']) ?></option><?php endforeach; ?>
                </select></div>
                <div><label for="status_filter">Statuss</label><select name="status" id="status_filter">
                    <?php foreach (['visi'=>'Visi','jauns'=>'Jauns','apstiprinats'=>'Apstiprināts','noraidits'=>'Noraidīts'] as $key=>$label): ?>
                        <option value="<?= e($key) ?>" <?= $filterStatus===$key?'selected':'' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select></div>
                <button type="submit">Filtrēt</button>
            </form>
        </section>

        <h2>Pieteikumu saraksts</h2>
        <p class="muted">Rādīti līdz 250 pieteikumiem atbilstoši filtriem (jaunie vispirms). Pilnais kopskaits redzams statistikā.</p>
        <?php if (!$applications): ?><p class="panel muted">Šobrīd nav atbilstošu pieteikumu.</p><?php endif; ?>
        <div class="cards">
            <?php foreach ($applications as $app): ?>
            <article class="card">
                <h3>#<?= (int)$app['id'] ?> · <?= e($app['camp_title']) ?></h3>
                <p><span class="status status-<?= e($app['status']) ?>"><?= e(statusLabel($app['status'])) ?></span></p>
                <p class="meta">Iesniegts: <?= e($app['created_at']) ?></p>
                <p><strong>Bērns:</strong> <?= e($app['child_name']) ?> · <?= (int)$app['child_age'] ?> gadi</p>
                <p><strong>Vecāks/aizbildnis:</strong> <?= e($app['guardian_name']) ?></p>
                <p><strong>E-pasts:</strong> <a href="mailto:<?= e($app['guardian_email']) ?>"><?= e($app['guardian_email']) ?></a></p>
                <p><strong>Tālrunis:</strong> <?= e($app['guardian_phone']) ?></p>
                <?php if ($app['care_notes'] !== null && trim($app['care_notes']) !== ''): ?>
                    <details>
                        <summary>Aprūpes / alerģiju informācija — sensitīvi dati</summary>
                        <div class="private"><?= e($app['care_notes']) ?></div>
                    </details>
                <?php else: ?><p class="muted">Īpaši aprūpes nosacījumi nav norādīti.</p><?php endif; ?>

                <form method="post" class="controls" onsubmit="return this.elements.namedItem('new_status').value !== 'noraidits' || confirm('Noraidīt pieteikumu? Vieta kļūs brīva.');">
                    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="application_id" value="<?= (int)$app['id'] ?>">
                    <input type="hidden" name="return_camp" value="<?= $filterCamp ?>">
                    <input type="hidden" name="return_status" value="<?= e($filterStatus) ?>">
                    <div>
                        <label for="status_<?= (int)$app['id'] ?>">Mainīt statusu</label>
                        <select name="new_status" id="status_<?= (int)$app['id'] ?>">
                            <?php foreach (['jauns'=>'Jauns','apstiprinats'=>'Apstiprināts','noraidits'=>'Noraidīts'] as $key=>$label): ?>
                                <option value="<?= e($key) ?>" <?= $app['status']===$key?'selected':'' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit">Saglabāt</button>
                </form>
            </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>
</body>
</html>
