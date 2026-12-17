(function () {
  var toggleBtn = document.getElementById('timo-menu-toggle');
  var sidebar = document.getElementById('timo-sidebar');
  var backdrop = document.getElementById('timo-sidebar-backdrop');
  if (toggleBtn && sidebar) {
    var setSidebarOpen = function (open) {
      sidebar.classList.toggle('open', open);
      if (backdrop) {
        backdrop.classList.toggle('open', open);
      }
      toggleBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    toggleBtn.addEventListener('click', function () {
      setSidebarOpen(!sidebar.classList.contains('open'));
    });
    if (backdrop) {
      backdrop.addEventListener('click', function () {
        setSidebarOpen(false);
      });
    }
    document.addEventListener('click', function (ev) {
      if (!sidebar.classList.contains('open')) return;
      if (sidebar.contains(ev.target) || toggleBtn.contains(ev.target)) return;
      setSidebarOpen(false);
    });
  }

  // Language switcher dropdown
  var langSelect = document.querySelector('select[data-lang-switcher]');
  if (langSelect) {
    langSelect.addEventListener('change', function () {
      if (langSelect.value) {
        window.location.href = langSelect.value;
      }
    });
  }

  // Dark / Light theme toggle with localStorage + cookie persistence
  var themeToggleBtn = document.getElementById('timo-theme-toggle');
  var syncThemeButton = function (theme) {
    if (!themeToggleBtn) return;
    var textEl = themeToggleBtn.querySelector('.theme-toggle-text');
    var darkLabel = themeToggleBtn.getAttribute('data-label-dark') || 'Dark';
    var lightLabel = themeToggleBtn.getAttribute('data-label-light') || 'Light';
    if (textEl) {
      textEl.textContent = theme === 'dark' ? lightLabel : darkLabel;
    }
    themeToggleBtn.setAttribute('aria-pressed', theme === 'dark' ? 'true' : 'false');
  };

  var applyTheme = function (theme) {
    var safeTheme = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', safeTheme);
    try {
      localStorage.setItem('timo_theme', safeTheme);
    } catch (e) {}
    var cookiePath = window.__TIMO_COOKIE_PATH__ || '/';
    var secureFlag = window.location.protocol === 'https:' ? '; Secure' : '';
    document.cookie = 'timo_theme=' + safeTheme + '; path=' + cookiePath + '; max-age=31536000; SameSite=Lax' + secureFlag;
    syncThemeButton(safeTheme);
  };

  var currentTheme = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  syncThemeButton(currentTheme);

  if (themeToggleBtn) {
    themeToggleBtn.addEventListener('click', function () {
      var active = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
      applyTheme(active === 'dark' ? 'light' : 'dark');
    });
  }

  // Confirmation dialogs + subtle loading indicator on non-download forms
  var confirmDefault = document.body.getAttribute('data-confirm-default') || 'Are you sure?';
  document.querySelectorAll('form').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
      if (form.hasAttribute('data-confirm')) {
        var msg = form.getAttribute('data-confirm') || confirmDefault;
        if (!window.confirm(msg)) {
          ev.preventDefault();
          return;
        }
      }
      var actionInput = form.querySelector('input[name="action"]');
      var actionVal = actionInput ? actionInput.value : '';
      if (actionVal === 'export_xlsx' || actionVal === 'export_csv') {
        return;
      }
      var submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.classList.add('is-loading');
      }
    });
  });

  // 1-click copy to clipboard buttons
  document.addEventListener('click', function (ev) {
    var copyBtn = ev.target && ev.target.closest ? ev.target.closest('[data-copy]') : null;
    if (!copyBtn) return;
    var value = copyBtn.getAttribute('data-copy') || '';
    if (!value) return;

    var markCopied = function () {
      var textEl = copyBtn.querySelector('.copy-text');
      var defaultLabel = copyBtn.getAttribute('data-label-default') || 'Copy';
      var copiedLabel = copyBtn.getAttribute('data-label-copied') || 'Copied';
      copyBtn.classList.add('copied');
      if (textEl) textEl.textContent = copiedLabel;
      window.setTimeout(function () {
        copyBtn.classList.remove('copied');
        if (textEl) textEl.textContent = defaultLabel;
      }, 1500);
    };

    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(value).then(markCopied).catch(function () {});
    } else {
      var ta = document.createElement('textarea');
      ta.value = value;
      ta.style.position = 'fixed';
      ta.style.opacity = '0';
      document.body.appendChild(ta);
      ta.focus();
      ta.select();
      try {
        document.execCommand('copy');
        markCopied();
      } catch (e) {}
      document.body.removeChild(ta);
    }
  });

  // Password show/hide toggles
  document.addEventListener('click', function (ev) {
    var pwBtn = ev.target && ev.target.closest ? ev.target.closest('[data-pw-toggle]') : null;
    if (!pwBtn) return;
    var targetId = pwBtn.getAttribute('data-pw-toggle');
    var input = targetId ? document.getElementById(targetId) : null;
    if (!input) return;
    var reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    pwBtn.classList.toggle('is-visible', reveal);
    var showLbl = pwBtn.getAttribute('data-label-show') || 'Show';
    var hideLbl = pwBtn.getAttribute('data-label-hide') || 'Hide';
    pwBtn.setAttribute('aria-label', reveal ? hideLbl : showLbl);
  });

  // Inline edit panel toggles
  document.addEventListener('click', function (ev) {
    var toggleTargetBtn = ev.target && ev.target.closest ? ev.target.closest('[data-toggle-target]') : null;
    if (!toggleTargetBtn) return;
    var targetId = toggleTargetBtn.getAttribute('data-toggle-target');
    var panel = targetId ? document.getElementById(targetId) : null;
    if (!panel) return;
    var nextHidden = !panel.hasAttribute('hidden');
    if (nextHidden) {
      panel.setAttribute('hidden', '');
    } else {
      panel.removeAttribute('hidden');
      var firstInput = panel.querySelector('input:not([type="hidden"]), select');
      if (firstInput) firstInput.focus();
    }
    var triggerBtns = document.querySelectorAll('[data-toggle-target="' + targetId + '"]');
    triggerBtns.forEach(function (b) {
      if (b.hasAttribute('aria-expanded')) {
        b.setAttribute('aria-expanded', nextHidden ? 'false' : 'true');
      }
    });
  });

  // "/" shortcut to focus Users or Signal Members search input
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== '/' || ev.ctrlKey || ev.metaKey || ev.altKey) return;
    var active = document.activeElement;
    if (active && (active.tagName === 'INPUT' || active.tagName === 'TEXTAREA' || active.tagName === 'SELECT')) {
      return;
    }
    var searchInput = document.getElementById('timo-users-search') || document.getElementById('timo-signal-search');
    if (searchInput) {
      ev.preventDefault();
      searchInput.focus();
      searchInput.select();
    }
  });

  // Collapsible sidebar submenu groups (e.g. Signals -> Members / Send Signal)
  document.querySelectorAll('[data-submenu-toggle]').forEach(function (btn) {
    var group = btn.closest('.nav-group');
    if (!group) return;
    var groupKey = group.getAttribute('data-nav-group') || 'submenu';
    var forceOpen = group.getAttribute('data-force-open') === '1';

    if (!forceOpen) {
      try {
        var savedState = localStorage.getItem('timo_nav_group_' + groupKey);
        if (savedState === 'closed') {
          group.classList.remove('is-open');
          btn.setAttribute('aria-expanded', 'false');
        } else if (savedState === 'open') {
          group.classList.add('is-open');
          btn.setAttribute('aria-expanded', 'true');
        }
      } catch (e) {}
    } else {
      group.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
    }

    btn.addEventListener('click', function () {
      var nextOpen = !group.classList.contains('is-open');
      group.classList.toggle('is-open', nextOpen);
      btn.setAttribute('aria-expanded', nextOpen ? 'true' : 'false');
      try {
        localStorage.setItem('timo_nav_group_' + groupKey, nextOpen ? 'open' : 'closed');
      } catch (e) {}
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

  // Send Signal composer field visibility + 1-click template helper
  var signalModeSelect = document.getElementById('signal_mode_select');
  var signalTargetSelect = document.getElementById('signal_target_select');
  var signalTestTargetGroup = document.getElementById('signal_test_target_group');
  var signalPhotoUrlGroup = document.getElementById('signal_photo_url_group');
  var signalPostLinkGroup = document.getElementById('signal_post_link_group');
  var signalMessageText = document.getElementById('signal_message_text');

  var syncSignalComposer = function () {
    if (signalTargetSelect && signalTestTargetGroup) {
      signalTestTargetGroup.style.display = signalTargetSelect.value === 'test' ? 'flex' : 'none';
    }
    if (signalModeSelect) {
      var sMode = signalModeSelect.value;
      if (signalPhotoUrlGroup) {
        signalPhotoUrlGroup.style.display = sMode === 'photo' ? 'flex' : 'none';
      }
      if (signalPostLinkGroup) {
        signalPostLinkGroup.style.display = sMode === 'copy' ? 'flex' : 'none';
      }
    }
  };
  if (signalModeSelect || signalTargetSelect) {
    if (signalModeSelect) signalModeSelect.addEventListener('change', syncSignalComposer);
    if (signalTargetSelect) signalTargetSelect.addEventListener('change', syncSignalComposer);
    syncSignalComposer();
  }

  var insertTemplateBtn = document.querySelector('[data-insert-signal-template]');
  if (insertTemplateBtn && signalMessageText) {
    insertTemplateBtn.addEventListener('click', function () {
      var tpl = insertTemplateBtn.getAttribute('data-insert-signal-template') || '';
      if (!tpl) return;
      signalMessageText.value = tpl;
      signalMessageText.focus();
    });
  }
})();
