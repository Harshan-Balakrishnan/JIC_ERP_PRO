function esc(v){return String(v??'').replace(/[&<>'"`=\/]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;','`':'&#96;','=':'&#61;','/':'&#47;'}[c]));}
function money(n){ return 'Rs. ' + Number(n || 0).toLocaleString(undefined,{minimumFractionDigits:2, maximumFractionDigits:2}); }
function badge(status){ return status === 'Low Stock' ? '<span class="badge bg-danger">Low Stock</span>' : status === 'Expired' ? '<span class="badge bg-dark">Expired</span>' : '<span class="badge bg-success">OK</span>'; }
function loadInventory(){
  $.getJSON('../api/inventory/list.php', {q: $('#search').val(), filter: $('#stockFilter').val()}, function(res){
    if(res.status !== 'success'){ alert(res.message); return; }
    $('#stockValue').text(money(res.summary.stock_value));
    $('#totalUnits').text(res.summary.total_units);
    $('#lowStockCount').text(res.summary.low_stock_count);
    $('#damageMonth').text(res.summary.damage_month);
    let rows = '';
    (res.data||[]).forEach(function(p){
      rows += `<tr><td>${p.image_path ? `<img src="../api/products/image.php?id=${Number(p.id)}" alt="" style="width:42px;height:42px;object-fit:cover;border-radius:8px" onerror="this.outerHTML='🍦'">` : '🍦'}</td><td><strong>${esc(p.product_name)}</strong><br><small>${esc(p.barcode || '')}</small></td><td>${esc(p.category_name || '-')}</td><td>${esc(p.batch_no || '-')}</td><td>${money(p.price)}</td><td>${Number(p.current_stock||0)}</td><td>${Number(p.reorder_level||0)}</td><td>${money(p.stock_value)}</td><td>${esc(p.expiry_date || '-')}</td><td>${badge(p.stock_status)}</td></tr>`;
    });
    $('#inventoryRows').html(rows || '<tr><td colspan="10" class="text-center">No inventory found</td></tr>');
  });
}
function loadProducts(){
  $.getJSON('../api/pos/products.php', function(res){
    let opts = '<option value="">Select Product</option>';
    if(res.status === 'success'){
      (res.data||[]).forEach(function(p){ opts += `<option value="${Number(p.id)}">${esc(window.jicLocalizedProductName?window.jicLocalizedProductName(p):p.product_name)} - Stock: ${Number(p.current_stock||0)}</option>`; });
    }
    $('#productSelect').html(opts);
  });
}
$('#refreshBtn').on('click', loadInventory);
$('#search').on('keyup', function(){ clearTimeout(window.invTimer); window.invTimer = setTimeout(loadInventory, 300); });
$('#stockFilter').on('change', loadInventory);
$('#adjustForm').on('submit', function(e){
  e.preventDefault();
  $.ajax({url:'../api/inventory/adjust.php', method:'POST', data:$(this).serialize(), dataType:'json', success:function(res){
    alert(res.message);
    if(res.status === 'success'){ $('#adjustForm')[0].reset(); bootstrap.Modal.getInstance(document.getElementById('adjustModal')).hide(); loadProducts(); loadInventory(); }
  }, error:function(xhr){ alert((xhr.responseJSON&&xhr.responseJSON.message)||'Server error while saving stock movement'); }});
});
$(function(){ loadProducts(); loadInventory(); });

window.addEventListener('jic-language-change',function(){loadInventory();loadProducts();});
