<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\QuoteLikes;
use Helpers\Response;
use Middleware\Auth;

/**
 * GET    /api/liked-quotes            → the user's liked quotes, newest first
 * POST   /api/liked-quotes            { text, source? } → like (idempotent) → { key, liked: true }
 * DELETE /api/liked-quotes/{key}      → unlike (key = sha1 given by the dashboard / the like call)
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
                $method === 'GET'    && $action === null => Response::json(['quotes' => QuoteLikes::all($db, $uid)]),
                $method === 'POST'   && $action === null => $this->like($db, $uid, $body),
                $method === 'DELETE' && $action !== null && preg_match('/^[a-f0-9]{40}$/', $action) === 1
                    => $this->unlike($db, $uid, $action),
                default => Response::error('Route liked-quotes inconnue.', 404),
            };
        } catch (\PDOException $e) {
            // Table not created yet (migration 2026_12_quote_likes.sql missing).
            if ((int)($e->errorInfo[1] ?? 0) === 1146) {
                Response::error('Likes non pris en charge (migration manquante).', 501);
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
        $key = QuoteLikes::like($db, $uid, $text, (string)($b['source'] ?? ''));
        Response::json(['key' => $key, 'liked' => true], 201);
    }

    private function unlike(\PDO $db, int $uid, string $key): never
    {
        QuoteLikes::unlike($db, $uid, $key);
        Response::json(['key' => $key, 'liked' => false]);
    }
}
