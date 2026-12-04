function esc(v){return String(v??'').replace(/[&<>'"`=\/]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;','`':'&#96;','=':'&#61;','/':'&#47;'}[c]));}
function money(v){return v===null||v===undefined||v===''||!Number.isFinite(Number(v))?'Not available':'Rs. '+Number(v).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2})}
function row(title,value,sub){return `<div class="col-6 col-lg-3"><div class="mobile-kpi"><div class="text-muted small">${esc(title)}</div><h2>${esc(value)}</h2><div class="small text-muted">${esc(sub||'')}</div></div></div>`}
let request=null, requestToken=0;
function clearOwner(){ $('#kpis,#branchList,#vanList,#lowStockList,#alertList,#radarCards').empty(); }
function loadOwner(){
  const token=++requestToken;
  if(request)request.abort();
  clearOwner();$('#refreshOwner').prop('disabled',true);$('#ownerRefresh').text('Loading verified records…');
  request=$.getJSON('../api/owner/dashboard.php',{date:$('#dashDate').val()})
    .done(r=>{
      if(token!==requestToken)return;
      if(r.status!=='success'){clearOwner();$('#ownerRefresh').text('Records unavailable. Retry the refresh.');return;}
      const s=r.sales||{},e=r.expenses||{},p=r.estimated_profit||{};
      $('#kpis').html(row('Net sales',money(s.net_sales),'Invoices '+(s.invoices??'unavailable'))+
        row('Cash-method sales',money(s.cash_sales),'Sales value, not cash counted')+
        row('Online-method sales',money(s.online_sales),'Refunds '+money(s.refunds))+
        row('Line margin estimate',money(p.gross_margin),'Before discount/expense reconciliation'));
      $('#branchList').html((r.branches||[]).map(b=>`<div class="d-flex justify-content-between border-bottom py-2"><span>${esc(b.branch_name)}</span><b>${money(b.net_sales)}</b></div>`).join('')||'<p class="text-muted">No branch sales in returned list</p>');
      $('#vanList').html((r.vans||[]).map(v=>`<div class="d-flex justify-content-between border-bottom py-2"><span>${esc(v.van_name)}</span><b>${money(v.sales)}</b></div>`).join('')||'<p class="text-muted">No van sales in returned list</p>');
      $('#lowStockList').html((r.low_stock||[]).map(p=>`<div class="d-flex justify-content-between border-bottom py-2"><span>${esc(p.product_name)}</span><b>${esc(p.current_stock)} / ${esc(p.reorder_level)}</b></div>`).join('')||'<p class="text-muted">No low factory stock in returned list</p>');
      const alerts=(r.alerts||[]).map(a=>`<div class="border-bottom py-2"><span class="alert-pill bg-warning">${esc(a.severity)}</span> <b>${esc(a.title)}</b><br><small>${esc(a.message)}</small></div>`).join('');
      const sus=(r.suspicious_actions||[]).map(a=>`<div class="border-bottom py-2"><span class="alert-pill bg-danger text-white">${esc(a.severity)}</span> ${esc(a.action)}<br><small>${esc(a.description)}</small></div>`).join('');
      $('#alertList').html(alerts+sus||'<p class="text-muted">No items in the returned alert list.</p>');
      $('#radarCards').html(window.JicRadar.buildRadar(r).map(x=>`<article class="radar-card is-${esc(x.level)}"><span class="radar-state">${x.level==="review"?"REVIEW":x.level==="clear"?"RECORDED":"UNVERIFIED"}</span><h3>${esc(x.title)}</h3><p>${esc(x.detail)}</p></article>`).join(''));
      let time='Time unavailable';const t=new Date(r.generated_at);if(!Number.isNaN(t.getTime()))time=t.toLocaleString('en-LK',{timeZone:'Asia/Colombo',dateStyle:'medium',timeStyle:'short'});
      $('#ownerRefresh').text('Loaded • '+r.date+' • '+time+' Colombo');
    })
    .fail((xhr,status)=>{if(token!==requestToken||status==='abort')return;clearOwner();$('#ownerRefresh').text('Records unavailable. Retry when connected; no figures are inferred.');})
    .always(()=>{if(token===requestToken)$('#refreshOwner').prop('disabled',false);});
}
$('#dashDate').on('change',loadOwner);$('#refreshOwner').on('click',loadOwner);loadOwner();
