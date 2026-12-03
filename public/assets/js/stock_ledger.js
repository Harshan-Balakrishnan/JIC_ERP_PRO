function esc(v){return String(v??'').replace(/[&<>'"`=\/]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;','`':'&#96;','=':'&#61;','/':'&#47;'}[c]));}
$.getJSON('../api/inventory/ledger.php', function(res){
  let rows='';
  if(res.status==='success'){
    (res.data||[]).forEach(function(r){ rows += `<tr><td>${esc(r.created_at)}</td><td>${esc(r.product_name)}</td><td>${esc(r.movement_type)}</td><td>${Number(r.qty_change||0)}</td><td>${Number(r.balance_after||0)}</td><td>${esc(r.note || '')}</td></tr>`; });
  }
  $('#ledgerRows').html(rows || '<tr><td colspan="6" class="text-center">No stock movements found</td></tr>');
});
