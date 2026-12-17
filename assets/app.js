(function () {
  var toggleBtn = document.getElementById('timo-menu-toggle');
  var sidebar = document.getElementById('timo-sidebar');
  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', function () {
      sidebar.classList.toggle('open');
    });
    document.addEventListener('click', function (ev) {
      if (!sidebar.classList.contains('open')) return;
      if (sidebar.contains(ev.target) || toggleBtn.contains(ev.target)) return;
      sidebar.classList.remove('open');
    });
  }

  var confirmForms = document.querySelectorAll('form[data-confirm]');
  confirmForms.forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      var msg = form.getAttribute('data-confirm') || 'Are you sure?';
      if (!window.confirm(msg)) {
        ev.preventDefault();
      }
    });
  });

  var replyTypeSelect = document.getElementById('reply_type_select');
  var channelPostWrap = document.getElementById('channel_post_group');
  if (replyTypeSelect && channelPostWrap) {
    var syncReplyFields = function () {
      channelPostWrap.style.display = replyTypeSelect.value === 'channel_post' ? 'flex' : 'none';
    };
    replyTypeSelect.addEventListener('change', syncReplyFields);
    syncReplyFields();
  }

  var broadcastModeSelect = document.getElementById('broadcast_mode_select');
  var broadcastTargetGroup = document.getElementById('broadcast_target_group');
  var broadcastPostGroup = document.getElementById('broadcast_post_group');
  var broadcastTextGroup = document.getElementById('broadcast_text_group');
  if (broadcastModeSelect) {
    var syncBroadcast = function () {
      var mode = broadcastModeSelect.value;
      if (broadcastTargetGroup) {
        broadcastTargetGroup.style.display = mode.indexOf('single') === 0 ? 'flex' : 'none';
      }
      var isCopy = mode.indexOf('copy') !== -1;
      if (broadcastPostGroup) {
        broadcastPostGroup.style.display = isCopy ? 'flex' : 'none';
      }
      if (broadcastTextGroup) {
        broadcastTextGroup.style.display = isCopy ? 'none' : 'flex';
      }
    };
    broadcastModeSelect.addEventListener('change', syncBroadcast);
    syncBroadcast();
  }
})();
