<?php
// 마이페이지: 계정 설정(MBTI·비밀번호·탈퇴) + 플레이리스트 관리
require __DIR__ . '/inc/bootstrap.php';

$user = current_user();
$account = null;
$accountError = '';
$playlists = [];
$selected = null;
$playlistTracks = [];
$playlistError = '';

if ($user) {
    try {
        $account = get_user_account($user['userId']);
        if (!$account) {
            $accountError = '계정을 찾을 수 없어요.';
        }
    } catch (Throwable $exception) {
        log_error($exception);
        $accountError = '계정 정보를 불러오지 못했어요.';
    }

    try {
        $playlists = my_playlists();
        $requested = get_param('playlist', 22);
        if ($requested !== '' && in_array($requested, array_column($playlists, 'playlistId'), true)) {
            select_playlist($requested);
        }
        $selected = selected_playlist();
        if ($selected) {
            $playlistTracks = get_user_playlist_tracks($user['userId'], $selected['playlistId']) ?? [];
        }
    } catch (Throwable $exception) {
        log_error($exception);
        $playlistError = '플레이리스트를 불러오지 못했어요.';
    }
}

$confirmDeleteId = get_param('confirm_delete', 22);
$playlistToDelete = null;
foreach ($playlists as $playlist) {
    if ($playlist['playlistId'] === $confirmDeleteId) {
        $playlistToDelete = $playlist;
    }
}
$selectedParams = ['playlist' => $selected['playlistId'] ?? null];
$playlistReturnUrl = page_url('mypage.php', $selectedParams, 'playlist');
$scores = $account['mbti'] ?? DEFAULT_MBTI_SCORES;

