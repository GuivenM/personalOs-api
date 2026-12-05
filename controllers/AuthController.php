<?php
declare(strict_types=1);

namespace Controllers;

use Config\Database;
use Helpers\JWT;
use Helpers\Modules;
use Helpers\Response;
use Helpers\Templates;
use Helpers\Throttle;
use Helpers\UserTimezone;
use Middleware\Auth;

class AuthController
{
    public function dispatch(string $method, ?int $id, ?string $action, array $body): void
    {
        match (true) {
            $method === 'POST' && $action === 'login'    => $this->login($body),
            $method === 'POST' && $action === 'register' => $this->register($body),
            $method === 'POST' && $action === 'logout'   => $this->logout(),
            $method === 'GET'  && $action === 'me'       => $this->me(),
            $method === 'POST' && $action === 'refresh'  => $this->refresh(),
            $method === 'GET'  && $action === 'config'   => $this->config(),
            $method === 'POST' && $action === 'timezone' => $this->timezone($body),
            $method === 'POST' && $action === 'modules'  => $this->modules($body),
            default => Response::error('Action auth inconnue.', 404),
        };
    }

    // ------------------------------------------------------------------ //
    // POST /api/auth/login
    // ------------------------------------------------------------------ //
    private function login(array $b): void
    {
        $username = trim($b['username'] ?? '');
        $password = $b['password'] ?? '';

        if (!$username || !$password) {
            Response::error('Username et mot de passe requis.', 422);
        }

        // Brute-force protection: 10 failed attempts / 15 min per IP + username.
        $throttleKey = 'login:' . Throttle::ip() . ':' . strtolower($username);
        if (Throttle::blocked($throttleKey, 10, 900)) {
            Response::error('Trop de tentatives. Réessaie dans quelques minutes.', 429);
        }

        $db   = Database::get();
        $stmt = $db->prepare('SELECT id, username, password_hash FROM m_w_users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$user || !password_verify($password, $user['password_hash'])) {
            Throttle::record($throttleKey, 900);
            Response::error('Identifiants incorrects.', 401);
        }
        Throttle::clear($throttleKey);

        $token = JWT::encode(['sub' => $user['id']]);

        Response::json([
            'token' => $token,
            'user'  => $this->userPayload($db, (int)$user['id'], $user['username']),
        ]);
    }

    // ------------------------------------------------------------------ //
    // GET /api/auth/config — public: lets the app know whether to offer
    // "Create account" (REGISTRATION=open|invite|closed in .env).
    // ------------------------------------------------------------------ //
    private function config(): void
    {
        Response::json(['registration' => $this->registrationMode()]);
    }

    private function registrationMode(): string
    {
        $mode = strtolower((string)(CFG['app']['registration'] ?? 'invite'));
        return in_array($mode, ['open', 'invite', 'closed'], true) ? $mode : 'invite';
    }

    // ------------------------------------------------------------------ //
    // POST /api/auth/register  { email, username, password, timezone? }
    // Depends on REGISTRATION: open = anyone; invite = first account free,
    // then a valid JWT is required; closed = first account only.
    // ------------------------------------------------------------------ //
    private function register(array $b): void
    {
        $errors   = [];
        $username = trim($b['username'] ?? '');
        $password = $b['password'] ?? '';

        if (!preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username)) {
            $errors[] = 'Username : 3 à 32 caractères (lettres, chiffres, _ . -).';
        }
        if (!$password || strlen($password) < 8 || strlen($password) > 200) {
            $errors[] = 'Mot de passe : 8 caractères minimum.';
        }
        $email = strtolower(trim((string)($b['email'] ?? '')));
        if ($email === '' || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Email : adresse invalide.';
        }
        $timezone = isset($b['timezone']) ? trim((string)$b['timezone']) : '';
        if ($timezone !== '' && !UserTimezone::isValid($timezone)) $timezone = ''; // ignore garbage, don't block signup
        // Language of the starter week: explicit, else the app's Accept-Language.
        $language = strtolower((string)($b['language'] ?? substr($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '', 0, 2)));
        if (!in_array($language, ['en', 'fr'], true)) $language = 'en';
        $modules = array_key_exists('modules', $b) ? Modules::sanitize($b['modules']) : null; // null = everything on
        if ($errors) Response::error('Données invalides.', 422, $errors);

        $db = Database::get();

        $count = (int)$db->query('SELECT COUNT(*) FROM m_w_users')->fetchColumn();
        if ($count > 0) {
            $mode = $this->registrationMode();
            if ($mode === 'closed') Response::error('Les inscriptions sont fermées.', 403);
            if ($mode === 'invite') Auth::check(); // coupe la requête si non authentifié
        }

        // Anti-abuse: 5 accounts / hour / IP.
        $throttleKey = 'register:' . Throttle::ip();
        if (Throttle::blocked($throttleKey, 5, 3600)) {
            Response::error('Trop de créations de compte depuis cette adresse. Réessaie plus tard.', 429);
        }

