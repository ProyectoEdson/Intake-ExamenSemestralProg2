<?php
declare(strict_types=1);

const MEALS_ITEM_LIMIT = 100;

function meals_kinds(): array
{
    return ['breakfast' => t('Desayuno', 'Breakfast'), 'lunch' => t('Almuerzo', 'Lunch'),
        'dinner' => t('Cena', 'Dinner'), 'snack' => t('Merienda', 'Snack')];
}

function meals_units(): array
{
    return ['g' => t('Gramos (g)', 'Grams (g)'), 'ml' => t('Mililitros (ml)', 'Milliliters (ml)'),
        'unit' => t('Unidades', 'Units')];
}

function meals_string(mixed $value): string
{
    return is_string($value) ? trim($value) : '';
}

function meals_id(mixed $value): int
{
    return is_string($value) ? (int) filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : 0;
}

function meals_valid_day(string $day): bool
{
    return preg_match('/^[1-9]\d{3}-(\d{2})-(\d{2})$/D', $day, $m) === 1
        && checkdate((int) $m[1], (int) $m[2], (int) substr($day, 0, 4));
}

function meals_valid_name(string $value): bool
{
    return preg_match('/^.{1,120}$/usD', $value) === 1;
}

function meals_valid_number(string $value): bool
{
    return preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $value) === 1;
}

// Table and foreign-key identifiers only ever come from these two fixed tuples.
function meals_tables(bool $template): array
{
    return $template ? ['templates', 'template_items', 'template_id'] : ['meals', 'meal_items', 'meal_id'];
}

function meals_owned(bool $template, int $id, bool $lock = false): ?array
{
    [$table] = meals_tables($template);
    $fields = $template ? 'id, name, kind' : 'id, name, kind, day';
    return rows("SELECT $fields FROM $table WHERE id = ? AND user_id = ?" . ($lock ? ' FOR UPDATE' : ''), 'ii', $id, uid())[0] ?? null;
}

function meals_input_items(bool $validate): array
{
    $fields = ['food', 'amount', 'unit', 'kcal'];
    $foods = $_POST['food'] ?? null;
    $message = t('Incluye entre 1 y 100 alimentos y completa cada fila.', 'Include 1 to 100 foods and complete each row.');
    if ($validate) {
        if (!is_array($foods) || !array_is_list($foods) || !$foods || count($foods) > MEALS_ITEM_LIMIT) {
            fail($message);
        }
        foreach (['amount', 'unit', 'kcal'] as $key) {
            $values = $_POST[$key] ?? null;
            if (!is_array($values) || !array_is_list($values) || count($values) !== count($foods)) {
                fail($message);
            }
        }
    }
    $items = [];
    $units = $validate ? meals_units() : [];
    $length = is_array($foods) ? min(count($foods), MEALS_ITEM_LIMIT) : 0;
    for ($i = 0; $i < $length; ++$i) {
        $item = [];
        foreach ($fields as $key) {
            $item[$key] = is_array($_POST[$key] ?? null) ? meals_string($_POST[$key][$i] ?? null) : '';
        }
        if ($validate && (!meals_valid_name($item['food']) || !isset($units[$item['unit']])
            || !meals_valid_number($item['amount']) || (float) $item['amount'] <= 0
            || !meals_valid_number($item['kcal']))) {
            fail(sprintf(t('Alimento %d: indica un nombre (hasta 120 caracteres), una unidad, una cantidad mayor que cero y kcal no negativas. Usa hasta 8 enteros y 2 decimales.', 'Food %d: enter a name (up to 120 characters), a unit, a positive amount and nonnegative kcal. Use up to 8 integer digits and 2 decimal places.'), $i + 1));
        }
        $items[] = $item;
    }
    return $items;
}

function meals_insert_items(bool $template, int $id, array $items): void
{
    [, $table, $key] = meals_tables($template);
    $stmt = db()->prepare("INSERT INTO $table ($key, food, amount, unit, kcal) VALUES (?, ?, ?, ?, ?)");
    $stmt->bind_param('issss', $id, $food, $amount, $unit, $kcal);
    foreach ($items as ['food' => $food, 'amount' => $amount, 'unit' => $unit, 'kcal' => $kcal]) {
        $stmt->execute();
    }
    $stmt->close();
}

function meals_new_template(string $name, string $kind, array $items): void
{
    $stmt = execq('INSERT INTO templates (user_id, name, kind) VALUES (?, ?, ?)', 'iss', uid(), $name, $kind);
    meals_insert_items(true, (int) $stmt->insert_id, $items);
}

