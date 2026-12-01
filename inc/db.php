<?php
// Oracle DB 접속과 SQL 실행 도우미 (PHP OCI8 확장 사용)
defined('SONORA_APP') || exit;

final class DbException extends RuntimeException
{
}

/** 요청마다 한 번만 접속하고 같은 연결을 재사용합니다. */
function db()
{
    static $connection = null;
    if ($connection !== null) {
        return $connection;
    }

    $host = config('ORACLE_HOST');
    $port = config('ORACLE_PORT');
    $service = config('ORACLE_SERVICE_NAME');
    $user = config('ORACLE_USER');
    $password = config('ORACLE_PASSWORD');
    if (!$host || !$port || !$service || !$user || !$password) {
        throw new DbException('Oracle 접속 정보(.env)가 설정되지 않았습니다.');
    }
    if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
        throw new DbException('ORACLE_PORT 값이 올바른 포트 번호가 아닙니다.');
    }

    // AL32UTF8: 한글이 깨지지 않도록 UTF-8로 주고받습니다.
    $connection = @oci_connect($user, $password, "//{$host}:{$port}/{$service}", 'AL32UTF8');
    if (!$connection) {
        $error = oci_error();
        $connection = null;
        throw new DbException('Oracle 접속 실패: ' . ($error['message'] ?? '알 수 없는 오류'));
    }
    return $connection;
}

/**
 * SQL을 실행하고 statement를 돌려줍니다.
 * 바인드 변수(:name)는 SQL 인젝션을 막기 위해 항상 oci_bind_by_name으로 전달합니다.
 */
function db_run(string $sql, array $binds = [], bool $autoCommit = true)
{
    $statement = oci_parse(db(), $sql);
    if (!$statement) {
        $error = oci_error(db());
        throw new DbException('SQL 해석 실패: ' . ($error['message'] ?? ''));
    }

    foreach (array_keys($binds) as $name) {
        if (is_float($binds[$name])) {
            $binds[$name] = sprintf('%.15F', $binds[$name]);
        } elseif (is_bool($binds[$name])) {
            $binds[$name] = $binds[$name] ? 1 : 0;
        }
        $type = is_int($binds[$name]) ? SQLT_INT : SQLT_CHR;
        oci_bind_by_name($statement, ':' . $name, $binds[$name], -1, $type);
    }

    $mode = $autoCommit ? OCI_COMMIT_ON_SUCCESS : OCI_NO_AUTO_COMMIT;
    if (!@oci_execute($statement, $mode)) {
        $error = oci_error($statement);
        oci_free_statement($statement);
        throw new DbException('SQL 실행 실패: ' . ($error['message'] ?? ''), (int) ($error['code'] ?? 0));
    }
    return $statement;
}

/** SELECT 결과 전체를 [컬럼명(대문자) => 값] 배열 목록으로 돌려줍니다. NULL은 PHP null입니다. */
function db_fetch_all(string $sql, array $binds = []): array
{
    $statement = db_run($sql, $binds);
    $rows = [];
    while (($row = oci_fetch_array($statement, OCI_ASSOC | OCI_RETURN_NULLS)) !== false) {
        $rows[] = $row;
    }
    oci_free_statement($statement);
    return $rows;
}

function db_fetch_one(string $sql, array $binds = []): ?array
{
    return db_fetch_all($sql, $binds)[0] ?? null;
}

/** INSERT / UPDATE / DELETE를 실행하고 영향받은 행 수를 돌려줍니다. */
function db_execute(string $sql, array $binds = [], bool $autoCommit = true): int
{
    $statement = db_run($sql, $binds, $autoCommit);
    $count = oci_num_rows($statement);
    oci_free_statement($statement);
    return (int) $count;
}

function db_commit(): void
{
    if (!oci_commit(db())) {
        $error = oci_error(db());
        throw new DbException('커밋 실패: ' . ($error['message'] ?? ''));
    }
}

function db_rollback(): void
{
    oci_rollback(db());
}

/** ORA-00001 (UNIQUE 제약 조건 위반) 여부 */
function is_unique_violation(Throwable $error): bool
{
    return $error instanceof DbException && $error->getCode() === 1;
}

/** 22자리 URL-safe 랜덤 ID (기존 Node 코드의 randomBytes(16).toString("base64url")와 같은 형식) */
function random_id(): string
{
    return rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=');
}

function nullable_int($value): ?int
{
    return $value === null ? null : (int) $value;
}

function nullable_float($value): ?float
{
    return $value === null ? null : (float) $value;
}
