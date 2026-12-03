<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/icons.php';
require_auth();

$langs = $textbotlang['bottext']['langs'];
$lang = isset($langs[$_GET['lang'] ?? '']) ? $_GET['lang'] : 'fa';

$flatTexts = function (array $texts): array {
    $flat = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveArrayIterator($texts));
    foreach ($iterator as $value) {
        $path = [];
        for ($depth = 0; $depth <= $iterator->getDepth(); $depth++) {
            $path[] = (string) $iterator->getSubIterator($depth)->key();
        }
        $fullPath = implode('.', $path);
        if ($fullPath === 'bottext.items' || str_starts_with($fullPath, 'bottext.items.')) {
            continue;
        }
        if (is_string($value)) {
            $flat[$fullPath] = $value;
        }
    }
    return $flat;
};

$baseTexts = require dirname(__DIR__) . '/lang/' . $lang . '.php';
$defaults = $flatTexts($baseTexts);
$storedSettings = config_all('setting', true);
$allOverrides = json_decode((string) ($storedSettings['text_edit'] ?? ''), true);
if (!is_array($allOverrides)) {
    $allOverrides = [];
}
$langOverrides = $allOverrides[$lang] ?? [];
$overrides = array_intersect_key($flatTexts(is_array($langOverrides) ? $langOverrides : []), $defaults);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_post();
    if (!isset($allOverrides[$lang]) || !is_array($allOverrides[$lang])) {
        $allOverrides[$lang] = [];
    }
    foreach ((array) ($_POST['texts'] ?? []) as $key => $value) {
        if (!isset($defaults[$key]) || !is_string($value)) {
            continue;
        }
        $value = str_replace("\r\n", "\n", $value);
        $remove = trim($value) === '' || $value === $defaults[$key];
        yazid_bottext_path_write($allOverrides[$lang], explode('.', (string) $key), $value, $remove);
    }
    if (empty($allOverrides[$lang])) {
        unset($allOverrides[$lang]);
    }
    try {
        config_set('setting', 'text_edit', empty($allOverrides) ? null : json_encode($allOverrides, JSON_UNESCAPED_UNICODE));
        $saved = true;
    } catch (Throwable $e) {
        error_log('Bot text editor save failed: ' . $e->getMessage());
        $saved = false;
    }
    flash($saved ? 'success' : 'error', $saved ? $textbotlang['panel']['bottextSaved'] : strtr($textbotlang['panel']['bottextSaveError'], ['{path}' => 'جدول تنظیمات دیتابیس', '{command}' => '']));
    header('Location: bottext.php?' . ($_SERVER['QUERY_STRING'] ?? ''));
    exit;
}

$group = isset($_GET['group']) ? (string) $_GET['group'] : '';
$query = trim((string) ($_GET['q'] ?? ''));
$onlyChanged = !empty($_GET['changed']);
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 50;

$groupCounts = [];
$filteredTexts = [];
foreach ($defaults as $key => $default) {
    $current = $overrides[$key] ?? $default;
    $groupKey = strstr($key, '.', true);
    $groupCounts[$groupKey] = ($groupCounts[$groupKey] ?? 0) + 1;
    if ($onlyChanged && !isset($overrides[$key])) {
        continue;
    }
    if ($query !== '' && mb_stripos($key . "\n" . $default . "\n" . $current, $query) === false) {
        continue;
    }
    if ($group === '' || $groupKey === $group) {
        $filteredTexts[$key] = $current;
    }
}
$totalVisible = count($filteredTexts);
$totalPages = max(1, (int) ceil($totalVisible / $perPage));
$page = min($page, $totalPages);
$visible = array_slice($filteredTexts, ($page - 1) * $perPage, $perPage, true);
$tabUrl = fn($groupKey) => 'bottext.php?' . http_build_query(['lang' => $lang, 'group' => $groupKey, 'q' => $query ?: null, 'changed' => $onlyChanged ? 1 : null]);
$pageUrl = fn($pageNumber) => 'bottext.php?' . http_build_query(['lang' => $lang, 'group' => $group, 'q' => $query ?: null, 'changed' => $onlyChanged ? 1 : null, 'page' => $pageNumber]);

$pageTitle = $textbotlang['panel']['bottextPageTitle'];
$pageLede = $textbotlang['panel']['bottextPageLede'];
$activeNav = 'bottext';
include __DIR__ . '/inc/layout_head.php';
?>

