<?php
require_once __DIR__ . '/icons.php';
$pageLede = $pageLede ?? '';
$activeNav = $activeNav ?? '';
$showPageHead = $showPageHead ?? true;
$currentUser = $_SESSION['admin_user'] ?? $textbotlang['panel']['layoutDefaultAdminName'];
$initials = mb_strtoupper(mb_substr($currentUser, 0, 1, 'UTF-8'), 'UTF-8');
$appearanceRaw = config_get('setting', 'panel_appearance', '{}');
$appearance = is_array($appearanceRaw) ? $appearanceRaw : json_decode((string) $appearanceRaw, true);
if (!is_array($appearance)) $appearance = [];
$appearanceDefaults = ['bg'=>'#080D1C','surface'=>'#10182B','surface_alt'=>'#17233B','accent'=>'#8B5CF6','secondary'=>'#22D3EE','text'=>'#F4F7FF','muted'=>'#A7B8D3','border'=>'#243653','input'=>'#0B1426','success'=>'#34D399','danger'=>'#FB7185','warning'=>'#FBBF24','link'=>'#67E8F9'];
$appearance = array_merge($appearanceDefaults, array_intersect_key($appearance, $appearanceDefaults));
foreach ($appearance as $key => $value) {
  if (!is_string($value) || !preg_match('/^#[0-9A-Fa-f]{6}$/', $value)) $appearance[$key] = $appearanceDefaults[$key];
}
?>
<!DOCTYPE html>
<html lang="<?= $panelLang ?>" dir="<?= $panelLang === 'fa' ? 'rtl' : 'ltr' ?>">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no">
  <meta name="theme-color" content="#0F172A" id="mtc">
  <meta name="mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-capable" content="yes">
  <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
  <title><?= $textbotlang['panel']['layoutBrandName'] ?></title>
  <link rel="stylesheet" href="css/<?= $panelLang === 'fa' ? 'style' : 'style-ltr' ?>.css">
  <link rel="stylesheet" href="css/yazid.css?v=4">
  <link rel="icon" type="image/svg+xml" href="../assets/yazid-logo.svg">
  <style>
    [data-theme]{
      --bg:<?= htmlspecialchars($appearance['bg'], ENT_QUOTES, 'UTF-8') ?>;
      --sf:<?= htmlspecialchars($appearance['surface'], ENT_QUOTES, 'UTF-8') ?>;
      --sf2:<?= htmlspecialchars($appearance['surface_alt'], ENT_QUOTES, 'UTF-8') ?>;
      --sf3:<?= htmlspecialchars($appearance['surface_alt'], ENT_QUOTES, 'UTF-8') ?>;
      --sfh:<?= htmlspecialchars($appearance['surface_alt'], ENT_QUOTES, 'UTF-8') ?>;
      --input-bg:<?= htmlspecialchars($appearance['input'], ENT_QUOTES, 'UTF-8') ?>;
      --mute:<?= htmlspecialchars($appearance['muted'], ENT_QUOTES, 'UTF-8') ?>;
      --warn:<?= htmlspecialchars($appearance['warning'], ENT_QUOTES, 'UTF-8') ?>;
      --link:<?= htmlspecialchars($appearance['link'], ENT_QUOTES, 'UTF-8') ?>;
      --bd:<?= htmlspecialchars($appearance['border'], ENT_QUOTES, 'UTF-8') ?>;
      --bds:<?= htmlspecialchars($appearance['border'], ENT_QUOTES, 'UTF-8') ?>;
      --ac:<?= htmlspecialchars($appearance['accent'], ENT_QUOTES, 'UTF-8') ?>;
      --text:<?= htmlspecialchars($appearance['text'], ENT_QUOTES, 'UTF-8') ?>;
      --text2:<?= htmlspecialchars($appearance['text'], ENT_QUOTES, 'UTF-8') ?>;
      --ok:<?= htmlspecialchars($appearance['success'], ENT_QUOTES, 'UTF-8') ?>;
      --no:<?= htmlspecialchars($appearance['danger'], ENT_QUOTES, 'UTF-8') ?>;
      --ach:<?= htmlspecialchars($appearance['secondary'], ENT_QUOTES, 'UTF-8') ?>;
      --grad:linear-gradient(135deg,<?= htmlspecialchars($appearance['accent'], ENT_QUOTES, 'UTF-8') ?> 0%,<?= htmlspecialchars($appearance['secondary'], ENT_QUOTES, 'UTF-8') ?> 100%);
    }
    [data-theme] .btn-primary,[data-theme] .btn-accent{background:var(--grad)}
  </style>
  <script>
    (function () {
      var t = localStorage.getItem('panel-theme') || 'yazid';
      var bg = {
        navy: '#0F172A', yazid: '#080D1C', purple: '#180D2E', emerald: '#0A1F1C',
        sunset: '#1A0D0D', slate: '#080808', light: '#F1F5F9',
        linen: '#FAF7F2', mint: '#F0FDF4', lavender: '#FAF5FF'
      };

      var root = document.documentElement;
      root.style.backgroundColor = bg[t] || '#0F172A';
      root.setAttribute('data-theme', t);

      root.style.colorScheme = (t === 'light' || t === 'linen' || t === 'mint' || t === 'lavender') ? 'light' : 'dark';
      var mtc = document.getElementById('mtc');
      if (mtc && bg[t]) mtc.content = bg[t];
      if (localStorage.getItem('panel-sb-collapsed') === '1' && window.innerWidth > 768)
        root.classList.add('sb-pre-collapsed');
    }());
  </script>
  <script>
    window.PANEL_I18N = <?= json_encode(
      array_filter(
        $textbotlang['panel'] ?? [],
        fn($k) => preg_match('/^js[A-Z]/', $k) === 1,
        ARRAY_FILTER_USE_KEY
      ),
      JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ) ?>;
    window.t = function (key, vars) {
      var s = (window.PANEL_I18N && window.PANEL_I18N[key]) || key;
      if (vars) {
        for (var k in vars) {
          if (Object.prototype.hasOwnProperty.call(vars, k)) {
            s = s.replace('{' + k + '}', vars[k]);
          }
        }
      }
      return s;
    };
  </script>
