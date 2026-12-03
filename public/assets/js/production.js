function esc(v){return String(v??'').replace(/[&<>'"`=\/]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;','`':'&#96;','=':'&#61;','/':'&#47;'}[c]));}
function money(n){return 'Rs. '+Number(n||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}
function statusBadge(s){s=String(s||'');let c={planned:'secondary',in_progress:'warning',completed:'success',cancelled:'danger'}[s]||'dark';return `<span class="badge bg-${c}">${esc(s.replace('_',' '))}</span>`;}
function rawBadge(q,r){return Number(q)<=Number(r)?'<span class="badge bg-danger">Low</span>':'<span class="badge bg-success">OK</span>';}
function loadProduction(){
 $.getJSON('../api/production/dashboard.php',function(res){
  if(res.status!=='success'){alert(res.message);return;}
  $('#monthCost').text(money(res.summary.month_cost)); $('#completedBatches').text(res.summary.completed_batches); $('#rawValue').text(money(res.summary.raw_value)); $('#lowRaw').text(res.summary.low_raw);
  let raw=''; (res.raw_materials||[]).forEach(function(m){raw+=`<tr><td><strong>${esc(m.material_name)}</strong></td><td>${Number(m.current_qty||0)} ${esc(m.unit)}</td><td>${money(m.unit_cost)}</td><td>${rawBadge(m.current_qty,m.reorder_level)}</td></tr>`;});
  $('#rawRows').html(raw||'<tr><td colspan="4" class="text-center">No raw materials</td></tr>');
  let rows=''; (res.batches||[]).forEach(function(b){let btn=b.status==='planned'?`<button class="btn btn-sm btn-success completeBtn" data-id="${Number(b.id)}">Complete</button>`:'-'; rows+=`<tr><td>${esc(b.batch_no)}</td><td>${esc(b.recipe_name)}</td><td>${Number(b.planned_qty||0)}</td><td>${Number(b.produced_qty||0)}</td><td>${money(b.total_cost)}</td><td>${statusBadge(b.status)}</td><td>${btn}</td></tr>`;});
  $('#batchRows').html(rows||'<tr><td colspan="7" class="text-center">No batches</td></tr>');
 });
}
function loadRecipes(){ $.getJSON('../api/production/recipes.php',function(res){let o='<option value="">Select Recipe</option>'; if(res.status==='success'){(res.data||[]).forEach(function(r){o+=`<option value="${Number(r.id)}">${esc(r.recipe_name)} → ${esc(r.product_name)}</option>`;});} $('#recipeSelect').html(o);});}
$('#batchForm').on('submit',function(e){e.preventDefault(); $.ajax({url:'../api/production/create_batch.php',method:'POST',data:$(this).serialize(),dataType:'json',success:function(res){alert(res.message); if(res.status==='success'){ $('#batchForm')[0].reset(); bootstrap.Modal.getInstance(document.getElementById('batchModal')).hide(); loadProduction();}},error:function(xhr){alert((xhr.responseJSON&&xhr.responseJSON.message)||'Server error while creating batch');}});});
$(document).on('click','.completeBtn',function(){ $('#completeBatchId').val($(this).data('id')); new bootstrap.Modal(document.getElementById('completeModal')).show();});
$('#completeForm').on('submit',function(e){e.preventDefault(); $.ajax({url:'../api/production/complete_batch.php',method:'POST',data:$(this).serialize(),dataType:'json',success:function(res){alert(res.message); if(res.status==='success'){ $('#completeForm')[0].reset(); bootstrap.Modal.getInstance(document.getElementById('completeModal')).hide(); loadProduction();}},error:function(xhr){alert((xhr.responseJSON&&xhr.responseJSON.message)||'Server error while completing batch');}});});
$(function(){loadRecipes();loadProduction();});
