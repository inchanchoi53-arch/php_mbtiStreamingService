<?php
// 곡 상세: 곡 정보 + 재생 + 플레이리스트에 추가 + 오디오 피처가 비슷한 곡 추천
require __DIR__ . '/inc/bootstrap.php';

$user = current_user();
$trackId = get_param('id', 100);
$track = null;
$error = '';

try {
    $track = $trackId !== '' ? get_music_track_details($trackId) : null;
} catch (Throwable $exception) {
    log_error($exception);
    $error = '곡 정보를 불러오지 못했어요.';
}
if (!$track && $error === '') {
    http_response_code(404);
}

$similarTracks = [];
$similarError = '';
if ($track) {
    $vector = similarity_vector_from_features($track['soundFeatures']);
    if ($vector === null) {
        $similarError = '유사 곡 검색에 필요한 오디오 피처가 없습니다.';
    } else {
        try {
            $similarTracks = find_similar_music_tracks($vector, $track['trackId'], 10);
        } catch (Throwable $exception) {
            log_error($exception);
            $similarError = '유사 곡을 불러오지 못했어요.';
        }
    }
}

$playlists = [];
$selected = null;
if ($user) {
    try {
        $playlists = my_playlists();
        $selected = selected_playlist();
    } catch (Throwable $exception) {
        log_error($exception);
    }
}

$genres = $track ? array_filter(array_map('trim', explode(',', (string) $track['genres']))) : [];
$cardContext = track_card_context(current_url([], 'similar'));

render_page_start('', $track['trackName'] ?? '곡 정보');
?>
<?php if (!$track): ?>
  <p class="tab-empty-state" role="alert">
    <?= h($error !== '' ? $error : '곡을 찾을 수 없어요.') ?>
    <a href="index.php">홈으로 돌아가기</a>
  </p>
<?php else: ?>
  <section class="track-detail" aria-labelledby="track-title">
    <div class="track-detail-art" aria-hidden="true"><span>♫</span><i></i></div>
    <div class="track-detail-copy">
      <p class="section-kicker">SONG DETAILS</p>
      <h1 id="track-title"><?= h($track['trackName']) ?></h1>
      <p class="track-detail-artists"><?= h($track['artists'] ?: '아티스트 정보 없음') ?></p>
      <p class="track-detail-album"><?= h($track['albumName'] ?: '앨범 정보 없음') ?></p>
      <ul class="track-detail-meta" aria-label="곡 정보">
        <?php foreach ($genres as $genre): ?>
          <li><a href="<?= h(page_url('index.php', ['genre' => $genre], 'discovery')) ?>"><?= h($genre) ?></a></li>
        <?php endforeach; ?>
        <li><?= $track['popularity'] === null ? '인기도 —' : '인기도 ' . (int) $track['popularity'] ?></li>
        <?php if ($track['durationMs'] !== null): ?>
          <li><?= h(format_duration($track['durationMs'])) ?></li>
        <?php endif; ?>
      </ul>
      <div class="track-detail-actions">
        <?php render_play_button($track, 'track-page-play', '재생'); ?>
        <?php if (!$user): ?>
          <a class="account-settings-link" href="<?= h(login_url()) ?>">로그인하고 플레이리스트에 추가</a>
        <?php elseif (!$playlists): ?>
          <a class="account-settings-link" href="mypage.php#playlist">플레이리스트 만들기</a>
        <?php else: ?>
          <form class="track-detail-add" method="post" action="action.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_track">
            <input type="hidden" name="track_id" value="<?= h($track['trackId']) ?>">
            <input type="hidden" name="return_to" value="<?= h(current_url()) ?>">
            <label class="visually-hidden" for="playlist-select">추가할 플레이리스트</label>
            <select id="playlist-select" name="playlist_id">
              <?php foreach ($playlists as $playlist): ?>
                <option value="<?= h($playlist['playlistId']) ?>"<?= ($selected['playlistId'] ?? '') === $playlist['playlistId'] ? ' selected' : '' ?>>
                  <?= h($playlist['name']) ?> (<?= $playlist['trackCount'] ?>곡)
                </option>
              <?php endforeach; ?>
            </select>
            <button type="submit"><?= icon('plus', 14) ?> 플레이리스트 추가</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="search-results-carousel" id="similar" aria-labelledby="similar-tracks-title">
    <header class="search-results-heading">
      <div>
        <p class="section-kicker">SIMILAR TRACKS</p>
        <h2 id="similar-tracks-title">유사 곡 추천</h2>
      </div>
    </header>
    <?php if ($similarError !== ''): ?>
      <p class="search-results-state" data-error="true" role="alert"><?= h($similarError) ?></p>
    <?php elseif (!$similarTracks): ?>
      <p class="search-results-state">유사한 곡이 없습니다.</p>
    <?php else: ?>
      <?php render_track_list($similarTracks, $cardContext); ?>
    <?php endif; ?>
  </section>
<?php endif; ?>
<?php render_page_end(); ?>
