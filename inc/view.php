<?php
// 화면 출력 도우미: HTML 이스케이프, URL 만들기, 공통 레이아웃(헤더·플레이어 바), 곡 카드
defined('SONORA_APP') || exit;

/** HTML 출력 시 항상 사용 (XSS 방지) */
function h($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function log_error(Throwable $error): void
{
    $message = get_class($error) . ': ' . $error->getMessage() . ' @ ' . basename($error->getFile()) . ':' . $error->getLine();
    error_log('[SONORA] ' . $message);
    debug_messages($message);
}

/** APP_DEBUG=1일 때 화면 아래에 보여 줄 오류 목록 */
function debug_messages(?string $add = null): array
{
    static $messages = [];
    if ($add !== null) {
        $messages[] = $add;
    }
    return $messages;
}

function asset_url(string $path): string
{
    $file = dirname(__DIR__) . '/' . $path;
    return $path . (is_file($file) ? '?v=' . filemtime($file) : '');
}

// ---------------------------------------------------------------- URL

const TRANSIENT_PARAMS = ['auth', 'confirm_delete'];

function page_url(string $page, array $params = [], string $fragment = ''): string
{
    $params = array_filter($params, fn($value) => $value !== null && $value !== '');
    $url = $page . ($params ? '?' . http_build_query($params) : '');
    return $fragment !== '' ? $url . '#' . $fragment : $url;
}

function current_page(): string
{
    return basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
}

/** 현재 페이지 주소 (로그인 창 같은 일회성 파라미터는 빼고, $changes로 값을 바꾸거나 null로 제거) */
function current_url(array $changes = [], string $fragment = ''): string
{
    $params = $_GET;
    foreach (TRANSIENT_PARAMS as $name) {
        unset($params[$name]);
    }
    foreach ($changes as $name => $value) {
        if ($value === null) {
            unset($params[$name]);
        } else {
            $params[$name] = $value;
        }
    }
    return page_url(current_page(), $params, $fragment);
}

function login_url(): string
{
    return current_url(['auth' => 'login']);
}

function signup_url(): string
{
    return current_url(['auth' => 'signup']);
}

/** GET 파라미터를 문자열로 읽습니다 (배열이 들어오면 무시, 길이 제한) */
function get_param(string $name, int $maxLength = 100): string
{
    $value = $_GET[$name] ?? '';
    return is_string($value) ? mb_substr(trim($value), 0, $maxLength) : '';
}

/** 폼 처리 후 돌아갈 주소는 이 앱의 페이지만 허용합니다 (외부 사이트로 보내는 공격 방지). */
function safe_return_url($url, string $fallback = 'index.php'): string
{
    if (is_string($url) && preg_match('/^(index|recommend|search|mypage|track)\.php(\?[^#\s]*)?(#[A-Za-z0-9_-]+)?$/', $url)) {
        return $url;
    }
    return $fallback;
}

function with_query_param(string $url, string $name, string $value): string
{
    $parts = explode('#', $url, 2);
    $base = $parts[0] . (str_contains($parts[0], '?') ? '&' : '?') . rawurlencode($name) . '=' . rawurlencode($value);
    return isset($parts[1]) ? $base . '#' . $parts[1] : $base;
}

function redirect_to(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

// ---------------------------------------------------------------- 표시 형식

function format_duration(?int $milliseconds): string
{
    if ($milliseconds === null) {
        return '';
    }
    $seconds = intdiv($milliseconds, 1000);
    return intdiv($seconds, 60) . ':' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT);
}

function icon(string $name, int $size = 18): string
{
    $paths = [
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'search' => '<circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 4.2 4.2"/>',
        'play' => '<path d="m8 5 11 7-11 7V5Z" fill="currentColor" stroke="none"/>',
        'pause' => '<path d="M8 5h3v14H8zM15 5h3v14h-3z" fill="currentColor" stroke="none"/>',
        'volume' => '<path d="M4 10v4h4l5 4V6l-5 4H4Z"/><path d="M17 9a5 5 0 0 1 0 6M19.5 6.5a9 9 0 0 1 0 11"/>',
    ];
    return '<svg aria-hidden="true" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" '
        . 'stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'
        . ($paths[$name] ?? '') . '</svg>';
}

/** Spotify 재생 버튼(JS)에 넘길 곡 정보 */
function track_play_payload(array $track): string
{
    return json_encode(
        ['trackId' => $track['trackId'], 'trackName' => $track['trackName'], 'artists' => $track['artists'] ?? null],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
    );
}

// ---------------------------------------------------------------- 알림 메시지

/** 이번 요청에 보여 줄 알림 (한 번 꺼내면 세션에서 지워지므로 요청 안에서는 캐시) */
function page_flash(): ?array
{
    static $loaded = false;
    static $flash = null;
    if (!$loaded) {
        $flash = take_flash();
        $loaded = true;
    }
    return $flash;
}

function auth_dialog_mode(): ?string
{
    $mode = $_GET['auth'] ?? '';
    return !current_user() && ($mode === 'login' || $mode === 'signup') ? $mode : null;
}

// ---------------------------------------------------------------- 레이아웃

function render_page_start(string $activeTab, string $title): void
{
    $user = current_user();
    $flash = auth_dialog_mode() ? null : page_flash();
    $searchValue = current_page() === 'search.php' ? get_param('q') : '';
    $tabs = [
        'home' => ['index.php', '홈'],
        'recommendations' => ['recommend.php', 'MBTI 추천'],
        'search' => ['search.php', '음악 검색'],
        'mypage' => ['mypage.php', '마이페이지'],
    ];
    ?>
<!doctype html>
<html lang="ko">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?> — SONORA</title>
  <link rel="stylesheet" href="<?= h(asset_url('assets/style.css')) ?>">
</head>
<body
  data-logged-in="<?= $user ? '1' : '0' ?>"
  data-login-url="<?= h(login_url()) ?>"
  data-base-path="<?= h(app_base_path()) ?>"
  data-spotify-client-id="<?= h(spotify_client_id()) ?>"
  data-spotify-redirect-uri="<?= h(spotify_redirect_uri()) ?>">
<main class="app-shell">
  <section class="main-panel">
    <header class="topbar">
      <a class="topbar-brand" href="index.php">
        <span class="brand-mark" aria-hidden="true"><i></i><i></i><i></i></span>
        <span>SONORA</span>
      </a>
      <nav class="main-nav" aria-label="메인 메뉴">
        <?php foreach ($tabs as $tab => [$href, $label]): ?>
          <a href="<?= h($href) ?>"<?= $activeTab === $tab ? ' class="active" aria-current="page"' : '' ?>><?= h($label) ?></a>
        <?php endforeach; ?>
      </nav>
      <form class="top-search" action="search.php" method="get" role="search">
        <label class="top-search-box">
          <?= icon('search', 17) ?>
          <input name="q" type="search" maxlength="100" placeholder="곡, 아티스트 또는 앨범 검색"
                 aria-label="곡, 아티스트 또는 앨범 검색" value="<?= h($searchValue) ?>">
        </label>
      </form>
      <div class="auth-actions">
        <?php if ($user): ?>
          <details class="profile-menu">
            <summary class="avatar top-avatar" aria-label="프로필 메뉴"><?= h(mb_strtoupper(mb_substr($user['loginId'], 0, 1))) ?></summary>
            <div class="profile-dropdown" role="menu">
              <p class="profile-dropdown-user"><?= h($user['loginId']) ?></p>
              <a href="mypage.php" role="menuitem">마이페이지</a>
              <form method="post" action="action.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="logout">
                <button type="submit" role="menuitem">로그아웃</button>
              </form>
            </div>
          </details>
        <?php else: ?>
          <a class="auth-login-trigger" href="<?= h(login_url()) ?>">로그인</a>
        <?php endif; ?>
      </div>
    </header>

    <div class="page-content" id="main-tab-content">
      <?php if ($flash): ?>
        <p class="flash-message" data-error="<?= $flash['isError'] ? 'true' : 'false' ?>" role="<?= $flash['isError'] ? 'alert' : 'status' ?>"><?= h($flash['message']) ?></p>
      <?php endif; ?>
<?php
}

function render_page_end(): void
{
    $authMode = auth_dialog_mode();
    ?>
      <?php if (app_debug() && debug_messages()): ?>
        <pre class="debug-panel"><?= h("[APP_DEBUG]\n" . implode("\n", debug_messages())) ?></pre>
      <?php endif; ?>
    </div>
  </section>

  <?php if ($authMode) {
      render_auth_dialog($authMode);
  } ?>

  <button class="spotify-connect-link" type="button" id="spotify-connect-button">Spotify 로그인</button>
  <p class="spotify-status-toast" id="spotify-status" role="status" hidden></p>
</main>

<footer class="player-bar" aria-label="음악 플레이어">
  <div class="now-playing">
    <div class="track-cover track-cover-compact cover-lilac" aria-hidden="true"><span>♫</span><i></i></div>
    <div>
      <strong><a id="player-track-link" href="#">재생할 곡을 선택하세요</a></strong>
      <span id="player-track-artists">곡 카드의 ▶ 버튼을 눌러 재생해 보세요</span>
    </div>
  </div>
  <div class="player-center">
    <div class="player-controls">
      <button class="player-play" id="player-play" type="button" aria-label="재생" disabled>
        <span data-icon="play"><?= icon('play', 17) ?></span>
        <span data-icon="pause" hidden><?= icon('pause', 17) ?></span>
      </button>
    </div>
    <div class="progress-row">
      <span id="player-position">0:00</span>
      <input class="progress-track" id="player-progress" type="range" aria-label="재생 위치"
             min="0" max="0" step="1000" value="0" disabled>
      <span id="player-duration">0:00</span>
    </div>
  </div>
  <div class="player-extras">
    <span class="playing-label"><i></i> <span id="player-state-label">대기 중</span></span>
    <label class="volume-control">
      <?= icon('volume', 18) ?>
      <input id="player-volume" aria-label="음량" type="range" min="0" max="1" step="0.01" value="0.7">
    </label>
  </div>
</footer>

<script src="<?= h(asset_url('assets/player.js')) ?>" defer></script>
</body>
</html>
<?php
}

function render_auth_dialog(string $mode): void
{
    $isLogin = $mode === 'login';
    $flash = page_flash();
    $old = take_old_input();
    $closeUrl = current_url();
    ?>
  <div class="auth-dialog-backdrop">
    <section class="auth-dialog" role="dialog" aria-modal="true" aria-labelledby="auth-dialog-title">
      <a class="auth-dialog-close" href="<?= h($closeUrl) ?>" aria-label="닫기">×</a>
      <p class="auth-dialog-kicker">SONORA ACCOUNT</p>
      <h2 id="auth-dialog-title"><?= $isLogin ? '다시 만나 반가워요' : 'SONORA와 함께 시작해요' ?></h2>
      <p class="auth-dialog-description">
        <?= $isLogin ? '로그인하고 나만의 음악을 이어 들어보세요.' : '계정을 만들고 나만의 음악 경험을 시작해 보세요.' ?>
      </p>
      <form class="auth-form" method="post" action="action.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="<?= $isLogin ? 'login' : 'signup' ?>">
        <input type="hidden" name="return_to" value="<?= h($closeUrl) ?>">
        <label>
          아이디
          <input autocomplete="username" name="login_id" type="text" placeholder="아이디" maxlength="30"
                 required autofocus value="<?= h($old['login_id'] ?? '') ?>">
        </label>
        <label>
          비밀번호
          <input autocomplete="<?= $isLogin ? 'current-password' : 'new-password' ?>" name="password"
                 type="password" placeholder="비밀번호" maxlength="200" required>
        </label>
        <?php if (!$isLogin): ?>
          <label class="mbti-toggle">
            <input type="checkbox" name="include_mbti" value="1" checked>
            <span>MBTI 수치도 입력할게요 <small>선택 사항 · 나중에 입력해도 괜찮아요</small></span>
          </label>
          <div class="signup-mbti-details">
            <?php render_mbti_help(); ?>
            <?php render_mbti_inputs(DEFAULT_MBTI_SCORES); ?>
          </div>
        <?php endif; ?>
        <button class="auth-submit" type="submit"><?= $isLogin ? '로그인' : '회원가입' ?></button>
      </form>
      <?php if ($flash): ?>
        <p class="auth-message" role="status" data-error="<?= $flash['isError'] ? 'true' : 'false' ?>"><?= h($flash['message']) ?></p>
      <?php endif; ?>
      <div class="auth-switch">
        <?php if ($isLogin): ?>
          <span>아직 회원이 아니신가요?</span>
          <a href="<?= h(signup_url()) ?>">회원가입</a>
        <?php else: ?>
          <span>이미 계정이 있으신가요?</span>
          <a href="<?= h(login_url()) ?>">로그인</a>
        <?php endif; ?>
      </div>
    </section>
  </div>
<?php
}

// ---------------------------------------------------------------- MBTI 입력

function render_mbti_help(): void
{
    ?>
  <div class="signup-mbti-help">
    <p>아직 내 MBTI를 모르시나요?</p>
    <p>무료 성격유형 검사를 통해 알아보세요.</p>
    <a href="https://www.16personalities.com/ko" target="_blank" rel="noopener noreferrer">
      무료 성격유형 검사하러 가기 <span aria-hidden="true">→</span>
    </a>
  </div>
<?php
}

function render_mbti_inputs(array $scores): void
{
    ?>
  <div class="mbti-inputs" aria-label="MBTI 성향 수치">
    <p class="mbti-inputs-hint">0에 가까울수록 왼쪽, 100에 가까울수록 오른쪽 성향이에요.</p>
    <?php foreach (MBTI_AXES as $axis): ?>
      <label class="mbti-axis">
        <span class="mbti-axis-heading"><?= h($axis['label']) ?></span>
        <span class="mbti-axis-values">
          <span><?= h($axis['left']) ?></span>
          <input type="number" name="mbti_<?= h($axis['key']) ?>" min="0" max="100" step="1" required
                 value="<?= (int) ($scores[$axis['key']] ?? 50) ?>"
                 aria-label="<?= h($axis['left'] . '에서 ' . $axis['right'] . ' 성향 (0~100)') ?>">
          <span><?= h($axis['right']) ?></span>
        </span>
      </label>
    <?php endforeach; ?>
  </div>
<?php
}

// ---------------------------------------------------------------- 곡 카드

/** 곡 카드의 "+" 버튼에 필요한 정보 (DB 오류가 나도 페이지는 계속 보여 줍니다) */
function track_card_context(string $returnTo, bool $hideAdd = false): array
{
    $selected = null;
    try {
        $selected = selected_playlist();
    } catch (Throwable $error) {
        log_error($error);
    }
    return [
        'loggedIn' => current_user() !== null,
        'selectedPlaylist' => $selected,
        'returnTo' => $returnTo,
        'hideAdd' => $hideAdd,
    ];
}

function render_play_button(array $track, string $className = 'track-play-button', string $label = ''): void
{
    ?>
  <button class="<?= h($className) ?>" type="button" data-play-track="<?= h(track_play_payload($track)) ?>"
          aria-label="<?= h($track['trackName'] . ' 재생') ?>">
    <?= $label !== '' ? h($label) : icon('play', 13) ?>
  </button>
<?php
}

function render_track_list(array $tracks, array $context): void
{
    ?>
  <div class="search-results-viewport">
    <ul class="search-results-track-list">
      <?php foreach ($tracks as $track) {
          render_track_card($track, $context);
      } ?>
    </ul>
  </div>
<?php
}

function render_track_card(array $track, array $context): void
{
    $artists = $track['artists'] ?? '아티스트 정보 없음';
    ?>
  <li class="search-results-track">
    <a class="search-results-track-select" href="<?= h(page_url('track.php', ['id' => $track['trackId']])) ?>"
       aria-label="<?= h($track['trackName'] . ' 상세 보기') ?>">
      <span class="search-results-art" aria-hidden="true">♫</span>
      <span class="search-results-track-copy">
        <strong title="<?= h($track['trackName']) ?>"><?= h($track['trackName']) ?></strong>
        <small title="<?= h($artists) ?>"><?= h($artists) ?></small>
      </span>
    </a>
    <div class="track-card-actions">
      <?php render_play_button($track); ?>
      <?php if (!$context['hideAdd']) {
          render_quick_add_form($track, $context);
      } ?>
    </div>
  </li>
<?php
}

/** 선택된 플레이리스트에 바로 추가하는 "+" 버튼 */
function render_quick_add_form(array $track, array $context): void
{
    $selected = $context['selectedPlaylist'];
    $title = !$context['loggedIn']
        ? '로그인 후 추가할 수 있어요'
        : ($selected ? $selected['name'] . '에 추가' : '먼저 플레이리스트를 만들어 주세요');
    $disabled = !$context['loggedIn'] || !$selected;
    ?>
  <form method="post" action="action.php" class="track-quick-add">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_track">
    <input type="hidden" name="track_id" value="<?= h($track['trackId']) ?>">
    <input type="hidden" name="playlist_id" value="<?= h($selected['playlistId'] ?? '') ?>">
    <input type="hidden" name="return_to" value="<?= h($context['returnTo']) ?>">
    <button class="playlist-add-track search-results-add" type="submit" title="<?= h($title) ?>"
            aria-label="<?= h($track['trackName'] . '을 ' . ($selected['name'] ?? '플레이리스트') . '에 추가') ?>"
            <?= $disabled ? 'disabled' : '' ?>>
      <?= icon('plus', 15) ?>
    </button>
  </form>
<?php
}
