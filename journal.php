<?php

function journal_date(DateTimeImmutable $date): string
{
    $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    return t($date->format('j') . ' de ' . $months[(int) $date->format('n') - 1] . ' de ' . $date->format('Y'), $date->format('F j, Y'));
}

function journal_number($value): string
{
    $point = t(',', '.');
    return rtrim(rtrim(number_format((float) $value, 2, $point, ''), '0'), $point);
}

function journal_kind(string $kind): string
{
    return match ($kind) {
        'breakfast' => t('Desayuno', 'Breakfast'),
        'lunch' => t('Almuerzo', 'Lunch'),
        'dinner' => t('Cena', 'Dinner'),
        'snack' => t('Merienda', 'Snack'),
    };
}

function journal_meal(array $meal): void
{
    $id = $meal['id'];
    ?>
    <article class="journal-entry stack" aria-labelledby="meal-<?= $id ?>">
        <header class="journal-entry-head row">
            <div>
                <span class="journal-kind muted"><?= journal_kind($meal['kind']) ?></span>
                <h3 id="meal-<?= $id ?>"><?= e($meal['name']) ?></h3>
            </div>
            <strong class="journal-energy"><?= journal_number($meal['kcal']) ?> kcal</strong>
        </header>
        <details class="journal-detail">
            <summary><?= t('Ver ingredientes', 'View ingredients') ?></summary>
            <div class="journal-table-wrap">
                <table class="journal-table" aria-labelledby="meal-<?= $id ?>">
                    <thead><tr><th scope="col"><?= t('Alimento', 'Food') ?></th><th scope="col"><?= t('Cantidad', 'Amount') ?></th><th scope="col">kcal</th></tr></thead>
                    <tbody>
                    <?php foreach ($meal['items'] as $item): ?>
                        <tr><th scope="row"><?= e($item['food']) ?></th>
                            <td><?= journal_number($item['amount']) ?> <?= $item['unit'] === 'unit' ? t('ud.', 'unit(s)') : e($item['unit']) ?></td>
                            <td class="journal-energy"><?= journal_number($item['kcal']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
        <div class="actions journal-entry-actions">
            <a href="?page=log&amp;id=<?= $id ?>"><?= t('Corregir', 'Edit') ?></a>
            <details class="journal-delete">
                <summary><?= t('Eliminar', 'Delete') ?></summary>
                <form method="post" action="?page=log" class="stack">
                    <?= csrf() ?>
                    <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $id ?>">
                    <p><?= t('Se eliminará este registro del diario.', 'This entry will be removed from your journal.') ?></p>
                    <button class="danger" type="submit"><?= t('Confirmar eliminación', 'Confirm deletion') ?></button>
                </form>
            </details>
        </div>
    </article>
    <?php
}

function journal_week(DateTimeImmutable $today): void
{
    $start = $today->modify('-6 days');
    $records = rows('SELECT m.day, COUNT(DISTINCT m.id) AS meals, COALESCE(SUM(i.kcal), 0) AS kcal
                     FROM meals m LEFT JOIN meal_items i ON i.meal_id = m.id
                     WHERE m.user_id = ? AND m.day BETWEEN ? AND ? GROUP BY m.day',
                     'iss', uid(), $start->format('Y-m-d'), $today->format('Y-m-d'));
    $days = array_column($records, null, 'day');
    ?>
    <section class="journal journal-week stack">
        <header><h1><?= t('Resumen semanal', 'Weekly summary') ?></h1>
            <p><?= t('Últimos siete días', 'Last seven days') ?>: <?= journal_date($start) ?> – <?= journal_date($today) ?></p></header>
        <div class="panel journal-table-wrap">
            <table class="journal-table journal-week-table">
                <thead><tr><th scope="col"><?= t('Día', 'Day') ?></th><th scope="col"><?= t('Comidas', 'Meals') ?></th><th scope="col"><?= t('Energía registrada', 'Logged energy') ?></th></tr></thead>
                <tbody>
                <?php for ($date = $start; $date <= $today; $date = $date->modify('+1 day')):
                    $day = $date->format('Y-m-d');
                    $record = $days[$day] ?? null; ?>
                    <tr><th scope="row"><a href="?page=history&amp;date=<?= $day ?>"><time datetime="<?= $day ?>"><?= journal_date($date) ?></time></a></th>
                        <td><?= $record ? (int) $record['meals'] : '—' ?></td>
                        <td class="<?= $record ? 'journal-energy' : 'muted' ?>"><?= $record ? journal_number($record['kcal']) . ' kcal' : t('Sin registros', 'No entries') ?></td></tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}

function journal_save_goal(): never
{
    $goal = filter_var($_POST['goal'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99999]]);
    if ($goal === false) fail(t('Escribe tu meta en kcal enteras, entre 1 y 99999.', 'Enter a whole-number goal between 1 and 99999 kcal.'));
    execq('INSERT INTO daily_goals (user_id,kcal) VALUES (?,?) ON DUPLICATE KEY UPDATE kcal=?', 'iii', uid(), $goal, $goal);
    redir('today');
}

