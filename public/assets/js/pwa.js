(() => {
  'use strict';
  let deferredPrompt = null;
  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;

  function addStatusBanner() {
    const el = document.createElement('div');
    el.id = 'pwaNetworkStatus';
    el.setAttribute('role', 'status');
    Object.assign(el.style, {position:'fixed',top:'0',left:'0',right:'0',zIndex:'99999',padding:'8px 12px',textAlign:'center',fontWeight:'700',display:'none'});
    document.body.appendChild(el);
    const update = () => {
      if (navigator.onLine) { el.style.display='none'; }
      else { el.textContent='Offline — transactions are disabled until the connection returns.'; el.style.background='#b42318'; el.style.color='#fff'; el.style.display='block'; }
    };
    window.addEventListener('online', update);
    window.addEventListener('offline', update);
    update();
  }

  function createInstallButton() {
    if (isStandalone || document.getElementById('janushanInstallButton')) return;
    const btn = document.createElement('button');
    btn.id = 'janushanInstallButton';
    btn.type = 'button';
    btn.textContent = 'Install Mobile App';
    btn.setAttribute('aria-label', 'Install JIC ERP PRO mobile app');
    Object.assign(btn.style, {position:'fixed',right:'16px',bottom:'16px',zIndex:'99998',border:'0',borderRadius:'999px',padding:'12px 18px',background:'#0b2e4f',color:'#fff',fontWeight:'700',boxShadow:'0 8px 24px rgba(0,0,0,.24)',display:'none'});
    btn.addEventListener('click', async () => {
      if (deferredPrompt) {
        deferredPrompt.prompt();
        await deferredPrompt.userChoice;
        deferredPrompt = null;
        btn.style.display='none';
        return;
      }
      const isiOS = /iphone|ipad|ipod/i.test(navigator.userAgent);
      alert(isiOS ? 'On iPhone/iPad: tap Share, then Add to Home Screen.' : 'Open the browser menu and choose Install app or Add to Home screen.');
    });
    document.body.appendChild(btn);
    const isiOS = /iphone|ipad|ipod/i.test(navigator.userAgent);
    if (isiOS && !isStandalone) btn.style.display='block';
    window.addEventListener('beforeinstallprompt', event => {
      event.preventDefault();
      deferredPrompt = event;
      btn.style.display='block';
    });
    window.addEventListener('appinstalled', () => { btn.style.display='none'; deferredPrompt=null; });
  }


  // Lightweight offline-capable UI language preference (English / Tamil / Sinhala).
  // Only interface copy is translated; product/customer/employee data is never rewritten.
  const uiTranslations = {
    ta: {
      'Product name':'தயாரிப்பு பெயர்','Search product':'தயாரிப்பைத் தேடு','Add':'சேர்','Stock':'சரக்கு','Reorder':'மீண்டும் ஆர்டர்','Current stock':'தற்போதைய இருப்பு','No products':'தயாரிப்புகள் இல்லை','Cart empty':'வண்டி காலியாக உள்ளது','Complete Sale':'விற்பனையை முடி','Select Product':'தயாரிப்பைத் தேர்ந்தெடுக்கவும்','Total Products':'மொத்த தயாரிப்புகள்','Total Stock Value':'மொத்த சரக்கு மதிப்பு','Low Stock':'குறைந்த சரக்கு','Active Users':'செயலில் உள்ள பயனர்கள்','Low Stock Products':'குறைந்த சரக்கு தயாரிப்புகள்','Owner Control':'உரிமையாளர் கட்டுப்பாடு','Monitor Nelukkulam shop and Vavuniya factory from Colombo.':'கொழும்பிலிருந்து நெலுக்குளம் கடை மற்றும் வவுனியா தொழிற்சாலையை கண்காணிக்கவும்.','Production':'உற்பத்தி','POS Billing':'விற்பனை பில்லிங்','Daily Sales Report':'தினசரி விற்பனை அறிக்கை','Owner Mobile Dashboard':'உரிமையாளர் மொபைல் பலகை','Daily Closing':'தினசரி முடிப்பு','Cashier Shifts':'காசாளர் பணி நேரங்கள்','Audit Trail':'தணிக்கை பதிவு','Low':'குறைவு','No low stock products':'குறைந்த சரக்கு தயாரிப்புகள் இல்லை','Dashboard':'முகப்புப்பலகை','Inventory':'சரக்கு','Inventory Management':'சரக்கு மேலாண்மை','Product Management':'தயாரிப்பு மேலாண்மை','Manage Products / Edit / Photos':'தயாரிப்புகளை நிர்வகி / திருத்து / படங்கள்','Add New Product':'புதிய தயாரிப்பைச் சேர்','Add Product':'தயாரிப்பைச் சேர்','Edit Product':'தயாரிப்பைத் திருத்து','Edit':'திருத்து','Save changes':'மாற்றங்களைச் சேமி','Save Product':'தயாரிப்பைச் சேமி','Cancel':'ரத்து செய்','Refresh':'புதுப்பி','Refresh list':'பட்டியலைப் புதுப்பி','Search product, barcode or category':'தயாரிப்பு, பார்கோடு அல்லது வகையைத் தேடு','Product':'தயாரிப்பு','Photo':'படம்','Category':'வகை','Barcode / code':'பார்கோடு / குறியீடு','Selling price (LKR)':'விற்பனை விலை (LKR)','Unit cost (LKR)':'ஒரு அலகின் செலவு (LKR)','Reorder level':'மீண்டும் ஆர்டர் செய்ய வேண்டிய அளவு','Status':'நிலை','Active':'செயலில்','Inactive':'செயலற்றது','Current stock (read-only)':'தற்போதைய இருப்பு (மாற்ற முடியாது)','Product photo (JPG, PNG, WEBP; max 2 MB)':'தயாரிப்பு படம் (JPG, PNG, WEBP; அதிகபட்சம் 2 MB)','No photo uploaded yet.':'இன்னும் படம் பதிவேற்றப்படவில்லை.','Leave blank to keep the current photo.':'தற்போதைய படத்தை வைத்திருக்க காலியாக விடவும்.','Stock quantities are changed only through inventory movements.':'சரக்கு அளவுகளை சரக்கு இயக்கம் மூலமாக மட்டுமே மாற்றவும்.','Stock in, stock out, damage, expiry, reorder alerts, valuation':'சரக்கு வரவு, வெளியேற்றம், சேதம், காலாவதி, மறுஆர்டர் எச்சரிக்கைகள், மதிப்பீடு','New Stock Movement':'புதிய சரக்கு இயக்கம்','Stock List':'சரக்கு பட்டியல்','Total Stock Value':'மொத்த சரக்கு மதிப்பு','Total Units':'மொத்த அலகுகள்','Low Stock Items':'குறைந்த சரக்கு பொருட்கள்','Search product':'தயாரிப்பைத் தேடு','POS Billing':'விற்பனை பில்லிங்','Current Invoice':'தற்போதைய விலைப்பட்டியல்','Complete Sale':'விற்பனையை முடி','Subtotal:':'இடைமொத்தம்:','Total:':'மொத்தம்:','Discount':'தள்ளுபடி','Paid Amount':'செலுத்திய தொகை','Payment':'கட்டணம்','Cash':'பணம்','Sales':'விற்பனைகள்','Production':'உற்பத்தி','Purchases':'கொள்முதல்','Suppliers':'வழங்குநர்கள்','Customers':'வாடிக்கையாளர்கள்','Expenses':'செலவுகள்','Employees':'பணியாளர்கள்','Reports':'அறிக்கைகள்','Logout':'வெளியேறு','Loading products…':'தயாரிப்புகள் ஏற்றப்படுகின்றன…','No products found.':'தயாரிப்புகள் கிடைக்கவில்லை.','No inventory found':'சரக்கு கிடைக்கவில்லை','Install Mobile App':'மொபைல் செயலியை நிறுவு','English':'ஆங்கிலம்','Tamil':'தமிழ்','Sinhala':'சிங்களம்','Language':'மொழி','Price':'விலை','Cost':'செலவு','Stock':'சரக்கு','Open POS Billing':'POS விற்பனையைத் திற','Daily Sales Report':'தினசரி விற்பனை அறிக்கை','Daily Closing':'தினசரி முடிப்பு','Alerts':'எச்சரிக்கைகள்','Audit Trail':'தணிக்கை பதிவு','Authorized Product & Stock Entry':'அங்கீகரிக்கப்பட்ட தயாரிப்பு மற்றும் சரக்கு பதிவு'
    },
    si: {
      'Product name':'නිෂ්පාදන නම','Search product':'නිෂ්පාදනය සොයන්න','Add':'එක් කරන්න','Stock':'තොගය','Reorder':'නැවත ඇණවුම්','Current stock':'වත්මන් තොගය','No products':'නිෂ්පාදන නැත','Cart empty':'කරත්තය හිස්ය','Complete Sale':'විකිණීම අවසන් කරන්න','Select Product':'නිෂ්පාදනය තෝරන්න','Total Products':'මුළු නිෂ්පාදන','Total Stock Value':'මුළු තොග වටිනාකම','Low Stock':'අඩු තොග','Active Users':'සක්‍රීය පරිශීලකයින්','Low Stock Products':'අඩු තොග නිෂ්පාදන','Owner Control':'හිමිකරු පාලනය','Monitor Nelukkulam shop and Vavuniya factory from Colombo.':'කොළඹ සිට නෙලුක්කුලම වෙළඳසැල සහ වවුනියා කර්මාන්තශාලාව නිරීක්ෂණය කරන්න.','Production':'නිෂ්පාදනය','POS Billing':'විකුණුම් බිල්පත්','Daily Sales Report':'දෛනික විකුණුම් වාර්තාව','Owner Mobile Dashboard':'හිමිකරුගේ ජංගම පුවරුව','Daily Closing':'දෛනික අවසන් කිරීම','Cashier Shifts':'මුදල් අයකැමි සේවා මුර','Audit Trail':'විගණන සටහන','Low':'අඩු','No low stock products':'අඩු තොග නිෂ්පාදන නැත','Dashboard':'ප්‍රධාන පුවරුව','Inventory':'තොග','Inventory Management':'තොග කළමනාකරණය','Product Management':'නිෂ්පාදන කළමනාකරණය','Manage Products / Edit / Photos':'නිෂ්පාදන කළමනාකරණය / සංස්කරණය / ඡායාරූප','Add New Product':'නව නිෂ්පාදනයක් එක් කරන්න','Add Product':'නිෂ්පාදනය එක් කරන්න','Edit Product':'නිෂ්පාදනය සංස්කරණය කරන්න','Edit':'සංස්කරණය','Save changes':'වෙනස්කම් සුරකින්න','Save Product':'නිෂ්පාදනය සුරකින්න','Cancel':'අවලංගු කරන්න','Refresh':'නැවුම් කරන්න','Refresh list':'ලැයිස්තුව නැවුම් කරන්න','Search product, barcode or category':'නිෂ්පාදනය, බාර්කෝඩ් හෝ කාණ්ඩය සොයන්න','Product':'නිෂ්පාදනය','Photo':'ඡායාරූපය','Category':'කාණ්ඩය','Barcode / code':'බාර්කෝඩ් / කේතය','Selling price (LKR)':'විකුණුම් මිල (LKR)','Unit cost (LKR)':'ඒකක පිරිවැය (LKR)','Reorder level':'නැවත ඇණවුම් මට්ටම','Status':'තත්ත්වය','Active':'සක්‍රීය','Inactive':'අක්‍රීය','Current stock (read-only)':'වත්මන් තොගය (කියවීමට පමණි)','Product photo (JPG, PNG, WEBP; max 2 MB)':'නිෂ්පාදන ඡායාරූපය (JPG, PNG, WEBP; උපරිම 2 MB)','No photo uploaded yet.':'තවම ඡායාරූපයක් උඩුගත කර නැත.','Leave blank to keep the current photo.':'දැනට ඇති ඡායාරූපය තබා ගැනීමට හිස්ව තබන්න.','Stock quantities are changed only through inventory movements.':'තොග ප්‍රමාණ වෙනස් කළ යුත්තේ තොග චලනයන් හරහා පමණි.','Stock in, stock out, damage, expiry, reorder alerts, valuation':'තොග ඇතුළත් කිරීම, පිට කිරීම, හානි, කල් ඉකුත්වීම, නැවත ඇණවුම් ඇඟවීම්, වටිනාකම','New Stock Movement':'නව තොග චලනය','Stock List':'තොග ලැයිස්තුව','Total Stock Value':'මුළු තොග වටිනාකම','Total Units':'මුළු ඒකක','Low Stock Items':'අඩු තොග අයිතම','Search product':'නිෂ්පාදනය සොයන්න','POS Billing':'විකුණුම් බිල්පත්','Current Invoice':'වත්මන් ඉන්වොයිසිය','Complete Sale':'විකිණීම අවසන් කරන්න','Subtotal:':'උප එකතුව:','Total:':'එකතුව:','Discount':'වට්ටම','Paid Amount':'ගෙවූ මුදල','Payment':'ගෙවීම','Cash':'මුදල්','Sales':'විකුණුම්','Production':'නිෂ්පාදනය','Purchases':'මිලදී ගැනීම්','Suppliers':'සැපයුම්කරුවන්','Customers':'ගනුදෙනුකරුවන්','Expenses':'වියදම්','Employees':'සේවකයින්','Reports':'වාර්තා','Logout':'ඉවත් වන්න','Loading products…':'නිෂ්පාදන පූරණය වෙමින්…','No products found.':'නිෂ්පාදන හමු නොවීය.','No inventory found':'තොග හමු නොවීය','Install Mobile App':'ජංගම යෙදුම ස්ථාපනය කරන්න','English':'ඉංග්‍රීසි','Tamil':'දෙමළ','Sinhala':'සිංහල','Language':'භාෂාව','Price':'මිල','Cost':'පිරිවැය','Stock':'තොගය','Open POS Billing':'POS විවෘත කරන්න','Daily Sales Report':'දෛනික විකුණුම් වාර්තාව','Daily Closing':'දෛනික අවසන් කිරීම','Alerts':'ඇඟවීම්','Audit Trail':'විගණන සටහන','Authorized Product & Stock Entry':'අවසර ලත් නිෂ්පාදන සහ තොග ඇතුළත් කිරීම'
    }
  };
  const jicOriginalTextNodes = new WeakMap();
  function currentUiLanguage(){const l=localStorage.getItem('jic-ui-language');return ['ta','si'].includes(l)?l:'en';}
  function translateUiText(lang){
    const dict=uiTranslations[lang]||{};
    document.documentElement.lang=lang==='ta'?'ta':lang==='si'?'si':'en';
    const walker=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT,{acceptNode(node){if(!node.nodeValue||!node.nodeValue.trim()||node.parentElement?.closest('#jicLanguageControl,script,style,textarea,code,pre,input,select'))return NodeFilter.FILTER_REJECT;return NodeFilter.FILTER_ACCEPT;}});
    let node;while((node=walker.nextNode())){if(!jicOriginalTextNodes.has(node))jicOriginalTextNodes.set(node,node.nodeValue);const original=jicOriginalTextNodes.get(node);const trimmed=original.trim();const translated=dict[trimmed];if(lang==='en'){if(node.nodeValue!==original)node.nodeValue=original;}else if(translated){node.nodeValue=original.replace(trimmed,translated);}}
    document.querySelectorAll('[placeholder],[title],[aria-label]').forEach(el=>{for(const attr of ['placeholder','title','aria-label']){if(!el.hasAttribute(attr))continue;const originalKey='data-jic-original-'+attr;if(!el.hasAttribute(originalKey))el.setAttribute(originalKey,el.getAttribute(attr));const original=el.getAttribute(originalKey);el.setAttribute(attr,lang==='en'?original:(dict[original]||original));}});
    const sel=document.getElementById('jicLanguageSelect');if(sel&&sel.value!==lang)sel.value=lang;
  }
  function addLanguageControl(){if(document.getElementById('jicLanguageControl'))return;const wrap=document.createElement('label');wrap.id='jicLanguageControl';wrap.setAttribute('aria-label','Language');wrap.innerHTML='<span>🌐</span><select id="jicLanguageSelect" aria-label="Language"><option value="en">English</option><option value="ta">தமிழ்</option><option value="si">සිංහල</option></select>';Object.assign(wrap.style,{position:'fixed',left:'14px',bottom:'14px',zIndex:'99997',display:'flex',alignItems:'center',gap:'6px',padding:'7px 10px',background:'#fff',color:'#13213a',border:'1px solid #ccd5e2',borderRadius:'12px',boxShadow:'0 5px 18px rgba(0,0,0,.18)',fontSize:'13px'});const sel=wrap.querySelector('select');Object.assign(sel.style,{border:'0',background:'transparent',color:'#13213a',fontWeight:'700',outline:'none',maxWidth:'125px'});sel.value=currentUiLanguage();sel.addEventListener('change',()=>{localStorage.setItem('jic-ui-language',sel.value);translateUiText(sel.value);window.dispatchEvent(new CustomEvent('jic-language-change',{detail:{language:sel.value}}));});document.body.appendChild(wrap);translateUiText(currentUiLanguage());const observer=new MutationObserver(()=>{if(!document.body.dataset.jicTranslating){document.body.dataset.jicTranslating='1';requestAnimationFrame(()=>{translateUiText(currentUiLanguage());delete document.body.dataset.jicTranslating;});}});observer.observe(document.body,{childList:true,subtree:true});}

  // Product display names follow the selected UI language; English remains canonical.
  window.jicLocalizedProductName = function(product) {
    if (!product) return '';
    const lang = currentUiLanguage();
    if (lang === 'ta' && String(product.product_name_ta || '').trim()) return product.product_name_ta;
    if (lang === 'si' && String(product.product_name_si || '').trim()) return product.product_name_si;
    return product.product_name || '';
  };
  window.jicUiLanguage = currentUiLanguage;

  document.addEventListener('DOMContentLoaded', () => {
    addStatusBanner();
    addLanguageControl();
    createInstallButton();
    if ('serviceWorker' in navigator && window.isSecureContext) {
      navigator.serviceWorker.register('service-worker.js', {scope:'./'}).catch(err => console.error('PWA registration failed', err));
    }
  });
})();
