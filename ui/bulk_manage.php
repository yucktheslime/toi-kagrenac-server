<?php
require __DIR__ . '/common.php';
require_once __DIR__ . '/../lib/dashboard_bulk.php';

$filters = dashboard_bulk_filters($_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : $_GET);
$kind = $filters['kind'];
$labels = ['assignments' => 'NPC voice assignments','profiles'=>'Character profiles','samples'=>'Uploaded voice library'];
$active = match($kind) {'assignments'=>'manage_voices','profiles'=>'manage_profiles','samples'=>'voice_library'};
$title = $labels[$kind];
$page = is_string($_GET['page'] ?? null) && ctype_digit($_GET['page']) ? max(1,min(1000000,(int)$_GET['page'])) : 1;
$config = ui_config();
$db = $config !== null ? ui_database($config) : null;
$message = '';
$review = null;
$rows = [];
$total = 0;
$pages = 1;
if ($db !== null && ($problem = schema_problem($db)) !== null) { $message = $problem[1]; $db = null; }
if ($db === null && $message === '') $message = 'Kagrenac database or configuration is unavailable.';
if ($db !== null) {
    try {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!check_csrf()) {
                http_response_code(403);
                throw new InvalidArgumentException('This form expired. Reload and try again.');
            }
            $op = $_POST['operation'] ?? '';
            if ($op === 'review') {
                $action = dashboard_bulk_action($kind,$_POST['bulk_action'] ?? '',$_POST['voice'] ?? '');
                $selected = dashboard_bulk_select($db,$filters,$_POST['selection_mode'] ?? '',$_POST['ids'] ?? []);
                if ($kind === 'samples') {
                    foreach ($selected as $row) if (dashboard_bulk_sample_protected($row,$config)) {
                        throw new InvalidArgumentException('A selected sample is used by NPCs, profiles or configured voice pools. Remove those references first.');
                    }
                }
                $review = ['rows'=>$selected,'action'=>$action,'plan'=>dashboard_bulk_plan($kind,$action,$selected,$_SESSION['bulk_review_key'])];
            } elseif ($op === 'apply') {
                $given = $_POST['admin_token'] ?? '';
                if (!is_string($given) || !hash_equals((string)$config['token'],$given)) {
                    http_response_code(403);
                    throw new InvalidArgumentException('The server token was missing or wrong. Nothing was changed.');
                }
                if (($_POST['confirm_review'] ?? '') !== 'yes') throw new InvalidArgumentException('Review and explicitly confirm the action first.');
                $plan = dashboard_bulk_open_plan($_POST['plan'] ?? '',$_SESSION['bulk_review_key']);
                if ($plan['kind'] !== $kind) throw new InvalidArgumentException('Wrong review. Nothing changed.');
                $affected = dashboard_bulk_apply($db,$plan,$config);
                // Rotate the private review key: a successful confirmation is not replayable.
                $_SESSION['bulk_review_key'] = bin2hex(random_bytes(32));
                header('Location: bulk_manage.php?' . http_build_query($filters + ['done'=>$affected,'effect'=>$plan['act']]),true,303);
                exit;
            } else throw new InvalidArgumentException('Unsupported operation.');
        }
        [$rows,$page,$pages,$total] = dashboard_bulk_page($db,$filters,$page);
    } catch (InvalidArgumentException $e) {
        if (http_response_code() === 200) http_response_code(400);
        $message = $e->getMessage();
        // Re-list after validation failures. SQL errors stay generic.
        try { [$rows,$page,$pages,$total] = dashboard_bulk_page($db,$filters,$page); }
        catch (Throwable) { $rows=[]; }
    } catch (Throwable) {
        http_response_code(500);
        $message = 'The operation could not be confirmed. Reopen the page and inspect the selection; local recovery copies are retained if needed.';
    }
}
function bulk_filter_fields(array $filters): void
{
    foreach ($filters as $key=>$value) echo '<input type="hidden" name="' . e($key) . '" value="' . e($value) . '">';
}
function bulk_portrait(string $id,string $name): void
{
    $initials = mb_strtoupper(mb_substr(trim($name),0,1));
    echo '<span class="mca-portrait" aria-hidden="true"><span>' . e($initials ?: '?') . '</span>';
    // A real cached avatar is optional and served only under the authenticated/local dashboard.
    if (preg_match('/^v-[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D',$id) && is_file(__DIR__ . '/npc_portrait.php')) {
        echo '<img data-npc-portrait alt="" title="Built-in MCA appearance preview (client resource packs may differ)" loading="lazy" src="' . e('npc_portrait.php?npc_id=' . rawurlencode($id)) . '">';
    }
    echo '</span>';
}
require __DIR__ . '/tmpl/header.php';
?>
<section class="mca-parchment">
    <?php if ($kind === 'assignments'): ?>
        <strong>One voice for each NPC</strong>
        <p>TOI asks Kagrenac first, with MCA fallback if the voice is unavailable. Reset an assignment to automatic without deleting the NPC, memories or audio sample.</p>
        <a href="npc_voices.php">Edit individual voices or upload samples</a> · <a href="voice.php">Voice providers &amp; pools</a>
        <details><summary>Minecraft setup &amp; routing</summary><p>Start the configured speech provider, enable TTS on the Voice settings page, and use matching TOI server/client builds. In TOI configuration, enable <code>voiceEnabled</code>, <code>voiceVillagers</code>, <code>mcaLinesUseToiVoice</code> on the server and <code>voicePlay</code> on the client. TOI claims each matching MCA line; on failure the native MCA speech path may speak it instead. A live client still needs to verify the complete handoff.</p>
        <p>* This table shows stored per-NPC choices, not a live service response. Manual NPC voices override character profiles; an assigned/default profile voice overrides the automatic choice. An explicit pitch override wins; otherwise automatic pitch is stable per NPC when no character-profile voice applies.</p></details>
    <?php elseif ($kind === 'profiles'): ?>
        <strong>Character profiles are separate from villagers.</strong>
        <p>Deleting one removes its profile assignments; the affected villagers inherit the default profile or configuration. Their game identity and memories stay intact.</p>
        <a href="profiles.php">Open profile editor / create profile</a>
    <?php else: ?>
        <strong>Local voice sample library</strong>
        <p>Removing samples moves the WAVs to a private recovery folder and removes their local catalogue entries. Assigned or configured samples are protected. Existing PocketTTS copies stay unchanged; this does not delete voices from the provider.</p>
        <a href="npc_voices.php#sample-uploads">Upload or resend samples</a>
    <?php endif; ?>