function journal_today_header(DateTimeImmutable $date, float $energy): void
{
    $goal = (int)(rows('SELECT kcal FROM daily_goals WHERE user_id=?', 'i', uid())[0]['kcal'] ?? 0);
    $energy = round($energy, 2);
    ?>
    <header class="page-heading">
        <div><h1><?= t('Mi día', 'My day') ?></h1>
            <time datetime="<?= $date->format('Y-m-d') ?>"><?= journal_date($date) ?></time></div>
        <a class="button" href="?page=log&amp;day=<?= $date->format('Y-m-d') ?>"><?= t('Registrar comida', 'Log a meal') ?></a>
    </header>
    <section class="day-card" aria-labelledby="energy-label">
        <div class="day-reading">
            <h2 id="energy-label"><?= t('Calorías registradas', 'Calories logged') ?></h2>
            <p class="day-amount"><strong><?= journal_number($energy) ?></strong> kcal</p>
        </div>
        <div class="day-goal">
            <?php if ($goal): ?>
                <p class="goal-caption"><?= t('Meta diaria:', 'Daily goal:') ?> <?= journal_number($goal) ?> kcal</p>
                <progress class="goal-track" aria-labelledby="energy-label" max="<?= $goal ?>" value="<?= min($energy,$goal) ?>" aria-valuetext="<?= e(journal_number($energy).' / '.$goal.' kcal') ?>"></progress>
                <p class="goal-note"><?= $energy < $goal
                    ? sprintf(t('Faltan %s kcal para tu meta.', '%s kcal to your goal.'), journal_number($goal - $energy))
                    : ($energy == $goal ? t('Llegaste a tu meta diaria.', 'You reached your daily goal.')
                        : sprintf(t('%s kcal por encima de tu meta.', '%s kcal above your goal.'), journal_number($energy - $goal))) ?></p>
            <?php else: ?>
                <p class="goal-note"><?= t('Define una meta diaria para ver tu progreso.', 'Set a daily goal to see your progress.') ?></p>
            <?php endif; ?>
        <details class="goal-editor" <?= ($_POST['action'] ?? '') === 'set_goal' ? 'open' : '' ?>>
            <summary><?= $goal ? t('Cambiar meta', 'Change goal') : t('Definir meta', 'Set goal') ?></summary>
            <form method="post" action="?page=today" class="actions"><?= csrf() ?>
                <label><?= t('Mi meta diaria (kcal)', 'My daily goal (kcal)') ?><input type="number" name="goal" min="1" max="99999" step="1" value="<?= $goal ?: '' ?>" required></label>
                <button name="action" value="set_goal"><?= t('Guardar meta', 'Save goal') ?></button>
            </form>
        </details>
        </div>
    </section>
    <?php
}

