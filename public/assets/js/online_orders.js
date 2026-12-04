(function(){
  'use strict';
  const $rows = $('#onlineOrderRows');
  const $message = $('#ordersMessage');
  let nextBeforeId = null;
  let currentOrders = [];

  function esc(value){
    return String(value ?? '').replace(/[&<>'"`=\/]/g, ch => ({
      '&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;','`':'&#96;','=':'&#61;','/':'&#47;'
    }[ch]));
  }
  function money(minor){
    return 'LKR ' + (Number(minor || 0) / 100).toLocaleString('en-LK',{minimumFractionDigits:2,maximumFractionDigits:2});
  }
  function statusBadge(status){
    const styles={
      pending_payment:'warning',payment_review:'info',paid:'success',preparing:'primary',
      ready:'success',fulfilled:'success',expired:'secondary',cancelled:'secondary',
      reconciliation_required:'danger'
    };
    const label=String(status||'unknown').replaceAll('_',' ');
    return '<span class="badge bg-'+(styles[status]||'secondary')+'">'+esc(label)+'</span>';
  }
  function dateText(value){
    const date=new Date(value);
    return Number.isNaN(date.getTime()) ? esc(value) : esc(date.toLocaleString());
  }
  function itemSummary(items){
    return (items||[]).map(item=>esc(item.productName)+' × '+Number(item.quantity)).join('<br>');
  }
  function render(append){
    let html='';
    currentOrders.forEach(order=>{
      const actions=[];
      if(order.status==='pending_payment'){
        actions.push('<button class="btn btn-sm btn-outline-primary verify-payment" data-id="'+Number(order.orderId)+'">Verify payment</button>');
      }
      if(order.status==='paid'){
        actions.push('<button class="btn btn-sm btn-success fulfil-order" data-id="'+Number(order.orderId)+'">Fulfil order</button>');
      }
      html+='<tr>'+
        '<td><strong>'+esc(order.orderNumber)+'</strong><br><small>'+esc(order.channel)+'</small></td>'+
        '<td>'+esc(order.customerName)+'<br><small>'+esc(order.customerPhone)+'</small></td>'+
        '<td>'+esc(order.branchName)+'</td>'+
        '<td class="small">'+itemSummary(order.items)+'</td>'+
        '<td class="text-nowrap">'+money(order.totalMinor)+'</td>'+
        '<td>'+statusBadge(order.status)+'</td>'+
        '<td class="text-nowrap small">'+dateText(order.createdAt)+'</td>'+
        '<td class="text-nowrap">'+(actions.join(' ')||'<span class="text-muted small">No action</span>')+'</td>'+
        '</tr>';
    });
    if(!html) html='<tr><td colspan="8" class="text-center text-muted">No online orders found.</td></tr>';
    $rows.html(html);
    $('#pageInfo').text(currentOrders.length ? currentOrders.length+' orders shown' : '');
    $('#olderOrders').prop('disabled',!nextBeforeId);
  }
  function loadOrders(append){
    $message.text('Loading orders…');
    const params={limit:Number($('#orderLimit').val()||50)};
    const status=$('#orderStatusFilter').val();
    if(status) params.status=status;
    if(append && nextBeforeId) params.before_id=nextBeforeId;
    $.getJSON('../api/orders/list.php',params)
      .done(res=>{
        if(res.status!=='success') throw new Error(res.message||'Could not load orders.');
        const rows=res.data||[];
        currentOrders=append ? currentOrders.concat(rows) : rows;
        nextBeforeId=res.nextBeforeId||null;
        render();
        $message.text(rows.length+' order(s) loaded.');
      })
      .fail(xhr=>{
        const msg=xhr.responseJSON?.message||'Online orders could not be loaded.';
        $message.text(msg);
        if(!append) $rows.html('<tr><td colspan="8" class="text-center text-danger">'+esc(msg)+'</td></tr>');
      });
  }
  function toMinor(value){
    const raw=String(value??'').trim();
    const match=/^(\d+)(?:\.(\d{1,2}))?$/.exec(raw);
    if(!match) return null;
    const whole=Number(match[1]);
    if(!Number.isSafeInteger(whole) || whole>90071992547409) return null;
    const fraction=Number((match[2]||'').padEnd(2,'0'));
    return whole*100+fraction;
  }
  function postJson(url,payload){
    return $.ajax({
      url,method:'POST',contentType:'application/json',dataType:'json',
      headers:{'X-CSRF-Token':$('#csrf').val()},
      data:JSON.stringify(payload)
    });
  }

  $(document).on('click','.verify-payment',function(){
    const id=Number($(this).data('id'));
    const order=currentOrders.find(item=>Number(item.orderId)===id);
    if(!order) return;
    $('#verifyOrderId').val(id);
    $('#verifyOrderNumber').text(order.orderNumber);
    $('#verifyExpectedAmount').text(money(order.totalMinor));
    $('#bankAmount').val((Number(order.totalMinor)/100).toFixed(2));
    $('#bankReference').val('');
    $('#verifyError').text('');
    bootstrap.Modal.getOrCreateInstance(document.getElementById('verifyPaymentModal')).show();
  });
  $('#verifyPaymentForm').on('submit',function(event){
    event.preventDefault();
    const amountMinor=toMinor($('#bankAmount').val());
    if(amountMinor===null || amountMinor<=0){$('#verifyError').text('Enter a valid amount with up to two decimal places.');return;}
    const payload={
      order_id:Number($('#verifyOrderId').val()),
      bank_reference:$('#bankReference').val().trim(),
      amount_minor:amountMinor
    };
    $('#confirmBankPayment').prop('disabled',true).text('Verifying…');
    postJson('../api/orders/verify_payment.php',payload)
      .done(res=>{
        bootstrap.Modal.getOrCreateInstance(document.getElementById('verifyPaymentModal')).hide();
        $message.text(res.payment?.status==='paid'?'Bank payment recorded as verified.':'Payment action completed.');
        loadOrders(false);
      })
      .fail(xhr=>$('#verifyError').text(xhr.responseJSON?.message||'Payment verification failed.'))
      .always(()=>$('#confirmBankPayment').prop('disabled',false).text('Confirm verified payment'));
  });
  $(document).on('click','.fulfil-order',function(){
    const id=Number($(this).data('id'));
    const order=currentOrders.find(item=>Number(item.orderId)===id);
    if(!order || !confirm('Fulfil '+order.orderNumber+'? This will post the ERP sale, deduct branch stock and create the accounting journal.')) return;
    $(this).prop('disabled',true).text('Posting…');
    postJson('../api/orders/fulfil.php',{order_id:id})
      .done(res=>{
        const invoice=res.fulfilment?.invoiceNo||'';
        $message.text('Order fulfilled. ERP invoice: '+invoice);
        loadOrders(false);
      })
      .fail(xhr=>{
        alert(xhr.responseJSON?.message||'Fulfilment failed. The transaction was rolled back.');
        loadOrders(false);
      });
  });
  $('#refreshOrders').on('click',()=>loadOrders(false));
  $('#orderStatusFilter,#orderLimit').on('change',()=>loadOrders(false));
  $('#olderOrders').on('click',()=>loadOrders(true));
  loadOrders(false);
})();
