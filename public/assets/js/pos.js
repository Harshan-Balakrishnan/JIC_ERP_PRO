function esc(v){return String(v??'').replace(/[&<>'"`=\/]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;','`':'&#96;','=':'&#61;','/':'&#47;'}[c]));}
let products=[],cart=[]; let pendingSale=null, sending=false;
const pendingKey='jic-pos-pending-v1:'+String($('#cashierId').val());
try { const saved=sessionStorage.getItem(pendingKey); if(saved) pendingSale=JSON.parse(saved); } catch { pendingSale=null; }
function saleUi(message=''){ const locked=Boolean(pendingSale); $('#completeSale').prop('disabled',sending).text(sending?'Checking sale…':locked?'Retry pending sale':'Complete Sale'); $('#discount,#paid,#payment').prop('disabled',locked); $('#saleStatus').text(message||(locked?'A sale is awaiting confirmation. Retry the same request before creating a new invoice.':'')); $('#cartTable input,#cartTable button').prop('disabled',locked); } function money(n){return 'Rs. '+Number(n||0).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2});}
function loadProducts(q=''){$.getJSON('../api/pos/products.php',{q:q},function(res){products=res.data||[];let rows='';products.forEach(p=>{const id=Number(p.id); const stock=Number(p.current_stock||0); rows+=`<tr><td>${p.image_path?`<img src="../api/products/image.php?id=${id}" alt="" style="width:42px;height:42px;object-fit:cover;border-radius:8px" onerror="this.outerHTML='🍦'">`:'🍦'}</td><td>${esc(window.jicLocalizedProductName?window.jicLocalizedProductName(p):p.product_name)}</td><td>${esc(p.category_name)}</td><td>${money(p.price)}</td><td>${stock}</td><td><button class="btn btn-sm btn-primary" onclick="addCart(${id})" ${stock<=0?'disabled':''}>Add</button></td></tr>`});$('#productTable').html(rows||'<tr><td colspan="6" class="text-center">No products</td></tr>');});}
function addCart(id){if(pendingSale||sending)return;const p=products.find(x=>Number(x.id)===Number(id)); if(!p)return; const existing=cart.find(i=>i.stock_id===Number(id)); if(existing){changeQty(id,existing.qty+1);return;} cart.push({stock_id:Number(p.id),name:(window.jicLocalizedProductName?window.jicLocalizedProductName(p):p.product_name),product:p,price:Number(p.price),stock:Number(p.current_stock),qty:1}); renderCart();}
function removeCart(id){if(pendingSale||sending)return;cart=cart.filter(i=>i.stock_id!==Number(id));renderCart();}
function changeQty(id,val){if(pendingSale||sending)return;let item=cart.find(i=>i.stock_id===Number(id)); if(!item)return; let qty=parseInt(val)||1; if(qty<1)qty=1; if(qty>item.stock){alert('Not enough stock'); qty=item.stock;} item.qty=qty; renderCart();}
function totals(){let sub=cart.reduce((s,i)=>s+(i.price*i.qty),0); let dis=Number($('#discount').val()||0); if(dis<0) dis=0; if(dis>sub) dis=sub; return {sub:sub, dis:dis, total:sub-dis};}
function renderCart(){let rows='';cart.forEach(i=>{rows+=`<tr><td>${esc(i.name)}<br><small>${money(i.price)}</small></td><td><input class="form-control form-control-sm" type="number" min="1" max="${Number(i.stock)}" value="${Number(i.qty)}" onchange="changeQty(${Number(i.stock_id)},this.value)"></td><td>${money(i.price*i.qty)}</td><td><button class="btn btn-sm btn-danger" onclick="removeCart(${Number(i.stock_id)})">X</button></td></tr>`});$('#cartTable').html(rows||'<tr><td colspan="4" class="text-center">Cart empty</td></tr>');const t=totals();$('#subtotal').text(money(t.sub));$('#total').text(money(t.total));saleUi();}
$('#searchProduct').on('keyup',function(){loadProducts(this.value);}); $('#discount').on('input',renderCart);
$('#completeSale').on('click',function(){
  if(sending)return;
  if(!pendingSale){
    if(cart.length===0){alert('Add products first');return;}
    if(!globalThis.crypto?.randomUUID){saleUi('Secure browser context required before recording a sale.');return;}
    const t=totals();
    const payload={request_id:crypto.randomUUID(),items:cart.map(i=>({stock_id:i.stock_id,qty:i.qty})),discount_amount:t.dis,paid_amount:Number($('#paid').val()||0),payment_method:$('#payment').val()};
    try { sessionStorage.setItem(pendingKey,JSON.stringify(payload)); pendingSale=payload; }
    catch { saleUi('Cannot safely save the pending sale in this browser. Resolve storage access before retrying.'); return; }
  }
  sending=true;saleUi('Submitting the saved request. Do not close this tab.');
  const payload={...pendingSale,csrf_token:$('#csrf').val()};
  $.ajax({url:'../api/pos/create_sale.php',type:'POST',data:JSON.stringify(payload),contentType:'application/json',headers:{'X-CSRF-Token':$('#csrf').val()},dataType:'json',
    success:function(res){
      if(res?.status!=='success'||!res.invoice_no){saleUi('Unconfirmed response. Retry this same sale.');return;}
      try { sessionStorage.removeItem(pendingKey); }
      catch { saleUi('Sale confirmed, but pending record could not be cleared. Retry to retrieve the same invoice.');return; }
      pendingSale=null;cart=[];$('#discount').val(0);$('#paid').val(0);renderCart();loadProducts($('#searchProduct').val());
      alert('Sale confirmed. Invoice: '+res.invoice_no+(res.change_amount>0?' | Change: '+money(res.change_amount):''));
    },
    error:function(xhr){
      const res=xhr.responseJSON;
      if(xhr.status===422 && res?.definitive===true){
        try { sessionStorage.removeItem(pendingKey);pendingSale=null; } catch {}
        saleUi(res.message||'Sale rejected. Correct the invoice.');
      } else {
        saleUi('Sale not confirmed. Retry this same request or ask the owner to reconcile before opening a new invoice.');
      }
    },
    complete:function(){sending=false;$('#completeSale').prop('disabled',false).text(pendingSale?'Retry pending sale':'Complete Sale');$('#discount,#paid,#payment,#cartTable input,#cartTable button').prop('disabled',Boolean(pendingSale));}
  });
});
loadProducts(); renderCart();

window.addEventListener('storage',function(e){if(e.key==='jic-ui-language'){loadProducts($('#searchProduct').val());cart.forEach(i=>{const p=products.find(x=>Number(x.id)===Number(i.stock_id));if(p)i.name=window.jicLocalizedProductName?window.jicLocalizedProductName(p):p.product_name;});renderCart();}});

window.addEventListener('jic-language-change',function(){loadProducts($('#searchProduct').val());cart.forEach(i=>{const p=products.find(x=>Number(x.id)===Number(i.stock_id));if(p)i.name=window.jicLocalizedProductName?window.jicLocalizedProductName(p):p.product_name;});renderCart();});
