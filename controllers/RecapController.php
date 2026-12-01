<?php

declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\RecapCache;
use Helpers\RecapStats;
use Helpers\Response;
use Helpers\Stats;
use Middleware\Auth;

/**
 * Monthly recap, shown in the app as swipeable cards.
 *
 * GET /api/recap/months                       → months that have data (last 12)
 * GET /api/recap?month=YYYY-MM&language=en|fr → numbers for the cards + a short AI note
 *
 * A finished month is generated once (stats + AI note) and cached in
 * m_w_recaps; the current month is a free preview without the AI note.
 */
class RecapController
{
    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $user = Auth::check();

        match (true) {
            $method === 'GET' && $action === 'months' => $this->months($user),
            $method === 'GET'                         => $this->recap($user),
            default                                   => Response::error('Route recap inconnue.', 404),
        };
    }

    // ── GET /api/recap/months ──────────────────────────────────────────────────

    private function months(array $user): void
    {
        $stmt = Database::get()->prepare(
            'SELECT DATE_FORMAT(l.log_date, "%Y-%m") AS m, COUNT(*) AS done
             FROM m_w_template_logs l
             JOIN m_w_template_blocks b ON b.id = l.template_block_id
             JOIN m_w_week_templates t  ON t.id = b.template_id
             WHERE t.user_id = ? AND l.status = "done"
             GROUP BY m ORDER BY m DESC LIMIT 12'
        );
        $stmt->execute([$user['id']]);

        $current = date('Y-m');
        $months  = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $months[] = ['month' => $row['m'], 'done_blocks' => (int)$row['done'], 'completed' => $row['m'] < $current];
        }
        Response::json(['months' => $months]);
    }

    // ── GET /api/recap ─────────────────────────────────────────────────────────

    private function recap(array $user): void
    {
        $month = $_GET['month'] ?? date('Y-m');
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            Response::error('Format mois invalide (YYYY-MM).', 422);
        }

        // The app sends its language; RECAP_LANGUAGE is the server-wide default.
        $requested = $_GET['language'] ?? '';
        $lang      = $requested === 'en' ? 'en'
            : ($requested === 'fr' ? 'fr' : (strtolower((string)getenv('RECAP_LANGUAGE')) === 'english' ? 'en' : 'fr'));

        $db       = Database::get();
        $complete = $month < date('Y-m');

        if ($complete) {
            $cached = RecapCache::get($db, $user['id'], $month, $lang);
            if ($cached !== null) Response::json($cached);
        }

        $data  = $this->collectData($user['id'], $month);
        $story = $this->storyStats($user['id'], $month, $complete, $data);

        // The AI note is the only costly part: finished months only, once.
        $ai = null;
        if ($complete && $story['has_data']) {
            $prevMonth = (new \DateTime($month . '-01'))->modify('-1 month')->format('Y-m');
            try {
                $text = trim($this->callClaude($data, $this->collectData($user['id'], $prevMonth), $month, $lang));
                $ai   = $text !== '' ? $text : null;
            } catch (\Throwable) {
                $ai = null; // the cards work without it; retried at the next opening
            }
        }

        $payload = $story + ['ai' => $ai, 'recap' => $ai ?? '', 'data' => $data];
        if ($complete && $ai !== null) RecapCache::put($db, $user['id'], $month, $lang, $payload);

        Response::json($payload);
    }

    // ── Chiffres des cartes ────────────────────────────────────────────────────

    /** @return array<string,mixed> */
    private function storyStats(int $userId, string $month, bool $complete, array $data): array
    {
        $db         = Database::get();
        $today      = new \DateTimeImmutable('today');
        $monthStart = new \DateTimeImmutable($month . '-01');
        $monthEnd   = $monthStart->modify('last day of this month');
        $end        = $monthEnd < $today ? $monthEnd : $today;

        $cur       = $this->monthBlocks($userId, $monthStart, $end);
        $prevStart = $monthStart->modify('-1 month');
        $prev      = $this->monthBlocks($userId, $prevStart, $prevStart->modify('last day of this month'));
        $weekdays  = RecapStats::bestWorst($cur['by_weekday']);

        $from = $monthStart->format('Y-m-d');
        $to   = $end->format('Y-m-d');

        // Quit tracker: only if the user has one. Never any name.
        $quit = null;
        try {
            $stmt = $db->prepare('SELECT COUNT(*) FROM m_w_addictions WHERE user_id = ? AND active = 1');
            $stmt->execute([$userId]);
            if ((int)$stmt->fetchColumn() > 0) {
                $stmt = $db->prepare(
                    'SELECT COALESCE(SUM(type = "craving" AND resisted = 1), 0), COALESCE(SUM(type = "relapse"), 0)
                     FROM m_w_addiction_logs WHERE user_id = ? AND occurred_at BETWEEN ? AND ?'
                );
                $stmt->execute([$userId, $from . ' 00:00:00', $to . ' 23:59:59']);
                [$held, $slips] = $stmt->fetch(\PDO::FETCH_NUM);

                $stmt = $db->prepare(
                    'SELECT COALESCE(MAX(GREATEST(0, DATEDIFF(?, quit_at))), 0)
                     FROM m_w_addictions WHERE user_id = ? AND active = 1 AND quit_at <= ?'
                );
                $stmt->execute([$to, $userId, $to . ' 23:59:59']);
                $quit = [
                    'cravings_held'      => (int)$held,
                    'slips'              => (int)$slips,
                    'longest_clean_days' => (int)$stmt->fetchColumn(),
                ];
            }
        } catch (\Throwable) {
            $quit = null;
        }

        $journal = 0;
        try {
            $stmt = $db->prepare('SELECT COUNT(*) FROM m_w_journal_entries WHERE user_id = ? AND entry_date BETWEEN ? AND ?');
            $stmt->execute([$userId, $from, $to]);
            $journal = (int)$stmt->fetchColumn();
        } catch (\Throwable) {
        }

        $health = $data['health'] ?? null;
        $sum    = fn(array $rows, string $key) => array_sum(array_map(fn($r) => (int)($r[$key] ?? 0), $rows));

        return [
            'month'   => $month,
            'partial' => !$complete,
            'has_data' => $cur['done'] > 0,
            'blocks'  => [
                'done'         => $cur['done'],
                'total'        => $cur['total'],
                'rate'         => $cur['rate'],
                'perfect_days' => $cur['perfect'],
                'prev_done'    => $prev['done'],
                'prev_rate'    => $prev['rate'],
            ],
            'best_streak' => (int)($data['maxStreak'] ?? 0),
            'weekdays'    => $weekdays,
            'books'       => [
                'finished' => array_map(fn($b) => ['title' => $b['title'], 'author' => $b['author']], $data['booksFinished'] ?? []),
                'reading'  => array_map(fn($b) => ['title' => $b['title'], 'author' => $b['author']], $data['booksReading'] ?? []),
            ],
            'quit'    => $quit,
            'journal' => ['entries' => $journal],
            'health'  => $health ? [
                'days_logged' => (int)($health['days_logged'] ?? 0),
                'sleep'       => (int)($health['sleep_ok'] ?? 0),
                'exercise'    => (int)($health['exercise_ok'] ?? 0),
                'food'        => (int)($health['food_ok'] ?? 0),
            ] : null,
            'learning_minutes' => $sum($data['learning'] ?? [], 'total_min'),
            'music_minutes'    => $sum($data['music'] ?? [], 'total_min'),
            'spiritual_days'   => $sum($data['spiritual'] ?? [], 'days_done'),
        ];
    }

    /**
     * Blocks done / planned over [from, end], days without a log counted as
     * missed (see Helpers\Stats).
     *
     * @return array{done:int,total:int,rate:?float,perfect:int,by_weekday:array<int,?float>}
     */
    private function monthBlocks(int $userId, \DateTimeImmutable $from, \DateTimeImmutable $end): array
    {
        $db   = Database::get();
        $base = 'FROM m_w_template_logs l
                 JOIN m_w_template_blocks b ON b.id = l.template_block_id
                 JOIN m_w_week_templates t  ON t.id = b.template_id
                 WHERE t.user_id = ?';

        $stmt = $db->prepare("SELECT l.log_date, COUNT(*) AS total, SUM(l.status = 'done') AS done $base AND l.log_date BETWEEN ? AND ? GROUP BY l.log_date");
        $stmt->execute([$userId, $from->format('Y-m-d'), $end->format('Y-m-d')]);
        $logs = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $logs[$r['log_date']] = ['total' => (int)$r['total'], 'done' => (int)$r['done']];
        }

        $stmt = $db->prepare("SELECT MIN(l.log_date) $base");
        $stmt->execute([$userId]);
        $first = $stmt->fetchColumn() ?: null;

        $stmt = $db->prepare(
            'SELECT b.day_of_week, COUNT(*) FROM m_w_template_blocks b
             JOIN m_w_week_templates t ON t.id = b.template_id
             WHERE t.user_id = ? AND t.active = 1 GROUP BY b.day_of_week'
        );
        $stmt->execute([$userId]);
        $expected = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_NUM) as [$dow, $n]) $expected[(int)$dow] = (int)$n;

        $days = $end < $from ? [] : Stats::days($logs, $expected, $first, $from, $end);

        return RecapStats::totals($days) + ['by_weekday' => Stats::byWeekday($days, $end->modify('+1 day'))];
    }

    // ── Collecte des données du mois ───────────────────────────────────────────

    private function collectData(int $userId, string $month): array
    {
        $db   = Database::get();
        $from = $month . '-01';
        $to   = date('Y-m-t', strtotime($from));

        // Blocs
        $stmt = $db->prepare(
            'SELECT
                COUNT(*)                    AS total,
                SUM(l.status = "done")      AS done,
                SUM(l.status = "partial")   AS partial,
                SUM(l.status = "skipped")   AS skipped
            FROM m_w_template_logs l
            JOIN m_w_template_blocks b ON b.id = l.template_block_id
            JOIN m_w_week_templates t  ON t.id = b.template_id
            WHERE t.user_id = ? AND l.log_date BETWEEN ? AND ?'
        );
        $stmt->execute([$userId, $from, $to]);
        $blocks = $stmt->fetch(\PDO::FETCH_ASSOC);

        // Streak max du mois
        $stmt = $db->prepare(
            'SELECT DISTINCT l.log_date
            FROM m_w_template_logs l
            JOIN m_w_template_blocks b ON b.id = l.template_block_id
            JOIN m_w_week_templates t  ON t.id = b.template_id
            WHERE t.user_id = ? AND l.status = "done"
            AND l.log_date BETWEEN ? AND ?
            ORDER BY l.log_date ASC'
        );
        $stmt->execute([$userId, $from, $to]);
        $doneDates  = $stmt->fetchAll(\PDO::FETCH_COLUMN);
        $maxStreak  = $this->computeMaxStreak($doneDates);

        // Livres terminés ce mois
        $stmt = $db->prepare(
            'SELECT title, author, phase FROM m_w_books
             WHERE user_id = ? AND status = "done"
               AND updated_at BETWEEN ? AND ?'
        );
        $stmt->execute([$userId, $from . ' 00:00:00', $to . ' 23:59:59']);
        $booksFinished = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Livres en cours
        $stmt = $db->prepare(
            'SELECT title, author FROM m_w_books WHERE user_id = ? AND status = "reading"'
        );
        $stmt->execute([$userId]);
        $booksReading = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Apprentissage
        $stmt = $db->prepare(
            'SELECT domain, SUM(duration_min) AS total_min, COUNT(*) AS sessions
             FROM m_w_learning_sessions
             WHERE user_id = ? AND session_date BETWEEN ? AND ?
             GROUP BY domain ORDER BY total_min DESC'
        );
        $stmt->execute([$userId, $from, $to]);
        $learning = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Musique
        $stmt = $db->prepare(
            'SELECT session_type, SUM(duration_min) AS total_min, COUNT(*) AS sessions
             FROM m_w_music_sessions
             WHERE user_id = ? AND session_date BETWEEN ? AND ?
             GROUP BY session_type ORDER BY total_min DESC'
        );
        $stmt->execute([$userId, $from, $to]);
        $music = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Projets actifs
        $stmt = $db->prepare(
            'SELECT name, domain, status FROM m_w_projects
             WHERE user_id = ? AND status IN ("active", "done")
             ORDER BY status = "done" DESC, updated_at DESC
             LIMIT 6'
        );
        $stmt->execute([$userId]);
        $projects = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Santé
        $stmt = $db->prepare(
            'SELECT
                COUNT(*)              AS days_logged,
                SUM(sleep_ok)         AS sleep_ok,
                SUM(exercise_ok)      AS exercise_ok,
                SUM(food_ok)          AS food_ok
             FROM m_w_health_logs
             WHERE user_id = ? AND log_date BETWEEN ? AND ?'
        );
        $stmt->execute([$userId, $from, $to]);
        $health = $stmt->fetch(\PDO::FETCH_ASSOC);

        // Spiritualité
        $stmt = $db->prepare(
            'SELECT p.name, COUNT(*) AS days_done
             FROM m_w_spiritual_logs l
             JOIN m_w_spiritual_practices p ON p.id = l.practice_id
             WHERE l.user_id = ? AND l.done = 1
               AND l.log_date BETWEEN ? AND ?
             GROUP BY p.id ORDER BY days_done DESC'
        );
        $stmt->execute([$userId, $from, $to]);
        $spiritual = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Vision
        $stmt = $db->prepare('SELECT vision_text FROM m_w_user_settings WHERE user_id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $vision = $stmt->fetchColumn();

        return compact(
            'month',
            'blocks',
            'maxStreak',
            'booksFinished',
            'booksReading',
            'learning',
            'music',
            'projects',
            'health',
            'spiritual',
            'vision'
        );
    }

    // ── Appel API Anthropic ────────────────────────────────────────────────────

    private function callClaude(array $data, array $prevData, string $month, string $lang): string
    {
        $key = CFG['gemini']['key'] ?? '';
        if (!$key) throw new \RuntimeException('Clé API Gemini non configurée.');

        $prompt  = $this->buildPrompt($data, $prevData, $month, $lang);
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent?key=' . $key;
        $payload = json_encode([
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'maxOutputTokens' => 400,
                'temperature'     => 0.7,
            ],
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            // TLS is verified. Only if the host has no CA bundle: GEMINI_INSECURE=true in .env.
            CURLOPT_SSL_VERIFYPEER => getenv('GEMINI_INSECURE') !== 'true',
            CURLOPT_SSL_VERIFYHOST => getenv('GEMINI_INSECURE') === 'true' ? 0 : 2,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 30,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!$response || $httpCode !== 200) {
            throw new \RuntimeException('Erreur API Gemini : HTTP ' . $httpCode);
        }

        $decoded = json_decode($response, true);
        return (string)($decoded['candidates'][0]['content']['parts'][0]['text'] ?? '');
    }

    // ── Construction du prompt ─────────────────────────────────────────────────

    private function buildPrompt(array $d, array $prev, string $month, string $lang): string
    {
        $monthLabel = $month;
        try {
            $dt = new \DateTime($month . '-01');
            $fmt = new \IntlDateFormatter('fr_FR', \IntlDateFormatter::LONG, \IntlDateFormatter::NONE);
            $fmt->setPattern('MMMM yyyy');
            $monthLabel = $fmt->format($dt) ?: $month;
        } catch (\Throwable) {
            $monthLabel = $month;
        }

        $lines = [];

        // Vision
        if ($d['vision']) {
            $lines[] = "**Vision personnelle :** {$d['vision']}";
        }

        // Blocs
        $b = $d['blocks'];
        if ($b['total'] > 0) {
            $pct = round(($b['done'] / $b['total']) * 100);
            $lines[] = "**Blocs quotidiens :** {$b['done']}/{$b['total']} complétés ({$pct}%), streak max {$d['maxStreak']} jours";
        }

        // Livres
        if (!empty($d['booksFinished'])) {
            $titles = array_map(fn($b) => "{$b['title']} ({$b['author']})", $d['booksFinished']);
            $lines[] = "**Livres terminés :** " . implode(', ', $titles);
        }
        if (!empty($d['booksReading'])) {
            $titles = array_map(fn($b) => $b['title'], $d['booksReading']);
            $lines[] = "**En cours de lecture :** " . implode(', ', $titles);
        }

        // Apprentissage
        if (!empty($d['learning'])) {
            $parts = array_map(fn($l) => "{$l['domain']} ({$l['total_min']}min, {$l['sessions']} sessions)", $d['learning']);
            $lines[] = "**Apprentissage :** " . implode(' | ', $parts);
        }

        // Musique
        if (!empty($d['music'])) {
            $totalMin = array_sum(array_column($d['music'], 'total_min'));
            $parts    = array_map(fn($m) => "{$m['session_type']} ({$m['total_min']}min)", $d['music']);
            $lines[]  = "**Musique :** {$totalMin}min au total — " . implode(' | ', $parts);
        }

        // Projets
        if (!empty($d['projects'])) {
            $parts   = array_map(fn($p) => "{$p['name']} ({$p['status']})", $d['projects']);
            $lines[] = "**Projets :** " . implode(', ', $parts);
        }

        // Santé
        $h = $d['health'];
        if ($h['days_logged'] > 0) {
            $lines[] = "**Santé :** {$h['days_logged']} jours loggés — sommeil {$h['sleep_ok']}j, sport {$h['exercise_ok']}j, alimentation {$h['food_ok']}j";
        }

        // Spiritualité
        if (!empty($d['spiritual'])) {
            $parts   = array_map(fn($s) => "{$s['name']} ({$s['days_done']} jours)", $d['spiritual']);
            $lines[] = "**Pratiques spirituelles :** " . implode(' | ', $parts);
        }

        $prevLines = [];
        $pb = $prev['blocks'];
        if ($pb['total'] > 0) {
            $prevLines[] = "Blocs : {$pb['done']}/{$pb['total']} complétés, streak max {$prev['maxStreak']}j";
        }
        $prevTotalLearn = array_sum(array_column($prev['learning'], 'total_min'));
        if ($prevTotalLearn > 0) {
            $prevLines[] = "Apprentissage : {$prevTotalLearn}min";
        }

        $prevTotalMusic = array_sum(array_column($prev['music'], 'total_min'));
        if ($prevTotalMusic > 0) {
            $prevLines[] = "Musique : {$prevTotalMusic}min";
        }
        if (!empty($prev['booksFinished'])) {
            $prevLines[] = count($prev['booksFinished']) . " livre(s) terminé(s)";
        }

        $prevBlock = !empty($prevLines)
            ? "\n**Mois précédent (" . $prev['month'] . ") pour comparaison :**\n" . implode(' | ', $prevLines)
            : '';

        $dataBlock = implode("\n", $lines);

        $language = $lang === 'en' ? 'English' : 'français';

        return <<<PROMPT
Tu es l'assistant personnel de l'utilisateur, qui s'est fixé des objectifs de développement personnel et professionnel grâce à une discipline régulière.

Voici ses données pour le mois de {$monthLabel} :

{$dataBlock}
{$prevBlock}

Écris la conclusion d'un récap mensuel qui s'affichera en dernière carte, dans l'application.
Ton : chaleureux, direct, honnête, jamais condescendant. 2 à 3 phrases, 60 mots maximum, rédigées en {$language}, sans liste, sans titre, sans emoji.
Appuie-toi sur un point fort concret tiré des chiffres (blocs complétés, série, livres, jours sans rechute...). Si le mois précédent est disponible, compare-le en une demi-phrase, sans dramatiser. Termine par une phrase d'élan pour le mois suivant.
PROMPT;
    }

    // ── Calcul streak max ──────────────────────────────────────────────────────

    private function computeMaxStreak(array $dates): int
    {
        if (!$dates) return 0;

        $max     = 1;
        $current = 1;

        for ($i = 1; $i < count($dates); $i++) {
            $prev = new \DateTime($dates[$i - 1]);
            $curr = new \DateTime($dates[$i]);
            $diff = (int)$prev->diff($curr)->days;

            if ($diff === 1) {
                $current++;
                $max = max($max, $current);
            } else {
                $current = 1;
            }
        }

        return $max;
    }
}
