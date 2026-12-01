<?php
// USERS 테이블: 회원가입, 로그인, 계정 정보 변경, 탈퇴
defined('SONORA_APP') || exit;

function hash_password(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * 저장된 비밀번호와 비교합니다.
 * - PHP password_hash 형식 (새로 가입·변경한 계정)
 * - "scrypt$salt$key" 형식 (기존 Node.js 버전에서 가입한 계정, N=16384 r=8 p=1)
 * - 평문 (초기 테스트 데이터)
 */
function verify_password(string $password, string $stored): bool
{
    if (str_starts_with($stored, 'scrypt$')) {
        $parts = explode('$', $stored);
        if (
            count($parts) !== 3
            || !preg_match('/^[a-f0-9]{32}$/', $parts[1])
            || !preg_match('/^[a-f0-9]{128}$/', $parts[2])
            || !function_exists('sodium_crypto_pwhash_scryptsalsa208sha256')
        ) {
            return false;
        }
        // opslimit 524288 / memlimit 32MB → libsodium이 N=16384, r=8, p=1을 선택 (Node 기본값과 동일)
        $key = sodium_crypto_pwhash_scryptsalsa208sha256(64, $password, $parts[1], 524288, 33554432);
        return hash_equals($parts[2], bin2hex($key));
    }

    if (password_get_info($stored)['algo'] !== null) {
        return password_verify($password, $stored);
    }

    return hash_equals($stored, $password);
}

function create_user(string $loginId, string $password, ?array $mbti): array
{
    $userId = random_id();
    db_execute(
        'INSERT INTO USERS (USER_ID, LOGIN_ID, PASSWORD, MBTI_E, MBTI_N, MBTI_T, MBTI_J)
         VALUES (:userId, :loginId, :password, :mbtiE, :mbtiN, :mbtiT, :mbtiJ)',
        [
            'userId' => $userId,
            'loginId' => $loginId,
            'password' => hash_password($password),
            'mbtiE' => $mbti['E'] ?? null,
            'mbtiN' => $mbti['N'] ?? null,
            'mbtiT' => $mbti['T'] ?? null,
            'mbtiJ' => $mbti['J'] ?? null,
        ],
    );
    return ['userId' => $userId, 'loginId' => $loginId];
}

function authenticate_user(string $loginId, string $password): ?array
{
    $user = db_fetch_one(
        'SELECT USER_ID, LOGIN_ID, PASSWORD
           FROM USERS
          WHERE LOGIN_ID = :loginId',
        ['loginId' => $loginId],
    );
    if (!$user || !verify_password($password, (string) $user['PASSWORD'])) {
        return null;
    }
    return ['userId' => (string) $user['USER_ID'], 'loginId' => $user['LOGIN_ID']];
}

function get_user_account(string $userId): ?array
{
    $user = db_fetch_one(
        'SELECT LOGIN_ID, MBTI_E, MBTI_N, MBTI_T, MBTI_J
           FROM USERS
          WHERE USER_ID = :userId',
        ['userId' => $userId],
    );
    if (!$user) {
        return null;
    }

    $hasMbti = $user['MBTI_E'] !== null && $user['MBTI_N'] !== null
        && $user['MBTI_T'] !== null && $user['MBTI_J'] !== null;

    return [
        'loginId' => $user['LOGIN_ID'],
        'mbti' => $hasMbti
            ? [
                'E' => (int) $user['MBTI_E'],
                'N' => (int) $user['MBTI_N'],
                'T' => (int) $user['MBTI_T'],
                'J' => (int) $user['MBTI_J'],
            ]
            : null,
    ];
}

function update_user_mbti(string $userId, array $mbti): void
{
    db_execute(
        'UPDATE USERS
            SET MBTI_E = :mbtiE, MBTI_N = :mbtiN, MBTI_T = :mbtiT, MBTI_J = :mbtiJ
          WHERE USER_ID = :userId',
        [
            'userId' => $userId,
            'mbtiE' => $mbti['E'],
            'mbtiN' => $mbti['N'],
            'mbtiT' => $mbti['T'],
            'mbtiJ' => $mbti['J'],
        ],
    );
}

function check_user_password(string $userId, string $password): bool
{
    $row = db_fetch_one('SELECT PASSWORD FROM USERS WHERE USER_ID = :userId', ['userId' => $userId]);
    return $row !== null && $row['PASSWORD'] !== null && verify_password($password, (string) $row['PASSWORD']);
}

function update_user_password(string $userId, string $currentPassword, string $newPassword): bool
{
    if (!check_user_password($userId, $currentPassword)) {
        return false;
    }
    db_execute(
        'UPDATE USERS SET PASSWORD = :password WHERE USER_ID = :userId',
        ['userId' => $userId, 'password' => hash_password($newPassword)],
    );
    return true;
}

function delete_user(string $userId, string $password): bool
{
    if (!check_user_password($userId, $password)) {
        return false;
    }
    db_execute('DELETE FROM USERS WHERE USER_ID = :userId', ['userId' => $userId]);
    return true;
}
