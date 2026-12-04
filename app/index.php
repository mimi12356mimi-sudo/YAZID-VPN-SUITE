<!doctype html>
<html lang="fa" dir="rtl">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,viewport-fit=cover">
  <meta name="theme-color" content="#071426">
  <meta name="description" content="Dedicated Mini App — خرید و مدیریت هوشمند سرویس">
  <title>Dedicated Mini App</title>
  <script src="./js/telegram-web-app.js"></script>
  <link rel="stylesheet" href="./yazid-theme.css?v=2.0.3">
  <link rel="icon" type="image/svg+xml" href="../assets/dedicated-mini-app.svg">
  <script defer src="./js/yazid-app.js?v=2.0.2"></script>
</head>
<body>
  <div class="ambient ambient-a"></div><div class="ambient ambient-b"></div>
  <main id="app" class="shell">
    <header class="topbar">
      <div class="brand"><div class="brand-mark"><img src="../assets/dedicated-mini-app.svg" alt="Dedicated Mini App logo"></div><div><b>Dedicated Mini App</b><small>اتصال امن، خرید آسان</small></div></div>
      <button class="icon-btn" id="refreshBtn" aria-label="تازه‌سازی">↻</button>
    </header>
    <section id="welcome" class="welcome-card">
      <div class="welcome-copy"><span class="eyebrow">Dedicated Mini App • SMART VPN</span><h1>اینترنت آزاد،<br><em>بدون دردسر.</em></h1><p>سرویس مناسب خودت رو انتخاب کن و در چند ثانیه فعالش کن.</p></div>
      <div class="orb"><img src="../assets/dedicated-mini-app.svg" alt="Dedicated Mini App"></div>
      <div class="welcome-stats"><div><small>حساب کاربری</small><b id="helloName">در حال بررسی…</b></div><div><small>موجودی کیف پول</small><b id="balanceTop">—</b></div></div>
    </section>
    <nav class="tabs" aria-label="منوی اصلی">
      <button class="tab active" data-tab="home"><span>⌂</span>خانه</button>
      <button class="tab" data-tab="buy"><span>＋</span>خرید سرویس</button>
      <button class="tab" data-tab="services"><span>▤</span>سرویس‌های من</button>
      <button class="tab" data-tab="account"><span>◉</span>حساب من</button>
    </nav>
    <section id="view" class="view"><div class="loading"><i></i><span>در حال اتصال امن به Dedicated Mini App…</span></div></section>
    <footer><span class="footer-mark"><img src="../assets/dedicated-mini-app.svg" alt="Dedicated Mini App"></span><span>Dedicated Mini App</span><span class="footer-dot"></span><small>Dedicated Mini App</small></footer>
  </main>
  <div id="toast" class="toast" role="status"></div>
  <div id="modal" class="modal hidden"><div class="modal-card"><button id="modalClose" class="modal-close">×</button><div id="modalBody"></div></div></div>
</body>
</html>