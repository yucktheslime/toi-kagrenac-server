<?php
// Server-authoritative selection and review/confirm of bounded dashboard mutations.
// No provider request is made here. All selected records are fixed at review time.
require_once __DIR__ . '/npc_voices.php';
require_once __DIR__ . '/config_writer.php';
const DASHBOARD_BULK_LIMIT = 250;
const DASHBOARD_PAGE_SIZE = 40;
const DASHBOARD_BULK_KINDS = ['assignments', 'profiles', 'samples'];

function dashboard_bulk_filters(array $input): array
{
    $kind = is_string($input['kind'] ?? null) && in_array($input['kind'], DASHBOARD_BULK_KINDS, true) ? $input['kind'] : 'assignments';
    $search = is_string($input['q'] ?? null) ? trim(mb_substr($input['q'], 0, 100)) : '';
    $gender = is_string($input['gender'] ?? null) && in_array($input['gender'], ['female','male','neutral','unknown'], true) ? $input['gender'] : '';
    $source = is_string($input['source'] ?? null) && in_array($input['source'], ['auto','operator','game'], true) ? $input['source'] : '';
    return ['kind' => $kind, 'q' => $search, 'gender' => $kind === 'assignments' ? $gender : '', 'source' => $kind === 'assignments' ? $source : ''];
}

function dashboard_bulk_id(string $kind, mixed $id): bool
{
    if (!is_string($id)) return false;
    return match ($kind) {
        'assignments' => preg_match('/^[A-Za-z0-9_.:-]{1,64}$/D', $id) === 1,
        'profiles' => preg_match('/^[1-9][0-9]{0,17}$/D', $id) === 1,
        'samples' => preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/D', $id) === 1,
        default => false,
    };
}

// Fixed SQL for each resource; no identifiers or SQL fragments come from requests.
function dashboard_bulk_query(array $filters, ?array $ids = null): array
{
    $kind = $filters['kind'];
    if (!in_array($kind,DASHBOARD_BULK_KINDS,true)) throw new InvalidArgumentException('Unknown resource.');
    if ($kind === 'assignments') {
        $sql = "SELECT v.npc_id AS id, COALESCE(NULLIF(v.npc_name,''),b.name,'') AS label, v.kind, v.gender,
                   v.voice, v.language, v.pitch::text, v.source, v.updated_at::text AS stamp,s.name AS sample_name
                 FROM ex_npc_voices v LEFT JOIN ex_npc_bios b ON b.npc_id=v.npc_id LEFT JOIN ex_voice_samples s ON s.name=v.voice";
        $fields = "concat_ws(' ',v.npc_id,v.npc_name,b.name,v.voice)";
        $key = 'v.npc_id';
    } elseif ($kind === 'profiles') {
        $sql = "SELECT p.id::text AS id,p.name AS label,p.is_default,p.tts_voice,
                   (SELECT count(*) FROM ex_npc_profiles a WHERE a.profile_id=p.id) AS assigned,
                   (SELECT md5(coalesce(string_agg(a.npc_id,',' ORDER BY a.npc_id),'')) FROM ex_npc_profiles a WHERE a.profile_id=p.id) AS assignment_stamp,
                   p.updated_at::text AS stamp FROM ex_profiles p";
        $fields = 'concat_ws(\' \',p.name,p.id::text,p.tts_voice)';
        $key = 'p.id::text';
    } else {
        $sql = "SELECT s.name AS id,s.name AS label,s.filename,s.bytes,s.sha256,s.forwarded,s.uploaded_at::text AS stamp,
                   (SELECT count(*) FROM ex_npc_voices v WHERE regexp_replace(lower(v.voice),'[.]wav$','')=lower(s.name)) AS voice_refs,
                   (SELECT count(*) FROM ex_profiles p WHERE regexp_replace(lower(regexp_replace(replace(p.tts_voice,chr(92),'/'), '^.*/','')),'[.]wav$','')=lower(s.name)) AS profile_refs FROM ex_voice_samples s";
        $fields = "concat_ws(' ',s.name,s.filename)";
        $key = 's.name';
    }
    $conditions = [];
    $params = [];
    if ($ids === null) {
        if ($filters['q'] !== '') {
            $params[] = $filters['q'];
            $conditions[] = 'strpos(lower(' . $fields . '),lower($' . count($params) . ')) > 0';
        }
        if ($kind === 'assignments' && $filters['gender'] !== '') {
            $params[] = $filters['gender'] === 'unknown' ? '' : $filters['gender'];
            $conditions[] = 'v.gender=$' . count($params);
        }
        if ($kind === 'assignments' && $filters['source'] !== '') {
            $params[] = $filters['source'];
            $conditions[] = 'v.source=$' . count($params);
        }
    } else {
        if ($ids === [] || count($ids) > DASHBOARD_BULK_LIMIT) {
            throw new InvalidArgumentException('Choose a non-empty, bounded selection.');
        }
        $slots = [];
        foreach ($ids as $id) {
            if (!dashboard_bulk_id($kind, $id)) throw new InvalidArgumentException('Invalid selection.');
            $params[] = $id;
            $slots[] = '$' . count($params);
        }
        if (count(array_unique($ids)) !== count($ids)) throw new InvalidArgumentException('Duplicate selection.');
        $conditions[] = $key . ' IN (' . implode(',', $slots) . ')';
    }
    return [$sql . ($conditions ? ' WHERE ' . implode(' AND ', $conditions) : ''), $params];
}