render_page_start('mypage', '마이페이지');
?>
<section class="tab-page" aria-labelledby="mypage-title">
  <p class="section-kicker">MY SONORA</p>
  <h1 id="mypage-title">마이페이지</h1>
  <p class="tab-page-description">내 계정 정보와 플레이리스트를 관리하세요.</p>

  <div class="mypage-columns">
    <div class="mypage-account-panel">
      <?php if (!$user): ?>
        <section class="mypage-account-card">
          <h2>내 계정</h2>
          <p>로그인하고 내 계정과 플레이리스트를 관리해 보세요.</p>
          <a class="account-settings-link" href="<?= h(login_url()) ?>">로그인</a>
        </section>
      <?php elseif ($accountError !== ''): ?>
        <p class="account-feedback account-error" role="alert"><?= h($accountError) ?></p>
      <?php else: ?>
        <div class="mypage-settings">
          <section class="account-card account-identity">
            <span class="avatar" aria-hidden="true"><?= h(mb_strtoupper(mb_substr($account['loginId'], 0, 1))) ?></span>
            <div><small>로그인 아이디</small><strong><?= h($account['loginId']) ?></strong></div>
          </section>

          <section class="account-card">
            <h2>MBTI 성향 수치</h2>
            <p class="account-card-description">각 축의 성향을 0부터 100 사이로 조정해 주세요.</p>
            <form class="account-form" method="post" action="action.php">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="save_mbti">
              <input type="hidden" name="return_to" value="<?= h(page_url('mypage.php', $selectedParams)) ?>">
              <?php render_mbti_inputs($scores); ?>
              <button class="account-submit" type="submit">MBTI 수치 저장</button>
            </form>
          </section>

          <section class="account-card">
            <h2>비밀번호 변경</h2>
            <p class="account-card-description">본인 확인을 위해 현재 비밀번호를 입력해 주세요.</p>
            <form class="account-form" method="post" action="action.php">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="change_password">
              <input type="hidden" name="return_to" value="<?= h(page_url('mypage.php', $selectedParams)) ?>">
              <label>현재 비밀번호
                <input autocomplete="current-password" maxlength="200" required type="password" name="current_password">
              </label>
              <label>새 비밀번호
                <input autocomplete="new-password" maxlength="200" required type="password" name="new_password">
              </label>
              <button class="account-submit" type="submit">비밀번호 변경</button>
            </form>
          </section>

          <section class="account-card account-danger">
            <h2>계정 삭제</h2>
            <p class="account-card-description">계정을 삭제하면 복구할 수 없습니다. 진행하려면 비밀번호를 입력해 주세요.</p>
            <form class="account-form" method="post" action="action.php">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_account">
              <input type="hidden" name="return_to" value="mypage.php">
              <label>비밀번호
                <input autocomplete="current-password" maxlength="200" required type="password" name="password">
              </label>
              <label class="account-confirm">
                <input type="checkbox" name="confirm" value="1" required>
                계정을 삭제하면 되돌릴 수 없다는 것을 확인했어요.
              </label>
              <button class="account-delete" type="submit">계정 삭제</button>
            </form>
          </section>
        </div>
      <?php endif; ?>
    </div>

    <div class="mypage-playlist-panel">
      <section class="playlist-showcase" id="playlist" aria-labelledby="playlist-showcase-title">
        <header class="playlist-showcase-heading">
          <div>
            <p class="section-kicker">YOUR MUSIC</p>
            <h1 id="playlist-showcase-title">플레이리스트</h1>
          </div>
        </header>

        <?php if ($user && $playlistError === ''): ?>
          <div class="playlist-showcase-picker">
            <?php if ($playlists): ?>
              <details class="playlist-picker">
                <summary aria-label="플레이리스트 선택">
                  <span title="<?= h($selected['name'] ?? '') ?>"><?= h($selected['name'] ?? '플레이리스트 선택') ?></span>
                  <i aria-hidden="true"></i>
                </summary>
                <ul class="playlist-picker-menu">
                  <?php foreach ($playlists as $playlist): ?>
                    <li>
                      <a class="playlist-picker-select"
                         href="<?= h(page_url('mypage.php', ['playlist' => $playlist['playlistId']], 'playlist')) ?>"
                         <?= ($selected['playlistId'] ?? '') === $playlist['playlistId'] ? 'aria-current="true"' : '' ?>>
                        <span title="<?= h($playlist['name']) ?>"><?= h($playlist['name']) ?></span>
                        <small><?= $playlist['trackCount'] ?>곡</small>
                      </a>
                      <a class="playlist-picker-delete" title="플레이리스트 삭제"
                         aria-label="<?= h($playlist['name'] . ' 플레이리스트 삭제') ?>"
                         href="<?= h(page_url('mypage.php', $selectedParams + ['confirm_delete' => $playlist['playlistId']], 'playlist')) ?>">삭제</a>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </details>
              <details class="playlist-create-details">
                <summary class="playlist-create-toggle" aria-label="새 플레이리스트 만들기" title="새 플레이리스트 만들기">
                  <?= icon('plus', 16) ?>
                </summary>
                <form class="playlist-create-form" method="post" action="action.php">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="create_playlist">
                  <input type="hidden" name="return_to" value="<?= h($playlistReturnUrl) ?>">
                  <label class="visually-hidden" for="new-playlist-name">플레이리스트 이름</label>
                  <input id="new-playlist-name" name="name" type="text" maxlength="80" placeholder="이름 입력" required>
                  <button type="submit">만들기</button>
                </form>
              </details>
            <?php else: ?>
              <form class="playlist-create-form" method="post" action="action.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="create_playlist">
                <input type="hidden" name="return_to" value="<?= h($playlistReturnUrl) ?>">
                <label class="visually-hidden" for="first-playlist-name">플레이리스트 이름</label>
                <input id="first-playlist-name" name="name" type="text" maxlength="80" placeholder="새 플레이리스트 이름" required>
                <button type="submit">만들기</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($playlistToDelete): ?>
          <div class="confirm-panel" role="alertdialog" aria-labelledby="confirm-delete-title">
            <p id="confirm-delete-title">"<?= h($playlistToDelete['name']) ?>" 플레이리스트를 삭제할까요?</p>
            <form method="post" action="action.php">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete_playlist">
              <input type="hidden" name="playlist_id" value="<?= h($playlistToDelete['playlistId']) ?>">
              <input type="hidden" name="return_to" value="mypage.php#playlist">
              <button class="account-delete" type="submit">삭제</button>
            </form>
            <a class="account-settings-link" href="<?= h($playlistReturnUrl) ?>">취소</a>
          </div>
        <?php endif; ?>

        <?php if (!$user): ?>
          <div class="playlist-showcase-state">
            <p>로그인하고 나만의 플레이리스트를 감상해 보세요.</p>
            <a href="<?= h(login_url()) ?>">로그인</a>
          </div>
        <?php elseif ($playlistError !== ''): ?>
          <p class="playlist-message" data-error="true" role="alert"><?= h($playlistError) ?></p>
        <?php elseif (!$playlistTracks): ?>
          <p class="playlist-showcase-state">
            <?= $selected ? '이 플레이리스트에 곡이 없어요. 곡 카드의 + 버튼으로 추가해 보세요.' : '플레이리스트가 없어요. 새 플레이리스트를 만들어 보세요.' ?>
          </p>
        <?php else: ?>
          <div class="playlist-showcase-viewport">
            <div class="playlist-showcase-track-list">
              <?php foreach ($playlistTracks as $index => $track):
                  $artists = $track['artists'] ?? '아티스트 정보 없음'; ?>
                <article class="playlist-showcase-track">
                  <a class="playlist-showcase-track-select" href="<?= h(page_url('track.php', ['id' => $track['trackId']])) ?>">
                    <span class="playlist-showcase-art" aria-hidden="true">
                      <span>♫</span>
                      <small><?= str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) ?></small>
                    </span>
                    <span class="playlist-showcase-track-copy">
                      <strong title="<?= h($track['trackName']) ?>"><?= h($track['trackName']) ?></strong>
                      <small title="<?= h($artists) ?>"><?= h($artists) ?></small>
                    </span>
                  </a>
                  <div class="playlist-track-order-controls" aria-label="<?= h($track['trackName'] . ' 순서 변경') ?>">
                    <?php render_play_button($track); ?>
                    <form method="post" action="action.php">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="move_track">
                      <input type="hidden" name="playlist_id" value="<?= h($selected['playlistId']) ?>">
                      <input type="hidden" name="track_id" value="<?= h($track['trackId']) ?>">
                      <input type="hidden" name="return_to" value="<?= h($playlistReturnUrl) ?>">
                      <button type="submit" name="direction" value="up" aria-label="<?= h($track['trackName'] . ' 왼쪽으로 이동') ?>"
                              <?= $index === 0 ? 'disabled' : '' ?>>←</button>
                      <button type="submit" name="direction" value="down" aria-label="<?= h($track['trackName'] . ' 오른쪽으로 이동') ?>"
                              <?= $index === count($playlistTracks) - 1 ? 'disabled' : '' ?>>→</button>
                    </form>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</section>
<?php render_page_end(); ?>