</section>
<?php if ($message !== ''): ?><p class="notice" role="alert"><?= e($message) ?></p><?php endif; ?>
<?php if ($message === '' && is_string($_GET['done'] ?? null) && ctype_digit($_GET['done']) && (int)$_GET['done'] <= DASHBOARD_BULK_LIMIT): ?>
<p class="notice" role="status"><?= e($_GET['done']) ?> record(s) changed. <?php if ($kind === 'samples'): ?>Local recovery copies retained; provider unchanged.<?php endif; ?></p>
<?php endif; ?>
<?php if ($review !== null): ?>
<section class="chim-panel mca-review" aria-labelledby="review-title">
    <h2 id="review-title">Review <?= count($review['rows']) ?> selected record(s)</h2>
    <p>
    <?php if ($review['action']['action'] === 'assign'): ?>Set each selected NPC's voice to <strong><?= e($review['action']['voice']) ?></strong> (manual). Existing pitch and language overrides are kept.
    <?php elseif ($kind === 'assignments'): ?>Reset voice, pitch and language overrides to automatic on the selected records. This does not delete audio or NPC data.
    <?php elseif ($kind === 'profiles'): ?>Permanently delete these profiles and remove their NPC assignments. NPCs will use the remaining default profile or server configuration.
    <?php else: ?>Move the selected local WAVs to private recovery and remove their catalogue records. PocketTTS copies are untouched.
    <?php endif; ?>
    </p>
    <ul class="mca-reviewed-list">
        <?php foreach ($review['rows'] as $row): ?>
        <li><strong><?= e($row['label'] ?: $row['id']) ?></strong> <small><?= e($row['id']) ?><?= $kind === 'profiles' ? ' · ' . e($row['assigned']) . ' assignments' . ($row['is_default']==='t'?' · DEFAULT':'') : '' ?></small></li>
        <?php endforeach; ?>
    </ul>
    <form method="post" action="bulk_manage.php" class="mca-review-form">
        <?php bulk_filter_fields($filters); ?>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="operation" value="apply">
        <input type="hidden" name="plan" value="<?= e($review['plan']) ?>">
        <label for="bulk-admin-token">Server token</label>
        <input type="password" id="bulk-admin-token" name="admin_token" autocomplete="off" required>
        <label class="inline-check"><input type="checkbox" name="confirm_review" value="yes" required> I confirm the exact action for these displayed records.</label>
        <button class="btn-danger" type="submit">Confirm <?= e($review['action']['action']) ?></button>
        <a class="mca-cancel" href="bulk_manage.php?<?= e(http_build_query($filters)) ?>">Cancel review</a>
        <p class="help">This review expires in five minutes. New matching records are excluded; changed records cause the entire operation to stop.</p>
    </form>
