<?php
// 홈: 서비스 소개 + 장르별 음악 탐색
require __DIR__ . '/inc/bootstrap.php';

$user = current_user();
$selectedGenre = get_param('genre', 50);
$genres = [];
$genreTracks = [];
$error = '';

try {
    if ($selectedGenre !== '') {
        $genreTracks = search_music_tracks('', $selectedGenre, 'popular', 20);
    } else {
        $genres = get_music_genres();
    }
} catch (Throwable $exception) {
    log_error($exception);
    $error = $selectedGenre !== '' ? '곡을 검색하지 못했어요.' : '장르 목록을 불러오지 못했어요.';
}

$cardContext = track_card_context(current_url([], 'discovery'));
$genreIcons = ['◌', '♫', '✳', '♪'];

render_page_start('home', '홈');
?>
<section class="home-hero" aria-labelledby="home-hero-title">
  <h1 id="home-hero-title">MUTI, MUSIC과 MBTI가 만나다!</h1>
  <p>MBTI에 따른 음악 추천부터 자유로운 음악 탐색까지. MUTI에서 나만의 플레이리스트를 만들어보세요.</p>
  <?php if (!$user): ?>
    <a class="play-cta" href="<?= h(signup_url()) ?>">회원가입</a>
  <?php endif; ?>
</section>

<section class="home-explore" aria-labelledby="home-explore-title">
  <div class="home-explore-heading">
    <p class="section-kicker">EXPLORE MUTI</p>
    <h2 id="home-explore-title">당신만의 음악을 찾아보세요</h2>
  </div>
  <div class="home-explore-grid">
    <article class="home-explore-card">
      <h3>나의 MBTI로 추천</h3>
      <p>내 성격과 취향에 어울리는 음악을 발견해보세요.</p>
      <a href="recommend.php">MBTI 추천 보기 <span aria-hidden="true">→</span></a>
    </article>
    <article class="home-explore-card">
      <h3>다양한 음악 탐색</h3>
      <p>좋아하는 아티스트와 장르를 따라 새로운 곡을 만나보세요.</p>
      <a href="search.php">음악 검색하기 <span aria-hidden="true">→</span></a>
    </article>
    <article class="home-explore-card">
      <h3>나만의 플레이리스트</h3>
      <p>마음에 든 곡을 모아 나만의 플레이리스트를 완성해보세요.</p>
      <a href="mypage.php#playlist">플레이리스트 만들기 <span aria-hidden="true">→</span></a>
    </article>
  </div>
</section>

<section class="music-discovery" id="discovery" aria-labelledby="music-discovery-title">
  <div class="music-discovery-hero">
    <div class="music-discovery-note" aria-hidden="true">♫</div>
    <p class="section-kicker"><?= $selectedGenre !== '' ? 'LISTEN BY GENRE' : 'FIND YOUR SOUND' ?></p>
    <h2 id="music-discovery-title"><?= $selectedGenre !== '' ? h($selectedGenre) : '오늘은 어떤 음악에 끌리나요?' ?></h2>
    <p>
      <?= $selectedGenre !== ''
          ? '이 장르의 곡을 골라 새로운 취향을 발견해 보세요.'
          : '장르를 골라 새로운 취향을 발견해 보세요.' ?>
    </p>
    <?php if ($selectedGenre !== ''): ?>
      <a class="music-discovery-back" href="index.php#discovery"><span aria-hidden="true">←</span> 인기 장르로 돌아가기</a>
    <?php endif; ?>
    <span class="music-discovery-orbit" aria-hidden="true"></span>
  </div>

  <?php if ($selectedGenre !== ''): ?>
    <section class="search-results-carousel" data-presentation="genre-explorer" aria-labelledby="genre-results-title">
      <header class="search-results-heading">
        <div>
          <p class="section-kicker">GENRE RADIO</p>
          <h2 id="genre-results-title">이 장르의 추천곡</h2>
        </div>
      </header>
      <?php if ($error !== ''): ?>
        <p class="search-results-state" data-error="true" role="alert"><?= h($error) ?></p>
      <?php elseif (!$genreTracks): ?>
        <p class="search-results-state">검색 결과가 없습니다.</p>
      <?php else: ?>
        <?php render_track_list($genreTracks, $cardContext); ?>
      <?php endif; ?>
      <?php if (!$user): ?>
        <a class="search-results-login" href="<?= h(login_url()) ?>">로그인하고 플레이리스트에 추가하기</a>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <div class="music-discovery-heading">
      <div>
        <p class="section-kicker">EXPLORE BY GENRE</p>
        <h3>인기 장르 둘러보기</h3>
      </div>
      <span>총 <?= count($genres) ?>개 장르</span>
    </div>
    <?php if ($error !== ''): ?>
      <p class="search-results-state" data-error="true" role="alert"><?= h($error) ?></p>
    <?php elseif (!$genres): ?>
      <p class="search-results-state">아직 둘러볼 장르가 없습니다.</p>
    <?php else: ?>
      <div class="music-discovery-genres">
        <?php foreach (array_slice($genres, 0, 8) as $index => $genre): ?>
          <a class="music-discovery-genre" data-tone="<?= $index % 4 ?>"
             href="<?= h(page_url('index.php', ['genre' => $genre['genreName']], 'discovery')) ?>">
            <span aria-hidden="true"><?= $genreIcons[$index % 4] ?></span>
            <strong><?= h($genre['genreName']) ?></strong>
            <small><?= number_format($genre['trackCount']) ?>곡</small>
            <i aria-hidden="true">↗</i>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php render_page_end(); ?>
