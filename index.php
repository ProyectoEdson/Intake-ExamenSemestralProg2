<?php
declare(strict_types=1);
// The local demo uses this entry point as the PHP development-server router.
if (PHP_SAPI === 'cli-server') {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (in_array($path, ['/style.css', '/plate.svg', '/meals.js'], true)) return false;
    if (!in_array($path, ['/', '/index.php'], true)) { http_response_code(404); exit; }
}
require __DIR__.'/app.php';
require __DIR__.'/accounts.php';
require __DIR__.'/meals.php';
require __DIR__.'/journal.php';

$page = is_string($_GET['page'] ?? null) ? $_GET['page'] : (uid() ? 'today' : 'login');
$public = in_array($page, ['login','register'], true);
if (!uid() && !$public) redir('login');
if (uid() && $public) redir('today');
$user = null;
$error = '';
$content = '';
$blocked = false;
$dbError = fn() => t('No se pudo acceder a los datos. Comprueba la conexión a MySQL y la importación de database.sql.', 'Could not access the data. Check the MySQL connection and the database.sql import.');
try {
    if (uid()) {
        $user = rows('SELECT id, username, role, lang FROM users WHERE id=?', 'i', uid())[0] ?? null;
        if (!$user) signout();
        $_SESSION['lang'] = $user['lang'];
    }
    if ($page === 'admin' && ($user['role'] ?? '') !== 'admin') {
        http_response_code(403); $blocked = true; fail(t('Esta sección es solo para administradores.', 'Only administrators can access this section.'));
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!isset($_SESSION['csrf']) || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
            http_response_code(403); fail(t('La sesión del formulario cambió. Vuelve a intentarlo.', 'Your form session changed. Please try again.'));
        }
        if ($page === 'estimate') {
            require __DIR__.'/photo.php';
            $estimate = photo_estimate($_FILES['photo'] ?? []);
        }
        if (($_POST['action'] ?? '') === 'logout') signout();
        if (($_POST['action'] ?? '') === 'language') {
            $lang = ($_POST['lang'] ?? '') === 'en' ? 'en' : 'es';
            if (uid()) execq('UPDATE users SET lang=? WHERE id=?', 'si', $lang, uid());
            $_SESSION['lang'] = $lang;
            $query = http_build_query($_GET);
            header('Location: index.php'.($query ? '?'.$query : ''), true, 303); exit;
        }
        if (in_array($page, ['login','register','profile','admin'], true)) accounts_post($page);
        elseif (in_array($page, ['log','saved','template'], true)) meals_post($page);
        elseif ($page === 'today' && ($_POST['action'] ?? '') === 'set_goal') journal_save_goal();
    }
} catch (DomainException $ex) { $error = $ex->getMessage(); }
catch (mysqli_sql_exception $ex) { error_log($ex->getMessage()); http_response_code(503); $error = $dbError(); $blocked = true; }

if ($page === 'estimate') {
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
    } elseif ($error !== '' && http_response_code() === 200) {
        http_response_code(422);
    }
    echo json_encode($estimate ?? ['error' => $error ?: t('Usa el formulario de foto.', 'Use the photo form.')], JSON_UNESCAPED_UNICODE);
    exit;
}
$nav = ['today'=>t('Mi día','My day'), 'log'=>t('Registrar comida','Log a meal'), 'saved'=>t('Mis comidas','Saved meals'), 'history'=>t('Historial','History'), 'week'=>t('Resumen semanal','Weekly summary'), 'profile'=>t('Mi perfil','My profile')];
if (($user['role'] ?? '') === 'admin') $nav['admin'] = t('Administrar usuarios','Manage users');
$titles = $nav + ['template'=>t('Comida recurrente','Saved meal'), 'login'=>t('Iniciar sesión','Sign in'), 'register'=>t('Crear cuenta','Create account')];
if (!$blocked) {
    ob_start();
    try {
        if (in_array($page, ['login','register','profile','admin'], true)) accounts_view($page);
        elseif (in_array($page, ['log','saved','template'], true)) meals_view($page);
        elseif (in_array($page, ['today','history','week'], true)) journal_view($page);
        else { http_response_code(404); fail(t('No se encontró esta página.', 'Page not found.')); }
        $content = ob_get_clean();
    } catch (DomainException $ex) { ob_end_clean(); $error = $ex->getMessage(); }
    catch (mysqli_sql_exception $ex) { ob_end_clean(); error_log($ex->getMessage()); http_response_code(503); $error = $dbError(); }
}
?>
<!doctype html>
<html lang="<?= t('es','en') ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#174b45"><title><?= e($titles[$page] ?? 'Intake') ?> · Intake</title><link rel="stylesheet" href="style.css"></head>
<body><a class="skip" href="#main"><?= t('Ir al contenido','Skip to content') ?></a>
<header class="mast"><div class="mast-inner"><a class="brand" href="index.php" aria-label="Intake"><svg aria-hidden="true" viewBox="0 0 36 36" width="33" height="33"><rect x="1" y="1" width="34" height="34" rx="11" fill="#174b45"/><g stroke="#fff7e6" stroke-width="2.2" fill="none" stroke-linecap="round"><path d="M10 9v7q3 4 6 0V9m-3 0v18M25 9q-6 3-5 10h5m0-10v18"/></g></svg>Intake</a><div class="mast-tools">
<?php if ($user): ?><span class="signed-user"><?= e($user['username']) ?></span><?php endif ?>
<form method="post"><?= csrf() ?><input type="hidden" name="action" value="language"><button class="plain" name="lang" value="<?= t('en','es') ?>" lang="<?= t('en','es') ?>"><?= t('English','Español') ?></button></form>
<?php if ($user): ?><form method="post"><?= csrf() ?><button class="plain" name="action" value="logout"><?= t('Salir','Sign out') ?></button></form><?php endif ?></div></div></header>
<?php if ($user): ?><nav aria-label="<?= t('Menú principal','Main menu') ?>"><div class="nav-inner"><?php foreach ($nav as $key=>$label): ?><a <?= ($page === $key || $page === 'template' && $key === 'saved') ? 'aria-current="page"' : '' ?> href="?page=<?= $key ?>"><?= e($label) ?></a><?php endforeach ?></div></nav><?php endif ?>
<main id="main" class="<?= $public ? 'auth-layout' : 'workspace' ?>">
<?php if ($public): ?><aside class="cover"><img src="plate.svg" width="540" height="355" alt=""><div><h2><?= t('Tu mesa, día a día.','Your table, day by day.') ?></h2><p><?= t('Guarda tus platos de siempre y lleva la cuenta de lo que comes.', 'Save your go-to meals and keep track of what you eat.') ?></p></div></aside><section class="entry"><?php endif ?>
<?php if ($error !== ''): ?><p class="notice" role="alert"><?= e($error) ?></p><?php endif ?>
<?= $content ?>
<?php if ($public): ?></section><?php endif ?></main>
</body></html>
