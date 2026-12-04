<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/icons.php';
require_auth();

$isFa = $panelLang === 'fa';
$catalogRaw = config_get('setting', 'button_catalog', '{}');
$catalog = is_array($catalogRaw) ? $catalogRaw : json_decode((string) $catalogRaw, true);
if (!is_array($catalog)) {
    $catalog = [];
}
$stylesRaw = config_get('setting', 'button_styles', '{}');
$styles = is_array($stylesRaw) ? $stylesRaw : json_decode((string) $stylesRaw, true);
if (!is_array($styles)) {
    $styles = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_post();
    foreach ((array) ($_POST['styles'] ?? []) as $formKey => $style) {
        $key = $_POST['button_keys'][$formKey] ?? '';
        if (!is_string($key) || !isset($catalog[$key]) || !in_array(($catalog[$key]['keyboard'] ?? ''), ['inline', 'reply'], true)) {
            continue;
        }
        $style = is_string($style) ? $style : 'default';
        if ($style === 'default') {
            $styles[$key] = 'default';
        } elseif (in_array($style, ['primary', 'success', 'danger'], true)) {
            $styles[$key] = $style;
        }
    }
    config_set('setting', 'button_styles', json_encode($styles, JSON_UNESCAPED_UNICODE));
    flash('success', $isFa ? 'رنگ اختصاصی دکمه‌ها ذخیره شد.' : 'Per-button styles saved.');
    header('Location: button_styles.php' . (!empty($_GET['q']) ? '?q=' . rawurlencode((string) $_GET['q']) : ''));
    exit;
}

$styleableKeys = array_keys(array_filter($catalog, static fn($button) => is_array($button) && in_array(($button['keyboard'] ?? ''), ['inline', 'reply'], true)));
$styledCount = count(array_filter($styles, static fn($style, $key) => in_array($key, $styleableKeys, true) && in_array($style, ['primary', 'success', 'danger'], true), ARRAY_FILTER_USE_BOTH));
$query = trim((string) ($_GET['q'] ?? ''));
$visible = [];
foreach ($catalog as $key => $button) {
    if (!is_array($button)) {
        continue;
    }
    $label = (string) ($button['text'] ?? '');
    $kind = (string) ($button['keyboard'] ?? 'inline');
    if ($query !== '' && mb_stripos($label . "\n" . $key . "\n" . $kind, $query) === false) {
        continue;
    }
    $visible[$key] = $button;
}
uasort($visible, static function ($a, $b) {
    $typeCompare = strcmp((string) ($a['keyboard'] ?? ''), (string) ($b['keyboard'] ?? ''));
    return $typeCompare !== 0 ? $typeCompare : strnatcasecmp((string) ($a['text'] ?? ''), (string) ($b['text'] ?? ''));
});

$pageTitle = $isFa ? 'رنگ اختصاصی دکمه‌ها' : 'Individual button styles';
$pageLede = $isFa ? 'برای هر دکمه رنگ آبی، سبز یا قرمز جداگانه انتخاب کن؛ رنگ‌های دلخواه HEX برای دکمه‌های تلگرام پشتیبانی نمی‌شوند.' : 'Choose blue, green or red for each inline or reply button. Telegram does not support arbitrary HEX colors for bot buttons.';
$activeNav = 'button_styles';
include __DIR__ . '/inc/layout_head.php';
?>
<div class="card fade-up" style="margin-bottom:16px">
  <div class="card-body">
    <h2 style="margin-top:0"><?= $isFa ? 'مدیریت رنگ تک‌تک دکمه‌ها' : 'Manage every button individually' ?></h2>
    <p class="field-hint">
      <?= $isFa
        ? 'دکمه‌های Inline و کیبورد معمولی هنگام ارسال شناسایی می‌شوند. منوی موردنظر را در ربات باز کن و صفحه را تازه‌سازی کن؛ سپس برای هر دکمه رنگ آبی، سبز یا قرمز را جداگانه ذخیره کن. رنگ HEX دلخواه در تلگرام قابل اعمال نیست.'
        : 'Inline buttons are discovered automatically when sent. Open the relevant bot menu, then refresh this page. Each inline button style is saved independently. Telegram does not provide custom colors for reply keyboards.' ?>
    </p>
    <div style="display:flex;gap:12px;flex-wrap:wrap;font-size:.85rem;align-items:center">
      <span class="tag tag-info"><?= count($catalog) ?> <?= $isFa ? 'دکمه شناسایی‌شده' : 'discovered buttons' ?></span>
      <span class="tag tag-success"><?= $styledCount ?> <?= $isFa ? 'دکمه رنگ‌بندی‌شده' : 'customized buttons' ?></span>
    </div>
  </div>
</div>