</section>
<?php endif; ?>
<?php if ($db !== null): ?>
<section class="chim-panel mca-table-panel">
    <form method="get" class="mca-filter" action="bulk_manage.php">
        <input type="hidden" name="kind" value="<?= e($kind) ?>">
        <div><label for="bulk-q">Search</label><input type="search" id="bulk-q" name="q" maxlength="100" value="<?= e($filters['q']) ?>" placeholder="<?= $kind==='assignments'?'Name, NPC ID or voice':($kind==='profiles'?'Profile name, ID or voice':'Voice name or file') ?>"></div>
        <?php if ($kind === 'assignments'): ?>
        <div><label for="bulk-gender">Gender</label><select name="gender" id="bulk-gender">
            <?php foreach ([''=>'All','female'=>'Female','male'=>'Male','neutral'=>'Neutral','unknown'=>'Unknown'] as $value=>$label): ?><option value="<?= e($value) ?>"<?= $filters['gender']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
        <div><label for="bulk-source">Voice source</label><select name="source" id="bulk-source">
            <?php foreach ([''=>'All','auto'=>'Automatic','operator'=>'Dashboard','game'=>'In game'] as $value=>$label): ?><option value="<?= e($value) ?>"<?= $filters['source']===$value?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?>
        </select></div>
        <?php endif; ?>
        <button type="submit">Search</button><a href="bulk_manage.php?kind=<?= e($kind) ?>">Clear filters</a>
    </form>
    <?php if (!$rows): ?><p>No matching records.</p><?php else: ?>
    <form method="post" action="bulk_manage.php" id="bulk-form" data-matches="<?= $total ?>">
        <?php bulk_filter_fields($filters); ?>
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="operation" value="review">
        <div class="mca-selection-bar">
            <span id="selection-count" role="status" aria-live="polite"><?= $total ?> matching</span>
            <button type="button" id="select-page">Select page</button>
            <button type="button" id="clear-selection">Clear</button>
            <label class="inline-check"><input type="radio" name="selection_mode" value="manual" checked> Checked rows</label>
            <label class="inline-check"><input type="radio" name="selection_mode" value="all"<?= $total > DASHBOARD_BULK_LIMIT?' disabled':'' ?>> All <?= $total ?> matching</label>
        </div>
        <?php if ($total > DASHBOARD_BULK_LIMIT): ?><p class="help">All matching is limited to <?= DASHBOARD_BULK_LIMIT ?> records per operation. Narrow the filter or select a page.</p><?php endif; ?>
        <div class="mca-bulk-actions">
            <label for="bulk-action">Action</label>
            <select id="bulk-action" name="bulk_action">
                <?php if ($kind==='assignments'): ?><option value="reset">Reset selected voices to automatic</option><option value="assign">Assign a named voice to selected NPCs</option>
                <?php elseif ($kind==='profiles'): ?><option value="delete">Delete selected profiles</option>
                <?php else: ?><option value="archive">Remove selected samples from local library (recoverable)</option><?php endif; ?>
            </select>
            <?php if ($kind==='assignments'): ?><label for="bulk-voice">Voice name (for assignment only)</label><input id="bulk-voice" name="voice" maxlength="64" placeholder="Provider speaker name" autocomplete="off"><?php endif; ?>
            <button type="submit">Review selected records</button>
        </div>
        <div class="table-wrap"><table class="mca-record-table">
            <thead><tr>
                <th scope="col"><input type="checkbox" id="select-header" aria-label="Select all rows on this page"></th>
                <?php if ($kind === 'assignments'): ?><th scope="col">NPC</th><th scope="col">Gender</th><th scope="col">Stored voice</th><th scope="col">Pitch setting</th><th scope="col">Stored source</th><th scope="col">Details</th>
                <?php elseif ($kind === 'profiles'): ?><th scope="col">Profile</th><th scope="col">Voice</th><th scope="col">Assigned NPCs</th><th scope="col">Details</th>
                <?php else: ?><th scope="col">Voice</th><th scope="col">Size</th><th scope="col">In use</th><th scope="col">Provider</th><th scope="col">Preview</th><?php endif; ?>
            </tr></thead><tbody>
            <?php foreach ($rows as $row): ?><tr>
                <td><input type="checkbox" name="ids[]" value="<?= e($row['id']) ?>" aria-label="Select <?= e($row['label'] ?: $row['id']) ?>" class="bulk-row"></td>
                <?php if ($kind === 'assignments'): ?>
                <td><span class="mca-npc-label"><?php bulk_portrait($row['id'],$row['label']); ?><span><strong><?= e($row['label'] ?: '(unnamed)') ?></strong><small><?= e($row['kind']) ?> · <?= e($row['id']) ?></small></span></span></td>
                <td><?= e($row['gender'] ?: 'Unknown') ?></td><td><?= e($row['voice'] ?? 'Automatic') ?></td><td><?= e($row['pitch'] !== null ? $row['pitch'].'×' : ($row['source']==='auto' ? number_format(npc_voice_auto_pitch($row['id']),2).'× auto*' : 'Default')) ?></td><td><?= e(['auto'=>'Automatic','operator'=>'Dashboard','game'=>'In game'][$row['source']] ?? $row['source']) ?></td>
                <td><a href="npc_voices.php?npc=<?= e(rawurlencode($row['id'])) ?>#npc-<?= e(rawurlencode($row['id'])) ?>">Edit</a><?php if ($row['sample_name'] !== null): ?> · <a href="voice_sample.php?name=<?= e(rawurlencode($row['sample_name'])) ?>" target="_blank" rel="noopener">Play sample</a><?php endif; ?></td>
                <?php elseif ($kind === 'profiles'): ?>
                <td><strong><?= e($row['label']) ?></strong><?= $row['is_default']==='t'?' · DEFAULT':'' ?></td><td><?= e($row['tts_voice'] ?? 'Inherit') ?></td><td><?= e($row['assigned']) ?></td><td><a href="profiles.php?profile=<?= e(rawurlencode($row['id'])) ?>">Edit</a></td>
                <?php else: ?>
                <td><strong><?= e($row['label']) ?></strong><small><?= e($row['filename']) ?></small></td><td><?= e(round((int)$row['bytes']/1024)) ?> KB</td><td><?= dashboard_bulk_sample_protected($row,$config)?'Protected':'Unused locally' ?> (<?= e((int)$row['voice_refs']+(int)$row['profile_refs']) ?> records)</td><td><?= $row['forwarded']==='t'?'Forwarded':'Not confirmed' ?></td><td><a href="voice_sample.php?name=<?= e(rawurlencode($row['id'])) ?>" target="_blank" rel="noopener">Play local WAV</a></td>
                <?php endif; ?>
            </tr><?php endforeach; ?>
            </tbody>
        </table></div>
    </form>
    <nav class="mca-paging" aria-label="Page navigation">Showing <?= ($page-1)*DASHBOARD_PAGE_SIZE+1 ?>–<?= min($page*DASHBOARD_PAGE_SIZE,$total) ?> of <?= $total ?> · Page <?= $page ?> / <?= $pages ?>
        <?php if($page>1): ?><a href="bulk_manage.php?<?= e(http_build_query($filters+['page'=>$page-1])) ?>">Previous</a><?php endif; ?>
        <?php if($page<$pages): ?><a href="bulk_manage.php?<?= e(http_build_query($filters+['page'=>$page+1])) ?>">Next</a><?php endif; ?>
        <span class="help">Shift-click for range. Selection is for this page unless All matching is selected. Changing page/filter clears checked rows.</span>
    </nav>
    <?php endif; ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/tmpl/footer.php'; ?>
