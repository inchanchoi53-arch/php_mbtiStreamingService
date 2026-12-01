<?php
// 음악 검색: 곡·아티스트·앨범 검색어 + 장르 필터
require __DIR__ . '/inc/bootstrap.php';

$user = current_user();
$query = get_param('q', 100);
$selectedGenre = get_param('genre', 50);
$genres = [];
$genreError = '';
$tracks = [];
$error = '';
$hasCriteria = $query !== '' || $selectedGenre !== '';

if ($hasCriteria) {
    try {
        $genres = get_music_genres();
    } catch (Throwable $exception) {
        log_error($exception);
        $genreError = '장르 목록을 불러오지 못했어요.';
    }
    try {
        $tracks = search_music_tracks($query, $selectedGenre, 'popular', 20);
    } catch (Throwable $exception) {
        log_error($exception);
        $error = '곡을 검색하지 못했어요.';
    }
}

$cardContext = track_card_context(current_url([], 'results'));

render_page_start('search', $query !== '' ? $query . ' 검색' : '음악 검색');
?>
<section class="tab-page" aria-labelledby="search-tab-title">
  <p class="section-kicker">MUSIC SEARCH</p>
  <h1 id="search-tab-title">음악 검색</h1>
  <p class="tab-page-description">듣고 싶은 곡이나 아티스트를 검색해 보세요.</p>
  <form class="tab-search-form" action="search.php" method="get" aria-label="음악 검색">
    <label class="top-search-box">
      <?= icon('search', 17) ?>
      <input name="q" type="search" maxlength="100" placeholder="곡, 아티스트 또는 앨범 검색"
             aria-label="곡, 아티스트 또는 앨범 검색" value="<?= h($query) ?>">
    </label>
    <button class="account-submit" type="submit">검색</button>
  </form>

  <?php if ($hasCriteria): ?>
    <section class="search-results-carousel" id="results" aria-labelledby="search-results-title">
      <header class="search-results-heading">
        <div>
          <p class="section-kicker">SEARCH</p>
          <h2 id="search-results-title"><?= $query !== '' ? '검색 결과' : '장르 검색 결과' ?></h2>
          <p class="search-results-query" title="<?= h($query !== '' ? $query : $selectedGenre) ?>">
            <?= h($query !== '' ? $query : $selectedGenre) ?>
          </p>
        </div>
      </header>
      <details class="search-results-collapse" open>
        <summary aria-label="검색 결과 접기/펼치기">
          <span class="when-open">접기</span><span class="when-closed">펼치기</span>
        </summary>
        <div id="search-results-content">
          <div class="search-genre-filter">
            <span class="search-genre-label">장르 필터</span>
            <a class="search-genre-chip<?= $selectedGenre === '' ? ' active' : '' ?>"
               href="<?= h(page_url('search.php', ['q' => $query], 'results')) ?>"
               aria-current="<?= $selectedGenre === '' ? 'true' : 'false' ?>">전체</a>
            <?php foreach (array_slice($genres, 0, 6) as $genre): ?>
              <a class="search-genre-chip<?= $selectedGenre === $genre['genreName'] ? ' active' : '' ?>"
                 href="<?= h(page_url('search.php', ['q' => $query, 'genre' => $genre['genreName']], 'results')) ?>"
                 aria-current="<?= $selectedGenre === $genre['genreName'] ? 'true' : 'false' ?>">
                <?= h($genre['genreName']) ?>
              </a>
            <?php endforeach; ?>
            <form class="search-genre-select" action="search.php#results" method="get">
              <input type="hidden" name="q" value="<?= h($query) ?>">
              <label>
                <span class="visually-hidden">모든 장르에서 선택</span>
                <select name="genre">
                  <option value="">모든 장르</option>
                  <?php foreach ($genres as $genre): ?>
                    <option value="<?= h($genre['genreName']) ?>"<?= $selectedGenre === $genre['genreName'] ? ' selected' : '' ?>>
                      <?= h($genre['genreName']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
              <button type="submit">적용</button>
            </form>
          </div>

          <?php if ($genreError !== ''): ?>
            <p class="search-results-state" data-error="true" role="alert"><?= h($genreError) ?></p>
          <?php endif; ?>
          <?php if ($error !== ''): ?>
            <p class="search-results-state" data-error="true" role="alert"><?= h($error) ?></p>
          <?php elseif (!$tracks): ?>
            <p class="search-results-state">검색 결과가 없습니다.</p>
          <?php else: ?>
            <?php render_track_list($tracks, $cardContext); ?>
          <?php endif; ?>
          <?php if (!$user): ?>
            <a class="search-results-login" href="<?= h(login_url()) ?>">로그인하고 플레이리스트에 추가하기</a>
          <?php endif; ?>
        </div>
      </details>
    </section>
  <?php endif; ?>
</section>
<?php render_page_end(); ?>