<div style="display:flex;gap:4px;margin-bottom:14px;background:var(--sf);border:1px solid var(--bd);border-radius:10px;padding:5px;overflow-x:auto" class="fade-up">
    <?php foreach (['' => array_sum($groupCounts)] + $groupCounts as $groupKey => $groupCount): ?>
        <a href="<?= htmlspecialchars($tabUrl($groupKey)) ?>"
            style="display:flex;align-items:center;gap:6px;padding:8px 14px;border-radius:7px;font-size:.82rem;font-weight:600;white-space:nowrap;flex-shrink:0;transition:all .15s;text-decoration:none;
                  <?= $group === (string) $groupKey ? 'background:var(--acs);color:var(--ach);font-weight:700' : 'color:var(--mute)' ?>">
            <?= htmlspecialchars($groupKey === '' ? $textbotlang['panel']['bottextAllGroups'] : ($textbotlang['panel']['bottextGroups'][$groupKey] ?? $groupKey)) ?>
            <small style="opacity:.75">(<?= $groupCount ?>)</small>
        </a>
    <?php endforeach; ?>
</div>

<div class="card fade-up" style="overflow:visible">
    <div class="toolbar">
        <div class="toolbar-title"><?= $textbotlang['panel']['bottextPageTitle'] ?>
            <small>(<?= $totalVisible ?> <?= $textbotlang['panel']['bottextCountLabel'] ?> · <?= count($overrides) ?> <?= $textbotlang['panel']['bottextChangedLabel'] ?>)</small>
        </div>
        <form method="GET" class="toolbar-end">
            <select name="lang" class="select" style="width:auto" title="<?= htmlspecialchars($textbotlang['panel']['bottextLangLabel']) ?>" onchange="this.form.submit()">
                <?php foreach ($langs as $code => $label): ?>
                    <option value="<?= htmlspecialchars($code) ?>" <?= $lang === $code ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="hidden" name="group" value="<?= htmlspecialchars($group) ?>">
            <div class="search-box" style="min-width:220px">
                <?= icon('search', 14) ?>
                <input type="text" name="q" value="<?= htmlspecialchars($query) ?>" placeholder="<?= htmlspecialchars($textbotlang['panel']['bottextSearchPlaceholder']) ?>">
            </div>
            <label style="display:flex;align-items:center;gap:6px;font-size:.82rem;color:var(--mute);white-space:nowrap">
                <input type="checkbox" name="changed" value="1" <?= $onlyChanged ? 'checked' : '' ?> onchange="this.form.submit()">
                <?= $textbotlang['panel']['bottextOnlyChanged'] ?>
            </label>
            <button type="submit" class="btn btn-ghost btn-sm"><?= icon('search', 13) ?> <?= $textbotlang['panel']['bottextFilterBtn'] ?></button>
        </form>
    </div>

    <?php if (!$visible): ?>
        <div class="empty" style="padding:60px 20px">
            <p><?= $textbotlang['panel']['bottextEmpty'] ?></p>
        </div>
    <?php else: ?>
        <form method="POST" onsubmit="this.querySelectorAll('textarea').forEach(function (t) { t.disabled = t.value === t.defaultValue; })">
            <input type="hidden" name="_csrf" value="<?= csrf_token() ?>">
            <div class="card-body" style="display:flex;flex-direction:column;gap:18px">
                <div class="field-hint">
                    <?= $lang === 'fa'
                        ? 'برای ایموجی پریمیوم می‌توانی شناسه را با قالب زیر وارد کنی: &lt;tg-emoji emoji-id=&quot;EMOJI_ID&quot;&gt;✨&lt;/tg-emoji&gt; . فعال بودن تلگرام پریمیوم مالک ربات یا یوزرنیم اضافه خریداری‌شده از Fragment لازم است.'
                        : 'Premium emoji syntax: &lt;tg-emoji emoji-id=&quot;EMOJI_ID&quot;&gt;✨&lt;/tg-emoji&gt;. The bot owner needs Telegram Premium or an additional username purchased on Fragment.' ?>
                </div>
                <?php foreach ($visible as $key => $current): ?>
                    <div class="field">
                        <label style="display:flex;justify-content:space-between;align-items:center;gap:8px">
                            <span class="cm" dir="ltr" style="font-size:.75rem;word-break:break-all"><?= htmlspecialchars($key) ?></span>
                            <?php if (isset($overrides[$key])): ?>
                                <span class="tag tag-warn"><?= $textbotlang['panel']['bottextChangedLabel'] ?></span>
                            <?php endif; ?>
                        </label>
                        <textarea name="texts[<?= htmlspecialchars($key) ?>]" class="textarea yazid-text-preview-source" dir="auto" rows="<?= min(8, substr_count($current, "\n") + 1) ?>">