<div class="card fade-up">
  <div class="toolbar">
    <div class="toolbar-title"><?= $isFa ? 'فهرست دکمه‌ها' : 'Button catalog' ?> <small>(<?= count($visible) ?>)</small></div>
    <form method="GET" class="toolbar-end">
      <div class="search-box" style="min-width:220px">
        <?= icon('search', 14) ?>
        <input type="text" name="q" value="<?= htmlspecialchars($query, ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= $isFa ? 'جستجوی نام یا شناسه دکمه' : 'Search label or button ID' ?>">
      </div>
      <button type="submit" class="btn btn-ghost btn-sm"><?= $isFa ? 'جستجو' : 'Search' ?></button>
      <?php if ($query !== ''): ?><a class="btn btn-ghost btn-sm" href="button_styles.php"><?= $isFa ? 'پاک کردن' : 'Clear' ?></a><?php endif; ?>
    </form>
  </div>

  <?php if (!$visible): ?>
    <div class="empty" style="padding:50px 20px">
      <p><?= $catalog
        ? ($isFa ? 'دکمه‌ای با این جستجو پیدا نشد.' : 'No buttons match this search.')
        : ($isFa ? 'هنوز دکمه‌ای شناسایی نشده. ابتدا منوهای ربات را با یک حساب کاربری باز کن و سپس این صفحه را تازه‌سازی کن.' : 'No buttons discovered yet. Open the bot menus with a user account, then refresh this page.') ?></p>
    </div>
  <?php else: ?>
    <form method="POST">
      <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
      <div class="tbl-wrap">
        <table class="tbl-xl">
          <thead>
            <tr>
              <th><?= $isFa ? 'عنوان دکمه' : 'Button label' ?></th>
              <th><?= $isFa ? 'نوع' : 'Keyboard' ?></th>
              <th><?= $isFa ? 'شناسه عملکرد' : 'Action identifier' ?></th>
              <th><?= $isFa ? 'رنگ این دکمه' : 'This button style' ?></th>
            </tr>
          </thead>
          <tbody>
          <?php foreach ($visible as $key => $button):
            $label = (string) ($button['text'] ?? '');
            $kind = (string) ($button['keyboard'] ?? 'inline');
            $mainBlueActions = [
                'callback:buy', 'callback:account', 'callback:Tariff_list',
                'callback:wheel_luck', 'callback:affiliatesbtn', 'callback:extendbtn',
                'callback:supportbtns', 'callback:backorder', 'callback:helpbtns',
                'callback:usertestbtn', 'callback:agentpanel', 'callback:requestagent'
            ];
            $selected = $styles[$key] ?? (in_array((string) $key, $mainBlueActions, true) ? 'primary' : 'default');
            $formKey = substr(hash('sha256', (string) $key), 0, 24);
          ?>
            <tr>
              <td style="min-width:180px;white-space:normal"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="tag <?= $kind === 'reply' ? 'tag-info' : 'tag-success' ?>"><?= $kind === 'reply' ? ($isFa ? 'کیبورد معمولی' : 'Reply') : 'Inline' ?></span></td>
              <td style="max-width:320px;white-space:normal"><code style="font-size:.72rem;overflow-wrap:anywhere"><?= htmlspecialchars((string) $key, ENT_QUOTES, 'UTF-8') ?></code></td>
                      <td style="min-width:190px">
                <?php if (in_array($kind, ['inline', 'reply'], true)): ?>
                  <input type="hidden" name="button_keys[<?= $formKey ?>]" value="<?= htmlspecialchars((string) $key, ENT_QUOTES, 'UTF-8') ?>">
                  <select class="select" name="styles[<?= $formKey ?>]">
                    <option value="default" <?= $selected === 'default' ? 'selected' : '' ?>><?= $isFa ? 'پیش‌فرض تلگرام' : 'Telegram default' ?></option>
                    <option value="primary" <?= $selected === 'primary' ? 'selected' : '' ?>><?= $isFa ? 'آبی' : 'Blue' ?></option>
                    <option value="success" <?= $selected === 'success' ? 'selected' : '' ?>><?= $isFa ? 'سبز' : 'Green' ?></option>
                    <option value="danger" <?= $selected === 'danger' ? 'selected' : '' ?>><?= $isFa ? 'قرمز' : 'Red' ?></option>
                  </select>
                <?php else: ?>
                  <span class="field-hint"><?= $isFa ? 'نوع دکمه پشتیبانی نمی‌شود.' : 'Unsupported button type.' ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="modal-foot" style="position:sticky;bottom:0;z-index:5">
        <button type="submit" class="btn btn-primary"><?= icon('check', 13) ?> <?= $isFa ? 'ذخیره رنگ دکمه‌ها' : 'Save button styles' ?></button>
      </div>
    </form>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/inc/layout_foot.php'; ?>
