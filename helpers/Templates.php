<?php
declare(strict_types=1);

namespace Helpers;

/** Creation of a user's weekly template (m_w_week_templates). */
final class Templates
{
    /**
     * Returns the id of the user's active template, creating one when there
     * is none. With $withStarter the new template is filled with
     * [StarterWeek] in $lang ('en' or 'fr'); otherwise it is created empty.
     */
    public static function ensureActive(\PDO $db, int $userId, bool $withStarter = false, string $lang = 'en'): int
    {
        $stmt = $db->prepare('SELECT id FROM m_w_week_templates WHERE user_id = ? AND active = 1 LIMIT 1');
        $stmt->execute([$userId]);
        $existing = $stmt->fetchColumn();
        if ($existing) return (int)$existing;

        // The table's DDL isn't versioned in this repo: only fill `name` if
        // the column exists, so this works whichever way it was created.
        $columns = array_column($db->query('SHOW COLUMNS FROM m_w_week_templates')->fetchAll(\PDO::FETCH_ASSOC), 'Field');
        $values  = ['user_id' => $userId, 'active' => 1];
        if (in_array('name', $columns, true)) $values['name'] = 'My week';

        $db->prepare(
            'INSERT INTO m_w_week_templates (' . implode(', ', array_keys($values)) . ')
             VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')'
        )->execute(array_values($values));
        $templateId = (int)$db->lastInsertId();

        if ($withStarter) {
            $insert = $db->prepare(
                'INSERT INTO m_w_template_blocks
                    (template_id, user_id, day_of_week, name, description, time_start, time_end, order_index)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $order = [];
            foreach (StarterWeek::blocks($lang) as [$day, $name, $desc, $start, $end]) {
                $order[$day] = ($order[$day] ?? 0) + 1;
                $insert->execute([$templateId, $userId, $day, $name, $desc, $start, $end, $order[$day]]);
            }
        }

        return $templateId;
    }

    /**
     * The user's inactive "Archive" template: where blocks go when a schedule is replaced, so
     * their completion history (which hangs on them) is kept. It is never the active template,
     * so it never shows in the schedule; history queries (streak, stats, recap) still count it.
     */
    public static function ensureArchive(\PDO $db, int $userId): int
    {
        $columns = array_column($db->query('SHOW COLUMNS FROM m_w_week_templates')->fetchAll(\PDO::FETCH_ASSOC), 'Field');
        $hasName = in_array('name', $columns, true);

        $sql = 'SELECT id FROM m_w_week_templates WHERE user_id = ? AND active = 0'
             . ($hasName ? " AND name = 'Archive'" : '') . ' ORDER BY id LIMIT 1';
        $stmt = $db->prepare($sql);
        $stmt->execute([$userId]);
        $existing = $stmt->fetchColumn();
        if ($existing) return (int)$existing;

        $values = ['user_id' => $userId, 'active' => 0];
        if ($hasName) $values['name'] = 'Archive';

        $db->prepare(
            'INSERT INTO m_w_week_templates (' . implode(', ', array_keys($values)) . ')
             VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')'
        )->execute(array_values($values));
        return (int)$db->lastInsertId();
    }
}
