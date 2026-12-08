<?php
function accounts_input(string $field): string
{
    $value = $_POST[$field] ?? '';
    return is_string($value) ? $value : '';
}

function accounts_login(int $id, string $lang): never
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $id;
    $_SESSION['lang'] = $lang;
    redir('today');
}

function accounts_post(string $page): void
{
    if ($page === 'admin') {
        $id = filter_var(accounts_input('user_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) fail(t('Selecciona un usuario válido.', 'Select a valid user.'));
        if ($id === uid()) fail(t('No puedes eliminar tu propia cuenta.', 'You cannot delete your own account.'));
        execq('DELETE FROM users WHERE id = ?', 'i', $id);
        redir('admin');
    }
    $username = trim(accounts_input('username'));
    $password = accounts_input('password');
    if ($page === 'login') {
        $user = rows('SELECT id, password_hash, lang FROM users WHERE username = ?', 's', $username)[0] ?? null;
        if (!$user || strlen($password) > 72 || str_contains($password, "\0") || !password_verify($password, $user['password_hash'])) {
            fail(t('El usuario o la contraseña no son correctos.', 'Incorrect username or password.'));
        }
        accounts_login((int) $user['id'], $user['lang']);
    }
    if ($page !== 'register' && $page !== 'profile') return;
    $name = trim(accounts_input('name'));
    $email = trim(accounts_input('email'));
    if (!preg_match('/\A.{1,160}\z/u', $name) || !preg_match('/\A.{1,80}\z/u', $username)) {
        fail(t('Escribe un nombre de hasta 160 caracteres y un usuario de hasta 80.', 'Enter a name of up to 160 characters and a username of up to 80.'));
    }
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) fail(t('Escribe un correo válido.', 'Enter a valid email address.'));
    if ($page === 'register' && $password === '') fail(t('Escribe una contraseña.', 'Enter a password.'));
    if (strlen($password) > 72 || str_contains($password, "\0")) fail(t('Usa una contraseña de hasta 72 bytes y sin caracteres nulos.', 'Use a password of up to 72 bytes without null characters.'));
    try {
        if ($page === 'register') {
            $lang = ($_SESSION['lang'] ?? 'es') === 'en' ? 'en' : 'es';
            $stmt = execq('INSERT INTO users (username,email,name,password_hash,lang) VALUES (?,?,?,?,?)', 'sssss', $username, $email, $name, password_hash($password, PASSWORD_DEFAULT), $lang);
            accounts_login((int) $stmt->insert_id, $lang);
        }
        if ($password === '') {
            execq('UPDATE users SET username=?,email=?,name=? WHERE id=?', 'sssi', $username, $email, $name, uid());
        } else {
            execq('UPDATE users SET username=?,email=?,name=?,password_hash=? WHERE id=?', 'ssssi', $username, $email, $name, password_hash($password, PASSWORD_DEFAULT), uid());
        }
    } catch (mysqli_sql_exception $exception) {
        if ($exception->getCode() !== 1062) throw $exception;
        fail(t('El usuario o el correo ya están en uso.', 'That username or email is already in use.'));
    }
    redir('profile');
}

function accounts_view(string $page): void
{
    if ($page === 'admin') {
        ?>
        <section class="panel stack">
          <h1><?= t('Administrar usuarios', 'Manage users') ?></h1>
          <p class="muted"><?= t('Eliminar una cuenta también borra sus comidas y plantillas. Esta acción no se puede deshacer.', 'Deleting an account also deletes its meals and templates. This cannot be undone.') ?></p>
          <ul class="list">
          <?php foreach (rows('SELECT id,username,name,email,role FROM users ORDER BY username') as $user): ?>
            <li class="row"><div><strong><?= e($user['name']) ?></strong> · <?= e($user['username']) ?><br><span class="muted"><?= e($user['email']) ?> · <?= $user['role'] === 'admin' ? t('Administrador', 'Administrator') : t('Usuario', 'User') ?></span></div>
              <?php if ((int) $user['id'] !== uid()): ?>
                <form method="post" action="index.php?page=admin"><?= csrf() ?><input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>"><button class="danger" aria-label="<?= e(t('Eliminar a ', 'Delete ') . $user['username']) ?>"><?= t('Eliminar', 'Delete') ?></button></form>
              <?php else: ?><span class="muted"><?= t('Tu cuenta', 'Your account') ?></span><?php endif; ?>
            </li>
          <?php endforeach; ?>
          </ul>
        </section>
        <?php
        return;
    }
    $login = $page === 'login';
    $profile = $page === 'profile';
    $user = $profile ? rows('SELECT name,email,username FROM users WHERE id=?', 'i', uid())[0] : [];
    $value = static fn(string $field): string => e(array_key_exists($field, $_POST) ? accounts_input($field) : ($user[$field] ?? ''));
    ?>
    <section class="panel stack">
      <h1><?= $login ? t('Iniciar sesión', 'Sign in') : ($profile ? t('Mi perfil', 'My profile') : t('Crear una cuenta', 'Create an account')) ?></h1>
      <form class="stack" method="post" action="index.php?page=<?= e($page) ?>">
        <?= csrf() ?>
        <?php if (!$login): ?>
          <label><?= t('Nombre', 'Name') ?><input name="name" maxlength="160" required autocomplete="name" value="<?= $value('name') ?>"></label>
          <label><?= t('Correo electrónico', 'Email address') ?><input name="email" type="email" maxlength="254" required autocomplete="email" value="<?= $value('email') ?>"></label>
        <?php endif; ?>
        <label><?= t('Usuario', 'Username') ?><input name="username" maxlength="80" required autocomplete="username" autocapitalize="none" spellcheck="false" value="<?= $value('username') ?>"></label>
        <label><?= $profile ? t('Nueva contraseña (opcional)', 'New password (optional)') : t('Contraseña', 'Password') ?><input name="password" type="password" <?= $profile ? '' : 'required' ?> autocomplete="<?= $login ? 'current-password' : 'new-password' ?>"></label>
        <button><?= $login ? t('Iniciar sesión', 'Sign in') : ($profile ? t('Guardar cambios', 'Save changes') : t('Crear cuenta', 'Create account')) ?></button>
      </form>
      <?php if (!$profile): ?><a href="index.php?page=<?= $login ? 'register' : 'login' ?>"><?= $login ? t('Crear una cuenta', 'Create an account') : t('Volver al inicio de sesión', 'Back to sign in') ?></a><?php endif; ?>
    </section>
    <?php
}
