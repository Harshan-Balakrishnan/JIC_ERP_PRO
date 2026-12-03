$('#stockForm').on('submit', function(e){
  e.preventDefault();
  const formData = new FormData(this);
  const csrf = $('#csrf').val() || formData.get('csrf_token') || '';
  $.ajax({
    url:'../api/insert_stock.php',
    type:'POST',
    data:formData,
    headers:{'X-CSRF-Token': csrf},
    contentType:false,
    processData:false,
    dataType:'json',
    success:function(res){alert(res.message); if(res.status==='success'){$('#stockForm')[0].reset(); $('#csrf').val(csrf);}},
    error:function(xhr){let msg='Server error. Please check PHP/MySQL setup.'; if(xhr.responseJSON&&xhr.responseJSON.message) msg=xhr.responseJSON.message; alert(msg);}
  });
});
