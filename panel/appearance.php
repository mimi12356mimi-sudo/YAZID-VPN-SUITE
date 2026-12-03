<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/icons.php';
require_auth();
$isFa = $panelLang === 'fa';
$defaults = ['bg'=>'#080D1C','surface'=>'#10182B','surface_alt'=>'#17233B','accent'=>'#8B5CF6','secondary'=>'#22D3EE','text'=>'#F4F7FF','muted'=>'#A7B8D3','border'=>'#243653','input'=>'#0B1426','success'=>'#34D399','danger'=>'#FB7185','warning'=>'#FBBF24','link'=>'#67E8F9'];
$raw = config_get('setting','panel_appearance','{}');
$stored = is_array($raw) ? $raw : json_decode((string)$raw,true);
if (!is_array($stored)) $stored=[];
$colors = array_merge($defaults, array_intersect_key($stored,$defaults));
if (($_GET['reset'] ?? '') === '1') {
 csrf_check_get();
 config_set('setting','panel_appearance',json_encode($defaults));
 flash('success',$isFa?'رنگ‌بندی پیش‌فرض بازیابی شد.':'Default palette restored.');
 header('Location: appearance.php'); exit;
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
 csrf_check_post();
 $next=[];
 foreach ($defaults as $key=>$fallback) {
  $value=strtoupper(trim((string)($_POST[$key]??$fallback)));
  if (!preg_match('/^#[0-9A-F]{6}$/',$value)) {
   flash('error',$isFa?'کد رنگ معتبر نیست. از قالب #RRGGBB استفاده کن.':'Invalid color. Use #RRGGBB.');
   header('Location: appearance.php'); exit;
  }
  $next[$key]=$value;
 }
 config_set('setting','panel_appearance',json_encode($next));
 flash('success',$isFa?'رنگ‌بندی پنل ذخیره شد.':'Panel colors saved.');
 header('Location: appearance.php'); exit;
}
$pageTitle=$isFa?'ظاهر و رنگ‌بندی اختصاصی':'Custom appearance';
$pageLede=$isFa?'رنگ تمام اجزای پنل وب، کارت‌ها، ورودی‌ها، منوها، نوشته‌ها و وضعیت‌ها را جداگانه تنظیم کن. رنگ دکمه‌های تلگرام از سه رنگ مجاز خود تلگرام پیروی می‌کند.':'Customize the web panel surfaces, fields, navigation, text and status colors. Telegram bot buttons use Telegram button styles.';
$activeNav='appearance';
include __DIR__.'/inc/layout_head.php';
$labels=['bg'=>$isFa?'پس‌زمینه اصلی':'Main background','surface'=>$isFa?'سطح کارت‌ها':'Cards and surfaces','surface_alt'=>$isFa?'سطح ثانویه و منوها':'Secondary surfaces','accent'=>$isFa?'رنگ اصلی و دکمه‌ها':'Primary accent and buttons','secondary'=>$isFa?'رنگ دوم و گرادیان':'Secondary accent','text'=>$isFa?'رنگ نوشته اصلی':'Main text','muted'=>$isFa?'رنگ نوشته کم‌رنگ':'Muted text','border'=>$isFa?'رنگ کادرها':'Borders','input'=>$isFa?'پس‌زمینه ورودی‌ها':'Input background','success'=>$isFa?'رنگ موفقیت':'Success','danger'=>$isFa?'رنگ خطا':'Danger','warning'=>$isFa?'رنگ هشدار':'Warning','link'=>$isFa?'رنگ لینک‌ها':'Links'];
?>
<form method="POST" class="card fade-up">
 <input type="hidden" name="_csrf" value="<?= htmlspecialchars(csrf_token(),ENT_QUOTES,'UTF-8') ?>">
 <div class="card-body">
  <div class="two-col">
   <?php foreach($defaults as $key=>$fallback): ?>
    <label class="field" style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px;border:1px solid var(--bd);border-radius:12px">
     <span><?= $labels[$key] ?><small class="field-hint" style="display:block"><?= htmlspecialchars($colors[$key]) ?></small></span>
     <input type="color" name="<?= $key ?>" value="<?= htmlspecialchars($colors[$key]) ?>" style="width:58px;height:42px;padding:3px;border:1px solid var(--bd);border-radius:9px;background:var(--sf);cursor:pointer">
    </label>
   <?php endforeach; ?>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:18px">
   <button class="btn btn-primary" type="submit"><?= $isFa?'ذخیره و اعمال رنگ‌ها':'Save and apply colors' ?></button>
   <a class="btn btn-ghost" href="appearance.php?reset=1&amp;_csrf=<?= urlencode(csrf_token()) ?>" onclick="return confirm('<?= $isFa?'رنگ‌بندی پیش‌فرض بازیابی شود؟':'Restore default palette?' ?>')"><?= $isFa?'پیش‌فرض‌ها':'Defaults' ?></a>
  </div>
 </div>
</form>
<?php include __DIR__.'/inc/layout_foot.php'; ?>