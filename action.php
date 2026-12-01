<?php
// 모든 폼(POST) 요청을 처리한 뒤 원래 페이지로 되돌려 보냅니다 (Post/Redirect/Get 패턴).
require __DIR__ . '/inc/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect_to('index.php');
}

$action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
$returnTo = safe_return_url($_POST['return_to'] ?? null);

function post_string(string $name, bool $trim = true): string
{
    $value = $_POST[$name] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return $trim ? trim($value) : $value;
}

/** 실패 메시지를 남기고 돌아갑니다. */
function fail(string $message, string $returnTo): never
{
    flash($message, true);
    redirect_to($returnTo);
}

function succeed(string $message, string $returnTo): never
{
    flash($message);
    redirect_to($returnTo);
}

function require_login(string $returnTo): array
{
    $user = current_user();
    if (!$user) {
        flash('로그인이 필요해요.', true);
        redirect_to(with_query_param($returnTo, 'auth', 'login'));
    }
    return $user;
}

/** 아이디 30바이트, 비밀번호 200자 제한 (USERS 테이블 컬럼 크기) */
function validate_credentials(string $loginId, string $password): ?string
{
    if ($loginId === '' || $password === '') {
        return '아이디와 비밀번호를 입력해 주세요.';
    }
    if (strlen($loginId) > 30 || mb_strlen($password) > 200) {
        return '아이디는 30바이트 이하, 비밀번호는 200자 이하로 입력해 주세요.';
    }
    return null;
}

function is_valid_id(string $id, int $maxLength = 22): bool
{
    return $id !== '' && strlen($id) <= $maxLength;
}

if (!is_valid_csrf_token($_POST['csrf_token'] ?? null)) {
    fail('페이지가 만료됐어요. 다시 시도해 주세요.', $returnTo);
}

