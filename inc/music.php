<?php
// TRACK / SOUND_FEATURE / GENRE / TRACK_GENRE_MAP 조회: 곡 검색, 장르 목록, 곡 상세, 유사 곡
defined('SONORA_APP') || exit;

const GENRE_LIST_SQL = "(
  SELECT LISTAGG(g.GENRE_NAME, ', ') WITHIN GROUP (ORDER BY g.GENRE_NAME)
    FROM TRACK_GENRE_MAP m
    JOIN GENRE g ON g.GENRE_ID = m.GENRE_ID
   WHERE m.TRACK_ID = t.TRACK_ID
)";

const SIMILARITY_FEATURES = [
    'danceability', 'energy', 'loudness', 'speechiness', 'acousticness',
    'instrumentalness', 'liveness', 'valence', 'tempo',
];

function to_music_track(array $row): array
{
    $track = [
        'trackId' => $row['TRACK_ID'],
        'trackName' => $row['TRACK_NAME'],
        'artists' => $row['ARTISTS'],
        'albumName' => $row['ALBUM_NAME'],
        'durationMs' => nullable_int($row['DURATION_MS']),
        'popularity' => nullable_int($row['POPULARITY']),
        'explicit' => $row['EXPLICIT'],
        'genres' => $row['GENRES'],
    ];
    if (array_key_exists('MOOD_DISTANCE', $row) && $row['MOOD_DISTANCE'] !== null) {
        $track['moodDistance'] = (float) $row['MOOD_DISTANCE'];
    }
    return $track;
}

function assert_limit(int $limit, int $maximum = 50): void
{
    if ($limit < 1 || $limit > $maximum) {
        throw new InvalidArgumentException("결과 개수는 1~{$maximum} 사이여야 합니다.");
    }
}

function get_music_track_details(string $trackId): ?array
{
    $row = db_fetch_one(
        'SELECT t.TRACK_ID, t.TRACK_NAME, t.ARTISTS, t.ALBUM_NAME,
                t.DURATION_MS, t.POPULARITY, t.EXPLICIT, ' . GENRE_LIST_SQL . ' AS GENRES,
                sf.DANCEABILITY, sf.ENERGY, sf.KEY, sf.LOUDNESS, sf.MAJOR_MINOR,
                sf.SPEECHINESS, sf.ACOUSTICNESS, sf.INSTRUMENTALNESS, sf.LIVENESS,
                sf.VALENCE, sf.TEMPO, sf.TIME_SIGNATURE
           FROM TRACK t
           LEFT JOIN SOUND_FEATURE sf ON sf.TRACK_ID = t.TRACK_ID
          WHERE t.TRACK_ID = :trackId',
        ['trackId' => $trackId],
    );
    if (!$row) {
        return null;
    }

    $features = [
        'danceability' => nullable_float($row['DANCEABILITY']),
        'energy' => nullable_float($row['ENERGY']),
        'key' => nullable_float($row['KEY']),
        'loudness' => nullable_float($row['LOUDNESS']),
        'majorMinor' => nullable_float($row['MAJOR_MINOR']),
        'speechiness' => nullable_float($row['SPEECHINESS']),
        'acousticness' => nullable_float($row['ACOUSTICNESS']),
        'instrumentalness' => nullable_float($row['INSTRUMENTALNESS']),
        'liveness' => nullable_float($row['LIVENESS']),
        'valence' => nullable_float($row['VALENCE']),
        'tempo' => nullable_float($row['TEMPO']),
        'timeSignature' => nullable_float($row['TIME_SIGNATURE']),
    ];
    $hasSoundFeatures = count(array_filter($features, fn($value) => $value !== null)) > 0;

    return to_music_track($row) + ['soundFeatures' => $hasSoundFeatures ? $features : null];
}

/** 곡 이름·아티스트·앨범 검색 + 장르 필터 */
function search_music_tracks(string $search = '', string $genre = '', string $sort = 'popular', int $limit = 20): array
{
    assert_limit($limit);
    $orderBy = $sort === 'title'
        ? 't.TRACK_NAME ASC, t.POPULARITY DESC NULLS LAST'
        : 't.POPULARITY DESC NULLS LAST, t.TRACK_NAME ASC';

    $rows = db_fetch_all(
        'SELECT t.TRACK_ID, t.TRACK_NAME, t.ARTISTS, t.ALBUM_NAME,
                t.DURATION_MS, t.POPULARITY, t.EXPLICIT, ' . GENRE_LIST_SQL . " AS GENRES
           FROM TRACK t
          WHERE t.TRACK_NAME IS NOT NULL
            AND (:search IS NULL
                 OR INSTR(LOWER(NVL(t.TRACK_NAME, '')), LOWER(:search)) > 0
                 OR INSTR(LOWER(NVL(t.ARTISTS, '')), LOWER(:search)) > 0
                 OR INSTR(LOWER(NVL(t.ALBUM_NAME, '')), LOWER(:search)) > 0)
            AND (:genre IS NULL OR EXISTS (
                  SELECT 1
                    FROM TRACK_GENRE_MAP m
                    JOIN GENRE g ON g.GENRE_ID = m.GENRE_ID
                   WHERE m.TRACK_ID = t.TRACK_ID
                     AND LOWER(g.GENRE_NAME) = LOWER(:genre)
                ))
          ORDER BY {$orderBy}
          FETCH FIRST :limit ROWS ONLY",
        [
            'search' => $search !== '' ? $search : null,
            'genre' => $genre !== '' ? $genre : null,
            'limit' => $limit,
        ],
    );
    return array_map('to_music_track', $rows);
}

