$('#changePasswordForm').on('submit', function(e){
  e.preventDefault();
  $.ajax({url:'../api/auth/change_password.php',type:'POST',data:$(this).serialize(),dataType:'json',success:function(res){alert(res.message); if(res.status==='success') window.location.href=res.redirect||'dashboard.php';},error:function(xhr){let msg='Password change failed.'; if(xhr.responseJSON&&xhr.responseJSON.message) msg=xhr.responseJSON.message; alert(msg);}});
});