function dashboard_bulk_db_query(\PgSql\Connection $db, string $sql, array $args = []): \PgSql\Result
{
    // Never return/log SQL error details: a name or profile could contain private information.
    $r = @pg_query_params($db, $sql, $args);
    if ($r === false) throw new RuntimeException('Database operation failed. No changes were confirmed.');
    return $r;
}

function dashboard_bulk_page(\PgSql\Connection $db, array $filters, int $page): array
{
    [$sql, $params] = dashboard_bulk_query($filters);
    $cnt = dashboard_bulk_db_query($db, 'SELECT count(*) FROM (' . $sql . ') q', $params);
    $total = (int)pg_fetch_result($cnt, 0, 0);
    $pages = max(1, (int)ceil($total / DASHBOARD_PAGE_SIZE));
    $page = max(1, min($pages, $page));
    $params[] = DASHBOARD_PAGE_SIZE;
    $limit = '$' . count($params);
    $params[] = ($page - 1) * DASHBOARD_PAGE_SIZE;
    $rows = dashboard_bulk_db_query($db, 'SELECT * FROM (' . $sql . ') q ORDER BY lower(label),id LIMIT ' . $limit . ' OFFSET $' . count($params), $params);
    return [pg_fetch_all($rows) ?: [], $page, $pages, $total];
}

function dashboard_bulk_select(\PgSql\Connection $db, array $filters, mixed $mode, mixed $ids): array
{
    if ($mode === 'all') {
        [$sql, $params] = dashboard_bulk_query($filters);
        $params[] = DASHBOARD_BULK_LIMIT + 1;
        $result = dashboard_bulk_db_query($db, 'SELECT * FROM (' . $sql . ') q ORDER BY id LIMIT $' . count($params), $params);
    } elseif ($mode === 'manual' && is_array($ids)) {
        $ids = array_values($ids);
        [$sql, $params] = dashboard_bulk_query($filters, $ids);
        $result = dashboard_bulk_db_query($db, 'SELECT * FROM (' . $sql . ') q ORDER BY id', $params);
        if (pg_num_rows($result) !== count($ids)) throw new InvalidArgumentException('A selected row no longer exists. Refresh and select again.');
    } else {
        throw new InvalidArgumentException('Choose some rows first.');
    }
    $rows = pg_fetch_all($result) ?: [];
    if (!$rows || count($rows) > DASHBOARD_BULK_LIMIT) {
        throw new InvalidArgumentException('Select 1–' . DASHBOARD_BULK_LIMIT . ' records. Narrow your filter if needed.');
    }
    return $rows;
}

function dashboard_bulk_action(string $kind, mixed $action, mixed $voice = ''): array
{
    if ($kind === 'assignments' && $action === 'reset') return ['action' => 'reset', 'voice' => ''];
    if ($kind === 'assignments' && $action === 'assign') {
        $checked = npc_voice_validate($voice);
        if (is_array($checked) && $checked[0] !== null) return ['action' => 'assign', 'voice' => $checked[0]];
    }
    if ($kind === 'profiles' && $action === 'delete') return ['action' => 'delete', 'voice' => ''];
    if ($kind === 'samples' && $action === 'archive') return ['action' => 'archive', 'voice' => ''];
    throw new InvalidArgumentException('Choose a valid action and, for assignment, a voice name.');
}

function dashboard_bulk_fingerprint(array $rows): string
{
    usort($rows, fn($a,$b) => strcmp($a['id'],$b['id']));
    return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
}

