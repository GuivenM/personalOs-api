<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\QuitStats;
use Helpers\Response;
use Middleware\Auth;

/**
 * Quit tracker — things the user is trying to stop (smoking, alcohol,
 * social media, sugar...), with a "days clean" counter, relapse and craving
 * logs, milestones and optional money saved.
 *
 * GET    /api/addictions                   → list (active first) with stats
 * POST   /api/addictions                   → create { name, daily_cost?, quit_at? }
 * GET    /api/addictions/{id}              → detail + last 30 logs
 * PUT    /api/addictions/{id}              → { name?, daily_cost?, active? }
 * DELETE /api/addictions/{id}              → delete it and its logs for good
 * POST   /api/addictions/{id}/relapse      → { occurred_at?, trigger?, note? } restarts the clean run
 * POST   /api/addictions/{id}/craving      → { intensity?, resisted?, trigger?, note? }
 */
class AddictionController
{
    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $user = Auth::check();

        match (true) {
            $method === 'GET'    && !$id && !$action              => $this->list($user),
            $method === 'POST'   && !$id && !$action              => $this->create($user, $body),
            $method === 'GET'    && $id  && !$action              => $this->show($user, $id),
            $method === 'PUT'    && $id  && !$action              => $this->update($user, $id, $body),
            $method === 'DELETE' && $id  && !$action              => $this->destroy($user, $id),
            $method === 'POST'   && $id  && $action === 'relapse' => $this->relapse($user, $id, $body),
            $method === 'POST'   && $id  && $action === 'craving' => $this->craving($user, $id, $body),
            default => Response::error('Route addictions inconnue.', 404),
        };
    }

    // GET /api/addictions
    private function list(array $user): void
    {
        $stmt = Database::get()->prepare(
            'SELECT * FROM m_w_addictions WHERE user_id = ? ORDER BY active DESC, created_at ASC'
        );
        $stmt->execute([$user['id']]);

        Response::json(array_map(fn($row) => $this->present($row), $stmt->fetchAll(\PDO::FETCH_ASSOC)));
    }

    // POST /api/addictions
    private function create(array $user, array $b): void
    {
        $name = trim((string)($b['name'] ?? ''));
        if ($name === '' || $this->len($name) > 100) Response::error('name : 1 à 100 caractères.', 422);

        $cost = $this->parseCost($b['daily_cost'] ?? null);
        $now  = new \DateTimeImmutable();
        $at   = isset($b['quit_at']) && $b['quit_at'] !== '' ? $this->parsePastDate($b['quit_at'], 'quit_at') : $now;

        $db = Database::get();
        $db->prepare(
            'INSERT INTO m_w_addictions (user_id, name, started_at, quit_at, daily_cost)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$user['id'], $name, $at->format('Y-m-d H:i:s'), $at->format('Y-m-d H:i:s'), $cost]);

        $row = $this->find($user, (int)$db->lastInsertId());
        Response::json($this->present($row), 201);
    }

    // GET /api/addictions/{id}
    private function show(array $user, int $id): void
    {
        Response::json($this->present($this->find($user, $id), true));
    }

    // PUT /api/addictions/{id}
    private function update(array $user, int $id, array $b): void
    {
        $this->find($user, $id);

        $fields = [];
        $params = [];

        if (array_key_exists('name', $b)) {
            $name = trim((string)$b['name']);
            if ($name === '' || $this->len($name) > 100) Response::error('name : 1 à 100 caractères.', 422);
            $fields[] = 'name = ?';
            $params[] = $name;
        }
        if (array_key_exists('daily_cost', $b)) {
            $fields[] = 'daily_cost = ?';
            $params[] = $this->parseCost($b['daily_cost']);
        }
        if (array_key_exists('active', $b)) {
            $fields[] = 'active = ?';
            $params[] = (int)(bool)$b['active'];
        }
        if (!$fields) Response::error('Aucun champ à modifier.', 422);

        $params[] = $id;
        $params[] = $user['id'];
        Database::get()
            ->prepare('UPDATE m_w_addictions SET ' . implode(', ', $fields) . ' WHERE id = ? AND user_id = ?')
            ->execute($params);

        Response::json($this->present($this->find($user, $id)));
    }

    // DELETE /api/addictions/{id} — sensitive data: really delete, don't just archive.
    private function destroy(array $user, int $id): void
    {
        $this->find($user, $id);

        $db = Database::get();
        $db->prepare('DELETE FROM m_w_addiction_logs WHERE addiction_id = ? AND user_id = ?')->execute([$id, $user['id']]);
        $db->prepare('DELETE FROM m_w_addictions WHERE id = ? AND user_id = ?')->execute([$id, $user['id']]);

        Response::json(['message' => 'Supprimé.']);
    }

    // POST /api/addictions/{id}/relapse
    private function relapse(array $user, int $id, array $b): void
    {
        $row = $this->find($user, $id);

        $quitAt = new \DateTimeImmutable($row['quit_at']);
        $when   = isset($b['occurred_at']) && $b['occurred_at'] !== ''
            ? $this->parsePastDate($b['occurred_at'], 'occurred_at')
            : new \DateTimeImmutable();

        if ($when < $quitAt) {
            Response::error('Une rechute ne peut pas précéder le début de la série en cours.', 422);
        }

        $db = Database::get();
        $db->prepare(
            'INSERT INTO m_w_addiction_logs (addiction_id, user_id, type, occurred_at, trigger_note, note)
             VALUES (?, ?, "relapse", ?, ?, ?)'
        )->execute([
            $id, $user['id'], $when->format('Y-m-d H:i:s'),
            $this->shortText($b['trigger'] ?? null, 255),
            $this->shortText($b['note'] ?? null, 1000),
        ]);

        // The clean run restarts at the moment of the relapse.
        $db->prepare('UPDATE m_w_addictions SET quit_at = ? WHERE id = ? AND user_id = ?')
           ->execute([$when->format('Y-m-d H:i:s'), $id, $user['id']]);

        Response::json($this->present($this->find($user, $id), true));
    }

    // POST /api/addictions/{id}/craving
    private function craving(array $user, int $id, array $b): void
    {
        $this->find($user, $id);

        $intensity = null;
        if (isset($b['intensity']) && $b['intensity'] !== '') {
            $intensity = (int)$b['intensity'];
            if ($intensity < 1 || $intensity > 5) Response::error('intensity : entre 1 et 5.', 422);
        }

        Database::get()->prepare(
            'INSERT INTO m_w_addiction_logs
                (addiction_id, user_id, type, occurred_at, intensity, resisted, trigger_note, note)
             VALUES (?, ?, "craving", ?, ?, ?, ?, ?)'
        )->execute([
            $id, $user['id'], date('Y-m-d H:i:s'), $intensity,
            (int)(bool)($b['resisted'] ?? true),
            $this->shortText($b['trigger'] ?? null, 255),
            $this->shortText($b['note'] ?? null, 1000),
        ]);

        Response::json($this->present($this->find($user, $id), true), 201);
    }

    // ------------------------------------------------------------------ //

    /** @return array<string,mixed> */
    private function find(array $user, int $id): array
    {
        $stmt = Database::get()->prepare('SELECT * FROM m_w_addictions WHERE id = ? AND user_id = ? LIMIT 1');
        $stmt->execute([$id, $user['id']]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$row) Response::error('Introuvable.', 404);
        return $row;
    }

    /** Row + computed stats (+ recent logs when $withLogs). */
    private function present(array $row, bool $withLogs = false): array
    {
        $db = Database::get();
        $id = (int)$row['id'];

        $stmt = $db->prepare(
            'SELECT occurred_at FROM m_w_addiction_logs
             WHERE addiction_id = ? AND type = "relapse" ORDER BY occurred_at ASC'
        );
        $stmt->execute([$id]);
        $relapses = array_map(fn($t) => new \DateTimeImmutable($t), $stmt->fetchAll(\PDO::FETCH_COLUMN));

        $stmt = $db->prepare(
            'SELECT COUNT(*) AS total, COALESCE(SUM(resisted = 1), 0) AS resisted
             FROM m_w_addiction_logs WHERE addiction_id = ? AND type = "craving"'
        );
        $stmt->execute([$id]);
        $cravings = $stmt->fetch(\PDO::FETCH_ASSOC);

        $cost  = $row['daily_cost'] === null ? null : (float)$row['daily_cost'];
        $quit  = new \DateTimeImmutable($row['quit_at']);
        $stats = QuitStats::compute(new \DateTimeImmutable($row['started_at']), $quit, $relapses, new \DateTimeImmutable(), $cost);

        $out = [
            'id'                => $id,
            'name'              => $row['name'],
            'active'            => (bool)$row['active'],
            'daily_cost'        => $cost,
            'started_at'        => (new \DateTimeImmutable($row['started_at']))->format('c'),
            'quit_at'           => $quit->format('c'),
            ...$stats,
            'cravings'          => (int)$cravings['total'],
            'cravings_resisted' => (int)$cravings['resisted'],
        ];

        if ($withLogs) {
            $stmt = $db->prepare(
                'SELECT id, type, occurred_at, intensity, resisted, trigger_note, note
                 FROM m_w_addiction_logs WHERE addiction_id = ?
                 ORDER BY occurred_at DESC, id DESC LIMIT 30'
            );
            $stmt->execute([$id]);
            $out['logs'] = array_map(fn($l) => [
                'id'          => (int)$l['id'],
                'type'        => $l['type'],
                'occurred_at' => (new \DateTimeImmutable($l['occurred_at']))->format('c'),
                'intensity'   => $l['intensity'] === null ? null : (int)$l['intensity'],
                'resisted'    => (bool)$l['resisted'],
                'trigger'     => $l['trigger_note'],
                'note'        => $l['note'],
            ], $stmt->fetchAll(\PDO::FETCH_ASSOC));
        }

        return $out;
    }

    private function parseCost(mixed $v): ?float
    {
        if ($v === null || $v === '') return null;
        if (!is_numeric($v) || (float)$v < 0 || (float)$v > 1000000) {
            Response::error('daily_cost : nombre positif.', 422);
        }
        return round((float)$v, 2);
    }

    /** "YYYY-MM-DD" or "YYYY-MM-DD HH:MM[:SS]" / ISO 8601, never in the future. */
    private function parsePastDate(mixed $v, string $field): \DateTimeImmutable
    {
        try {
            $d = new \DateTimeImmutable((string)$v);
        } catch (\Exception) {
            Response::error("$field : date invalide.", 422);
        }
        if ($d > new \DateTimeImmutable()) Response::error("$field ne peut pas être dans le futur.", 422);
        return $d;
    }

    private function shortText(mixed $v, int $max): ?string
    {
        if ($v === null) return null;
        $t = trim((string)$v);
        if ($t === '') return null;
        return $this->cut($t, $max);
    }

    // mbstring isn't guaranteed on every host (TemplateController guards it too).
    private function len(string $s): int
    {
        if (function_exists('mb_strlen')) return mb_strlen($s);
        return preg_match_all('/./us', $s) ?: strlen($s);
    }

    private function cut(string $s, int $max): string
    {
        if (function_exists('mb_substr')) return mb_substr($s, 0, $max);
        return preg_match('/^.{0,' . $max . '}/us', $s, $m) ? $m[0] : substr($s, 0, $max);
    }
}