        // Username unique
        $stmt = $db->prepare('SELECT id FROM m_w_users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            Response::error('Ce username est déjà utilisé.', 409);
        }

        // Email unique (colonne ajoutée par database/migrations/2026_12_user_email.sql)
        try {
            $stmt = $db->prepare('SELECT id FROM m_w_users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
        } catch (\PDOException $e) {
            if ((int)($e->errorInfo[1] ?? 0) === 1054) { // unknown column
                Response::error('Email non pris en charge (migration manquante).', 501);
            }
            throw $e;
        }
        if ($stmt->fetch()) {
            Response::error('Cet email est déjà utilisé.', 409);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $db->prepare('INSERT INTO m_w_users (username, email, password_hash) VALUES (?, ?, ?)')
           ->execute([$username, $email, $hash]);

        $userId = (int)$db->lastInsertId();
        Throttle::record($throttleKey, 3600);

        // Initialiser les settings vides
        $db->prepare('INSERT INTO m_w_user_settings (user_id) VALUES (?)')
           ->execute([$userId]);
        if ($timezone !== '') UserTimezone::save($db, $userId, $timezone);
        if ($modules !== null) Modules::save($db, $userId, $modules);

        // A neutral starter week, so the app isn't empty on day one.
        Templates::ensureActive($db, $userId, true, $language);

        $token = JWT::encode(['sub' => $userId]);

        Response::json([
            'message' => 'Compte créé.',
            'token'   => $token,
            'user'    => $this->userPayload($db, $userId, $username),
        ], 201);
    }

    // ------------------------------------------------------------------ //
    // POST /api/auth/timezone  { timezone } — IANA name, e.g. "Europe/Paris".
    // The app sends the device's timezone so "today" matches the user's day.
    // ------------------------------------------------------------------ //
    private function timezone(array $b): void
    {
        $user = Auth::check();
        $tz   = trim((string)($b['timezone'] ?? ''));
        if (!UserTimezone::isValid($tz)) Response::error('timezone : nom IANA invalide.', 422);

        $db = Database::get();
        if (!UserTimezone::save($db, $user['id'], $tz)) {
            Response::error('Fuseau horaire non pris en charge (migration manquante).', 501);
        }

        Response::json(['timezone' => $tz]);
    }

    // ------------------------------------------------------------------ //
    // POST /api/auth/logout  — JWT stateless : on informe juste le client
    // ------------------------------------------------------------------ //
    private function logout(): void
    {
        // Avec JWT stateless, la révocation côté serveur n'existe pas
        // sans table de blacklist. Pour cette app privée, on se contente
        // de confirmer : le client supprime son token localement.
        Response::json(['message' => 'Déconnecté. Supprimez votre token côté client.']);
    }

    // ------------------------------------------------------------------ //
    // POST /api/auth/refresh — échange un JWT encore valide contre un neuf
    // (expiration glissante : l'app l'appelle à chaque déverrouillage PIN).
    // ------------------------------------------------------------------ //
    private function refresh(): void
    {
        $user = Auth::check();

        Response::json([
            'token' => JWT::encode(['sub' => $user['id']]),
            'user'  => $this->userPayload(Database::get(), (int)$user['id'], $user['username']),
        ]);
    }

    // ------------------------------------------------------------------ //
    // GET /api/auth/me
    // ------------------------------------------------------------------ //
    private function me(): void
    {
        $user = Auth::check();

        // Charger les settings liés
        $db   = Database::get();
        $stmt = $db->prepare('SELECT vision_text FROM m_w_user_settings WHERE user_id = ? LIMIT 1');
        $stmt->execute([$user['id']]);
        $settings = $stmt->fetch(\PDO::FETCH_ASSOC);

        Response::json([
            'id'          => $user['id'],
            'username'    => $user['username'],
            'created_at'  => $user['created_at'],
            'vision_text' => $settings['vision_text'] ?? null,
            'modules'     => Modules::load($db, (int)$user['id']),
        ]);
    }

    // ------------------------------------------------------------------ //
    // POST /api/auth/modules  { modules: ["books", "journal", ...] }
    // Which optional modules the app shows for this user.
    // ------------------------------------------------------------------ //
    private function modules(array $b): void
    {
        $user    = Auth::check();
        $modules = Modules::sanitize($b['modules'] ?? null);
        if ($modules === null) Response::error('modules : une liste est attendue.', 422);

        if (!Modules::save(Database::get(), $user['id'], $modules)) {
            Response::error('Modules non pris en charge (migration manquante).', 501);
        }

        Response::json(['modules' => $modules]);
    }

    /** The `user` object returned by login, register, refresh. */
    private function userPayload(\PDO $db, int $id, string $username): array
    {
        return [
            'id'       => $id,
            'username' => $username,
            'modules'  => Modules::load($db, $id), // null = everything
        ];
    }
}
