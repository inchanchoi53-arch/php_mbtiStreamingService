<?php
// 로그인 세션, CSRF 토큰, 알림 메시지(flash), 선택된 플레이리스트
defined('SONORA_APP') || exit;

/** 앱 폴더의 URL 경로 (예: /db2026_501/db2026_501_2/mbtiStreamingService/) */
function app_base_path(): string
{
    $directory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return rtrim($directory, '/') . '/';
}

function is_https_request(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function start_app_session(): void
{
    // 같은 서버의 다른 팀 앱과 세션이 섞이지 않도록 이름과 쿠키 경로를 앱 전용으로 지정합니다.
    session_name('SONORA_SID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => app_base_path(),
        'secure' => is_https_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/** @return array{userId: string, loginId: string}|null */
function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = ['userId' => $user['userId'], 'loginId' => $user['loginId']];
    unset($_SESSION['selected_playlist_id']);
}

function logout_user(): void
{
    unset($_SESSION['user'], $_SESSION['selected_playlist_id']);
    session_regenerate_id(true);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . h(csrf_token()) . '">';
}

function is_valid_csrf_token(?string $token): bool
{
    return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function flash(string $message, bool $isError = false): void
{
    $_SESSION['flash'] = ['message' => $message, 'isError' => $isError];
}

function take_flash(): ?array
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

/** 로그인 폼에서 입력했던 아이디를 실패 후에도 다시 채워 주기 위해 잠시 보관합니다. */
function remember_old_input(array $values): void
{
    $_SESSION['old_input'] = $values;
}

function take_old_input(): array
{
    $values = $_SESSION['old_input'] ?? [];
    unset($_SESSION['old_input']);
    return $values;
}

/** 로그인한 사용자의 플레이리스트 목록 (요청당 한 번만 조회) */
function my_playlists(): array
{
    static $cache = null;
    $user = current_user();
    if (!$user) {
        return [];
    }
    if ($cache === null) {
        $cache = get_user_playlists($user['userId']);
    }
    return $cache;
}

/**
 * 곡 카드의 "+" 버튼이 곡을 넣을 플레이리스트.
 * 마이페이지에서 고른 것이 있으면 그것, 없으면 가장 최근에 만든 플레이리스트입니다.
 */
function selected_playlist(): ?array
{
    $playlists = my_playlists();
    $selectedId = $_SESSION['selected_playlist_id'] ?? '';
    foreach ($playlists as $playlist) {
        if ($playlist['playlistId'] === $selectedId) {
            return $playlist;
        }
    }
    return $playlists[0] ?? null;
}

function select_playlist(string $playlistId): void
{
    $_SESSION['selected_playlist_id'] = $playlistId;
}
