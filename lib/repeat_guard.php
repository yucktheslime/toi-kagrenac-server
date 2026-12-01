<?php
// A Trade of Immersion: repeat guard and spoken-line dedupe helpers (server 0.3.9-toi).
// Pure functions only (no database, no output), shared by lib/events.php, lib/turn.php and the tests.
//
// - text_norm() lowercases and keeps letters and digits, so punctuation, quotes and spacing do not hide a repeat.
// - replies_similar() says whether two NPC lines are the same or nearly the same.
// - filter_recent_events() keeps an NPC's "recent events" from echoing its own lines or its own chat history.

// Event types that carry a spoken line ("Mara (villager) told Steve: ...").
const SPOKEN_EVENT_TYPES = ['villager_spoke'];
// Default number of spoken-line events one prompt may hold (config recent_spoken_events_limit, 0-12).
const RECENT_SPOKEN_EVENTS_DEFAULT = 3;
// History lines shorter than this (normalized) are too generic to dedupe events against ("yes", "hello").
const DEDUPE_MIN_CHARS = 12;

function text_norm(?string $text): string
{
    $t = mb_strtolower((string)$text);
    $t = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $t) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $t) ?? '');
}

// True when $a and $b are the same line or nearly: equal after text_norm(), one contains the other and is at
// least 80% of its length, or (with 3+ words each) their word sets overlap by 80% or more (Jaccard).
function replies_similar(?string $a, ?string $b): bool
{
    $x = text_norm($a);
    $y = text_norm($b);
    if ($x === '' || $y === '') {
        return false;
    }
    if ($x === $y) {
        return true;
    }
    [$short, $long] = mb_strlen($x) <= mb_strlen($y) ? [$x, $y] : [$y, $x];
    if (mb_strlen($short) >= 0.8 * mb_strlen($long) && str_contains($long, $short)) {
        return true;
    }
    $wa = array_unique(explode(' ', $x));
    $wb = array_unique(explode(' ', $y));
    if (count($wa) < 3 || count($wb) < 3) {
        return false;
    }
    $inter = count(array_intersect($wa, $wb));
    $union = count(array_unique(array_merge($wa, $wb)));
    return $union > 0 && $inter / $union >= 0.8;
}

// The newest NPC line in history rows (role, text), or null.
function last_npc_reply(array $history): ?string
{
    for ($i = count($history) - 1; $i >= 0; $i--) {
        if (($history[$i]['role'] ?? '') === 'npc' && trim((string)($history[$i]['text'] ?? '')) !== '') {
            return (string)$history[$i]['text'];
        }
    }
    return null;
}

// The extra note added to the player's line (only for the model call, never saved) when a reply repeated.
function repeat_nudge(string $lastReply): string
{
    $quoted = mb_substr(clean_line_basic($lastReply), 0, 200);
    return "(Your last reply was: \"$quoted\". Do not repeat yourself: respond to what I just said, with something new.)";
}

function clean_line_basic(string $text): string
{
    return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $text) ?? '');
}

// Recent game events for one NPC's prompt, oldest first, at most $limit:
// - drops events this NPC said itself (context speaker_id equal to $npcId, or text starting "<npc name> (",
//   which is how older games word their villager_spoke lines),
// - drops events that only repeat a line already in this NPC's chat history (its replies or what was said to it),
// - drops duplicate texts, and keeps only the newest $spokenCap spoken-line events (other speakers it heard).
// $events rows: type, text, minutes_ago and optionally speaker_id (removed from the output).
function filter_recent_events(array $events, string $npcId, string $npcName, array $history, int $spokenCap, int $limit): array
{
    $hist = [];
    foreach ($history as $row) {
        $n = text_norm((string)($row['text'] ?? ''));
        if (mb_strlen($n) >= DEDUPE_MIN_CHARS) {
            $hist[] = $n;
        }
    }
    $ownName = trim($npcName);
    $kept = [];
    $seen = [];
    $spoken = 0;
    // newest first, so caps keep the newest
    for ($i = count($events) - 1; $i >= 0; $i--) {
        $e = $events[$i];
        $text = (string)($e['text'] ?? '');
        $norm = text_norm($text);
        if ($norm === '' || isset($seen[$norm])) {
            continue;
        }
        $type = (string)($e['type'] ?? '');
        $isSpoken = in_array($type, SPOKEN_EVENT_TYPES, true);
        if (isset($e['speaker_id']) && $e['speaker_id'] !== null && (string)$e['speaker_id'] === $npcId) {
            continue;
        }
        if ($isSpoken && $ownName !== '' && preg_match('/^' . preg_quote($ownName, '/') . '\s*\(/iu', $text)) {
            continue;
        }
        $dup = false;
        foreach ($hist as $h) {
            if (str_contains($norm, $h)) {
                $dup = true;
                break;
            }
        }
        if ($dup) {
            continue;
        }
        if ($isSpoken) {
            if ($spoken >= max(0, $spokenCap)) {
                continue;
            }
            $spoken++;
        }
        $seen[$norm] = true;
        unset($e['speaker_id']);
        $kept[] = $e;
        if (count($kept) >= max(0, $limit)) {
            break;
        }
    }
    return array_reverse($kept);
}
