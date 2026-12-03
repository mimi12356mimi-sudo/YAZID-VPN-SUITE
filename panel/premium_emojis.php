<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/icons.php';
require_auth();

$isFa = $panelLang === 'fa';
$raw = config_get('setting', 'premium_emoji_map', '[]');
$items = is_array($raw) ? $raw : json_decode((string) $raw, true);
if (!is_array($items)) $items = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_post();
    $saved = [];
    $emojis = (array) ($_POST['emoji'] ?? []);
    $ids = (array) ($_POST['emoji_id'] ?? []);
    foreach ($emojis as $i => $emoji) {
        $emoji = trim((string) $emoji);
        $id = trim((string) ($ids[$i] ?? ''));
        if ($emoji === '' && $id === '') continue;
        if ($emoji === '' || !preg_match('/^[0-9]{5,30}$/', $id)) {
            flash('error', $isFa ? 'برای هر ردیف، ایموجی جایگزین و شناسه عددی معتبر لازم است.' : 'Each row needs a fallback emoji and a valid numeric ID.');
            header('Location: premium_emojis.php');
            exit;
        }
        if (mb_strlen($emoji, 'UTF-8') > 12) {
            flash('error', $isFa ? 'ایموجی جایگزین بیش از حد طولانی است.' : 'Fallback emoji is too long.');
            header('Location: premium_emojis.php');
            exit;
        }
        $saved[] = ['emoji' => $emoji, 'id' => $id];
    }
    config_set('setting', 'premium_emoji_map', json_encode($saved, JSON_UNESCAPED_UNICODE));
    flash('success', $isFa ? 'قواعد ایموجی پرمیوم ذخیره شد.' : 'Premium emoji rules saved.');
    header('Location: premium_emojis.php');
    exit;
}

$pageTitle = $isFa ? 'مدیریت ایموجی پرمیوم سراسری' : 'Global premium emoji manager';
$pageLede = $isFa ? 'ایموجی معمولی را به شناسه ایموجی پرمیوم دلخواهت متصل کن تا در پیام‌های HTML ربات جایگزین شود.' : 'Map ordinary emoji to Telegram custom emoji IDs for HTML bot messages.';
$activeNav = 'premium_emojis';
include __DIR__ . '/inc/layout_head.php';
?>
<div class="card fade-up" style="margin-bottom:16px">
  <div class="card-body">
    <h2 style="margin-top:0"><?= $isFa ? 'تبدیل ایموجی‌های ربات به پرمیوم' : 'Use premium emoji throughout the bot' ?></h2>
    <p class="field-hint"><?= $isFa ? 'در ستون اول ایموجی معمولی را وارد کن؛ در ستون دوم شناسه عددی ایموجی پرمیوم را قرار بده. این قانون روی متن و کپشن پیام‌هایی که با HTML ارسال می‌شوند اعمال می‌شود. برای متن‌هایی که از قبل تگ ایموجی پرمیوم دارند، همان شناسه قبلی حفظ می‌شود.' : 'Enter an ordinary fallback emoji and its numeric Telegram custom emoji ID. Rules apply to HTML-formatted message text and captions. Existing explicit custom emoji tags are preserved.' ?></p>
    <p class="field-hint"><?= $isFa ? 'شناسه را از ایموجی پرمیوم واقعی خودت بگیر؛ فقط وارد کردن شکلک معمولی آن را پرمیوم نمی‌کند. ارسال ایموجی پرمیوم به دسترسی مجاز ربات در تلگرام نیاز دارد.' : 'Use an actual Telegram custom emoji ID. A normal emoji alone cannot be converted into a premium emoji.' ?></p>
  </div>
</div>
<form method="POST" class="card fade-up">
  <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
  <div class="card-body">
    <div id="emoji-rules" style="display:grid;gap:12px">
      <?php foreach (array_merge($items, count($items) ? [] : [['emoji'=>'','id'=>'']]) as $item): ?>
      <div class="emoji-rule" style="display:grid;grid-template-columns:minmax(90px,1fr) minmax(150px,2fr) auto;gap:10px;align-items:end">
        <label class="field"><span><?= $isFa ? 'ایموجی معمولی' : 'Fallback emoji' ?></span><input class="input" name="emoji[]" value="<?= htmlspecialchars((string)($item['emoji']??''), ENT_QUOTES, 'UTF-8') ?>" placeholder="✨" maxlength="12"></label>
        <label class="field"><span><?= $isFa ? 'شناسه ایموجی پرمیوم' : 'Premium emoji ID' ?></span><input class="input" name="emoji_id[]" value="<?= htmlspecialchars((string)($item['id']??''), ENT_QUOTES, 'UTF-8') ?>" inputmode="numeric" pattern="[0-9]{5,30}" placeholder="1234567890123456789"></label>
        <button type="button" class="btn btn-ghost btn-sm remove-rule"><?= $isFa ? 'حذف' : 'Remove' ?></button>
      </div>
      <?php endforeach; ?>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:18px">
      <button type="button" class="btn btn-ghost" id="add-rule"><?= $isFa ? 'افزودن ایموجی جدید' : 'Add emoji rule' ?></button>
      <button type="submit" class="btn btn-primary"><?= $isFa ? 'ذخیره قوانین' : 'Save rules' ?></button>
    </div>
  </div>
</form>
<script>
(function(){
 const root=document.getElementById('emoji-rules');
 document.getElementById('add-rule').addEventListener('click',function(){
  const row=document.createElement('div');row.className='emoji-rule';
  row.style.cssText='display:grid;grid-template-columns:minmax(90px,1fr) minmax(150px,2fr) auto;gap:10px;align-items:end';
  row.innerHTML='<label class="field"><span><?= $isFa ? 'ایموجی معمولی' : 'Fallback emoji' ?></span><input class="input" name="emoji[]" placeholder="✨" maxlength="12"></label><label class="field"><span><?= $isFa ? 'شناسه ایموجی پرمیوم' : 'Premium emoji ID' ?></span><input class="input" name="emoji_id[]" inputmode="numeric" pattern="[0-9]{5,30}" placeholder="1234567890123456789"></label><button type="button" class="btn btn-ghost btn-sm remove-rule"><?= $isFa ? 'حذف' : 'Remove' ?></button>';
  root.appendChild(row);
 });
 root.addEventListener('click',function(e){if(e.target.classList.contains('remove-rule')){const rows=root.querySelectorAll('.emoji-rule');if(rows.length>1)e.target.closest('.emoji-rule').remove();else e.target.closest('.emoji-rule').querySelectorAll('input').forEach(x=>x.value='');}});
})();
</script>
<?php include __DIR__ . '/inc/layout_foot.php'; ?>