try {
    switch ($action) {
        // ------------------------------------------------------------ 로그인 / 회원가입
        case 'login':
            $loginId = post_string('login_id');
            $password = post_string('password');
            $dialogUrl = with_query_param($returnTo, 'auth', 'login');
            remember_old_input(['login_id' => $loginId]);
            if ($error = validate_credentials($loginId, $password)) {
                fail($error, $dialogUrl);
            }
            $user = authenticate_user($loginId, $password);
            if (!$user) {
                fail('아이디 또는 비밀번호가 올바르지 않습니다.', $dialogUrl);
            }
            take_old_input();
            login_user($user);
            redirect_to($returnTo);

        case 'signup':
            $loginId = post_string('login_id');
            $password = post_string('password');
            $dialogUrl = with_query_param($returnTo, 'auth', 'signup');
            remember_old_input(['login_id' => $loginId]);
            if ($error = validate_credentials($loginId, $password)) {
                fail($error, $dialogUrl);
            }
            $mbti = null;
            if (!empty($_POST['include_mbti'])) {
                $mbti = parse_mbti_scores($_POST);
                if ($mbti === null) {
                    fail('MBTI 수치는 0부터 100 사이로 입력해 주세요.', $dialogUrl);
                }
            }
            try {
                $user = create_user($loginId, $password, $mbti);
            } catch (DbException $error) {
                if (is_unique_violation($error)) {
                    fail('이미 사용 중인 아이디예요.', $dialogUrl);
                }
                throw $error;
            }
            take_old_input();
            login_user($user);
            succeed('회원가입이 완료됐어요.', $returnTo);

        case 'logout':
            logout_user();
            succeed('로그아웃했어요.', 'index.php');

        // ------------------------------------------------------------ 계정 설정
        case 'save_mbti':
            $user = require_login($returnTo);
            $mbti = parse_mbti_scores($_POST);
            if ($mbti === null) {
                fail('MBTI 수치는 0부터 100 사이로 입력해 주세요.', $returnTo);
            }
            update_user_mbti($user['userId'], $mbti);
            succeed('MBTI 수치를 저장했어요.', $returnTo);

        case 'change_password':
            $user = require_login($returnTo);
            $currentPassword = post_string('current_password');
            $newPassword = post_string('new_password');
            if ($currentPassword === '' || $newPassword === '' || mb_strlen($newPassword) > 200) {
                fail('현재 비밀번호와 새 비밀번호를 입력해 주세요. (최대 200자)', $returnTo);
            }
            if (!update_user_password($user['userId'], $currentPassword, $newPassword)) {
                fail('현재 비밀번호가 올바르지 않습니다.', $returnTo);
            }
            succeed('비밀번호를 변경했어요.', $returnTo);

        case 'delete_account':
            $user = require_login($returnTo);
            $password = post_string('password');
            if ($password === '') {
                fail('비밀번호를 입력해 주세요.', $returnTo);
            }
            if (empty($_POST['confirm'])) {
                fail('계정 삭제에 동의하는 항목을 체크해 주세요.', $returnTo);
            }
            if (!delete_user($user['userId'], $password)) {
                fail('비밀번호가 올바르지 않습니다.', $returnTo);
            }
            logout_user();
            succeed('계정을 삭제했어요.', 'index.php');

        // ------------------------------------------------------------ 플레이리스트
        case 'create_playlist':
            $user = require_login($returnTo);
            $name = post_string('name');
            if ($name === '' || mb_strlen($name) > 80 || strlen($name) > 200) {
                fail('플레이리스트 이름을 입력해 주세요. (최대 80자)', $returnTo);
            }
            $playlist = create_user_playlist($user['userId'], $name);
            select_playlist($playlist['playlistId']);
            succeed('플레이리스트를 만들었어요.', 'mypage.php#playlist');

        case 'delete_playlist':
            $user = require_login($returnTo);
            $playlistId = post_string('playlist_id');
            if (!is_valid_id($playlistId) || !delete_user_playlist($user['userId'], $playlistId)) {
                fail('플레이리스트를 찾을 수 없어요.', 'mypage.php#playlist');
            }
            if (($_SESSION['selected_playlist_id'] ?? '') === $playlistId) {
                unset($_SESSION['selected_playlist_id']);
            }
            succeed('플레이리스트를 삭제했어요.', 'mypage.php#playlist');

        case 'add_track':
            $user = require_login($returnTo);
            $playlistId = post_string('playlist_id');
            $trackId = post_string('track_id');
            if (!is_valid_id($playlistId)) {
                fail('플레이리스트를 선택해 주세요.', $returnTo);
            }
            if (!is_valid_id($trackId)) {
                fail('곡을 선택해 주세요.', $returnTo);
            }
            $result = add_track_to_user_playlist($user['userId'], $playlistId, $trackId);
            if ($result === 'not-found') {
                fail('플레이리스트 또는 곡을 찾을 수 없어요.', $returnTo);
            }
            if ($result === 'duplicate') {
                fail('이미 추가된 곡이에요.', $returnTo);
            }
            select_playlist($playlistId);
            succeed('곡을 플레이리스트에 추가했어요.', $returnTo);

        case 'move_track':
            $user = require_login($returnTo);
            $playlistId = post_string('playlist_id');
            $trackId = post_string('track_id');
            $direction = post_string('direction');
            if (!is_valid_id($playlistId) || !is_valid_id($trackId) || !in_array($direction, ['up', 'down'], true)) {
                fail('곡 순서를 변경할 수 없습니다.', $returnTo);
            }
            $result = move_user_playlist_track($user['userId'], $playlistId, $trackId, $direction);
            if ($result === 'not-found') {
                fail('플레이리스트 또는 곡을 찾을 수 없어요.', $returnTo);
            }
            if ($result === 'moved') {
                succeed('곡 순서를 변경했어요.', $returnTo);
            }
            redirect_to($returnTo);

        default:
            fail('알 수 없는 요청이에요.', $returnTo);
    }
} catch (Throwable $error) {
    log_error($error);
    fail(
        '요청을 처리하지 못했어요. 잠시 후 다시 시도해 주세요.' . (app_debug() ? ' [' . $error->getMessage() . ']' : ''),
        $returnTo,
    );
}
