<?php
// 설정 값 읽기: 앱 폴더의 .env 파일(KEY=VALUE 형식)과 서버 환경 변수를 사용합니다.
// .env 파일은 웹 서버 설정으로 URL 접근이 차단되어 있어 DB 비밀번호를 두어도 안전합니다.
defined('SONORA_APP') || exit;

function load_env_file(string $path): array
{
    if (!is_readable($path)) {
        return [];
    }

    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        $quote = $value[0] ?? '';
        if (strlen($value) >= 2 && ($quote === '"' || $quote === "'") && str_ends_with($value, $quote)) {
            $value = substr($value, 1, -1);
        }
        $values[$key] = $value;
    }
    return $values;
}

function config(string $key, ?string $default = null): ?string
{
    static $env = null;
    if ($env === null) {
        $env = load_env_file(dirname(__DIR__) . '/.env');
    }

    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }
    $value = $env[$key] ?? '';
    return $value !== '' ? $value : $default;
}

/** .env에 APP_DEBUG=1 이면 오류 원인을 화면에 표시합니다 (테스트할 때만 사용). */
function app_debug(): bool
{
    return config('APP_DEBUG') === '1';
}

function spotify_client_id(): string
{
    return config('SPOTIFY_CLIENT_ID') ?? config('NEXT_PUBLIC_SPOTIFY_CLIENT_ID') ?? '';
}

// 비워 두면 브라우저에서 "현재 주소의 앱 폴더"를 리다이렉트 URI로 사용합니다.
function spotify_redirect_uri(): string
{
    return config('SPOTIFY_REDIRECT_URI') ?? '';
}
