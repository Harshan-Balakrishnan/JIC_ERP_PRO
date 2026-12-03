(function () {
  'use strict';
  function esc(v) {
    return String(v ?? '').replace(/[&<>\'"`=\/]/g, function (c) {
      return ({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;','`':'&#96;','=':'&#61;','/':'&#47;'}[c]);
    });
  }
  function money(n) {
    if (n === null || n === undefined || n === '') return 'Not available';
    return 'Rs. ' + Number(n || 0).toLocaleString('en-LK', {minimumFractionDigits: 2, maximumFractionDigits: 2});
  }
  function apiUrl(endpoint) {
    var path = window.location.pathname.replace(/\\/g, '/');
    var inPublic = /\/public\/[^/]*$/.test(path);
    var prefix = inPublic ? '../api/' : 'api/';
    return new URL(prefix + endpoint, window.location.href).toString();
  }
  function ensureErrorBox() {
    var box = document.getElementById('dashboardError');
    if (box) return box;
    box = document.createElement('div');
    box.id = 'dashboardError';
    box.className = 'alert alert-danger d-none';
    box.setAttribute('role', 'alert');
    box.style.margin = '16px 0';
    var main = document.querySelector('main');
    if (main) main.insertBefore(box, main.firstChild);
    return box;
  }
  function showDashboardError(xhr, status, errorThrown) {
    var http = xhr && xhr.status ? 'HTTP ' + xhr.status : 'No HTTP status';
    var endpoint = apiUrl('dashboard/stats.php');
    var detail = (xhr && xhr.responseJSON && xhr.responseJSON.message) ||
      (status === 'parsererror' ? 'The endpoint returned a non-JSON response. Check for a PHP warning, fatal error, or incorrect URL.' :
      (errorThrown || (xhr && xhr.statusText) || 'Request failed.'));
    var box = ensureErrorBox();
    if (box) {
      box.classList.remove('d-none');
      box.innerHTML = '<strong>Dashboard data could not be loaded.</strong>' +
        '<div class="mt-1">Request: <code>' + esc(endpoint) + '</code></div>' +
        '<div>Status: <code>' + esc(http) + '</code></div>' +
        '<div>Details: ' + esc(detail) + '</div>' +
        '<button type="button" id="retryDashboard" class="btn btn-sm btn-danger mt-2">Retry</button>';
      var retry = document.getElementById('retryDashboard');
      if (retry) retry.addEventListener('click', loadDashboard);
    }
    console.error('JIC dashboard request failed', {endpoint: endpoint, http: http, status: status, error: errorThrown, response: xhr && xhr.responseText});
  }
  function loadDashboard() {
    var box = document.getElementById('dashboardError');
    if (box) { box.classList.add('d-none'); box.textContent = ''; }
    $.ajax({
      url: apiUrl('dashboard/stats.php'),
      type: 'GET',
      dataType: 'json',
      cache: false,
      timeout: 15000,
      success: function (res) {
        if (!res || res.status !== 'success') {
          showDashboardError({status: 200, responseJSON: res}, 'applicationerror', res && res.message);
          return;
        }
        var d = res.data || {};
        $('#totalProducts').text(Number(d.total_products || 0));
        $('#stockValue').text(money(d.stock_value));
        $('#lowStock').text(Number(d.low_stock_count || 0));
        $('#activeUsers').text(Number(d.active_users || 0));
        var rows = '';
        (d.low_stock_products || []).forEach(function (p) {
          var name = window.jicLocalizedProductName ? window.jicLocalizedProductName(p) : p.product_name;
          rows += '<tr><td>' + esc(name) + '</td><td>' + Number(p.current_stock || 0) + '</td><td>' + Number(p.reorder_level || 0) + '</td><td><span class="badge bg-danger">Low</span></td></tr>';
        });
        $('#lowStockTable').html(rows || '<tr><td colspan="4" class="text-center">No low stock products</td></tr>');
      },
      error: showDashboardError
    });
  }
  $('#logoutBtn').on('click', function () {
    $.post(apiUrl('auth/logout.php'), function () { window.location.href = 'login.php'; }, 'json')
      .fail(function (xhr, status, error) {
        console.error('JIC logout request failed', xhr && xhr.responseText, status, error);
        window.location.href = 'login.php';
      });
  });
  loadDashboard();
  window.addEventListener('jic-language-change', loadDashboard);
})();
