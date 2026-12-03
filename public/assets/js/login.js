$('#loginForm').on('submit', function(e){
  e.preventDefault();
  $.ajax({
    url:'../api/auth/login.php', type:'POST', data:$(this).serialize(), dataType:'json',
    success:function(res){ if(res.status==='success'){ window.location.href='dashboard.php'; } else { alert(res.message); } },
    error:function(xhr){ let msg='Login failed. Check server and database.'; if(xhr.responseJSON&&xhr.responseJSON.message) msg=xhr.responseJSON.message; alert(msg); }
  });
});
