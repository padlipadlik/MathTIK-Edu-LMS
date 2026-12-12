<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Auth & Multi-Role RBAC Handler
 *
 * Mendukung 4 peran utama (Admin, Guru, Wali Kelas, Siswa) berbasis kolom
 * users.role serta pengecekan permission matrix per peran.
 */
final class Auth
{
    public const ROLE_ADMIN      = 'admin';
    public const ROLE_GURU       = 'guru';
    public const ROLE_WALI_KELAS = 'wali_kelas';
    public const ROLE_SISWA      = 'siswa';

    /** @var array<string, array<int, string>> */
    private const ROLE_PERMISSIONS = [
        self::ROLE_ADMIN => ['*'],
        self::ROLE_GURU  => [
            'materials.manage', 'assignments.manage', 'cbt.manage',
            'attendance.manage', 'grades.view_all', 'forum.participate',
            'ai.edubot', 'ai.quiz_generator',
        ],
        self::ROLE_WALI_KELAS => [
            'homeroom.monitor', 'materials.manage', 'assignments.manage',
            'cbt.manage', 'attendance.manage', 'pkl.approve',
            'grades.view_all', 'forum.participate', 'ai.edubot', 'ai.quiz_generator',
        ],
        self::ROLE_SISWA => [
            'assignments.submit', 'cbt.take', 'pkl.submit', 'portfolio.manage',
            'grades.view_own', 'forum.participate', 'ai.edubot',
        ],
    ];

    private const SESSION_USER_ID = '_mathtik_auth_user_id';

    private Session $session;
    private ?Database $db;

    /** @var array<string, mixed>|null */
    private ?array $cachedUser = null;

    public function __construct(Session $session, ?Database $db = null)
    {
        $this->session = $session;
        $this->db      = $db;
    }

    private function db(): Database
    {
        if ($this->db === null) {
            $this->db = Database::getInstance();
        }
        return $this->db;
    }

    /**
     * Proses autentikasi menggunakan username atau email.
     */
    public function attempt(string $identifier, string $password): bool
    {
        $identifier = trim($identifier);
        if ($identifier === '' || $password === '') {
            return false;
        }

        $sql = 'SELECT id, username, password_hash, full_name, email, role, avatar, bio, xp, level, created_at
                FROM users
                WHERE username = :u OR email = :e
                LIMIT 1';

        $user = $this->db()->fetch($sql, [
            'u' => $identifier,
            'e' => $identifier,
        ]);

        if ($user === null) {
            return false;
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            return false;
        }

        // Rehash otomatis jika algoritma PHP default diperbarui
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            $newHash = password_hash($password, PASSWORD_DEFAULT);
            $this->db()->execute(
                'UPDATE users SET password_hash = :hash WHERE id = :id',
                ['hash' => $newHash, 'id' => (int) $user['id']]
            );
            $user['password_hash'] = $newHash;
        }

        $this->loginByUser($user);
        return true;
    }

    /**
     * Menetapkan user ke dalam session aktif (mencegah session fixation).
     *
     * @param array<string, mixed> $user
     */
    public function loginByUser(array $user): void
    {
        $this->session->regenerate(true);
        $this->session->set(self::SESSION_USER_ID, (int) $user['id']);
        unset($user['password_hash']);
        $this->cachedUser = $user;
    }

    public function logout(): void
    {
        $this->cachedUser = null;
        $this->session->remove(self::SESSION_USER_ID);
        $this->session->destroy();
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function guest(): bool
    {
        return !$this->check();
    }

    public function id(): ?int
    {
        $user = $this->user();
        return $user !== null ? (int) $user['id'] : null;
    }

    public function role(): ?string
    {
        $user = $this->user();
        return $user !== null ? (string) $user['role'] : null;
    }

    /**
     * Mengambil data user aktif (di-cache dalam satu siklus request).
     *
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        if ($this->cachedUser !== null) {
            return $this->cachedUser;
        }

        $userId = $this->session->get(self::SESSION_USER_ID);
        if ($userId === null) {
            return null;
        }

        $sql = 'SELECT id, username, full_name, email, role, avatar, bio, xp, level, created_at
                FROM users
                WHERE id = :id
                LIMIT 1';

        $user = $this->db()->fetch($sql, ['id' => (int) $userId]);
        if ($user === null) {
            $this->session->remove(self::SESSION_USER_ID);
            return null;
        }

        $this->cachedUser = $user;
        return $this->cachedUser;
    }

    /**
     * Mengecek apakah user memiliki salah satu role yang diizinkan.
     *
     * @param string|array<int, string> $roles
     */
    public function hasRole($roles): bool
    {
        $currentRole = $this->role();
        if ($currentRole === null) {
            return false;
        }

        $allowed = is_array($roles) ? $roles : [$roles];
        return in_array($currentRole, $allowed, true);
    }

    /**
     * Mengecek apakah role user memiliki permission tertentu.
     */
    public function hasPermission(string $permissionSlug): bool
    {
        $role = $this->role();
        if ($role === null) {
            return false;
        }

        if ($role === self::ROLE_ADMIN) {
            return true;
        }

        $permissions = self::ROLE_PERMISSIONS[$role] ?? [];
        return in_array($permissionSlug, $permissions, true);
    }

    /**
     * Memaksa request harus terautentikasi, atau redirect/JSON 401.
     */
    public function requireAuth(string $loginPath = '/login'): void
    {
        if ($this->check()) {
            return;
        }

        if ($this->isJsonRequest()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Silakan login terlebih dahulu.']);
            exit;
        }

        $this->session->flash('error', 'Silakan login untuk mengakses halaman tersebut.');
        header('Location: ' . base_url($loginPath));
        exit;
    }

    /**
     * Memaksa request memiliki salah satu role yang diizinkan.
     *
     * @param string|array<int, string> $roles
     */
    public function requireRole($roles): void
    {
        $this->requireAuth();

        if ($this->hasRole($roles)) {
            return;
        }

        if ($this->isJsonRequest()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Anda tidak memiliki izin akses.']);
            exit;
        }

        http_response_code(403);
        echo '<h1>403 Forbidden</h1><p>Akses ditolak untuk peran akun Anda.</p>';
        exit;
    }

    private function isJsonRequest(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xhr    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        return stripos($accept, 'application/json') !== false || strtolower($xhr) === 'xmlhttprequest';
    }
}
