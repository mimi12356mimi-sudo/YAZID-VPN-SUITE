(() => {
'use strict';
const $ = (s, root=document) => root.querySelector(s);
const $$ = (s, root=document) => [...root.querySelectorAll(s)];
const state = {token:'',userId:0,info:null,countries:[],country:null,categories:[],ranges:[],products:[],invoices:[],tab:'home',custom:null,loading:false};
const money = n => new Intl.NumberFormat('fa-IR').format(Number(n||0))+' تومان';
const esc = v => String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const tg = window.Telegram?.WebApp;
const toast = msg => {const el=$('#toast');el.textContent=msg;el.classList.add('show');clearTimeout(toast.t);toast.t=setTimeout(()=>el.classList.remove('show'),3200)};
async function request(path, opts={}) {
 const headers={'Content-Type':'application/json',...(opts.headers||{})};
 if(state.token) headers.Authorization='Bearer '+state.token;
 const res=await fetch(path,{...opts,headers});
 let data;try{data=await res.json()}catch{throw new Error('پاسخ سرور قابل‌خواندن نیست')}
 if(!res.ok || data.status===false || data.success===false) throw new Error(data.msg||data.message||'درخواست ناموفق بود');
 return data;
}
const get = (action, params={}) => request('../api/miniapp?'+new URLSearchParams({actions:action,...params}));
const post = (action, payload={}) => request('../api/miniapp',{method:'POST',body:JSON.stringify({actions:action,...payload})});
async function authenticate(){
 if(!tg || !tg.initData){$('#view').innerHTML='<div class="empty-state"><div class="empty-icon">⌁</div><h2>مینی‌اپ را از تلگرام باز کن</h2><p>برای حفظ امنیت حساب، ورود مستقیم از مرورگر مجاز نیست. از دکمه «فروشگاه» داخل ربات Dedicated Mini App استفاده کن.</p></div>';$('#helloName').textContent='ورود از تلگرام';return false}
 tg.ready();tg.expand();tg.setHeaderColor?.('#071426');tg.setBackgroundColor?.('#071426');
 const result=await request('../api/verify',{method:'POST',headers:{'X-Telegram-Init-Data':tg.initData},body:JSON.stringify({initData:tg.initData})});
 if(!result.status||!result.token) throw new Error(result.msg||'تأیید هویت انجام نشد');
 state.token=result.token;state.userId=tg.initDataUnsafe?.user?.id||0;
 return true;
}
function loading(text='در حال بارگذاری…'){return '<div class="loading"><i></i><span>'+esc(text)+'</span></div>'}
function setView(html){$('#view').innerHTML=html;wireView()}
function wireView(){
 $$('.country-card').forEach(el=>el.addEventListener('click',()=>selectCountry(el.dataset.id)));
 $$('.product-card').forEach(el=>el.addEventListener('click',()=>confirmProduct(el.dataset.id)));
 $('#customBuy')?.addEventListener('click',showCustomForm);
 $('#customCalc')?.addEventListener('click',calculateCustom);
 $('#customConfirm')?.addEventListener('click',confirmCustom);
 $$('.service-row').forEach(el=>el.addEventListener('click',()=>showService(el.dataset.username)));
 $('#copyInvite')?.addEventListener('click',()=>copyText($('#inviteLink')?.dataset.link||''));
 $('#modalClose')?.addEventListener('click',closeModal);
}
async function loadProfile(){
 const [profile,countries,invoices]=await Promise.all([get('user_info'),get('countries'),get('invoices',{page:1,limit:10})]);
 state.info=profile.obj||{};state.countries=countries.obj||[];state.invoices=invoices.obj||[];
 $('#helloName').textContent=tg?.initDataUnsafe?.user?.first_name||'کاربر Dedicated Mini App';
 $('#balanceTop').textContent=money(state.info.balance);
}
function home(){
 const active=state.invoices.length;
 setView('<div class="section-head"><div><span class="eyebrow">داشبورد شما</span><h2>خوش اومدی 👋</h2><p>همه‌چیز برای مدیریت سرویس‌هات آماده‌ست.</p></div></div>'+
 '<div class="quick-grid"><button class="quick-card blue" data-go="buy"><span>＋</span><b>خرید سرویس</b><small>انتخاب و فعال‌سازی</small></button><button class="quick-card mint" data-go="services"><span>▤</span><b>سرویس‌های من</b><small>وضعیت و جزئیات</small></button><button class="quick-card violet" data-go="account"><span>◉</span><b>حساب کاربری</b><small>موجودی و دعوت دوستان</small></button></div>'+
 '<div class="section-head compact"><div><h3>سرورهای قابل خرید</h3><p>برای شروع یک موقعیت انتخاب کن.</p></div><button class="text-btn" data-go="buy">همه سرورها ←</button></div>'+
 (state.countries.length?'<div class="country-grid">'+state.countries.slice(0,4).map(c=>'<button class="country-card" data-id="'+esc(c.id)+'"><span class="country-icon">◈</span><b>'+esc(c.name)+'</b><small>مشاهده پلن‌ها</small></button>').join('')+'</div>':'<div class="empty-inline">در حال حاضر سرور فروشی در دسترس نیست.</div>'));
 $$('[data-go]').forEach(b=>b.addEventListener('click',()=>activateTab(b.dataset.go)));
}
async function buyView(){
 setView(loading('در حال دریافت سرورها…'));
 const data=await get('countries');state.countries=data.obj||[];
 setView('<div class="section-head"><div><span class="eyebrow">STORE</span><h2>خرید سرویس</h2><p>موقعیت دلخواهت رو انتخاب کن.</p></div></div>'+
 (state.countries.length?'<div class="country-grid large">'+state.countries.map(c=>'<button class="country-card" data-id="'+esc(c.id)+'"><span class="country-icon">◈</span><b>'+esc(c.name)+'</b><small>مشاهده پلن‌ها ←</small></button>').join('')+'</div>':'<div class="empty-state"><h3>فعلاً سروری موجود نیست</h3><p>بعداً دوباره بررسی کن.</p></div>'));
}
async function selectCountry(id){
 state.country=state.countries.find(c=>String(c.id)===String(id));if(!state.country)return;
 setView(loading('در حال دریافت پلن‌های '+state.country.name+'…'));
 const [cats,ranges]=await Promise.all([get('categories',{country_id:id}),get('time_ranges',{country_id:id})]);
 state.categories=cats.obj||[];state.ranges=ranges.obj||[];
 await loadProducts();
}
async function loadProducts(category=0,days=0){
 setView(loading('در حال دریافت پلن‌ها…'));
 const params={country_id:state.country.id,category_id:category||0,time_range_day:days||0};
 const data=await get('services',params);state.products=data.obj||[];
 const filters=(state.categories.length?'<div class="chips"><button class="chip selected" data-filter-cat="0">همه</button>'+state.categories.map(c=>'<button class="chip" data-filter-cat="'+esc(c.id)+'">'+esc(c.name)+'</button>').join('')+'</div>':'')+
 (state.ranges.length?'<div class="chips subtle"><button class="chip selected" data-filter-day="0">همه مدت‌ها</button>'+state.ranges.map(r=>'<button class="chip" data-filter-day="'+esc(r.day)+'">'+esc(r.name)+'</button>').join('')+'</div>':'');
 setView('<button class="back-link" id="backCountries">← بازگشت به سرورها</button><div class="section-head"><div><span class="eyebrow">PLANS • '+esc(state.country.name)+'</span><h2>پلن مناسب خودت رو بردار</h2><p>قیمت و مشخصات هر سرویس شفاف نمایش داده می‌شه.</p></div></div>'+filters+
 (state.products.length?'<div class="product-list">'+state.products.map(p=>'<button class="product-card" data-id="'+esc(p.id)+'"><span class="product-symbol">✦</span><span class="product-info"><b>'+esc(p.name)+'</b><small>'+esc(p.traffic_gb==0?'حجم نامحدود':p.traffic_gb+' گیگابایت')+' · '+esc(p.time_days==0?'زمان نامحدود':p.time_days+' روز')+'</small>'+(p.description?'<small>'+esc(p.description)+'</small>':'')+'</span><span class="product-price">'+money(p.price)+'<small>خرید ←</small></span></button>').join('')+'</div>':'<div class="empty-inline">برای این فیلتر پلنی پیدا نشد.</div>')+
 (state.country.is_custom?'<button class="outline-wide" id="customBuy">＋ ساخت سرویس با حجم و زمان دلخواه</button>':''));
 $('#backCountries')?.addEventListener('click',buyView);
 $$('[data-filter-cat]').forEach(b=>b.addEventListener('click',()=>loadProducts(b.dataset.filterCat,$('[data-filter-day].selected')?.dataset.filterDay||0)));
 $$('[data-filter-day]').forEach(b=>b.addEventListener('click',()=>loadProducts($('[data-filter-cat].selected')?.dataset.filterCat||0,b.dataset.filterDay)));
}
function confirmProduct(id){
 const p=state.products.find(x=>String(x.id)===String(id));if(!p)return;
 openModal('<span class="eyebrow">تأیید سفارش</span><h2>'+esc(p.name)+'</h2><div class="order-summary"><div><span>حجم</span><b>'+esc(p.traffic_gb==0?'نامحدود':p.traffic_gb+' GB')+'</b></div><div><span>مدت</span><b>'+esc(p.time_days==0?'نامحدود':p.time_days+' روز')+'</b></div><div><span>مبلغ</span><b>'+money(p.price)+'</b></div></div><label class="field-label">نام کاربری دلخواه (اختیاری)<input id="buyUsername" maxlength="32" placeholder="مثلاً my_username"></label><label class="field-label">توضیحات (اختیاری)<input id="buyNote" maxlength="100" placeholder="یادداشت سفارش"></label><button class="primary-btn full" id="purchaseNow">پرداخت از کیف پول و فعال‌سازی</button><p class="tiny-note">با تأیید، مبلغ از موجودی کیف پول کسر می‌شود.</p>');
 $('#purchaseNow').addEventListener('click',()=>purchase({country_id:state.country.id,service_id:p.id,custom_username:$('#buyUsername').value.trim(),custom_note:$('#buyNote').value.trim()}));
}
function showCustomForm(){
 openModal('<span class="eyebrow">CUSTOM PLAN</span><h2>سرویس دلخواهت رو بساز</h2><label class="field-label">حجم (GB)<input id="customGb" type="number" min="1" value="30"></label><label class="field-label">مدت (روز)<input id="customDays" type="number" min="1" value="30"></label><div id="customPrice" class="price-preview">برای محاسبه قیمت، بررسی رو بزن.</div><button class="outline-wide" id="customCalc">محاسبه قیمت</button><button class="primary-btn full" id="customConfirm" disabled>تأیید و خرید</button>');
}
async function calculateCustom(){
 const gb=Number($('#customGb').value),days=Number($('#customDays').value);if(gb<1||days<1){toast('حجم و مدت معتبر وارد کن');return}
 try{const r=await get('custom_price',{country_id:state.country.id,traffic_gb:gb,time_days:days});const o=r.obj||{};if(o.price===false){toast('خرید دلخواه برای این سرور فعال نیست');return}if(gb<o.traffic_min||gb>o.traffic_max||days<o.time_min||days>o.time_max){toast('مقدار واردشده خارج از محدوده مجاز است');return}state.custom={traffic_gb:gb,time_days:days,price:o.price};$('#customPrice').textContent='مبلغ نهایی: '+money(o.price);$('#customConfirm').disabled=false}catch(e){toast(e.message)}
}
function confirmCustom(){if(!state.custom)return;closeModal();purchase({country_id:state.country.id,custom_service:state.custom})}
async function purchase(payload){
 const btn=$('#purchaseNow')||$('#customConfirm');if(btn){btn.disabled=true;btn.textContent='در حال ثبت سفارش…'}
 try{const r=await post('purchase',payload);closeModal();toast('سرویس با موفقیت فعال شد 🎉');await loadProfile();activateTab('services');if(r.order_id)showService(r.service?.username||'');}
 catch(e){toast(e.message);if(btn){btn.disabled=false;btn.textContent='تلاش دوباره'}}
}
async function servicesView(){
 setView(loading('در حال دریافت سرویس‌های شما…'));
 const r=await get('invoices',{page:1,limit:10});state.invoices=r.obj||[];
 setView('<div class="section-head"><div><span class="eyebrow">MY SERVICES</span><h2>سرویس‌های من</h2><p>روی هر سرویس بزن تا جزئیات و لینک اتصال رو ببینی.</p></div></div>'+
 (state.invoices.length?'<div class="service-list">'+state.invoices.map(x=>'<button class="service-row" data-username="'+esc(x.username)+'"><span class="service-icon">⌁</span><span><b>'+esc(x.note||x.username)+'</b><small>'+esc(x.username)+'</small></span><span class="status '+(x.status==='active'?'online':'')+'">'+esc(x.status==='active'?'فعال':x.status)+'</span><span class="arrow">←</span></button>').join('')+'</div>':'<div class="empty-state"><div class="empty-icon">▤</div><h3>هنوز سرویسی نداری</h3><p>اولین سرویس خودت رو همین الان تهیه کن.</p><button class="primary-btn" id="emptyBuy">مشاهده پلن‌ها</button></div>'));
 $('#emptyBuy')?.addEventListener('click',()=>activateTab('buy'));
}
async function showService(username){
 if(!username){activateTab('services');return}
 openModal(loading('در حال دریافت اطلاعات سرویس…'));
 try{
  const r=await get('service',{username});
  const o=r.obj||{};
  const configs=o.service_output||[];
  const profiles=o.openvpn_profiles||{};
  const profileKeys=Object.keys(profiles).filter(k=>['udp','tcp'].includes(k)&&typeof profiles[k]==='string'&&profiles[k].trim()!=='');
  const links=Array.isArray(configs)?configs.map(c=>'<div class="config-item"><span>'+esc(c.type==='link'?'لینک سابسکریپشن':c.type==='config'?'کانفیگ':'اطلاعات اتصال')+'</span><button class="copy-btn" data-copy="'+esc(c.value)+'">کپی</button><code>'+esc(c.value)+'</code></div>').join(''):'';
  const profilesHtml=profileKeys.length?'<div class="config-item"><b>دانلود کانفیگ OpenVPN</b><div class="chips">'+profileKeys.map(k=>'<button class="chip" data-profile="'+k+'">دانلود '+k.toUpperCase()+'</button>').join('')+'</div></div>':'';
  const credentials=o.openvpn_username?'<div class="config-item"><b>نام کاربری OpenVPN</b><code>'+esc(o.openvpn_username)+'</code><button class="copy-btn" data-copy="'+esc(o.openvpn_username)+'">کپی</button><b>رمز عبور</b><code>'+esc(o.openvpn_password||'')+'</code><button class="copy-btn" data-copy="'+esc(o.openvpn_password||'')+'">کپی</button></div>':'';
  $('#modalBody').innerHTML='<span class="eyebrow">SERVICE DETAILS</span><h2>'+esc(o.product_name||username)+'</h2><div class="order-summary"><div><span>کاربر</span><b>'+esc(o.username||username)+'</b></div><div><span>وضعیت</span><b>'+esc(o.status||'—')+'</b></div><div><span>مصرف</span><b>'+esc(o.used_traffic_gb||0)+' / '+esc(o.total_traffic_gb||0)+' GB</b></div><div><span>اعتبار تا</span><b>'+esc(o.expiration_time||'—')+'</b></div></div>'+credentials+profilesHtml+(links||'<p class="tiny-note">لینک اتصال در دسترس نیست.</p>')+'<button class="outline-wide" id="serviceDelete" style="border-color:#b94b60;color:#e58b9b;margin-top:12px">🗑️ حذف سرویس</button><button class="outline-wide" id="serviceDone">بستن</button>';
  $('[data-copy]').forEach(b=>b.addEventListener('click',()=>copyText(b.dataset.copy)));
  $$('[data-profile]').forEach(b=>b.addEventListener('click',()=>{
   const proto=b.dataset.profile, content=profiles[proto];
   if(!content)return;
   const blob=new Blob([content],{type:'application/x-openvpn-profile'});
   const url=URL.createObjectURL(blob);
   const a=document.createElement('a');a.href=url;a.download=(o.openvpn_username||username)+'-'+proto.toUpperCase()+'.ovpn';
   document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),1500);
  }));
  $('#serviceDone').addEventListener('click',closeModal);
  $('#serviceDelete').addEventListener('click',async()=>{
   if(!confirm('سرویس به‌صورت دائمی از پنل حذف شود؟ این عملیات قابل بازگشت نیست.'))return;
   const btn=$('#serviceDelete');btn.disabled=true;btn.textContent='در حال حذف…';
   try{const result=await post('delete_service',{username});toast(result.msg||'سرویس حذف شد');closeModal();await loadProfile();await servicesView()}
   catch(e){toast(e.message);btn.disabled=false;btn.textContent='🗑️ حذف سرویس'}
  });
 }catch(e){$('#modalBody').innerHTML='<h3>خطا در دریافت سرویس</h3><p>'+esc(e.message)+'</p>'}
}
function accountView(){
 const i=state.info||{};const link='https://t.me/share/url?url='+encodeURIComponent('https://t.me/'+(tg?.initDataUnsafe?.user?.username||''));
 setView('<div class="section-head"><div><span class="eyebrow">MY ACCOUNT</span><h2>حساب کاربری</h2><p>اطلاعات و وضعیت حساب تو.</p></div></div><div class="balance-card"><small>موجودی کیف پول</small><strong>'+money(i.balance)+'</strong><span>پرداخت سرویس‌ها از موجودی حساب انجام می‌شود.</span></div><div class="account-grid"><div><small>تعداد سفارش‌ها</small><b>'+esc(i.count_order||0)+'</b></div><div><small>پرداخت‌های موفق</small><b>'+esc(i.count_payment||0)+'</b></div><div><small>سطح حساب</small><b>'+esc(i.group_type||'کاربر')+'</b></div><div><small>عضویت از</small><b>'+esc(i.time_join||'—')+'</b></div></div><div class="invite-card"><b>دوستاتو دعوت کن</b><p>کد دعوت اختصاصی: <strong>'+esc(i.codeInvitation||'—')+'</strong></p><button class="outline-wide" id="copyInvite">اشتراک‌گذاری کد دعوت</button></div>');
 $('#copyInvite')?.addEventListener('click',()=>copyText(String(i.codeInvitation||'')));
}
function activateTab(tab){
 state.tab=tab;$$('.tab').forEach(b=>b.classList.toggle('active',b.dataset.tab===tab));
 if(tab==='home')home();else if(tab==='buy')buyView().catch(e=>toast(e.message));else if(tab==='services')servicesView().catch(e=>toast(e.message));else accountView();
}
function openModal(html){$('#modalBody').innerHTML=html;$('#modal').classList.remove('hidden');wireView();$('#modalClose').onclick=closeModal}
function closeModal(){$('#modal').classList.add('hidden')}
async function copyText(t){try{await navigator.clipboard.writeText(t);toast('کپی شد')}catch{toast('امکان کپی خودکار نیست؛ متن را انتخاب کن')}}
$('#refreshBtn').addEventListener('click',async()=>{try{await loadProfile();activateTab(state.tab);toast('به‌روزرسانی شد')}catch(e){toast(e.message)}});
$$('.tab').forEach(b=>b.addEventListener('click',()=>activateTab(b.dataset.tab)));
(async()=>{try{const ok=await authenticate();if(!ok)return;await loadProfile();activateTab('home')}catch(e){$('#view').innerHTML='<div class="empty-state"><div class="empty-icon">!</div><h2>اتصال برقرار نشد</h2><p>'+esc(e.message)+'</p><button class="primary-btn" onclick="location.reload()">تلاش دوباره</button></div>';toast(e.message)}})();
})();