<?= htmlspecialchars($current) ?></textarea>
                        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;align-items:center">
                            <button type="button" class="btn btn-ghost btn-sm yazid-insert-emoji"><?= $lang === 'fa' ? '✨ افزودن ایموجی پریمیوم' : '✨ Insert premium emoji' ?></button>
                            <span class="field-hint"><?= $lang === 'fa' ? 'شناسه ایموجی را وارد کن؛ پیش‌نمایش زیر فقط متن جایگزین را نشان می‌دهد.' : 'Enter an emoji ID; the preview below shows its fallback text.' ?></span>
                        </div>
                        <div class="field-hint yazid-text-preview" style="white-space:pre-wrap;overflow-wrap:anywhere;border:1px solid var(--bd);border-radius:8px;padding:10px;margin-top:8px" aria-live="polite"></div>
                        <?php if (isset($overrides[$key])): ?>
                            <div class="field-hint" style="display:flex;align-items:flex-start;gap:8px">
                                <span style="flex:1;white-space:pre-wrap"><?= $textbotlang['panel']['bottextDefaultLabel'] ?> <?= htmlspecialchars($defaults[$key]) ?></span>
                                <button type="button" class="btn btn-ghost btn-sm" data-default="<?= htmlspecialchars($defaults[$key]) ?>"
                                    onclick="var t=this.closest('.field').querySelector('textarea');t.value=this.dataset.default;t.dispatchEvent(new Event('input',{bubbles:true}))"><?= $textbotlang['panel']['bottextResetBtn'] ?></button>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="modal-foot" style="position:sticky;bottom:0;z-index:5;border-radius:0 0 10px 10px;box-shadow:0 -8px 20px rgba(0,0,0,.25)">
                <button type="submit" class="btn btn-primary"><?= icon('check', 13) ?> <?= $textbotlang['panel']['bottextSaveBtn'] ?></button>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php if ($totalPages > 1): ?>
  <div class="card fade-up" style="margin-top:12px;padding:12px;display:flex;align-items:center;justify-content:space-between;gap:12px">
    <a class="btn btn-ghost btn-sm" href="<?= htmlspecialchars($pageUrl(max(1, $page - 1)), ENT_QUOTES, 'UTF-8') ?>" <?= $page <= 1 ? 'aria-disabled="true" style="pointer-events:none;opacity:.4"' : '' ?>>← <?= $lang === 'fa' ? 'قبلی' : 'Previous' ?></a>
    <span class="field-hint"><?= $lang === 'fa' ? 'صفحه' : 'Page' ?> <?= $page ?> / <?= $totalPages ?> · <?= $lang === 'fa' ? 'هر صفحه ۵۰ متن' : '50 texts per page' ?></span>
    <a class="btn btn-ghost btn-sm" href="<?= htmlspecialchars($pageUrl(min($totalPages, $page + 1)), ENT_QUOTES, 'UTF-8') ?>" <?= $page >= $totalPages ? 'aria-disabled="true" style="pointer-events:none;opacity:.4"' : '' ?>><?= $lang === 'fa' ? 'بعدی' : 'Next' ?> →</a>
  </div>
<?php endif; ?>

<script>
(function () {
    function fallbackPreview(value) {
        return value.replace(/<tg-emoji\s+emoji-id=(["'])([^"']+)\1\s*>([\s\S]*?)<\/tg-emoji>/gi, function (_, quote, id, fallback) {
            return (fallback || '✨') + '  [Premium emoji: ' + id + ']';
        });
    }
    document.querySelectorAll('.field').forEach(function (field) {
        var textarea = field.querySelector('.yazid-text-preview-source');
        if (!textarea) return;
        var preview = field.querySelector('.yazid-text-preview');
        var insert = field.querySelector('.yazid-insert-emoji');
        function render() {
            preview.textContent = fallbackPreview(textarea.value);
        }
        textarea.addEventListener('input', render);
        render();
        insert.addEventListener('click', function () {
            var id = window.prompt('Telegram custom emoji ID:');
            if (!id) return;
            id = id.trim();
            if (!/^[0-9]{5,30}$/.test(id)) {
                window.alert('Please enter a numeric Telegram custom emoji ID.');
                return;
            }
            var fallback = window.prompt('Fallback emoji (for clients without premium emoji):', '✨') || '✨';
            var tag = '<tg-emoji emoji-id="' + id + '">' + fallback.replace(/[<>]/g, '') + '</tg-emoji>';
            var start = textarea.selectionStart;
            var finish = textarea.selectionEnd;
            textarea.setRangeText(tag, start, finish, 'end');
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
            textarea.focus();
        });
    });
})();
</script>
<?php include __DIR__ . '/inc/layout_foot.php'; ?>
