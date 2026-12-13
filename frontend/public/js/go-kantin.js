/* Go Kantin — sidebar shell, checkout guard & real-time buyer updates */
(function ($) {
  'use strict';

  var STORAGE_KEY = 'gk-sidebar-collapsed';
  var API_BASE = 'https://api.go-kantin.id';

  function isDesktop() {
    return $(window).width() > 992;
  }

  function closeMobileSidebar() {
    $('.gk-app').removeClass('gk-sidebar-open');
  }

  function applyCollapsed(collapsed) {
    $('.gk-app').toggleClass('gk-sidebar-collapsed', !!collapsed);
    try {
      localStorage.setItem(STORAGE_KEY, collapsed ? '1' : '0');
    } catch (e) {}
    updateToggleIcon();
  }

  function updateToggleIcon() {
    var $btn = $('.gk-menu-toggle');
    var $icon = $btn.find('i');
    if (!$icon.length) return;

    if (isDesktop()) {
      var collapsed = $('.gk-app').hasClass('gk-sidebar-collapsed');
      $icon.attr('class', collapsed ? 'fas fa-angle-double-right' : 'fas fa-angle-double-left');
      $btn.attr('aria-label', collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar');
    } else {
      $icon.attr('class', 'fas fa-bars');
      $btn.attr('aria-label', 'Buka menu');
    }
  }

  function syncActiveNav() {
    var path = (window.location.pathname.split('/').pop() || 'index.html').toLowerCase();
    if (!path || path === '/') {
      path = 'index.html';
    }
    var map = {
      'index.html': 'index.html',
      'beranda.html': 'index.html',
      'menu.html': 'menu.php',
      'menu.php': 'menu.php',
      'detail-product.html': 'menu.php',
      'detail-product.php': 'menu.php',
      'katalog.html': 'menu.php',
      'katalog.php': 'menu.php',
      'cart.html': 'cart.php',
      'cart.php': 'cart.php',
      'checkout.html': 'cart.php',
      'checkout.php': 'cart.php',
      'status-pesanan.html': 'status-pesanan.php',
      'status-pesanan.php': 'status-pesanan.php',
      'riwayat-pesanan.html': 'status-pesanan.php',
      'riwayat-pesanan.php': 'status-pesanan.php',
      'queue.html': 'index.html',
      'queue.php': 'index.html'
    };
    var target = map[path] || path;
    $('.gk-sidebar-nav a').removeClass('gk-active').each(function () {
      var href = ($(this).attr('href') || '').toLowerCase().split('?')[0].split('#')[0];
      var hrefFile = href.split('/').pop();
      if (hrefFile === target || href.endsWith('/' + target) || href === target) {
        $(this).addClass('gk-active');
      }
    });
  }

  function syncGuestNav() {
    var path = window.location.pathname.replace(/\/+$/, '') || '/';
    $('.gk-guest-nav-link, .gk-guest-nav-panel-link').each(function () {
      var href = ($(this).attr('href') || '').split('?')[0].split('#')[0];
      href = href.replace(/\/+$/, '') || '/';
      $(this).toggleClass('is-active', href === path);
    });
  }

  function closeNotifPanel() {
    var $panel = $('#gk-notif-panel');
    if (!$panel.length) return;
    $panel.prop('hidden', true);
    $('#gk-notif-toggle').attr('aria-expanded', 'false');
  }

  function initDashboardNotif() {
    var $modal = $('#gk-notif-modal');
    if (!$modal.length) return;

    requestAnimationFrame(function () {
      $modal.addClass('is-visible');
    });

    function closeModal() {
      $modal.removeClass('is-visible');
    }

    $(document)
      .off('click.gkNotifModal', '#gk-notif-modal-close')
      .on('click.gkNotifModal', '#gk-notif-modal-close', closeModal);

    $(document)
      .off('click.gkNotifModal', '#gk-notif-modal-dismiss')
      .on('click.gkNotifModal', '#gk-notif-modal-dismiss', closeModal);

    $modal
      .off('click.gkNotifModal')
      .on('click.gkNotifModal', function (e) {
        if (e.target === this) {
          closeModal();
        }
      });
  }

  /* ---------- Pengaman Submit Form Checkout ---------- */
  function initCheckoutSubmitGuard() {
    if (window.__gkCheckoutGuardBound) return;
    window.__gkCheckoutGuardBound = true;

    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form || form.id !== 'gk-checkout-form') return;

      e.stopImmediatePropagation();

      if (form.dataset.submitting === '1') {
        e.preventDefault();
        return;
      }
      form.dataset.submitting = '1';

      var btn = form.querySelector('button[type="submit"]');
      if (btn) {
        btn.disabled = true;
      }
      var label = form.querySelector('#gk-submit-label');
      if (label) {
        label.textContent = 'Memproses pesanan...';
      }
    }, true);
  }

  /* ---------- Pembaruan Instan Status Pesanan Pembeli (Direct API + HTML Sync) ---------- */
  function mapOrderVisualState(order) {
    var rawStatus = String(order.status || '').toLowerCase().trim();
    var payStatus = String(order.payment_status || 'pending').toLowerCase().trim();
    var payMethod = String(order.payment_method || '').toLowerCase().trim();
    var hasSnap = !!(order.snap_token && String(order.snap_token).trim() !== '');

    var paidOrProgressed = [
      'dibayar', 'diproses', 'processing',
      'siap_diambil', 'siap_ambil', 'ready',
      'selesai', 'done', 'dibatalkan', 'cancelled'
    ];

    var isUnpaidQris =
      hasSnap &&
      payMethod === 'qris' &&
      ['pending', 'belum_bayar', 'menunggu_pembayaran'].indexOf(payStatus) !== -1 &&
      paidOrProgressed.indexOf(rawStatus) === -1;

    if (isUnpaidQris || rawStatus === '' || rawStatus === 'menunggu_pembayaran' || rawStatus === 'pending') {
      return {
        key: 'menunggu_pembayaran',
        stepIndex: 0,
        badgeClass: 'gk-badge-danger',
        badgeLabel: 'Belum Dibayar',
        badgeStyle: 'background:#fee2e2;color:#b91c1c;',
        etaText: 'Menunggu pembayaran',
        isUnpaidQris: isUnpaidQris
      };
    }

    if (rawStatus === 'dibatalkan' || rawStatus === 'cancelled') {
      return {
        key: 'cancelled',
        stepIndex: -1,
        badgeClass: 'gk-badge-danger',
        badgeLabel: 'Dibatalkan',
        badgeStyle: '',
        etaText: 'Dibatalkan',
        isUnpaidQris: false
      };
    }

    if (rawStatus === 'selesai' || rawStatus === 'done') {
      return {
        key: 'done',
        stepIndex: 3,
        badgeClass: 'gk-badge-success',
        badgeLabel: 'Selesai',
        badgeStyle: '',
        etaText: 'Selesai',
        isUnpaidQris: false
      };
    }

    if (rawStatus === 'siap_diambil' || rawStatus === 'siap_ambil' || rawStatus === 'ready') {
      return {
        key: 'ready',
        stepIndex: 2,
        badgeClass: 'gk-badge-info',
        badgeLabel: 'Siap Ambil',
        badgeStyle: '',
        etaText: 'Siap diambil',
        isUnpaidQris: false
      };
    }

    if (rawStatus === 'diproses' || rawStatus === 'processing') {
      return {
        key: 'processing',
        stepIndex: 1,
        badgeClass: 'gk-badge-warning',
        badgeLabel: 'Sedang Diproses',
        badgeStyle: '',
        etaText: (parseInt(order.eta_minutes, 10) || 15) + ' Menit lagi',
        isUnpaidQris: false
      };
    }

    return {
      key: 'received',
      stepIndex: 0,
      badgeClass: 'gk-badge-warning',
      badgeLabel: 'Diterima',
      badgeStyle: '',
      etaText: (parseInt(order.eta_minutes, 10) || 15) + ' Menit lagi',
      isUnpaidQris: false
    };
  }

  function applyOrderStatusToDom(order) {
    if (!order) return false;
    var hero = document.querySelector('.gk-order-hero');
    if (!hero) return false;

    var state = mapOrderVisualState(order);
    var changed = false;

    var badgeEl = hero.querySelector('.gk-order-hero-left .gk-badge');
    if (badgeEl) {
      var prevLabel = badgeEl.textContent.replace(/\s+/g, ' ').trim();
      if (prevLabel !== state.badgeLabel) {
        changed = true;
      }
      badgeEl.className = 'gk-badge ' + state.badgeClass;
      badgeEl.textContent = state.badgeLabel;
      if (state.badgeStyle) {
        badgeEl.setAttribute('style', state.badgeStyle);
      } else {
        badgeEl.removeAttribute('style');
      }
    }

    var etaStrong = hero.querySelector('.gk-order-eta-box strong');
    if (etaStrong && etaStrong.textContent.trim() !== state.etaText) {
      etaStrong.textContent = state.etaText;
    }

    var steps = document.querySelectorAll('.gk-stepper .gk-step');
    if (steps.length >= 4) {
      var keys = ['received', 'processing', 'ready', 'done'];
      var defaultDescs = ['Pesanan diterima', 'Sedang diproses', 'Menunggu', 'Menunggu'];
      for (var i = 0; i < 4; i++) {
        var stepEl = steps[i];
        var descEl = stepEl.querySelector('.gk-step-desc');
        stepEl.classList.remove('gk-done', 'gk-current');

        if (state.stepIndex < 0) {
          if (descEl) descEl.textContent = 'Dibatalkan';
        } else if (i < state.stepIndex) {
          stepEl.classList.add('gk-done');
          if (descEl) {
            if (keys[i] === 'received') descEl.textContent = 'Pesanan diterima';
            else if (keys[i] === 'processing') descEl.textContent = 'Selesai diproses';
            else if (keys[i] === 'ready') descEl.textContent = 'Siap diambil';
            else descEl.textContent = 'Selesai';
          }
        } else if (i === state.stepIndex) {
          stepEl.classList.add('gk-current');
          if (descEl) {
            if (keys[i] === 'received') {
              descEl.textContent = state.key === 'menunggu_pembayaran' ? 'Menunggu pembayaran' : 'Pesanan diterima';
            } else if (keys[i] === 'processing') {
              descEl.textContent = 'Sedang diproses';
            } else if (keys[i] === 'ready') {
              descEl.textContent = 'Siap diambil';
            } else {
              descEl.textContent = 'Pesanan selesai';
            }
          }
        } else {
          if (descEl) descEl.textContent = defaultDescs[i];
        }
      }
    }

    if (!state.isUnpaidQris) {
      document.querySelectorAll('.btn-bayar-snap').forEach(function (btn) {
        btn.remove();
      });
    }

    return changed;
  }

  function pollBuyerOrdersDirect() {
    var path = window.location.pathname.toLowerCase();
    if (path.indexOf('status-pesanan') === -1) return;
    if (document.getElementById('snap-midtrans')) return;
    if (window.__gkStatusJsonPolling) return;

    var hero = document.querySelector('.gk-order-hero');
    if (!hero) return;

    window.__gkStatusJsonPolling = true;
    var baseHref = window.location.href.split('#')[0];
    var sep = baseHref.indexOf('?') === -1 ? '?' : '&';
    var url = baseHref + sep + 'format=json&_t=' + Date.now();

    fetch(url, {
      method: 'GET',
      cache: 'no-store',
      credentials: 'same-origin'
    })
      .then(function (res) {
        return res.ok ? res.json() : null;
      })
      .then(function (data) {
        if (!data || !data.ok) return;

        var badgeEl = hero.querySelector('.gk-order-hero-left .gk-badge');
        if (badgeEl) {
          var prevLabel = badgeEl.textContent.replace(/\s+/g, ' ').trim();
          if (prevLabel !== data.badge_label) {
            showBuyerBellTicker('Status pesanan diperbarui: ' + data.badge_label);
          }
          badgeEl.className = 'gk-badge ' + data.badge_class;
          badgeEl.textContent = data.badge_label;
          if (data.badge_style) {
            badgeEl.setAttribute('style', data.badge_style);
          } else {
            badgeEl.removeAttribute('style');
          }
        }

        var etaStrong = hero.querySelector('.gk-order-eta-box strong');
        if (etaStrong && etaStrong.textContent.trim() !== data.eta_text) {
          etaStrong.textContent = data.eta_text;
        }

        var steps = document.querySelectorAll('.gk-stepper .gk-step');
        var stepIdx = parseInt(data.step_index, 10);
        if (steps.length >= 4) {
          var keys = ['received', 'processing', 'ready', 'done'];
          var defaultDescs = ['Pesanan diterima', 'Sedang diproses', 'Menunggu', 'Menunggu'];
          for (var i = 0; i < 4; i++) {
            var stepEl = steps[i];
            var descEl = stepEl.querySelector('.gk-step-desc');
            stepEl.classList.remove('gk-done', 'gk-current');

            if (stepIdx < 0) {
              if (descEl) descEl.textContent = 'Dibatalkan';
            } else if (i < stepIdx) {
              stepEl.classList.add('gk-done');
              if (descEl) {
                if (keys[i] === 'received') descEl.textContent = 'Pesanan diterima';
                else if (keys[i] === 'processing') descEl.textContent = 'Selesai diproses';
                else if (keys[i] === 'ready') descEl.textContent = 'Siap diambil';
                else descEl.textContent = 'Selesai';
              }
            } else if (i === stepIdx) {
              stepEl.classList.add('gk-current');
              if (descEl) {
                if (keys[i] === 'received') {
                  descEl.textContent = data.status === 'menunggu_pembayaran' ? 'Menunggu pembayaran' : 'Pesanan diterima';
                } else if (keys[i] === 'processing') {
                  descEl.textContent = 'Sedang diproses';
                } else if (keys[i] === 'ready') {
                  descEl.textContent = 'Siap diambil';
                } else {
                  descEl.textContent = 'Pesanan selesai';
                }
              }
            } else {
              if (descEl) descEl.textContent = defaultDescs[i];
            }
          }
        }

        if (!data.is_unpaid_qris) {
          document.querySelectorAll('.btn-bayar-snap').forEach(function (btn) {
            btn.remove();
          });
        }
      })
      .catch(function () {})
      .finally(function () {
        window.__gkStatusJsonPolling = false;
      });
  }

  function refreshBuyerDynamicContent() {
    var path = window.location.pathname.toLowerCase();
    var isOrderPage =
      path.indexOf('status-pesanan') !== -1 ||
      path.indexOf('riwayat-pesanan') !== -1;

    if (!isOrderPage) return;
    if (document.getElementById('snap-midtrans')) return;
    if (window.__gkBuyerContentRefreshing) return;

    var container =
      document.getElementById('sb-dynamic-content') ||
      document.querySelector('.gk-content');
    if (!container) return;

    window.__gkBuyerContentRefreshing = true;
    var baseHref = window.location.href.split('#')[0];
    var sep = baseHref.indexOf('?') === -1 ? '?' : '&';
    var freshUrl = baseHref + sep + '_gk_ts=' + Date.now();

    fetch(freshUrl, {
      method: 'GET',
      cache: 'no-store',
      credentials: 'same-origin',
      headers: {
        'Cache-Control': 'no-cache',
        'Pragma': 'no-cache'
      }
    })
      .then(function (res) {
        return res.ok ? res.text() : null;
      })
      .then(function (html) {
        if (!html) return;
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var nextContainer =
          doc.getElementById('sb-dynamic-content') ||
          doc.querySelector('.gk-content');
        if (!nextContainer) return;

        var currentNorm = container.textContent.replace(/\s+/g, ' ').trim();
        var nextNorm = nextContainer.textContent.replace(/\s+/g, ' ').trim();
        if (currentNorm !== nextNorm) {
          container.innerHTML = nextContainer.innerHTML;
          syncActiveNav();
        }
      })
      .catch(function () {})
      .finally(function () {
        window.__gkBuyerContentRefreshing = false;
      });
  }

  /* ---------- Notifikasi Lonceng Pembeli ---------- */
  function showBuyerBellTicker(text) {
    var $ticker = $('#gk-notif-ticker');
    var $label = $('#gk-notif-ticker-text');
    if (!$ticker.length || !$label.length || !text) return;

    $label.text(text);
    $ticker.removeAttr('hidden');
    clearTimeout(window.__gkBuyerTickerTimer);
    window.__gkBuyerTickerTimer = setTimeout(function () {
      $ticker.attr('hidden', true);
    }, 4500);
  }

  function renderBuyerBellList(items) {
    var list = Array.isArray(items) ? items : [];
    var count = list.length;
    var $toggle = $('#gk-notif-toggle');
    var $dot = $('#gk-notif-dot');
    var $count = $('#gk-notif-count');
    var $readAll = $('#gk-notif-read-all');
    var $empty = $('#gk-notif-empty');
    var $ul = $('#gk-notif-list');

    $toggle.toggleClass('has-notif', count > 0);
    $dot.prop('hidden', count === 0);
    $count.text(count).prop('hidden', count === 0);
    $readAll.prop('hidden', count === 0);
    $empty.prop('hidden', count > 0);
    $ul.prop('hidden', count === 0);

    if (!count) {
      $ul.empty();
      return;
    }

    var html = list.map(function (n) {
      var title = $('<div>').text(n.title || 'Notifikasi').html();
      var msg = $('<div>').text(n.message || '').html();
      var href = $('<div>').text(n.href || '#').html();
      var key = $('<div>').text(n.key || '').html();
      return '<li><a href="' + href + '" data-notif-key="' + key + '"><strong>' + title + '</strong><span>' + msg + '</span></a></li>';
    }).join('');
    $ul.html(html);
  }

  function markBuyerNotifRead(payload) {
    var $meta = $('#gk-session-meta');
    var apiBase = $meta.attr('data-api-base') || API_BASE;
    var token = $meta.attr('data-api-token') || '';
    if (!token) return;

    fetch(apiBase + '/api/notifikasi', {
      method: 'POST',
      keepalive: true,
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'Authorization': 'Bearer ' + token
      },
      body: JSON.stringify(payload)
    }).catch(function () {});
  }

  function showBuyerStatusPopup(popup) {
    if (!popup || !popup.key) return;
    var seenKey = 'gk_buyer_popup_seen_keys';
    var seen = {};
    try {
      seen = JSON.parse(localStorage.getItem(seenKey) || '{}');
    } catch (e) {}
    if (seen[popup.key]) return;

    seen[popup.key] = 1;
    try {
      localStorage.setItem(seenKey, JSON.stringify(seen));
    } catch (e) {}

    var $modal = $('#gk-notif-modal');
    if (!$modal.length) {
      var html =
        '<div class="gk-notif-modal" id="gk-notif-modal">' +
          '<div class="gk-notif-modal-content">' +
            '<button type="button" class="gk-notif-modal-close" id="gk-notif-modal-close" aria-label="Tutup notifikasi">&times;</button>' +
            '<div class="gk-notif-modal-icon"><i class="far fa-bell"></i></div>' +
            '<h2>Notifikasi</h2>' +
            '<h3>' + $('<div>').text(popup.title || 'Update Pesanan').html() + '</h3>' +
            '<p>' + $('<div>').text(popup.message || '').html() + '</p>' +
            '<div class="gk-notif-modal-actions">' +
              '<a href="' + $('<div>').text(popup.href || '/user/status-pesanan.php').html() + '" class="gk-btn gk-btn-primary gk-btn-block">Lihat detail</a>' +
            '</div>' +
          '</div>' +
        '</div>';
      $('body').append(html);
      initDashboardNotif();
    } else {
      $modal.find('h3').text(popup.title || 'Update Pesanan');
      $modal.find('p').text(popup.message || '');
      $modal.find('a.gk-btn').attr('href', popup.href || '/user/status-pesanan.php');
      $modal.addClass('is-visible');
    }
  }

  function pollBuyerNotifications() {
    pollBuyerOrdersDirect();

    var path = window.location.pathname.toLowerCase();
    if (path.indexOf('riwayat-pesanan') !== -1) {
      refreshBuyerDynamicContent();
    }

    var $meta = $('#gk-session-meta');
    if (!$meta.length) return;
    var scope = $meta.attr('data-scope') || '';
    if (scope === 'admin') return;

    var apiBase = $meta.attr('data-api-base') || API_BASE;
    var token = $meta.attr('data-api-token') || '';
    if (!token) return;

    fetch(apiBase + '/api/notifikasi?_t=' + Date.now(), {
      method: 'GET',
      cache: 'no-store',
      headers: {
        'Accept': 'application/json',
        'Authorization': 'Bearer ' + token
      }
    })
      .then(function (res) {
        return res.ok ? res.json() : null;
      })
      .then(function (json) {
        if (!json || !json.success) return;

        var items = Array.isArray(json.data) ? json.data : [];
        renderBuyerBellList(items);

        var isSnapOpen = !!document.getElementById('snap-midtrans');
        if (!isSnapOpen) {
          var seenKey = 'gk_seen_buyer_notif_keys';
          var seenMap = {};
          try {
            seenMap = JSON.parse(sessionStorage.getItem(seenKey) || '{}');
          } catch (e) {}

          var newestUpdate = '';
          items.forEach(function (it) {
            if (it.key && !seenMap[it.key]) {
              seenMap[it.key] = 1;
              if (!newestUpdate) {
                newestUpdate = it.title || 'Status pesanan diperbarui';
              }
            }
          });

          try {
            sessionStorage.setItem(seenKey, JSON.stringify(seenMap));
          } catch (e) {}

          if (newestUpdate) {
            showBuyerBellTicker(newestUpdate);
            refreshBuyerDynamicContent();
          }
        }

        if (json.buyer_popup) {
          showBuyerStatusPopup(json.buyer_popup);
        }
      })
      .catch(function () {});
  }

  function initBuyerRealtimeLoop() {
    $(document)
      .off('click.gkBuyerNotifItem', '#gk-notif-list a[data-notif-key]')
      .on('click.gkBuyerNotifItem', '#gk-notif-list a[data-notif-key]', function () {
        var key = $(this).attr('data-notif-key') || '';
        if (key) {
          markBuyerNotifRead({ action: 'read', key: key });
          $(this).closest('li').remove();
          var remaining = $('#gk-notif-list li').length;
          $('#gk-notif-count').text(remaining).prop('hidden', remaining === 0);
          $('#gk-notif-dot').prop('hidden', remaining === 0);
          $('#gk-notif-read-all').prop('hidden', remaining === 0);
          $('#gk-notif-empty').prop('hidden', remaining > 0);
          $('#gk-notif-list').prop('hidden', remaining === 0);
          $('#gk-notif-toggle').toggleClass('has-notif', remaining > 0);
        }
      });

    $(document)
      .off('click.gkBuyerNotifReadAll', '#gk-notif-read-all')
      .on('click.gkBuyerNotifReadAll', '#gk-notif-read-all', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var keys = [];
        $('#gk-notif-list a[data-notif-key]').each(function () {
          var k = $(this).attr('data-notif-key');
          if (k) keys.push(k);
        });
        if (keys.length) {
          markBuyerNotifRead({ action: 'read_all', keys: keys });
        }
        renderBuyerBellList([]);
      });

    setTimeout(pollBuyerNotifications, 400);
    if (!window.__gkBuyerPollInterval) {
      window.__gkBuyerPollInterval = setInterval(pollBuyerNotifications, 3000);
    }
    if (!window.__gkBuyerVisBound) {
      window.__gkBuyerVisBound = true;
      document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
          pollBuyerNotifications();
        }
      });
    }
  }

  $(document).on('click', '.gk-menu-toggle', function (e) {
    e.preventDefault();
    if (isDesktop()) {
      applyCollapsed(!$('.gk-app').hasClass('gk-sidebar-collapsed'));
    } else {
      $('.gk-app').toggleClass('gk-sidebar-open');
    }
  });

  $(document).on('click', '#gk-notif-toggle', function (e) {
    e.preventDefault();
    e.stopPropagation();
    var $panel = $('#gk-notif-panel');
    if (!$panel.length) return;
    var open = $panel.prop('hidden');
    $panel.prop('hidden', !open);
    $(this).attr('aria-expanded', open ? 'true' : 'false');
  });

  $(document).on('click', function (e) {
    if (!$(e.target).closest('.gk-topbar-notif').length) {
      closeNotifPanel();
    }
  });

  $(document).on('keydown', function (e) {
    if (e.key === 'Escape') {
      closeNotifPanel();
    }
  });

  $(document).on('click', '.gk-sidebar-backdrop', function () {
    closeMobileSidebar();
  });

  $(document).on('click', '.gk-sidebar-nav a', function () {
    if (!isDesktop()) {
      closeMobileSidebar();
    }
  });

  $(window).on('resize', function () {
    if (isDesktop()) {
      closeMobileSidebar();
    }
    updateToggleIcon();
  });

  function syncNavTitles() {
    $('.gk-sidebar-nav a').each(function () {
      var label = $(this).children('span').not('.gk-nav-badge').first().text().trim();
      if (label) {
        $(this).attr('title', label);
      }
    });
  }

  function initCheckoutTiming() {
    var $tip = $('#gk-queue-tip');
    var $panel = $('#gk-schedule-panel');
    var $submitLabel = $('#gk-submit-label');
    if (!$('[name="order_timing"]').length) return;

    var threshold = parseInt($tip.attr('data-queue-threshold'), 10) || 30;
    var currentQueue = parseInt($tip.attr('data-current-queue'), 10) || 0;
    var isBusy = currentQueue > threshold;

    $tip.prop('hidden', !isBusy);

    function syncTimingUI() {
      var mode = $('[name="order_timing"]:checked').val();
      var scheduled = mode === 'schedule';
      $panel.prop('hidden', !scheduled);
      if (scheduled) {
        $submitLabel.text('Jadwalkan pesanan');
        if (!$('[name="pickup_slot"]:checked').length) {
          $('[name="pickup_slot"]').not('[data-current]').first().prop('checked', true);
        }
      } else {
        $submitLabel.text('Buat pesanan sekarang');
      }
    }

    $(document).off('change.gkTiming', '[name="order_timing"]').on('change.gkTiming', '[name="order_timing"]', syncTimingUI);
    $(document).off('click.gkTip', '#gk-queue-tip-cta').on('click.gkTip', '#gk-queue-tip-cta', function () {
      $('#gk-timing-schedule').prop('checked', true).trigger('change');
      var $el = $panel.get(0);
      if ($el && $el.scrollIntoView) {
        $el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    });

    syncTimingUI();
  }

  function initMenuCarousels() {
    if (typeof window.Swiper === 'undefined') {
      return;
    }

    $('.gk-menu-carousel').each(function () {
      var $section = $(this);
      var el = $section.find('.gk-menu-carousel-slider')[0];
      if (!el || el.swiper) {
        return;
      }

      var slideCount = $section.find('.swiper-slide').length;
      var canLoop = slideCount > 4;

      new window.Swiper(el, {
        slidesPerView: 4,
        spaceBetween: 18,
        speed: 800,
        watchOverflow: true,
        loop: canLoop,
        autoplay: canLoop
          ? {
              delay: 3500,
              disableOnInteraction: false,
              pauseOnMouseEnter: true,
            }
          : false,
        navigation: {
          prevEl: $section.find('.gk-menu-carousel-prev')[0],
          nextEl: $section.find('.gk-menu-carousel-next')[0],
        },
        breakpoints: {
          1200: { slidesPerView: 3, spaceBetween: 16 },
          992: { slidesPerView: 2, spaceBetween: 14 },
          768: { slidesPerView: 1.15, spaceBetween: 12 },
        },
      });
    });
  }

  function initHeroSlider() {
    if (typeof window.Swiper === 'undefined') {
      return;
    }

    $('.gk-hero-slider').each(function () {
      var el = this;
      if (el.swiper) {
        return;
      }

      var $root = $(el).closest('.gk-hero');
      new window.Swiper(el, {
        slidesPerView: 1,
        effect: 'fade',
        fadeEffect: { crossFade: true },
        speed: 700,
        loop: true,
        autoplay: {
          delay: 4500,
          disableOnInteraction: false,
          pauseOnMouseEnter: true,
        },
        pagination: {
          el: $root.find('.gk-hero-pagination')[0],
          clickable: true,
        },
        navigation: {
          prevEl: $root.find('.gk-hero-prev')[0],
          nextEl: $root.find('.gk-hero-next')[0],
        },
      });
    });
  }

  function closeGuestNavPanel() {
    var $panel = $('#gk-guest-nav-panel');
    var $toggle = $('.gk-guest-nav-toggle');
    if (!$panel.length) {
      return;
    }
    $panel.prop('hidden', true);
    $toggle.attr('aria-expanded', 'false');
    $('.gk-guest').removeClass('gk-guest-nav-open');
  }

  function initGuestNav() {
    $(document)
      .off('click.gkGuestNav', '.gk-guest-nav-toggle')
      .on('click.gkGuestNav', '.gk-guest-nav-toggle', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $panel = $('#gk-guest-nav-panel');
        if (!$panel.length) {
          return;
        }
        var willOpen = $panel.prop('hidden');
        $panel.prop('hidden', !willOpen);
        $(this).attr('aria-expanded', willOpen ? 'true' : 'false');
        $('.gk-guest').toggleClass('gk-guest-nav-open', willOpen);
      });

    $(document)
      .off('click.gkGuestNavOutside')
      .on('click.gkGuestNavOutside', function (e) {
        if (!$(e.target).closest('.gk-guest-topbar, #gk-guest-nav-panel').length) {
          closeGuestNavPanel();
        }
      });
  }

  function syncMidtransOrder(orderId, done) {
    if (!orderId) {
      if (typeof done === 'function') done(null);
      return;
    }

    fetch(API_BASE + '/api/midtrans/sync', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json'
      },
      body: JSON.stringify({ order_id: orderId })
    })
      .then(function (res) {
        return res.json().catch(function () {
          return null;
        });
      })
      .then(function (data) {
        if (typeof done === 'function') done(data);
      })
      .catch(function () {
        if (typeof done === 'function') done(null);
      });
  }

  function extractOrderCodeFromContext($el) {
    if ($el && $el.length) {
      var explicit = $el.attr('data-order-id') || $el.attr('data-kode-transaksi') || '';
      if (explicit) return explicit.trim();

      var $card = $el.closest('.gk-order-card, .card, article, tr, [data-order-id]');
      if ($card.length) {
        var cardAttr = $card.attr('data-order-id') || $card.attr('data-kode-transaksi') || '';
        if (cardAttr) return cardAttr.trim();

        var match = $card.text().match(/#?(GK-\d{6}-\d{6})/i);
        if (match && match[1]) return match[1].toUpperCase();
      }
    }

    var pageMatch = document.body ? document.body.innerText.match(/#?(GK-\d{6}-\d{6})/i) : null;
    return pageMatch && pageMatch[1] ? pageMatch[1].toUpperCase() : '';
  }

  function openMidtransPopup(snapToken, onDoneUrl, orderId) {
    if (!snapToken) return;
    if (typeof window.snap === 'undefined') {
      window.alert('Layanan pembayaran Midtrans belum siap. Muat ulang halaman.');
      return;
    }

    var targetUrl = onDoneUrl || '/user/status-pesanan.php';

    window.snap.pay(snapToken, {
      onSuccess: function (result) {
        var kode = (result && result.order_id) || orderId || '';
        syncMidtransOrder(kode, function () {
          window.location.href = targetUrl;
        });
      },
      onPending: function (result) {
        var kode = (result && result.order_id) || orderId || '';
        syncMidtransOrder(kode, function () {
          window.location.href = targetUrl;
        });
      },
      onError: function () {
        window.alert('Pembayaran gagal. Silakan klik tombol Bayar Sekarang untuk mencoba lagi.');
      },
      onClose: function () {
        if (orderId) {
          syncMidtransOrder(orderId, function (data) {
            if (data && data.ok) {
              pollBuyerOrdersDirect();
              refreshBuyerDynamicContent();
            }
          });
        }
      }
    });
  }

  function initMidtransSnap() {
    $(document)
      .off('click.gkMidtrans', '.btn-bayar-snap')
      .on('click.gkMidtrans', '.btn-bayar-snap', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var token = $btn.attr('data-snap-token');
        var redirectUrl = $btn.attr('data-snap-redirect') || window.location.pathname;
        var orderId = extractOrderCodeFromContext($btn);
        openMidtransPopup(token, redirectUrl, orderId);
      });

    var syncedCodes = {};
    $('.btn-bayar-snap').each(function () {
      var kode = extractOrderCodeFromContext($(this));
      if (!kode || syncedCodes[kode]) return;
      syncedCodes[kode] = true;

      syncMidtransOrder(kode, function (data) {
        if (data && data.ok && data.message === 'Notifikasi diproses.') {
          pollBuyerOrdersDirect();
          refreshBuyerDynamicContent();
        }
      });
    });
  }

  var currentVariantPayload = null;
  var variantSyncBound = false;

  function resolveVariantImage(payload, variant) {
    if (variant) {
      var vImg = variant.gambar || variant.image || variant.image_path || '';
      if (vImg) {
        return vImg;
      }
    }
    return (payload && (payload.image || payload.gambar || payload.image_path)) || '';
  }

  function applyVariantThumb(imgUrl) {
    if (!imgUrl) return;
    var thumbEl = document.getElementById('gk-variant-thumb');
    if (thumbEl) {
      thumbEl.src = imgUrl;
    }
    var detailImgEl = document.getElementById('gk-detail-product-img');
    if (detailImgEl) {
      detailImgEl.src = imgUrl;
    }
  }

  function findVariantFromOption(payload, optionEl, listEl) {
    if (!payload || !Array.isArray(payload.variants) || !payload.variants.length || !optionEl) {
      return null;
    }

    var rawId =
      optionEl.getAttribute('data-variant-id') ||
      optionEl.getAttribute('data-id') ||
      optionEl.value ||
      '';

    if (!rawId) {
      var nestedInput = optionEl.querySelector('input[type="radio"], input[type="hidden"]');
      if (nestedInput) {
        rawId = nestedInput.value || nestedInput.getAttribute('data-variant-id') || '';
      }
    }

    var numId = parseInt(rawId, 10);
    if (numId > 0) {
      for (var i = 0; i < payload.variants.length; i++) {
        var vId = parseInt(payload.variants[i].id || payload.variants[i].id_varian_produk || 0, 10);
        if (vId === numId) {
          return payload.variants[i];
        }
      }
    }

    if (listEl) {
      var idx = Array.prototype.indexOf.call(listEl.children, optionEl);
      if (idx >= 0 && payload.variants[idx]) {
        return payload.variants[idx];
      }
    }

    return null;
  }

  function initVariantImageSync() {
    if (variantSyncBound) return;
    variantSyncBound = true;

    document.addEventListener('click', function (e) {
      var pill = e.target.closest('.gk-detail-variant-pill');
      if (!pill) return;

      document.querySelectorAll('.gk-detail-variant-pill').forEach(function (el) {
        el.classList.remove('is-active');
        el.style.borderColor = '#e5e6ec';
        el.style.background = '#fff';
      });
      pill.classList.add('is-active');
      pill.style.borderColor = '#f5c332';
      pill.style.background = '#fff9e6';

      var mainImg = document.getElementById('gk-detail-product-img');
      var newImg = pill.getAttribute('data-variant-img');
      if (mainImg && newImg) {
        mainImg.src = newImg;
      }

      var priceEl = document.querySelector('.gk-product-price');
      var newPrice = pill.getAttribute('data-variant-price');
      if (priceEl && newPrice) {
        priceEl.innerHTML = '<sub>Rp</sub> ' + newPrice;
      }

      var stockEl = document.querySelector('.gk-stock-text');
      var addBtn = document.querySelector('[data-open-variant-modal]');
      var newStock = parseInt(pill.getAttribute('data-variant-stock') || '0', 10);
      if (stockEl) {
        if (newStock > 0) {
          stockEl.classList.remove('is-empty');
          stockEl.innerHTML = '<i class="fas fa-box"></i> Stok tersedia: ' + newStock;
        } else {
          stockEl.classList.add('is-empty');
          stockEl.innerHTML = '<i class="fas fa-box"></i> Stok habis';
        }
      }
      if (addBtn) {
        addBtn.disabled = newStock <= 0;
      }
    });

    document.addEventListener('click', function (e) {
      var trigger = e.target.closest('[data-open-variant-modal]');
      if (!trigger) return;

      var raw = trigger.getAttribute('data-product');
      if (!raw) return;

      try {
        currentVariantPayload = JSON.parse(raw);
      } catch (err) {
        currentVariantPayload = null;
        return;
      }

      var activePill = document.querySelector('.gk-detail-variant-pill.is-active');
      var activePillImg = activePill ? activePill.getAttribute('data-variant-img') : '';
      var activePillIdx = -1;

      if (activePill) {
        var allPills = document.querySelectorAll('.gk-detail-variant-pill');
        activePillIdx = Array.prototype.indexOf.call(allPills, activePill);
      }

      setTimeout(function () {
        if (!currentVariantPayload) return;
        var listEl = document.getElementById('gk-variant-list');

        if (listEl && Array.isArray(currentVariantPayload.variants)) {
          for (var i = 0; i < listEl.children.length; i++) {
            var v = currentVariantPayload.variants[i];
            if (v) {
              listEl.children[i].setAttribute('data-variant-img', resolveVariantImage(currentVariantPayload, v));
            }
          }

          if (activePillIdx > 0 && listEl.children[activePillIdx]) {
            listEl.children[activePillIdx].click();
          }
        }

        var initialVariant =
          (activePillIdx >= 0 && currentVariantPayload.variants[activePillIdx]) ||
          (currentVariantPayload.variants && currentVariantPayload.variants[0]) ||
          null;

        var initialImg = activePillImg || resolveVariantImage(currentVariantPayload, initialVariant);
        applyVariantThumb(initialImg);
      }, 0);
    }, true);

    document.addEventListener('click', function (e) {
      var listEl = document.getElementById('gk-variant-list');
      if (!listEl || !listEl.contains(e.target)) return;

      var optionEl = e.target;
      while (optionEl && optionEl.parentElement !== listEl) {
        optionEl = optionEl.parentElement;
      }
      if (!optionEl) return;

      var attrImg = optionEl.getAttribute('data-variant-img');
      if (attrImg) {
        applyVariantThumb(attrImg);
        return;
      }

      var matched = findVariantFromOption(currentVariantPayload, optionEl, listEl);
      var resolvedImg = resolveVariantImage(currentVariantPayload, matched);
      applyVariantThumb(resolvedImg);
    });
  }

  function initPasswordToggles() {
    document.querySelectorAll('.gk-password-toggle').forEach(function (btn) {
      if (btn.dataset.bound === '1') return;
      btn.dataset.bound = '1';
      btn.addEventListener('click', function () {
        var input = btn.parentElement.querySelector('input');
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        var icon = btn.querySelector('i');
        if (icon) {
          icon.classList.toggle('fa-eye', !show);
          icon.classList.toggle('fa-eye-slash', show);
        }
        btn.setAttribute('aria-label', show ? 'Sembunyikan password' : 'Tampilkan password');
      });
    });
  }

  $(function () {
    var saved = false;
    try {
      saved = localStorage.getItem(STORAGE_KEY) === '1';
    } catch (e) {}
    if (saved && isDesktop()) {
      $('.gk-app').addClass('gk-sidebar-collapsed');
    }
    syncActiveNav();
    syncGuestNav();
    syncNavTitles();
    updateToggleIcon();
    initCheckoutSubmitGuard();
    initCheckoutTiming();
    initMenuCarousels();
    initHeroSlider();
    initGuestNav();
    initDashboardNotif();
    initBuyerRealtimeLoop();
    initMidtransSnap();
    initVariantImageSync();
    initPasswordToggles();
  });

  document.addEventListener('swup:contentReplaced', function () {
    syncActiveNav();
    syncGuestNav();
    updateToggleIcon();
    initCheckoutSubmitGuard();
    initCheckoutTiming();
    initMenuCarousels();
    initHeroSlider();
    closeGuestNavPanel();
    closeNotifPanel();
    initDashboardNotif();
    initBuyerRealtimeLoop();
    initMidtransSnap();
    initVariantImageSync();
    initPasswordToggles();
  });
})(jQuery);