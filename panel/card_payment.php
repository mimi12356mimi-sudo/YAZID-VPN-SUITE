<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/icons.php';
require_auth();

$isFa = $panelLang === 'fa';
$pdo->exec("CREATE TABLE IF NOT EXISTS card_number (
    cardnumber varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci PRIMARY KEY,
    namecard varchar(1000) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

$message = '';
$messageType = 'success';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_post();
    $action = (string)($_POST['action'] ?? '');
    try {
        if ($action === 'save') {
            $number = preg_replace('/\D+/', '', (string)($_POST['cardnumber'] ?? ''));
            $holder = trim((string)($_POST['namecard'] ?? ''));
            if (strlen($number) < 16 || strlen($number) > 19 || $holder === '' || mb_strlen($holder, 'UTF-8') > 100) {
                throw new RuntimeException($isFa ? 'شماره کارت باید ۱۶ تا ۱۹ رقم و نام صاحب کارت الزامی است.' : 'Enter a 16–19 digit card number and cardholder name.');
            }
            $stmt = $pdo->prepare('INSERT INTO card_number (cardnumber, namecard) VALUES (?, ?) ON DUPLICATE KEY UPDATE namecard = VALUES(namecard)');
            $stmt->execute([$number, $holder]);
            config_set('pay', 'Cartstatus', 'oncard');
            $message = $isFa ? 'شماره کارت ذخیره شد و پرداخت کارت‌به‌کارت فعال شد.' : 'Card saved and manual card payment enabled.';
        } elseif ($action === 'delete') {
            $number = preg_replace('/\D+/', '', (string)($_POST['cardnumber'] ?? ''));
            $stmt = $pdo->prepare('DELETE FROM card_number WHERE cardnumber = ?');
            $stmt->execute([$number]);
            $message = $isFa ? 'شماره کارت حذف شد.' : 'Card deleted.';
        } elseif ($action === 'toggle') {
            $next = config_get('pay', 'Cartstatus', 'offcard') === 'oncard' ? 'offcard' : 'oncard';
            config_set('pay', 'Cartstatus', $next);
            $message = $isFa ? ($next === 'oncard' ? 'پرداخت کارت‌به‌کارت فعال شد.' : 'پرداخت کارت‌به‌کارت غیرفعال شد.') : ($next === 'oncard' ? 'Manual card payment enabled.' : 'Manual card payment disabled.');
        } else {
            throw new RuntimeException($isFa ? 'درخواست نامعتبر است.' : 'Invalid request.');
        }
    } catch (Throwable $e) {
        $message = $e instanceof RuntimeException ? $e->getMessage() : ($isFa ? 'ذخیره‌سازی ناموفق بود.' : 'Could not save changes.');
        $messageType = 'error';
    }
}
$cards = $pdo->query('SELECT cardnumber, namecard FROM card_number ORDER BY cardnumber')->fetchAll(PDO::FETCH_ASSOC);
$isEnabled = config_get('pay', 'Cartstatus', 'offcard') === 'oncard';
$pageTitle = $isFa ? 'مدیریت کارت‌به‌کارت' : 'Manual card payments';
$pageLede = $isFa ? 'شماره کارت و نام صاحب حساب را برای پرداخت مشتریان ثبت کن. ربات برای هر سفارش یکی از کارت‌های فعال را نمایش می‌دهد.' : 'Manage card numbers and cardholders shown to customers during manual bank transfers.';
$activeNav = 'card_payment';
include __DIR__ . '/inc/layout_head.php';
?>
<?php if ($message !== ''): ?>
<div class="card" style="margin-bottom:14px;border-color:<?= $messageType === 'error' ? '#d45a6b' : '#31b98b' ?>"><?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>
<div class="card fade-up" style="margin-bottom:16px">
 <div class="card-body">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
   <div><h2 style="margin:0 0 6px"><?= $isFa ? 'وضعیت پرداخت کارت‌به‌کارت' : 'Manual payment status' ?></h2><p class="field-hint"><?= $isFa ? 'برای نمایش این روش در ربات، حداقل یک کارت ثبت کن.' : 'Add at least one card before enabling this payment method.' ?></p></div>
   <span class="tag <?= $isEnabled ? 'tag-ok' : 'tag-warn' ?>"><?= $isEnabled ? ($isFa ? 'فعال' : 'Enabled') : ($isFa ? 'غیرفعال' : 'Disabled') ?></span>
  </div>
  <form method="POST" style="margin-top:14px">
   <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
   <input type="hidden" name="action" value="toggle">
   <button class="btn <?= $isEnabled ? 'btn-ghost' : 'btn-primary' ?>" type="submit" <?= !$cards ? 'disabled' : '' ?>><?= $isEnabled ? ($isFa ? 'غیرفعال‌کردن کارت‌به‌کارت' : 'Disable manual payments') : ($isFa ? 'فعال‌کردن کارت‌به‌کارت' : 'Enable manual payments') ?></button>
  </form>
 </div>
</div>
<div class="card fade-up" style="margin-bottom:16px">
 <div class="card-body">
  <h2 style="margin-top:0"><?= $isFa ? 'افزودن یا ویرایش کارت' : 'Add or update a card' ?></h2>
  <form method="POST">
   <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
   <input type="hidden" name="action" value="save">
   <div class="two-col">
    <label class="field"><span><?= $isFa ? 'شماره کارت' : 'Card number' ?></span><input class="input" name="cardnumber" inputmode="numeric" pattern="[0-9 ]{16,23}" maxlength="23" placeholder="6037 0000 0000 0000" required></label>
    <label class="field"><span><?= $isFa ? 'نام صاحب کارت' : 'Cardholder name' ?></span><input class="input" name="namecard" maxlength="100" placeholder="<?= $isFa ? 'نام و نام خانوادگی' : 'Cardholder full name' ?>" required></label>
   </div>
   <button class="btn btn-primary" type="submit" style="margin-top:14px"><?= $isFa ? 'ذخیره شماره کارت' : 'Save card' ?></button>
  </form>
 </div>
</div>
<div class="card fade-up">
 <div class="card-body">
  <h2 style="margin-top:0"><?= $isFa ? 'کارت‌های ثبت‌شده' : 'Saved cards' ?> <span class="tag tag-info"><?= count($cards) ?></span></h2>
  <?php if (!$cards): ?>
   <p class="field-hint"><?= $isFa ? 'هنوز شماره کارتی ثبت نشده است؛ به همین دلیل ربات نمی‌تواند شماره کارت نمایش دهد.' : 'No cards have been added yet.' ?></p>
  <?php else: ?>
   <?php foreach ($cards as $card): ?>
    <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 0;border-bottom:1px solid var(--bd);flex-wrap:wrap">
     <div><strong dir="ltr"><?= htmlspecialchars(chunk_split($card['cardnumber'], 4, ' '), ENT_QUOTES, 'UTF-8') ?></strong><div class="field-hint"><?= htmlspecialchars($card['namecard'], ENT_QUOTES, 'UTF-8') ?></div></div>
     <form method="POST" onsubmit="return confirm('<?= $isFa ? 'این کارت حذف شود؟' : 'Delete this card?' ?>')">
      <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="cardnumber" value="<?= htmlspecialchars($card['cardnumber'], ENT_QUOTES, 'UTF-8') ?>">
      <button class="btn btn-ghost" type="submit"><?= $isFa ? 'حذف کارت' : 'Delete' ?></button>
     </form>
    </div>
   <?php endforeach; ?>
  <?php endif; ?>
 </div>
</div>
<?php include __DIR__ . '/inc/layout_foot.php'; ?>
