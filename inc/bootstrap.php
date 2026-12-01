<?php
// 모든 페이지가 맨 처음 불러오는 파일: 설정·DB·기능 함수를 읽고 세션을 시작합니다.
define('SONORA_APP', true);

require __DIR__ . '/config.php';
require __DIR__ . '/db.php';
require __DIR__ . '/mbti.php';
require __DIR__ . '/users.php';
require __DIR__ . '/music.php';
require __DIR__ . '/playlists.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/view.php';

date_default_timezone_set('Asia/Seoul');
mb_internal_encoding('UTF-8');
header('Content-Type: text/html; charset=utf-8');

start_app_session();

// 처리되지 않은 오류가 나면 빈 화면 대신 안내 문구를 보여 주고, 자세한 내용은 서버 로그에 남깁니다.
set_exception_handler(function (Throwable $error): void {
    log_error($error);
    if (!headers_sent()) {
        http_response_code(500);
    }
    echo '<!doctype html><meta charset="utf-8"><title>오류 — SONORA</title>'
        . '<p style="font-family:sans-serif;padding:40px">요청을 처리하지 못했어요. 잠시 후 다시 시도해 주세요. '
        . '<a href="index.php">홈으로</a></p>'
        . (app_debug() ? '<pre style="padding:0 40px;white-space:pre-wrap">' . h(implode("\n", debug_messages())) . '</pre>' : '');
});

if (app_debug()) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
}