// Signature uses the private session review key, not the exposed CSRF token or API key.
function dashboard_bulk_plan(string $kind, array $action, array $rows, string $csrf, ?int $now = null): string
{
    $data = ['kind' => $kind, 'act' => $action['action'], 'voice' => $action['voice'],
        'ids' => array_column($rows, 'id'), 'hash' => dashboard_bulk_fingerprint($rows), 'until' => ($now ?? time()) + 300];
    $payload = base64_encode(json_encode($data, JSON_THROW_ON_ERROR));
    return $payload . '.' . hash_hmac('sha256', $payload, $csrf);
}

function dashboard_bulk_open_plan(mixed $token, string $csrf, ?int $now = null): array
{
    if (!is_string($token) || strlen($token) > 40000 || substr_count($token,'.') !== 1) throw new InvalidArgumentException('Invalid review. Select records again.');
    [$payload,$mac] = explode('.', $token, 2);
    if (!hash_equals(hash_hmac('sha256', $payload, $csrf), $mac)) throw new InvalidArgumentException('Invalid review. Select records again.');
    $raw = base64_decode($payload, true);
    try { $data = $raw === false ? null : json_decode($raw, true, 16, JSON_THROW_ON_ERROR); }
    catch (JsonException) { $data = null; }
    if (!is_array($data) || !in_array($data['kind'] ?? null, DASHBOARD_BULK_KINDS, true)
        || !is_int($data['until'] ?? null) || $data['until'] < ($now ?? time())
        || $data['until'] > ($now ?? time()) + 300 || !is_array($data['ids'] ?? null)
        || !is_string($data['hash'] ?? null) || !preg_match('/^[0-9a-f]{64}$/D',$data['hash'])) {
        throw new InvalidArgumentException('Review expired or invalid. Select records again.');
    }
    dashboard_bulk_query(dashboard_bulk_filters(['kind'=>$data['kind']]), $data['ids']);
    dashboard_bulk_action($data['kind'], $data['act'] ?? '', $data['voice'] ?? '');
    return $data;
}

function dashboard_bulk_voice_key(string $name): string
{
    $name = basename(str_replace('\\','/', trim($name)));
    return strtolower(preg_replace('/\.wav$/i','',$name) ?? $name);
}

function dashboard_bulk_config_voices(array $config): array
{
    $names = [];
    if (is_string($config['tts']['voice'] ?? null)) $names[] = $config['tts']['voice'];
    foreach ((is_array($config['voice_hints'] ?? null) ? $config['voice_hints'] : []) as $pool) {
        if (is_array($pool)) foreach ($pool as $voice) if (is_string($voice)) $names[] = $voice;
    }
    return array_values(array_unique(array_map('dashboard_bulk_voice_key', $names)));
}

function dashboard_bulk_sample_protected(array $row, array $config): bool
{
    return (int)$row['voice_refs'] > 0 || (int)$row['profile_refs'] > 0 ||
        in_array(dashboard_bulk_voice_key($row['id']), dashboard_bulk_config_voices($config), true);
}

// Move local WAVs to a private recovery folder, not a provider delete endpoint. The library lock
// also guards upload/resend. Only invoked after rechecking database references under table locks.
function dashboard_bulk_archive_prepare(array $rows, array $config): array
{
    $dir = npc_voice_samples_dir();
    if (!is_dir($dir) || is_link($dir)) throw new RuntimeException('Local voice folder is unavailable.');
    foreach ($rows as $row) {
        if (dashboard_bulk_sample_protected($row,$config)) throw new InvalidArgumentException('A selected sample is used by NPCs, profiles or voice pools. Nothing removed.');
        $path = $dir . '/' . $row['id'] . '.wav';
        if (!is_file($path) || is_link($path) || @hash_file('sha256',$path) !== $row['sha256']) {
            throw new InvalidArgumentException('A selected local sample is missing or changed. Nothing removed.');
        }
    }
    $recovery = $dir . '/.removed';
    if (is_link($recovery) || (!is_dir($recovery) && !@mkdir($recovery,0700))) throw new RuntimeException('Could not create the private recovery folder.');
    $batch = $recovery . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(6));
    if (!@mkdir($batch,0700)) throw new RuntimeException('Could not create the private recovery batch.');
    if (@file_put_contents($batch . '/manifest.json', json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)) === false) throw new RuntimeException('Could not create the recovery manifest.');
    @chmod($batch . '/manifest.json',0600);
    $moves = [];
    try {
        foreach ($rows as $row) {
            $from = $dir . '/' . $row['id'] . '.wav';
            $to = $batch . '/' . $row['id'] . '.wav';
            if (!@rename($from,$to)) throw new RuntimeException('Could not move every sample to recovery.');
            $moves[] = [$from,$to];
        }
    } catch (Throwable $e) {
        dashboard_bulk_archive_restore($moves);
        throw $e;
    }
    return $moves;
}
function dashboard_bulk_archive_restore(array $moves): void
{
    foreach (array_reverse($moves) as [$from,$to]) {
        // A failure never overwrites a new file or discards the only copy.
        if (!file_exists($from) && !is_link($from)) @rename($to,$from);
    }
}

