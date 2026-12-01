<?php
// MBTI 추천: 내 MBTI 수치 → 9차원 음악 벡터 → 가까운 곡 200개를 장르별로 묶어 보여 줍니다.
require __DIR__ . '/inc/bootstrap.php';

$user = current_user();
$selectedGenre = get_param('genre', 200);
$showAllGenres = get_param('all') === '1';
$scores = null;
$profileError = '';
$groups = [];
$recommendError = '';

if ($user) {
    try {
        $account = get_user_account($user['userId']);
        $scores = $account['mbti'] ?? null;
    } catch (Throwable $exception) {
        log_error($exception);
        $profileError = 'MBTI 정보를 불러오지 못했어요.';
    }
}

if ($scores) {
    try {
        $groups = group_tracks_by_genre(find_similar_music_tracks(mbti_music_vector($scores), null, 200));
    } catch (Throwable $exception) {
        log_error($exception);
        $recommendError = 'MBTI 음악을 추천하지 못했어요.';
    }
}

$visibleGroup = null;
foreach ($groups as $group) {
    if ($group['genre'] === $selectedGenre) {
        $visibleGroup = $group;
        break;
    }
}
$displayedGroups = $showAllGenres ? $groups : array_slice($groups, 0, 8);
$cardContext = track_card_context(current_url([], 'mbti-music'));
$genreIcons = ['◌', '♫', '✳', '♪'];

render_page_start('recommendations', 'MBTI 추천');
?>
<section class="mbti-info-feed" aria-labelledby="mbti-feed-title">
  <header class="mbti-feed-intro">
    <div>
      <p class="section-kicker">MBTI MUSIC MATCH</p>
      <h1 id="mbti-feed-title"><?= h($scores ? mbti_type($scores) : 'MBTI') ?>를 위한 음악 추천</h1>
      <p>선택한 MBTI를 바탕으로 장르별 음악을 모았어요.</p>
    </div>
    <?php if ($user): ?>
      <a href="mypage.php">MBTI 수정하기</a>
    <?php endif; ?>
  </header>

  <?php if (!$user): ?>
    <div class="mbti-feed-editor">
      <div>
        <h3>MBTI 맞춤 추천</h3>
        <p>로그인하면 나의 MBTI 유형과 맞춤 음악 추천을 확인할 수 있어요.</p>
      </div>
      <a class="account-submit" href="<?= h(login_url()) ?>">로그인하기</a>
    </div>
  <?php elseif ($profileError !== ''): ?>
    <p class="account-feedback account-error" role="alert"><?= h($profileError) ?></p>
  <?php elseif ($scores): ?>
    <div class="mbti-score-display" role="group" aria-label="현재 MBTI 성향 수치">
      <?php foreach (MBTI_AXES as $axis):
          $rightScore = $scores[$axis['key']];
          $leftScore = 100 - $rightScore; ?>
        <div class="mbti-score-row">
          <div class="mbti-score-heading">
            <span><?= h($axis['label']) ?></span>
            <strong><?= h("{$axis['left']} {$leftScore}% · {$axis['right']} {$rightScore}%") ?></strong>
          </div>
          <div class="mbti-score-bar" aria-hidden="true"><span style="width: <?= (int) $rightScore ?>%"></span></div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="mbti-feed-editor">
      <div>
        <h3>내 MBTI 설정</h3>
        <p>각 축의 성향을 0부터 100 사이로 조정해 주세요.</p>
      </div>
      <?php render_mbti_help(); ?>
      <form method="post" action="action.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_mbti">
        <input type="hidden" name="return_to" value="recommend.php">
        <?php render_mbti_inputs(DEFAULT_MBTI_SCORES); ?>
        <button class="account-submit" type="submit">MBTI 수치 저장</button>
      </form>
    </div>
  <?php endif; ?>

  <?php if ($scores): ?>
    <?php if ($recommendError !== ''): ?>
      <p class="search-results-state" data-error="true" role="alert"><?= h($recommendError) ?></p>
    <?php elseif (!$groups): ?>
      <p class="search-results-state">아직 추천할 곡이 없어요.</p>
    <?php else: ?>
      <div class="mbti-genre-discovery" id="mbti-music">
        <?php if ($visibleGroup): ?>
          <a class="mbti-genre-back" href="recommend.php#mbti-music"><span aria-hidden="true">←</span> MBTI 장르로 돌아가기</a>
          <section class="search-results-carousel mbti-music-carousel" aria-labelledby="mbti-music-selected-title">
            <header class="search-results-heading">
              <h2 id="mbti-music-selected-title"><?= h($visibleGroup['genre']) ?></h2>
            </header>
            <?php render_track_list($visibleGroup['tracks'], $cardContext); ?>
          </section>
        <?php else: ?>
          <div class="mbti-genre-heading">
            <div>
              <p class="section-kicker">EXPLORE YOUR MBTI SOUND</p>
              <h2>나에게 맞는 장르 둘러보기</h2>
            </div>
            <span>추천 장르 <?= count($groups) ?>개</span>
          </div>
          <div class="mbti-genre-grid" id="mbti-genre-grid">
            <?php foreach ($displayedGroups as $index => $group): ?>
              <a class="mbti-genre-card" data-tone="<?= $index % 4 ?>"
                 href="<?= h(page_url('recommend.php', ['genre' => $group['genre']], 'mbti-music')) ?>">
                <span aria-hidden="true"><?= $genreIcons[$index % 4] ?></span>
                <strong><?= h($group['genre']) ?></strong>
                <small><?= count($group['tracks']) ?>곡 추천</small>
                <i aria-hidden="true">↗</i>
              </a>
            <?php endforeach; ?>
          </div>
          <?php if (count($groups) > 8): ?>
            <a class="mbti-genre-back"
               href="<?= h(page_url('recommend.php', ['all' => $showAllGenres ? null : '1'], 'mbti-music')) ?>">
              <?= $showAllGenres ? '장르 접기' : '장르 더 보기' ?>
            </a>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php render_page_end(); ?>