function meals_post(string $page): void
{
    if (!in_array($page, ['log', 'saved', 'template'], true)) {
        return;
    }
    $template = $page !== 'log';
    $action = meals_string($_POST['action'] ?? null);
    $delete = $action === 'delete';
    if ((!$delete && $action !== 'save') || ($page === 'saved' && !$delete)) {
        fail(t('Acción no válida.', 'Invalid action.'));
    }
    $id = meals_id($_POST['id'] ?? null);
    if ((!$id && ($delete || isset($_POST['id']) || isset($_GET['id']))) || (isset($_GET['id']) && $id !== meals_id($_GET['id']))) {
        fail(t('Identificador no válido.', 'Invalid ID.'));
    }
    if (!$delete) {
        $name = meals_string($_POST['name'] ?? null);
        $kind = meals_string($_POST['kind'] ?? null);
        if (!meals_valid_name($name) || !isset(meals_kinds()[$kind])) {
            fail(t('Escribe un nombre de hasta 120 caracteres y elige un tipo de comida.', 'Enter a name of up to 120 characters and choose a meal type.'));
        }
        $day = meals_string($_POST['day'] ?? null);
        if (!$template && !meals_valid_day($day)) {
            fail(t('Elige una fecha válida.', 'Choose a valid date.'));
        }
        $items = meals_input_items(true);
    }
    [$parent, $child, $key] = meals_tables($template);
    $db = db();
    $db->begin_transaction();
    try {
        if ($id) {
            $record = meals_owned($template, $id, true);
            if ($record === null) {
                fail(t('No se encontró el registro en tu cuenta.', 'This entry was not found in your account.'));
            }
            execq("DELETE FROM $child WHERE $key = ?", 'i', $id);
        }
        if ($delete) {
            execq("DELETE FROM $parent WHERE id = ? AND user_id = ?", 'ii', $id, uid());
            $day = $record['day'] ?? '';
        } elseif ($template && !$id) {
            meals_new_template($name, $kind, $items);
        } else {
            if ($template) {
                execq('UPDATE templates SET name = ?, kind = ? WHERE id = ? AND user_id = ?', 'ssii', $name, $kind, $id, uid());
            } elseif ($id) {
                execq('UPDATE meals SET name = ?, kind = ?, day = ? WHERE id = ? AND user_id = ?', 'sssii', $name, $kind, $day, $id, uid());
            } else {
                $stmt = execq('INSERT INTO meals (user_id, name, kind, day) VALUES (?, ?, ?, ?)', 'isss', uid(), $name, $kind, $day);
                $id = (int) $stmt->insert_id;
                if (($_POST['save_template'] ?? null) === '1') {
                    meals_new_template($name, $kind, $items);
                }
            }
            meals_insert_items($template, $id, $items);
        }
        $db->commit();
    } catch (Throwable $error) {
        $db->rollback();
        throw $error;
    }
    redir($template ? 'saved' : ($day === date('Y-m-d') ? 'today' : 'history&date=' . $day));
}

function meals_options(array $options, string $selected): void
{
    foreach ($options as $key => $label) {
        echo '<option value="', e($key), '"', $key === $selected ? ' selected' : '', '>', e($label), '</option>';
    }
}

function meals_item_row(array $item): void
{
    ?>
    <fieldset class="stack" data-meal-item>
        <legend><?= t('Alimento', 'Food') ?> <span data-item-number></span></legend>
        <label><?= t('Nombre del alimento', 'Food name') ?><input name="food[]" maxlength="120" value="<?= e($item['food']) ?>" required></label>
        <div class="grid">
            <label><?= t('Cantidad', 'Amount') ?><input type="number" name="amount[]" min="0.01" max="99999999.99" step="0.01" value="<?= e($item['amount']) ?>" required></label>
            <label><?= t('Unidad', 'Unit') ?><select name="unit[]"><?php meals_options(meals_units(), $item['unit']); ?></select></label>
            <label><?= t('kcal de la porción', 'Portion kcal') ?><input type="number" name="kcal[]" min="0" max="99999999.99" step="0.01" value="<?= e($item['kcal']) ?>" required></label>
        </div>
        <div class="actions"><button type="button" class="secondary" data-remove-food hidden><?= t('Quitar alimento', 'Remove food') ?></button></div>
    </fieldset>
    <?php
}

