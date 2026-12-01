<?php
// MBTI 수치 검증, 유형 계산, MBTI → 음악 벡터 변환, 추천 곡 장르별 묶기
defined('SONORA_APP') || exit;

const MBTI_AXES = [
    ['key' => 'E', 'left' => '내향 (I)', 'right' => '외향 (E)', 'label' => '에너지 방향'],
    ['key' => 'N', 'left' => '감각 (S)', 'right' => '직관 (N)', 'label' => '인식 방식'],
    ['key' => 'T', 'left' => '감정 (F)', 'right' => '사고 (T)', 'label' => '판단 방식'],
    ['key' => 'J', 'left' => '인식 (P)', 'right' => '판단 (J)', 'label' => '생활 방식'],
];

const DEFAULT_MBTI_SCORES = ['E' => 50, 'N' => 50, 'T' => 50, 'J' => 50];

/** 폼 입력(mbti_E, mbti_N, mbti_T, mbti_J)을 0~100 정수로 검증합니다. 하나라도 틀리면 null */
function parse_mbti_scores(array $input): ?array
{
    $scores = [];
    foreach (MBTI_AXES as $axis) {
        $value = filter_var(
            $input['mbti_' . $axis['key']] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 0, 'max_range' => 100]],
        );
        if ($value === false || $value === null) {
            return null;
        }
        $scores[$axis['key']] = $value;
    }
    return $scores;
}

function mbti_type(array $scores): string
{
    return ($scores['E'] > 50 ? 'E' : 'I')
        . ($scores['N'] > 50 ? 'N' : 'S')
        . ($scores['T'] > 50 ? 'T' : 'F')
        . ($scores['J'] > 50 ? 'J' : 'P');
}

/** mbti_벡터_변환식.txt의 회귀식으로 9개 오디오 피처를 계산한 뒤 L2 정규화합니다. */
function mbti_music_vector(array $scores): array
{
    $E = $scores['E'] / 100;
    $N = $scores['N'] / 100;
    $T = $scores['T'] / 100;
    $J = $scores['J'] / 100;

    $vector = [
        'danceability' => -0.1790 + 0.4254 * $E - 0.0784 * $N + 0.1379 * $T - 0.1502 * $J,
        'energy' => -0.3033 + 0.3985 * $E - 0.0442 * $N + 0.2613 * $T - 0.2464 * $J,
        'loudness' => -0.1250 + 0.2820 * $E - 0.0519 * $N + 0.0980 * $T - 0.0995 * $J,
        'speechiness' => 0.1462 + 0.2310 * $E - 0.0207 * $N + 0.2546 * $T - 0.1005 * $J,
        'acousticness' => 0.3431 - 0.3540 * $E + 0.0226 * $N - 0.3163 * $T + 0.2106 * $J,
        'instrumentalness' => 0.6746 - 0.4878 * $E + 0.2192 * $N + 0.2155 * $T - 0.0280 * $J,
        'liveness' => 0.2371 + 0.0489 * $E - 0.0123 * $N + 0.0579 * $T - 0.0663 * $J,
        'valence' => -0.0029 + 0.4412 * $E - 0.1028 * $N + 0.0615 * $T - 0.2007 * $J,
        'tempo' => 0.0667 + 0.0521 * $E - 0.0041 * $N + 0.0537 * $T - 0.0547 * $J,
    ];

    $magnitude = sqrt(array_sum(array_map(fn($value) => $value * $value, $vector)));
    if ($magnitude == 0) {
        throw new RuntimeException('MBTI 수치로 음악 벡터를 만들 수 없습니다.');
    }
    return array_map(fn($value) => $value / $magnitude, $vector);
}

/**
 * 추천 곡을 장르별로 묶고, 곡이 많은 장르 순(같으면 이름 순)으로 정렬합니다.
 * @return array<int, array{genre: string, tracks: array}>
 */
function group_tracks_by_genre(array $tracks): array
{
    $groups = [];
    $seenTracks = [];
    foreach ($tracks as $track) {
        if (isset($seenTracks[$track['trackId']])) {
            continue;
        }
        $seenTracks[$track['trackId']] = true;

        $genres = [];
        foreach (explode(',', (string) $track['genres']) as $genre) {
            $genre = trim($genre);
            if ($genre !== '' && !isset($genres[mb_strtolower($genre)])) {
                $genres[mb_strtolower($genre)] = $genre;
            }
        }
        if (!$genres) {
            $genres = ['기타' => '기타'];
        }

        foreach ($genres as $normalized => $genre) {
            $groups[$normalized] ??= ['genre' => $genre, 'tracks' => []];
            $groups[$normalized]['tracks'][] = $track;
        }
    }

    $groups = array_values($groups);
    usort(
        $groups,
        fn($a, $b) => count($b['tracks']) <=> count($a['tracks']) ?: strcmp($a['genre'], $b['genre']),
    );
    return $groups;
}