function journal_view(string $page): void
{
    $today = new DateTimeImmutable('today');
    if ($page === 'week') {
        journal_week($today);
        return;
    }

    $history = $page === 'history';
    $date = $today;
    if ($history) {
        $filter = $_GET['date'] ?? '';
        if ($filter === '') {
            $last = rows('SELECT MAX(day) AS day FROM meals WHERE user_id = ?', 'i', uid())[0]['day'];
            if ($last !== null) {
                $date = new DateTimeImmutable($last);
            }
        } else {
            $date = is_string($filter) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $filter)
                ? DateTimeImmutable::createFromFormat('!Y-m-d', $filter) : false;
            if (!$date || $date->format('Y-m-d') !== $filter || (int) $date->format('Y') < 1000) {
                $date = null;
            }
        }
    }
    $day = $date?->format('Y-m-d');
    ?>
    <section class="journal journal-day stack">
        <?php if ($history): ?>
            <header class="page-heading"><h1><?= t('Historial', 'History') ?></h1>
            <form class="actions journal-filter" method="get" action="index.php">
                <input type="hidden" name="page" value="history">
                <label><?= t('Fecha del registro', 'Entry date') ?> <input type="date" name="date" value="<?= $day ?>" required></label>
                <button type="submit"><?= t('Ver día', 'View day') ?></button>
            </form>
            </header>
        <?php endif; ?>
        <?php if (!$date): ?>
            <p role="alert"><?= t('Elige una fecha válida para consultar el historial.', 'Choose a valid date to view your history.') ?></p>
    </section>
            <?php return;
        endif;

        $entries = rows('SELECT m.id, m.name, m.kind, i.id AS item_id, i.food, i.amount, i.unit, i.kcal
                         FROM meals m LEFT JOIN meal_items i ON i.meal_id = m.id
                         WHERE m.user_id = ? AND m.day = ? ORDER BY m.kind, m.id, i.id', 'is', uid(), $day);
        $meals = [];
        $energy = 0;
        foreach ($entries as $entry) {
            $id = (int) $entry['id'];
            $meals[$id] ??= ['id' => $id, 'name' => $entry['name'], 'kind' => $entry['kind'], 'items' => [], 'kcal' => 0];
            if ($entry['item_id'] !== null) {
                $meals[$id]['items'][] = $entry;
                $kcal = (float) $entry['kcal'];
                $meals[$id]['kcal'] += $kcal;
                $energy += $kcal;
            }
        }
        if (!$history) journal_today_header($date, $energy);
        ?>
        <div class="panel journal-ledger stack">
            <header class="journal-ledger-head row">
                <h2><?= $history ? journal_date($date) : t('Comidas de hoy', 'Today’s meals') ?></h2>
                <?php if ($history && $meals): ?>
                    <p class="journal-total"><span><?= t('Total del día', 'Daily total') ?></span> <strong class="journal-energy"><?= journal_number($energy) ?> kcal</strong></p>
                <?php endif; ?>
            <div class="actions journal-actions">
                <?php if ($history): ?><a class="button" href="?page=log&amp;day=<?= $day ?>"><?= t('Registrar comida', 'Log a meal') ?></a><?php endif; ?>
                <a class="button secondary" href="?page=saved&amp;day=<?= $day ?>"><?= t('Mis comidas', 'My saved meals') ?></a>
            </div>
            </header>
            <?php if (!$meals): ?>
                <p class="journal-empty muted"><?= t('Todavía no hay comidas registradas para este día.', 'No meals have been logged for this day yet.') ?></p>
            <?php else: ?>
                <div class="journal-entries stack">
                    <?php foreach ($meals as $meal) { journal_meal($meal); } ?>
                </div>
            <?php endif; ?>
        </div>
        <?php if ($history):
            $neighbors = rows('SELECT (SELECT MAX(day) FROM meals WHERE user_id = ? AND day < ?) AS older,
                                      (SELECT MIN(day) FROM meals WHERE user_id = ? AND day > ?) AS newer',
                               'isis', uid(), $day, uid(), $day)[0];
            if ($neighbors['older'] !== null || $neighbors['newer'] !== null): ?>
                <nav class="actions journal-neighbors" aria-label="<?= t('Días con registros', 'Days with entries') ?>">
                    <?php if ($neighbors['older'] !== null): ?><a href="?page=history&amp;date=<?= e($neighbors['older']) ?>"><?= t('Registro anterior', 'Previous logged day') ?></a><?php endif; ?>
                    <?php if ($neighbors['newer'] !== null): ?><a href="?page=history&amp;date=<?= e($neighbors['newer']) ?>"><?= t('Registro siguiente', 'Next logged day') ?></a><?php endif; ?>
                </nav>
            <?php endif;
        endif; ?>
    </section>
    <?php
}
