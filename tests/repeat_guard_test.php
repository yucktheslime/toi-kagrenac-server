<?php
// Tests for lib/repeat_guard.php (no database, no network): php kagrenac-server/tests/repeat_guard_test.php
declare(strict_types=1);
require_once __DIR__ . '/../lib/repeat_guard.php';

$failures = 0;
function check(bool $ok, string $what): void
{
    global $failures;
    echo ($ok ? 'ok   ' : 'FAIL ') . $what . "\n";
    if (!$ok) {
        $failures++;
    }
}

// replies_similar
check(replies_similar('Welcome to our village, traveller!', 'welcome to our village traveller'), 'same line, other case and punctuation');
check(replies_similar('"Welcome to our village, traveller!"', 'Welcome to our village, traveller! '), 'quotes and spaces');
check(replies_similar('Ah, Steve! The harvest was good this year, thank the gods.', 'Ah Steve, the harvest was good this year, thank the gods!'), 'near repeat');
check(!replies_similar('The harvest was good this year.', 'I have not seen any wolves near the mill.'), 'different lines');
check(!replies_similar('Yes.', 'No.'), 'short different lines');
check(!replies_similar('', ''), 'empty lines are never a repeat');
check(!replies_similar('Hello there, friend.', 'Hello there, friend. Did you bring the wheat you promised me last week?'), 'a longer new line that starts the same');

// last_npc_reply
check(last_npc_reply([['role' => 'player', 'text' => 'hi'], ['role' => 'npc', 'text' => 'Hello!'], ['role' => 'player', 'text' => 'how are you']]) === 'Hello!', 'last npc reply');
check(last_npc_reply([['role' => 'player', 'text' => 'hi']]) === null, 'no npc reply');
check(str_contains(repeat_nudge("Hello!\nAgain"), 'Do not repeat yourself'), 'nudge text');

// filter_recent_events
$npc = 'v-1111';
$history = [
    ['role' => 'player', 'text' => 'Do you know where the blacksmith lives?'],
    ['role' => 'npc', 'text' => 'Welcome to our village, traveller! The fields are golden today.'],
];
$events = [
    ['type' => 'villager_spoke', 'text' => 'Mara (villager) told Steve: Welcome to our village, traveller! The fields are golden today.', 'minutes_ago' => 3, 'speaker_id' => $npc],
    ['type' => 'villager_spoke', 'text' => 'Mara (villager) told Steve: Welcome to our village, traveller! The fields are golden today.', 'minutes_ago' => 2, 'speaker_id' => null],
    ['type' => 'villager_spoke', 'text' => 'Mara (villager) told Alex: Another line from me, said to someone else.', 'minutes_ago' => 2, 'speaker_id' => null],
    ['type' => 'villager_spoke', 'text' => 'Bram (villager) told Steve: Ask Mara about the blacksmith, she knows everyone.', 'minutes_ago' => 1, 'speaker_id' => 'v-2222'],
    ['type' => 'villager_spoke', 'text' => 'Bram (villager) told Steve: Ask Mara about the blacksmith, she knows everyone.', 'minutes_ago' => 1, 'speaker_id' => 'v-2222'],
    ['type' => 'entity_died', 'text' => 'A zombie died at 10, 64, 10', 'minutes_ago' => 1],
];
$out = filter_recent_events($events, $npc, 'Mara', $history, 3, 6);
$texts = array_column($out, 'text');
check(count($out) === 2, 'own lines (by speaker_id and by name) and duplicates dropped: ' . count($out) . ' left');
check($texts === ['Bram (villager) told Steve: Ask Mara about the blacksmith, she knows everyone.', 'A zombie died at 10, 64, 10'], 'other speakers and world events kept, oldest first');
check(!array_key_exists('speaker_id', $out[0]), 'speaker_id not passed to the prompt');

// a line already in history is dropped even when another NPC "said" it
$out = filter_recent_events([['type' => 'world_note', 'text' => 'Steve asked: Do you know where the blacksmith lives?', 'minutes_ago' => 1]],
    $npc, 'Mara', $history, 3, 6);
check($out === [], 'event repeating a history line dropped');

// spoken cap keeps the newest other speakers' lines; total limit holds
$many = [];
for ($i = 0; $i < 8; $i++) {
    $many[] = ['type' => 'villager_spoke', 'text' => "Bram (villager) told Steve: line number $i about the weather and crops", 'minutes_ago' => 8 - $i, 'speaker_id' => 'v-2222'];
}
$out = filter_recent_events($many, $npc, 'Mara', [], 3, 6);
check(count($out) === 3 && str_contains($out[2]['text'], 'line number 7') && str_contains($out[0]['text'], 'line number 5'), 'spoken cap keeps the newest 3');
$out = filter_recent_events($many, $npc, 'Mara', [], 12, 4);
check(count($out) === 4, 'total limit');
$out = filter_recent_events($many, $npc, 'Mara', [], 0, 6);
check($out === [], 'spoken cap 0 keeps none');

echo $failures === 0 ? "All repeat guard tests passed.\n" : "$failures repeat guard test(s) failed.\n";
exit($failures === 0 ? 0 : 1);
