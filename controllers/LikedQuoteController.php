<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\CustomQuotes;
use Helpers\QuoteLikes;
use Helpers\Response;
use Middleware\Auth;

/**
 * GET    /api/liked-quotes            → { quotes: liked quotes, custom: the user's own typed-in quotes }, newest first
 * POST   /api/liked-quotes            { text, source? } → like (idempotent) → { key, liked: true }
 * POST   /api/liked-quotes            { text, source?, custom: true } → add an own quote → { id, custom: true }
 * DELETE /api/liked-quotes/{key}      → unlike (key = sha1 given by the dashboard / the like call)
 * DELETE /api/liked-quotes/{id}       → delete an own quote (numeric id)
 */
class LikedQuoteController
{
    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        $user = Auth::check();
        $db   = Database::get();
        $uid  = (int)$user['id'];

        try {
            match (true) {
                $method === 'GET'    && $action === null && $id === null
                    => Response::json(['quotes' => QuoteLikes::all($db, $uid), 'custom' => CustomQuotes::all($db, $uid)]),
                $method === 'POST'   && $action === null && $id === null => $this->like($db, $uid, $body),
                $method === 'DELETE' && $id !== null && $action === null => $this->deleteCustom($db, $uid, $id),
                $method === 'DELETE' && $action !== null && preg_match('/^[a-f0-9]{40}$/', $action) === 1
                    => $this->unlike($db, $uid, $action),
                default => Response::error('Route liked-quotes inconnue.', 404),
            };
        } catch (\PDOException $e) {
            // Table not created yet (migration 2026_12_quote_likes.sql missing).
            if ((int)($e->errorInfo[1] ?? 0) === 1146) {
                Response::error('Citations non prises en charge (migration manquante).', 501);
            }
            throw $e;
        }
    }

    private function like(\PDO $db, int $uid, array $b): never
    {
        $text = trim((string)($b['text'] ?? ''));
        if ($text === '' || mb_strlen($text) > 2000) {
            Response::error('Citation invalide.', 422);
        }
        if (!empty($b['custom'])) {
            if (mb_strlen($text) > CustomQuotes::MAX_LENGTH) {
                Response::error('Citation trop longue (1000 caractères maximum).', 422);
            }
            $id = CustomQuotes::add($db, $uid, $text, (string)($b['source'] ?? ''));
            Response::json(['id' => $id, 'custom' => true], 201);
        }

        $key = QuoteLikes::like($db, $uid, $text, (string)($b['source'] ?? ''));
        Response::json(['key' => $key, 'liked' => true], 201);
    }

    private function deleteCustom(\PDO $db, int $uid, int $id): never
    {
        CustomQuotes::delete($db, $uid, $id);
        Response::json(['id' => $id, 'deleted' => true]);
    }

    private function unlike(\PDO $db, int $uid, string $key): never
    {
        QuoteLikes::unlike($db, $uid, $key);
        Response::json(['key' => $key, 'liked' => false]);
    }
}