function meals_saved_view(): void
{
    $saved = rows('SELECT t.id, t.name, t.kind, COUNT(i.id) AS foods, COALESCE(SUM(i.kcal), 0) AS kcal
        FROM templates t LEFT JOIN template_items i ON i.template_id = t.id WHERE t.user_id = ?
        GROUP BY t.id, t.name, t.kind ORDER BY t.name, t.id', 'i', uid());
    $kinds = meals_kinds();
    $day = meals_string($_GET['day'] ?? null);
    $dateQuery = meals_valid_day($day) ? '&day=' . $day : '';
    ?>
    <section class="panel stack">
        <h1><?= t('Mis comidas', 'Saved meals') ?></h1>
        <p><?= t('Usa una plantilla para registrar una copia. Puedes ajustar sus porciones sin cambiar la original.', 'Use a template to log a copy. You can adjust its portions without changing the original.') ?></p>
        <div class="actions"><a class="button" href="?page=template"><?= t('Crear plantilla', 'Create template') ?></a></div>
        <?php if (!$saved): ?><p class="muted"><?= t('Todavía no tienes plantillas. Crea una aquí o guarda una comida al registrarla.', 'No templates yet. Create one here or save a meal as you log it.') ?></p><?php endif; ?>
        <div class="list">
        <?php foreach ($saved as $row): ?>
            <article class="stack">
                <h2><?= e($row['name']) ?></h2>
                <p><?= e($kinds[$row['kind']]) ?> · <?= (int) $row['foods'] ?> <?= (int) $row['foods'] === 1 ? t('alimento', 'food') : t('alimentos', 'foods') ?> · <?= e((string) $row['kcal']) ?> kcal</p>
                <div class="actions">
                    <a class="button" href="?page=log&amp;template_id=<?= (int) $row['id'] ?><?= e($dateQuery) ?>"><?= t('Usar plantilla', 'Use template') ?></a>
                    <a class="button secondary" href="?page=template&amp;id=<?= (int) $row['id'] ?>"><?= t('Editar', 'Edit') ?></a>
                    <details><summary><?= t('Eliminar', 'Delete') ?></summary>
                        <form method="post" action="?page=saved" class="stack"><?= csrf() ?>
                            <input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
                            <p><?= t('Las comidas ya registradas se conservarán.', 'Meals already logged will be kept.') ?></p>
                            <button class="danger" name="action" value="delete"><?= t('Confirmar eliminación', 'Confirm deletion') ?></button>
                        </form>
                    </details>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    </section>
    <?php
}

function meals_view(string $page): void
{
    if ($page === 'saved') {
        meals_saved_view();
        return;
    }
    if ($page !== 'log' && $page !== 'template') {
        return;
    }
    $template = $page === 'template';
    $copy = !$template && !isset($_GET['id']) && isset($_GET['template_id']);
    $requested = isset($_GET['id']) || $copy;
    $id = meals_id($_GET['id'] ?? null);
    $sourceId = $copy ? meals_id($_GET['template_id']) : $id;
    $day = meals_string($_GET['day'] ?? null);
    $record = ['name' => '', 'kind' => 'breakfast', 'day' => meals_valid_day($day) ? $day : date('Y-m-d')];
    $items = [];
    if ($requested) {
        $source = $sourceId ? meals_owned($template || $copy, $sourceId) : null;
        if (!$source) {
            echo '<p class="panel">', t('No se encontró el registro en tu cuenta.', 'This entry was not found in your account.'), '</p>';
            return;
        }
        $record = $source + $record;
        [, $child, $key] = meals_tables($template || $copy);
        $items = rows("SELECT food, amount, unit, kcal FROM $child WHERE $key = ? ORDER BY id", 'i', $sourceId);
    }
    $retry = ($_POST['action'] ?? null) === 'save';
    if ($retry) {
        foreach (['name', 'kind', 'day'] as $field) {
            $record[$field] = meals_string($_POST[$field] ?? null);
        }
        $items = meals_input_items(false);
    }
    $empty = ['food' => '', 'amount' => '', 'unit' => 'g', 'kcal' => ''];
    $heading = $template ? ($id ? t('Editar plantilla', 'Edit template') : t('Crear plantilla', 'Create template'))
        : ($id ? t('Editar comida', 'Edit meal') : t('Registrar comida', 'Log meal'));
    $target = '?page=' . $page . ($id ? '&id=' . $id : ($copy ? '&template_id=' . $sourceId : ''));
    ?>
    <section class="meal-sheet stack">
        <header class="page-heading">
        <h1><?= $heading ?></h1>
        <?php if ($copy): ?>
            <p><?= t('Estás registrando una copia de tu plantilla. Ajusta las porciones y revisa la energía antes de guardar.', 'You are logging a copy of your template. Adjust the portions and review the energy before saving.') ?></p>
        <?php elseif (!$template && !$id): ?>
            <div><a href="?page=saved<?= meals_valid_day($record['day']) ? '&amp;day=' . e($record['day']) : '' ?>"><?= t('Elegir una comida guardada', 'Choose a saved meal') ?></a></div>
        <?php endif; ?>
        </header>
        <?php if (!$template && !$requested): ?>
            <form id="photo-form" method="post" action="?page=estimate" enctype="multipart/form-data" hidden><?= csrf() ?></form>
        <?php endif; ?>
        <form method="post" action="<?= e($target) ?>" class="meal-layout panel" data-meal-form data-max-items="<?= MEALS_ITEM_LIMIT ?>">
            <?= csrf() ?><input type="hidden" name="action" value="save">
            <?php if ($id): ?><input type="hidden" name="id" value="<?= $id ?>"><?php endif; ?>
            <section class="meal-meta stack">
            <h2><?= t('Tu plato', 'Your dish') ?></h2>
            <label><?= t('Nombre de la comida', 'Meal name') ?><input name="name" maxlength="120" value="<?= e($record['name']) ?>" required></label>
            <div class="grid">
                <label><?= t('Tipo de comida', 'Meal type') ?><select name="kind"><?php meals_options(meals_kinds(), $record['kind']); ?></select></label>
                <?php if (!$template): ?><label><?= t('Fecha', 'Date') ?><input type="date" name="day" value="<?= e($record['day']) ?>" min="1000-01-01" max="9999-12-31" required></label><?php endif; ?>
            </div>
            <?php if (!$template && !$requested): ?>
                <details class="photo-entry" hidden>
                    <summary><?= t('Estimar por foto', 'Estimate from a photo') ?></summary>
                    <div class="stack">
                        <label><?= t('Foto del plato · JPG o PNG, hasta 6 MB', 'Meal photo · JPG or PNG, up to 6 MB') ?>
                            <input form="photo-form" name="photo" type="file" accept="image/jpeg,image/png" required>
                        </label>
                        <p class="muted"><?= t('Al pulsar Estimar, se envía la imagen a OpenRouter y a su proveedor de visión. Intake no guarda la foto.', 'Selecting Estimate sends the image to OpenRouter and its vision provider. Intake does not store the photo.') ?></p>
                        <button form="photo-form" type="submit" class="secondary"><?= t('Estimar calorías', 'Estimate calories') ?></button>
                        <p role="status" aria-live="polite" data-photo-status></p>
                    </div>
                </details>
            <?php endif; ?>
            </section>
            <section class="meal-portions stack">
            <h2><?= t('Porciones y energía', 'Portions and energy') ?></h2>
            <p class="muted"><?= t('Anota las kcal de cada porción. Si cambias la cantidad, las kcal se ajustan.', 'Enter the kcal for each portion. Changing the amount adjusts the kcal.') ?></p>
            <noscript><p><?= t('Activa JavaScript para añadir más alimentos o recalcular las porciones automáticamente. Sin él, actualiza las kcal a mano.', 'Enable JavaScript to add more foods or scale portions automatically. Without it, update kcal by hand.') ?></p></noscript>
            <div data-items class="stack"><?php foreach ($items ?: [$empty] as $item) { meals_item_row($item); } ?></div>
            <template data-new-food><?php meals_item_row($empty); ?></template>
            <div class="actions"><button type="button" class="secondary" data-add-food hidden><?= t('Añadir alimento', 'Add food') ?></button>
                <span><?= t('Energía total:', 'Total energy:') ?> <output data-energy><?= e((string) array_sum(array_map('floatval', array_column($items, 'kcal')))) ?></output> kcal</span>
            </div>
            </section>
            <footer class="meal-footer">
            <?php if (!$template && !$id): ?><label><input type="checkbox" name="save_template" value="1"<?= $retry && ($_POST['save_template'] ?? null) === '1' ? ' checked' : '' ?>> <?= t('Guardar también en Mis comidas', 'Also save to Saved meals') ?></label><?php endif; ?>
            <div class="actions"><button type="submit"><?= $id ? t('Guardar cambios', 'Save changes') : ($template ? t('Guardar plantilla', 'Save template') : t('Registrar comida', 'Log meal')) ?></button>
                <a href="?page=<?= $template || $copy ? 'saved' : 'today' ?>"><?= t('Cancelar', 'Cancel') ?></a></div>
            </footer>
        </form>
    </section>
    <script src="meals.js" defer></script>
    <?php
}
