<?php
// USER_PLAYLIST / PLAYLIST_TRACK: 플레이리스트 생성·삭제, 곡 추가, 순서 변경
defined('SONORA_APP') || exit;

function get_user_playlists(string $userId): array
{
    $rows = db_fetch_all(
        'SELECT p.PLAYLIST_ID, p.NAME, COUNT(pt.TRACK_ID) AS TRACK_COUNT
           FROM USER_PLAYLIST p
           LEFT JOIN PLAYLIST_TRACK pt ON pt.PLAYLIST_ID = p.PLAYLIST_ID
          WHERE p.USER_ID = :userId
          GROUP BY p.PLAYLIST_ID, p.NAME, p.CREATED_AT
          ORDER BY p.CREATED_AT DESC, p.PLAYLIST_ID',
        ['userId' => $userId],
    );
    return array_map(
        fn(array $row) => [
            'playlistId' => $row['PLAYLIST_ID'],
            'name' => $row['NAME'] ?? '이름 없는 플레이리스트',
            'trackCount' => (int) $row['TRACK_COUNT'],
        ],
        $rows,
    );
}

/** 내 플레이리스트가 아니면 null */
function get_user_playlist_tracks(string $userId, string $playlistId): ?array
{
    $owned = db_fetch_one(
        'SELECT PLAYLIST_ID
           FROM USER_PLAYLIST
          WHERE PLAYLIST_ID = :playlistId
            AND USER_ID = :userId',
        ['playlistId' => $playlistId, 'userId' => $userId],
    );
    if (!$owned) {
        return null;
    }

    $rows = db_fetch_all(
        'SELECT t.TRACK_ID, t.TRACK_NAME, t.ARTISTS
           FROM PLAYLIST_TRACK pt
           JOIN TRACK t ON t.TRACK_ID = pt.TRACK_ID
          WHERE pt.PLAYLIST_ID = :playlistId
          ORDER BY pt.SORT_ORDER, pt.TRACK_ID',
        ['playlistId' => $playlistId],
    );
    return array_map(
        fn(array $row) => [
            'trackId' => $row['TRACK_ID'],
            'trackName' => $row['TRACK_NAME'],
            'artists' => $row['ARTISTS'],
        ],
        $rows,
    );
}

function create_user_playlist(string $userId, string $name): array
{
    $playlistId = random_id();
    db_execute(
        'INSERT INTO USER_PLAYLIST (PLAYLIST_ID, USER_ID, CREATED_AT, NAME)
         VALUES (:playlistId, :userId, SYSDATE, :name)',
        ['playlistId' => $playlistId, 'userId' => $userId, 'name' => $name],
    );
    return ['playlistId' => $playlistId, 'name' => $name, 'trackCount' => 0];
}

function delete_user_playlist(string $userId, string $playlistId): bool
{
    return db_execute(
        'DELETE FROM USER_PLAYLIST
          WHERE PLAYLIST_ID = :playlistId
            AND USER_ID = :userId',
        ['playlistId' => $playlistId, 'userId' => $userId],
    ) === 1;
}

/** @return string 'added' | 'duplicate' | 'not-found' */
function add_track_to_user_playlist(string $userId, string $playlistId, string $trackId): string
{
    $binds = ['userId' => $userId, 'playlistId' => $playlistId, 'trackId' => $trackId];
    $inserted = db_execute(
        'INSERT INTO PLAYLIST_TRACK (PLAYLIST_ID, TRACK_ID, SORT_ORDER)
         SELECT p.PLAYLIST_ID, t.TRACK_ID,
                (SELECT NVL(MAX(pt.SORT_ORDER), 0) + 1
                   FROM PLAYLIST_TRACK pt
                  WHERE pt.PLAYLIST_ID = p.PLAYLIST_ID)
           FROM USER_PLAYLIST p
           JOIN TRACK t ON t.TRACK_ID = :trackId
          WHERE p.PLAYLIST_ID = :playlistId
            AND p.USER_ID = :userId
            AND NOT EXISTS (
                  SELECT 1
                    FROM PLAYLIST_TRACK existing
                   WHERE existing.PLAYLIST_ID = p.PLAYLIST_ID
                     AND existing.TRACK_ID = t.TRACK_ID
                )',
        $binds,
    );
    if ($inserted === 1) {
        return 'added';
    }

    $exists = db_fetch_one(
        'SELECT p.PLAYLIST_ID
           FROM USER_PLAYLIST p
           JOIN TRACK t ON t.TRACK_ID = :trackId
          WHERE p.PLAYLIST_ID = :playlistId
            AND p.USER_ID = :userId',
        $binds,
    );
    return $exists ? 'duplicate' : 'not-found';
}

/**
 * 곡을 이웃한 곡과 자리 바꿈합니다. 세 번의 UPDATE를 하나의 트랜잭션으로 처리합니다.
 * @return string 'moved' | 'boundary' | 'not-found'
 */
function move_user_playlist_track(string $userId, string $playlistId, string $trackId, string $direction): string
{
    $tracks = db_fetch_all(
        'SELECT pt.TRACK_ID, pt.SORT_ORDER
           FROM USER_PLAYLIST p
           JOIN PLAYLIST_TRACK pt ON pt.PLAYLIST_ID = p.PLAYLIST_ID
          WHERE p.PLAYLIST_ID = :playlistId
            AND p.USER_ID = :userId
          ORDER BY pt.SORT_ORDER, pt.TRACK_ID',
        ['playlistId' => $playlistId, 'userId' => $userId],
    );
    $currentIndex = array_search($trackId, array_column($tracks, 'TRACK_ID'), true);
    if ($currentIndex === false) {
        return 'not-found';
    }

    $adjacentIndex = $currentIndex + ($direction === 'up' ? -1 : 1);
    if ($adjacentIndex < 0 || $adjacentIndex >= count($tracks)) {
        return 'boundary';
    }

    $current = $tracks[$currentIndex];
    $adjacent = $tracks[$adjacentIndex];
    $temporaryOrder = max(array_map('intval', array_column($tracks, 'SORT_ORDER'))) + 1;
    $sql = 'UPDATE PLAYLIST_TRACK
               SET SORT_ORDER = :sortOrder
             WHERE PLAYLIST_ID = :playlistId
               AND TRACK_ID = :trackId';

    try {
        db_execute($sql, ['sortOrder' => $temporaryOrder, 'playlistId' => $playlistId, 'trackId' => $current['TRACK_ID']], false);
        db_execute($sql, ['sortOrder' => (int) $current['SORT_ORDER'], 'playlistId' => $playlistId, 'trackId' => $adjacent['TRACK_ID']], false);
        db_execute($sql, ['sortOrder' => (int) $adjacent['SORT_ORDER'], 'playlistId' => $playlistId, 'trackId' => $current['TRACK_ID']], false);
        db_commit();
    } catch (Throwable $error) {
        db_rollback();
        throw $error;
    }
    return 'moved';
}