function dashboard_bulk_apply(\PgSql\Connection $db, array $plan, array $config): int
{
    $kind = $plan['kind'];
    $action = $plan['act'];
    $lock = null;
    $configLock = null;
    $moves = [];
    try {
        if ($kind === 'samples') {
            $path = config_file_path();
            $lockPath = $path . '.lock';
            if (is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath))) throw new RuntimeException('Configuration lock is unavailable.');
            $configLock = @fopen($lockPath,'c');
            if ($configLock === false || !flock($configLock,LOCK_SH | LOCK_NB)) throw new RuntimeException('Configuration is busy. Review again.');
            $freshConfig = config_read_fresh($path);
            if (!hash_equals($config['token'],$freshConfig['token'])) throw new InvalidArgumentException('Server authentication changed. Review again.');
            $config = $freshConfig;
            $lock = npc_voice_library_lock();
            if ($lock === false) throw new RuntimeException('Voice library is busy. Review again.');
        }
        dashboard_bulk_db_query($db,'BEGIN');
        dashboard_bulk_db_query($db,"SET LOCAL lock_timeout='5s'");
        // Serialize reference updates for these short confirmed operations, also blocking inserts
        // that would race a profile or sample deletion. Ordinary listing requires no such lock.
        if ($kind === 'profiles') dashboard_bulk_db_query($db,'LOCK TABLE ex_profiles,ex_npc_profiles IN SHARE ROW EXCLUSIVE MODE');
        elseif ($kind === 'samples') dashboard_bulk_db_query($db,'LOCK TABLE ex_profiles,ex_npc_voices,ex_voice_samples IN SHARE ROW EXCLUSIVE MODE');
        else dashboard_bulk_db_query($db,'LOCK TABLE ex_npc_voices IN SHARE ROW EXCLUSIVE MODE');
        $rows = dashboard_bulk_select($db,dashboard_bulk_filters(['kind'=>$kind]),'manual',$plan['ids']);
        if (!hash_equals($plan['hash'], dashboard_bulk_fingerprint($rows))) {
            throw new InvalidArgumentException('Selected records changed since review. Nothing changed; review again.');
        }
        if ($kind === 'samples') $moves = dashboard_bulk_archive_prepare($rows,$config);
        foreach ($rows as $row) {
            if ($kind === 'profiles') $r = dashboard_bulk_db_query($db,'DELETE FROM ex_profiles WHERE id=$1::bigint',[$row['id']]);
            elseif ($kind === 'samples') $r = dashboard_bulk_db_query($db,'DELETE FROM ex_voice_samples WHERE name=$1',[$row['id']]);
            elseif ($action === 'reset') $r = dashboard_bulk_db_query($db,"UPDATE ex_npc_voices SET voice=NULL,language=NULL,pitch=NULL,source='auto',updated_at=now() WHERE npc_id=$1",[$row['id']]);
            else $r = dashboard_bulk_db_query($db,"UPDATE ex_npc_voices SET voice=$2,source='operator',updated_at=now() WHERE npc_id=$1",[$row['id'],$plan['voice']]);
            if (pg_affected_rows($r) !== 1) throw new RuntimeException('Selection changed. No operation was confirmed.');
        }
        dashboard_bulk_db_query($db,'COMMIT');
        return count($rows);
    } catch (Throwable $e) {
        @pg_query($db,'ROLLBACK');
        if ($moves) dashboard_bulk_archive_restore($moves);
        throw $e;
    } finally {
        if (is_resource($lock)) { flock($lock,LOCK_UN); fclose($lock); }
        if (is_resource($configLock)) { flock($configLock,LOCK_UN); fclose($configLock); }
    }
}