/**
 * 9차원 오디오 피처 벡터와의 유클리드 거리가 가까운 순으로 곡을 찾습니다.
 * (MBTI 추천과 "유사 곡 추천"에서 함께 사용)
 */
function find_similar_music_tracks(array $vector, ?string $excludeTrackId = null, int $limit = 10): array
{
    assert_limit($limit, 200);
    $binds = [];
    foreach (SIMILARITY_FEATURES as $feature) {
        if (!isset($vector[$feature]) || !is_finite((float) $vector[$feature])) {
            throw new InvalidArgumentException('유사도 벡터 값이 올바르지 않습니다.');
        }
        $binds[$feature] = (float) $vector[$feature];
    }
    $excludeSql = '';
    if ($excludeTrackId !== null && $excludeTrackId !== '') {
        $excludeSql = 'AND t.TRACK_ID <> :excludeTrackId';
        $binds['excludeTrackId'] = $excludeTrackId;
    }
    $binds['limit'] = $limit;

    $rows = db_fetch_all(
        'SELECT t.TRACK_ID, t.TRACK_NAME, t.ARTISTS, t.ALBUM_NAME,
                t.DURATION_MS, t.POPULARITY, t.EXPLICIT, ' . GENRE_LIST_SQL . " AS GENRES,
                SQRT(
                  POWER(sf.DANCEABILITY     - :danceability, 2) +
                  POWER(sf.ENERGY           - :energy, 2) +
                  POWER(sf.LOUDNESS         - :loudness, 2) +
                  POWER(sf.SPEECHINESS      - :speechiness, 2) +
                  POWER(sf.ACOUSTICNESS     - :acousticness, 2) +
                  POWER(sf.INSTRUMENTALNESS - :instrumentalness, 2) +
                  POWER(sf.LIVENESS         - :liveness, 2) +
                  POWER(sf.VALENCE          - :valence, 2) +
                  POWER(sf.TEMPO            - :tempo, 2)
                ) AS MOOD_DISTANCE
           FROM TRACK t
           JOIN SOUND_FEATURE sf ON sf.TRACK_ID = t.TRACK_ID
          WHERE t.TRACK_NAME IS NOT NULL
            {$excludeSql}
            AND sf.DANCEABILITY IS NOT NULL
            AND sf.ENERGY IS NOT NULL
            AND sf.LOUDNESS IS NOT NULL
            AND sf.SPEECHINESS IS NOT NULL
            AND sf.ACOUSTICNESS IS NOT NULL
            AND sf.INSTRUMENTALNESS IS NOT NULL
            AND sf.LIVENESS IS NOT NULL
            AND sf.VALENCE IS NOT NULL
            AND sf.TEMPO IS NOT NULL
          ORDER BY MOOD_DISTANCE ASC, t.TRACK_ID ASC
          FETCH FIRST :limit ROWS ONLY",
        $binds,
    );
    return array_map('to_music_track', $rows);
}

function get_music_genres(): array
{
    $rows = db_fetch_all(
        'SELECT g.GENRE_NAME, COUNT(DISTINCT m.TRACK_ID) AS TRACK_COUNT
           FROM GENRE g
           LEFT JOIN TRACK_GENRE_MAP m ON m.GENRE_ID = g.GENRE_ID
          WHERE g.GENRE_NAME IS NOT NULL
          GROUP BY g.GENRE_NAME
          ORDER BY TRACK_COUNT DESC, g.GENRE_NAME ASC',
    );
    return array_map(
        fn(array $row) => ['genreName' => $row['GENRE_NAME'], 'trackCount' => (int) $row['TRACK_COUNT']],
        $rows,
    );
}

/** 곡 상세 정보의 오디오 피처로 유사 곡 검색용 벡터를 만듭니다. 값이 하나라도 없으면 null */
function similarity_vector_from_features(?array $features): ?array
{
    if ($features === null) {
        return null;
    }
    $vector = [];
    foreach (SIMILARITY_FEATURES as $feature) {
        if (!isset($features[$feature])) {
            return null;
        }
        $vector[$feature] = $features[$feature];
    }
    return $vector;
}