</head>

<body>

  <div id="load-bar"></div>
  <div id="toast-area"></div>

  <div class="confirm-veil" id="confirm-veil">
    <div class="confirm-box">
      <div class="confirm-icon"><?= icon('block', 26) ?></div>
      <h4 id="confirm-title"><?= $textbotlang['panel']['layoutNavDashboard'] ?></h4>
      <p id="confirm-msg"><?= $textbotlang['panel']['layoutNavUsers'] ?></p>
      <div class="confirm-btns">
        <button class="btn btn-no" id="confirm-ok"><?= $textbotlang['panel']['layoutNavOrders'] ?></button>
        <button class="btn btn-ghost"
          onclick="closeConfirm()"><?= $textbotlang['panel']['layoutNavServices'] ?></button>
      </div>
    </div>
  </div>

  <div class="app">
    <div class="sidebar-backdrop" id="backdrop" onclick="closeSidebar()"></div>

    <aside class="sidebar" id="sidebar">
      <div class="sidebar-brand">
        <div class="brand-mark"><img src="../assets/yazid-logo.svg" alt="YAZID VPN"></div>
        <div class="brand-name">YAZID<span>VPN MANAGEMENT</span></div>
      </div>
      <nav class="sidebar-nav">
        <div class="nav-section">
          <div class="nav-heading"><?= $panelLang === 'fa' ? 'نمای کلی' : 'Overview' ?></div>
          <a href="index.php" class="nav-item <?= $activeNav === 'dashboard' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['layoutPageTitleDashboard'] ?>">
            <span class="nav-icon"><?= icon('dashboard') ?></span><span
              class="nav-label"><?= ($panelLang === 'fa' ? 'داشبورد' : 'Dashboard') ?></span>
          </a>
        </div>
        <div class="nav-section">
          <div class="nav-heading"><?= $panelLang === 'fa' ? 'مدیریت فروشگاه' : 'Store management' ?></div>
          <a href="users.php" class="nav-item <?= $activeNav === 'users' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['layoutPageTitleUsers'] ?>">
            <span class="nav-icon"><?= icon('users') ?></span><span
              class="nav-label"><?= ($panelLang === 'fa' ? 'کاربران' : 'Users') ?></span>
          </a>
          <a href="invoice.php" class="nav-item <?= $activeNav === 'invoice' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['layoutPageTitleInvoice'] ?>">
            <span class="nav-icon"><?= icon('invoice') ?></span><span
              class="nav-label"><?= ($panelLang === 'fa' ? 'فاکتورها و سفارش‌ها' : 'Invoices & orders') ?></span>
          </a>
          <a href="service.php" class="nav-item <?= $activeNav === 'service' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['layoutPageTitleService'] ?>">
            <span class="nav-icon"><?= icon('server') ?></span><span
              class="nav-label"><?= ($panelLang === 'fa' ? 'سرویس‌ها' : 'Services') ?></span>
          </a>
          <a href="product.php" class="nav-item <?= $activeNav === 'product' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['layoutPageTitleProduct'] ?>">
            <span class="nav-icon"><?= icon('package') ?></span><span
              class="nav-label"><?= ($panelLang === 'fa' ? 'محصولات' : 'Products') ?></span>
          </a>
          <a href="category.php" class="nav-item <?= $activeNav === 'category' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['categoryPageTitle'] ?>">
            <span class="nav-icon"><?= icon('folder') ?></span><span
              class="nav-label"><?= $textbotlang['panel']['categoryPageTitle'] ?></span>
          </a>
          <a href="payment.php" class="nav-item <?= $activeNav === 'payment' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['layoutPageTitlePayment'] ?>">
            <span class="nav-icon"><?= icon('card') ?></span><span
              class="nav-label"><?= ($panelLang === 'fa' ? 'پرداخت‌ها' : 'Payments') ?></span>
          </a>
          <a href="card_payment.php" class="nav-item <?= $activeNav === 'card_payment' ? 'active' : '' ?>"
            title="<?= $panelLang === 'fa' ? 'تنظیم شماره کارت و پرداخت کارت‌به‌کارت' : 'Manual card payment settings' ?>">
            <span class="nav-icon"><?= icon('credit-card') ?></span><span
              class="nav-label"><?= $panelLang === 'fa' ? 'کارت‌به‌کارت' : 'Card transfer' ?></span>
          </a>
          <a href="keyboard.php" class="nav-item <?= $activeNav === 'keyboard' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['layoutPageTitleKeyboard'] ?>">
            <span class="nav-icon">
              <?= icon('settings') ?>
            </span><span class="nav-label"><?= $panelLang === 'fa' ? 'چیدمان منو' : 'Menu layout' ?></span>
          </a>
          <a href="bottext.php" class="nav-item <?= $activeNav === 'bottext' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['bottextPageTitle'] ?>">
            <span class="nav-icon"><?= icon('edit') ?></span><span
              class="nav-label"><?= $textbotlang['panel']['bottextPageTitle'] ?></span>
          </a>
          <a href="bot_factory.php" class="nav-item <?= $activeNav === 'bot_factory' ? 'active' : '' ?>"
            title="ربات‌ساز اختصاصی YAZID">
            <span class="nav-icon"><?= icon('server') ?></span><span
              class="nav-label">ربات‌ساز اختصاصی</span>
          </a>
          <a href="button_styles.php" class="nav-item <?= $activeNav === 'button_styles' ? 'active' : '' ?>"
            title="<?= $panelLang === 'fa' ? 'رنگ اختصاصی دکمه‌ها' : 'Individual button styles' ?>">
            <span class="nav-icon"><?= icon('palette') ?></span><span
              class="nav-label"><?= $panelLang === 'fa' ? 'رنگ دکمه‌ها' : 'Button colors' ?></span>
          </a>
          <a href="appearance.php" class="nav-item <?= $activeNav === 'appearance' ? 'active' : '' ?>" title="<?= $panelLang === 'fa' ? 'ظاهر و رنگ‌بندی پنل' : 'Panel appearance' ?>">
            <span class="nav-icon"><?= icon('sliders-horizontal') ?></span><span class="nav-label"><?= $panelLang === 'fa' ? 'ظاهر و رنگ‌بندی' : 'Appearance' ?></span>
          </a>
          <a href="premium_emojis.php" class="nav-item <?= $activeNav === 'premium_emojis' ? 'active' : '' ?>" title="<?= $panelLang === 'fa' ? 'مدیریت ایموجی پرمیوم' : 'Premium emoji manager' ?>">
            <span class="nav-icon"><?= icon('sparkles') ?></span><span class="nav-label"><?= $panelLang === 'fa' ? 'ایموجی پرمیوم' : 'Premium emoji' ?></span>
          </a>

        </div>
        <div class="nav-section">
          <div class="nav-heading"><?= $panelLang === 'fa' ? 'ابزارها و تنظیمات' : 'Tools & settings' ?></div>
          <a href="settings.php" class="nav-item <?= $activeNav === 'settings' ? 'active' : '' ?>"
            title="<?= $textbotlang['panel']['layoutPageTitleSettings'] ?>">
            <span class="nav-icon"><?= icon('settings') ?></span><span
              class="nav-label"><?= ($panelLang === 'fa' ? 'تنظیمات سیستم' : 'System settings') ?></span>
          </a>
          <a href="logout.php" class="nav-item" title="<?= $textbotlang['panel']['layoutPageTitleLogout'] ?>">
            <span class="nav-icon"><?= icon('logout') ?></span><span
              class="nav-label"><?= ($panelLang === 'fa' ? 'خروج امن' : 'Sign out') ?></span>
          </a>
        </div>
      </nav>
      <div class="sidebar-foot">
        <div class="user-pill">
          <div class="user-mono"><?= htmlspecialchars($initials) ?></div>
          <div class="user-info">
            <div class="uname"><?= htmlspecialchars($currentUser) ?></div>
            <div class="urole"><?= $textbotlang['panel']['layoutMobileMenuLabel'] ?></div>
          </div>
        </div>
      </div>
    </aside>

    <div class="main">
      <header class="topbar">
        <div class="topbar-left">
          <button class="icon-btn menu-toggle" onclick="openSidebar()"><?= icon('menu', 18) ?></button>
          <button class="icon-btn sb-toggle" onclick="toggleSidebar()"><?= icon('menu', 17) ?></button>
          <div>
            <div class="topbar-title"><?= htmlspecialchars($pageTitle) ?></div>
            <div class="crumb"><span><?= $textbotlang['panel']['layoutPageTitleSuffix'] ?></span><span
                style="opacity:.4;margin:0 3px">/</span><span><?= htmlspecialchars($pageTitle) ?></span></div>
          </div>
        </div>
        <div class="topbar-tools">
          <?php include __DIR__ . '/lang_menu.php'; ?>
          <a href="settings.php" class="icon-btn"
            title="<?= $textbotlang['panel']['layoutPageTitleSettings'] ?>"><?= icon('settings', 16) ?></a>
          <a href="logout.php" class="icon-btn"
            title="<?= $textbotlang['panel']['layoutPageTitleLogout'] ?>"><?= icon('logout', 16) ?></a>
        </div>
      </header>
      <main class="content">
        <?php
        $s = get_flash('success');
        $e = get_flash('error');
        $w = get_flash('warning');
        if ($s): ?>
          <div class="notice notice-ok"><?= htmlspecialchars($s) ?></div><?php endif;
        if ($e): ?>
          <div class="notice notice-no"><?= htmlspecialchars($e) ?></div><?php endif;
        if ($w): ?>
          <div class="notice notice-warn"><?= htmlspecialchars($w) ?></div><?php endif;
        if ($showPageHead): ?>
          <div class="page-head fade-up">
            <h1><?= htmlspecialchars($pageTitle) ?></h1>
            <?php if ($pageLede): ?>
              <p><?= htmlspecialchars($pageLede) ?></p><?php endif; ?>
          </div>
        <?php endif; ?>