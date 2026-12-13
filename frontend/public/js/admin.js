/* Go Kantin — Admin stand UI behaviors */
(function ($, window) {
  "use strict";

  function toast(message, type) {
    var $t = $("#gk-admin-toast");
    if (!$t.length) return;
    $t.text(message)
      .removeAttr("hidden")
      .toggleClass("is-success", type === "success")
      .show();
    clearTimeout(window.__gkToastTimer);
    window.__gkToastTimer = setTimeout(function () {
      $t.attr("hidden", true).hide();
    }, 2600);
  }

  window.gkAdminToast = toast;

  function postJson(url, body) {
    return fetch(url, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
      },
      credentials: "same-origin",
      body: JSON.stringify(body || {}),
    }).then(function (res) {
      return res
        .json()
        .then(function (data) {
          return { ok: !!(data && data.ok), status: res.status, data: data };
        })
        .catch(function () {
          return {
            ok: false,
            status: res.status,
            data: { message: "Respons tidak valid." },
          };
        });
    });
  }

  function formatRp(n) {
    return "Rp" + Number(n || 0).toLocaleString("id-ID");
  }

  /* ---------- Antrian ---------- */
  function filterOrders() {
    var status =
      $(".gk-admin-pills [data-filter].is-active").data("filter") || "all";
    var slot = $("#gk-antrian-slot").val() || "";
    var penjual = $("#gk-antrian-penjual").val() || "";
    $(".gk-admin-order-card").each(function () {
      var $card = $(this);
      var okStatus = status === "all" || $card.data("status") === status;
      var okSlot = !slot || $card.data("slot") === slot;
      var listPenjual = String($card.attr("data-penjual") || "")
        .split("|")
        .filter(Boolean);
      var okPenjual = !penjual || listPenjual.indexOf(penjual) !== -1;
      $card.toggle(okStatus && okSlot && okPenjual);
    });
  }

  $(document).on("click", ".gk-admin-pills [data-filter]", function () {
    $(this).addClass("is-active").siblings().removeClass("is-active");
    filterOrders();
  });

  $(document).on("change", "#gk-antrian-slot, #gk-antrian-penjual", filterOrders);

  $(document).on("click", "[data-order-action]", function () {
    var action = $(this).data("order-action");
    var $card = $(this).closest(".gk-admin-order-card");
    var queue = $card.data("queue");
    toast("Preview: " + action + " untuk " + queue, "success");
  });

  /* ---------- POS cart ---------- */
  var cart = {};

  function renderCart() {
    var $list = $("#gk-pos-cart");
    var $empty = $("#gk-pos-empty");
    if (!$list.length) return;

    var keys = Object.keys(cart);
    $list.empty();
    if (!keys.length) {
      $empty.show();
      $("#gk-pos-total").text(formatRp(0));
      $("#gk-pos-change").text(formatRp(0));
      return;
    }
    $empty.hide();

    var total = 0;
    keys.forEach(function (id) {
      var item = cart[id];
      total += item.harga * item.qty;
      $list.append(
        '<li data-id="' +
          id +
          '">' +
          "<div><strong>" +
          item.nama +
          '</strong><div class="meta">' +
          formatRp(item.harga) +
          "</div></div>" +
          '<div class="gk-admin-qty">' +
          '<button type="button" data-qty="-1">−</button>' +
          "<span>" +
          item.qty +
          "</span>" +
          '<button type="button" data-qty="1">+</button>' +
          "</div>" +
          "</li>",
      );
    });
    $("#gk-pos-total").text(formatRp(total));
    updateChange(total);
  }

  function updateChange(total) {
    total =
      typeof total === "number"
        ? total
        : Object.keys(cart).reduce(function (s, id) {
            return s + cart[id].harga * cart[id].qty;
          }, 0);
    var received =
      parseInt(
        String($("#gk-uang-diterima").val() || "0").replace(/\D/g, ""),
        10,
      ) || 0;
    var change = Math.max(0, received - total);
    $("#gk-pos-change").text(formatRp(change));
  }

  $(document).on("click", "[data-add-pos]", function () {
    var $btn = $(this);
    if ($btn.prop("disabled")) return;
    var id = String($btn.data("id"));
    var nama = $btn.data("nama");
    var harga = parseInt($btn.data("harga"), 10) || 0;
    if (!cart[id]) {
      cart[id] = { nama: nama, harga: harga, qty: 0 };
    }
    cart[id].qty += 1;
    renderCart();
    toast(nama + " ditambah ke nota", "success");
  });

  $(document).on("click", "#gk-pos-cart [data-qty]", function () {
    var id = String($(this).closest("li").data("id"));
    var delta = parseInt($(this).data("qty"), 10);
    if (!cart[id]) return;
    cart[id].qty += delta;
    if (cart[id].qty <= 0) delete cart[id];
    renderCart();
  });

  $(document).on("input", "#gk-uang-diterima", function () {
    updateChange();
  });

  $(document).on("click", "[data-cash-quick]", function () {
    var val = $(this).data("cash-quick");
    var total = Object.keys(cart).reduce(function (s, id) {
      return s + cart[id].harga * cart[id].qty;
    }, 0);
    if (val === "pas") {
      $("#gk-uang-diterima").val(total);
    } else {
      $("#gk-uang-diterima").val(val);
    }
    updateChange(total);
  });

  $(document).on("click", ".gk-admin-pay-toggle [data-pay]", function () {
    $(this).addClass("is-active").siblings().removeClass("is-active");
    var pay = $(this).data("pay");
    $("#gk-cash-fields").toggle(pay === "tunai");
  });

  $(document).on("click", "[data-pos-category]", function () {
    var cat = $(this).data("pos-category");
    $(this).addClass("is-active").siblings().removeClass("is-active");
    $(".gk-admin-product-card").each(function () {
      var $card = $(this);
      var match = cat === "Semua" || $card.data("kategori") === cat;
      var q = ($("#gk-pos-search").val() || "").toLowerCase();
      var nameOk =
        !q || String($card.data("nama")).toLowerCase().indexOf(q) !== -1;
      $card.toggle(match && nameOk);
    });
  });

  $(document).on("input", "#gk-pos-search", function () {
    $(".gk-admin-pills [data-pos-category].is-active").trigger("click");
  });

  var qrTicketId = null;

  $(document).on("click", "#gk-pos-save", function () {
    var keys = Object.keys(cart);
    if (!keys.length) {
      toast("Nota masih kosong");
      return;
    }
    var metode =
      $(".gk-admin-pay-toggle [data-pay].is-active").data("pay") || "tunai";
    var items = keys.map(function (id) {
      return { id_varian: parseInt(id, 10), qty: cart[id].qty };
    });
    var $btn = $(this).prop("disabled", true);
    postJson("/admin/pos.php", { aksi: "jual", metode: metode, items: items })
      .then(function (res) {
        if (!res.ok) {
          toast((res.data && res.data.message) || "Transaksi POS gagal");
          return;
        }
        var kode = res.data && res.data.data && res.data.data.kode;
        toast(
          kode ? "Transaksi " + kode + " disimpan" : "Transaksi POS disimpan",
          "success",
        );
        cart = {};
        renderCart();
        $("#gk-uang-diterima").val("");
        setTimeout(function () {
          window.location.reload();
        }, 900);
      })
      .catch(function () {
        toast("Gagal menghubungi server");
      })
      .finally(function () {
        $btn.prop("disabled", false);
      });
  });

  $(document).on("click", "#gk-scan-qr", function () {
    var code = ($("#gk-qr-input").val() || "").trim();
    if (!code) {
      toast("Masukkan nomor tiket / kode QR");
      return;
    }
    qrTicketId = null;
    $("#gk-qr-heading").text("Memuat tiket…");
    $("#gk-qr-meta").text(code);
    $("#gk-qr-items").empty();
    $("#gk-qr-handover").attr("hidden", true);
    $("#gk-qr-modal").modal("show");

    postJson("/admin/pos.php", { aksi: "tiket", kode: code })
      .then(function (res) {
        if (!res.ok || !res.data || !res.data.data) {
          $("#gk-qr-heading").text("Tiket tidak ditemukan");
          $("#gk-qr-meta").text(
            (res.data && res.data.message) || "Periksa kode lalu coba lagi",
          );
          return;
        }
        var t = res.data.data;
        qrTicketId = t.id;
        $("#gk-qr-heading").text(
          t.bisa_selesai ? "Tiket QR Valid" : "Tiket: " + t.status,
        );
        $("#gk-qr-meta").text(
          t.kode +
            " · " +
            t.pembeli +
            " · " +
            String(t.metode || "").toUpperCase(),
        );
        var html = (t.items || [])
          .map(function (it) {
            return (
              "<div>" +
              it.jumlah +
              "x " +
              it.nama +
              " — " +
              formatRp(it.sub_total) +
              "</div>"
            );
          })
          .join("");
        html +=
          '<div style="margin-top:8px;font-weight:700;">Total Transaksi: ' +
          formatRp(t.total) +
          "</div>";
        $("#gk-qr-items").html(html);
        if (t.bisa_selesai) {
          $("#gk-qr-handover").removeAttr("hidden");
        }
      })
      .catch(function () {
        $("#gk-qr-heading").text("Gagal memuat tiket");
        $("#gk-qr-meta").text("Server tidak merespons");
      });
  });

  $(document).on("click", "#gk-qr-handover", function () {
    if (!qrTicketId) return;
    var $btn = $(this).prop("disabled", true);
    postJson("/admin/pos.php", { aksi: "selesai", id: qrTicketId })
      .then(function (res) {
        if (!res.ok) {
          toast(
            (res.data && res.data.message) || "Gagal menyelesaikan pesanan",
          );
          return;
        }
        $("#gk-qr-modal").modal("hide");
        toast((res.data && res.data.message) || "Pesanan selesai", "success");
        $("#gk-qr-input").val("");
        qrTicketId = null;
      })
      .catch(function () {
        toast("Gagal menghubungi server");
      })
      .finally(function () {
        $btn.prop("disabled", false);
      });
  });

  /* ---------- Menu / Kasir / Laporan modals ---------- */
  $(document).on("click", "[data-preview-save]", function () {
    var msg = $(this).data("preview-save") || "Perubahan disimpan";
    $(".modal").modal("hide");
    toast(msg, "success");
  });

  $(document).on("click", "[data-edit-product]", function () {
    var $btn = $(this);
    $("#modal-produk-title").text("Edit Menu");
    $("#form-produk-nama").val($btn.data("nama"));
    $("#form-produk-status").val($btn.data("status"));
    $("#modal-produk").modal("show");
  });

  $(document).on("click", "#btn-tambah-produk", function () {
    $("#modal-produk-title").text("Tambah Menu");
    $("#form-produk-nama").val("");
    $("#form-produk-status").val("aktif");
    $("#modal-produk").modal("show");
  });

  $(document).on("click", "[data-adjust-stock]", function () {
    $("#form-stok-nama").val($(this).data("nama"));
    $("#form-stok-jumlah").val(1);
    $("#form-stok-jenis").val("masuk");
    $("#modal-stok").modal("show");
  });

  $(document).on(
    "change",
    "#filter-produk-kategori, #filter-produk-status, #filter-produk-penjual",
    function () {
      var table = $("#dt-produk").DataTable();
      var kat = $("#filter-produk-kategori").val();
      var st = $("#filter-produk-status").val();
      table.column(2).search(kat === "all" ? "" : "^" + kat + "$", true, false);
      table.column(6).search(st === "all" ? "" : st, true, false);
      if ($("#filter-produk-penjual").length) {
        var penjual = $("#filter-produk-penjual").val();
        table
          .column(7)
          .search(penjual === "all" ? "" : "^" + penjual + "$", true, false);
      }
      table.draw();
    },
  );

  function readDetail($btn, attr) {
    try {
      return JSON.parse($btn.attr(attr) || "{}");
    } catch (e) {
      return {};
    }
  }

  $(document).on("click", "[data-laporan]", function () {
    var row = readDetail($(this), "data-laporan");
    var lines = (row.items || [])
      .map(function (item) {
        return (
          "<div>" +
          item.qty +
          "x " +
          $("<div>").text(item.nama).html() +
          " (" +
          $("<div>").text(item.harga).html() +
          ")</div>"
        );
      })
      .join("");
    $("#laporan-detail-title").text("Detail " + (row.kode || "transaksi"));
    $("#laporan-detail-meta").text(
      [
        row.waktu,
        row.pembeli,
        row.kontak,
        row.slot,
        row.sumber,
        row.metode,
        row.pembayaran,
        row.status,
      ]
        .filter(Boolean)
        .join(" · "),
    );
    $("#laporan-detail-items").html(lines || "<div>Tidak ada item.</div>");
    if (row.catatan) {
      $("#laporan-detail-note")
        .text("Catatan: " + row.catatan)
        .prop("hidden", false);
    } else {
      $("#laporan-detail-note").text("").prop("hidden", true);
    }
    $("#laporan-detail-total").text(row.total || "");
  });

  $(document).on("click", "[data-mutasi]", function () {
    var row = readDetail($(this), "data-mutasi");
    var rows = [
      ["Waktu", row.waktu],
      ["Produk", row.produk],
      ["Jenis", row.jenis],
      ["Jumlah", row.jumlah],
      ["Stok sebelum", row.sebelum],
      ["Stok sesudah", row.sesudah],
      ["User / Petugas", row.petugas],
      ["Keterangan", row.keterangan || "-"],
    ];
    $("#mutasi-detail-title").text("Detail mutasi");
    $("#mutasi-detail-body").html(
      rows
        .map(function (pair) {
          return (
            '<div class="gk-summary-line"><span>' +
            pair[0] +
            "</span><strong>" +
            $("<div>")
              .text(pair[1] == null ? "" : String(pair[1]))
              .html() +
            "</strong></div>"
          );
        })
        .join(""),
    );
  });

  $(document).on(
    "change",
    "#filter-laporan-status, #filter-laporan-sumber",
    function () {
      var table = $("#dt-laporan").DataTable();
      var st = $("#filter-laporan-status").val();
      var sumber = $("#filter-laporan-sumber").val();
      table.column(7).search(st === "all" ? "" : st, true, false);
      table.column(4).search(sumber === "all" ? "" : sumber, true, false);
      table.draw();
    },
  );

  /* ---------- Filter Tanggal Spesifik (Laporan Transaksi & Mutasi Stok) ---------- */
  if ($.fn.dataTable && $.fn.dataTable.ext && $.fn.dataTable.ext.search) {
    $.fn.dataTable.ext.search.push(function (settings, data, dataIndex) {
      var tableId = settings && settings.nTable ? settings.nTable.id : "";

      if (tableId === "dt-laporan") {
        var selectedLaporanDate = ($("#filter-laporan-tanggal").val() || "").trim();
        if (!selectedLaporanDate) return true;
        var laporanRow =
          settings.aoData[dataIndex] && settings.aoData[dataIndex].nTr;
        var attrTgl = laporanRow
          ? laporanRow.getAttribute("data-tanggal") || ""
          : "";
        var cellWaktu = String((data && data[1]) || "").trim().slice(0, 10);
        return (attrTgl || cellWaktu) === selectedLaporanDate;
      }

      if (tableId === "dt-mutasi") {
        var selectedMutasiDate = ($("#filter-mutasi-tanggal").val() || "").trim();
        if (!selectedMutasiDate) return true;
        var mutasiRow =
          settings.aoData[dataIndex] && settings.aoData[dataIndex].nTr;
        var attrMutasiTgl = mutasiRow
          ? mutasiRow.getAttribute("data-tanggal") || ""
          : "";
        var cellMutasiWaktu = String((data && data[0]) || "").trim().slice(0, 10);
        return (attrMutasiTgl || cellMutasiWaktu) === selectedMutasiDate;
      }

      return true;
    });
  }

  $(document).on("change input", "#filter-laporan-tanggal", function () {
    var val = ($(this).val() || "").trim();
    $("#reset-laporan-tanggal").prop("hidden", !val);
    if ($("#dt-laporan").length) {
      $("#dt-laporan").DataTable().draw();
    }
  });

  $(document).on("click", "#reset-laporan-tanggal", function () {
    $("#filter-laporan-tanggal").val("").trigger("change");
  });

  $(document).on("change input", "#filter-mutasi-tanggal", function () {
    var val = ($(this).val() || "").trim();
    $("#reset-mutasi-tanggal").prop("hidden", !val);
    if ($("#dt-mutasi").length) {
      $("#dt-mutasi").DataTable().draw();
    }
  });

  $(document).on("click", "#reset-mutasi-tanggal", function () {
    $("#filter-mutasi-tanggal").val("").trigger("change");
  });

  /* ---------- Superadmin: pengguna & hak akses ---------- */
  function openUserModal(data) {
    var isEdit = Number(data.id) > 0;
    var roles = String(data.roles || "")
      .split(",")
      .filter(Boolean);
    $("#modal-pengguna-title").text(
      isEdit ? "Edit Pengguna" : "Tambah Pengguna",
    );
    $("#form-pengguna-id").val(data.id || 0);
    $("#form-pengguna-username").val(data.username || "");
    $("#form-pengguna-email").val(data.email || "");
    $("#form-pengguna-password").val("").prop("required", !isEdit);
    $("#form-pengguna-password-hint").text(
      isEdit ? "Kosongkan jika tidak diubah." : "Minimal 8 karakter.",
    );
    $("#form-pengguna-status").val(data.status || "aktif");
    $("[data-role-checkbox]").each(function () {
      $(this).prop("checked", roles.indexOf(String(this.value)) !== -1);
    });
    $("#modal-pengguna").modal("show");
  }

  $(document).on("click", "#btn-tambah-pengguna", function () {
    openUserModal({ id: 0, status: "aktif" });
  });

  $(document).on("click", "[data-edit-user]", function () {
    openUserModal($(this).data());
  });

  $(document).on("submit", "#form-pengguna", function (e) {
    if (!$("[data-role-checkbox]:checked").length) {
      e.preventDefault();
      toast("Pilih minimal satu role");
    }
  });

  $(document).on("submit", "form[data-confirm]", function (e) {
    if (!window.confirm($(this).data("confirm"))) {
      e.preventDefault();
    }
  });

  $(document).on(
    "change",
    "#filter-pengguna-role, #filter-pengguna-status",
    function () {
      var table = $("#dt-pengguna").DataTable();
      var role = $("#filter-pengguna-role").val();
      var st = $("#filter-pengguna-status").val();
      table
        .column(3)
        .search(
          role === "all" ? "" : "(^|\\s)" + role + "(\\s|$)",
          true,
          false,
        );
      table.column(4).search(st === "all" ? "" : "^" + st + "$", true, false);
      table.draw();
    },
  );

  /* ---------- Hak akses ---------- */
  function updateAccessCounter($role) {
    var $checks = $role.find('.gk-access-permission-grid input[type="checkbox"]');
    var total = $checks.length;
    var selected = $checks.filter(":checked").length;
    $role.find(".gk-access-counter").text(selected + "/" + total);
    $role
      .find(".gk-access-progress-bar")
      .css("width", total ? (selected / total) * 100 + "%" : "0%");
  }

  function syncAccessPermissionState($label) {
    $label.toggleClass("is-active", $label.find("input").prop("checked"));
  }

  $(document).on("input", ".gk-access-search", function () {
    var $role = $(this).closest(".gk-access-role");
    var q = String($(this).val() || "")
      .toLowerCase()
      .trim();
    var visible = 0;

    $role.find(".gk-access-permission").each(function () {
      var name = String($(this).data("permission") || "");
      var show = !q || name.indexOf(q) !== -1;
      $(this).toggle(show);
      if (show) visible += 1;
    });

    $role.find(".gk-access-empty").prop("hidden", visible > 0);
  });

  $(document).on("click", ".gk-access-select-all", function () {
    var $role = $(this).closest(".gk-access-role");
    $role.find(".gk-access-permission:visible input").prop("checked", true);
    $role.find(".gk-access-permission:visible").each(function () {
      syncAccessPermissionState($(this));
    });
    updateAccessCounter($role);
  });

  $(document).on("click", ".gk-access-clear-all", function () {
    var $role = $(this).closest(".gk-access-role");
    $role.find(".gk-access-permission:visible input").prop("checked", false);
    $role.find(".gk-access-permission:visible").each(function () {
      syncAccessPermissionState($(this));
    });
    updateAccessCounter($role);
  });

  $(document).on(
    "change",
    '.gk-access-permission-grid input[type="checkbox"]',
    function () {
      var $label = $(this).closest(".gk-access-permission");
      var $role = $(this).closest(".gk-access-role");
      syncAccessPermissionState($label);
      updateAccessCounter($role);
    },
  );

/* ---------- Notifikasi Real-Time & Auto-Update Antrian (Admin, Penjual, Super Admin) ---------- */
  function closeNotif() {
    $("#gk-notif-panel").prop("hidden", true);
    $("#gk-notif-toggle").attr("aria-expanded", "false");
  }

  function showBellTicker(text) {
    var $ticker = $("#gk-notif-ticker");
    var $label = $("#gk-notif-ticker-text");
    if (!$ticker.length || !$label.length || !text) return;

    $label.text(text);
    $ticker.removeAttr("hidden");
    clearTimeout(window.__gkBellTickerTimer);
    window.__gkBellTickerTimer = setTimeout(function () {
      $ticker.attr("hidden", true);
    }, 4500);
  }

  function updateSidebarQueueBadge(count) {
    var num = parseInt(count, 10) || 0;
    var $link = $('.gk-sidebar-nav a[href="/admin/antrian.php"]');
    if (!$link.length) return;

    var $badge = $link.find(".gk-nav-badge");
    if (num > 0) {
      if ($badge.length) {
        $badge.text(num);
      } else {
        $link.append('<span class="gk-nav-badge">' + num + "</span>");
      }
    } else if ($badge.length) {
      $badge.remove();
    }
  }

  function renderAdminBellList(items) {
    var list = Array.isArray(items) ? items : [];
    var count = list.length;
    var $toggle = $("#gk-notif-toggle");
    var $dot = $("#gk-notif-dot");
    var $count = $("#gk-notif-count");
    var $readAll = $("#gk-notif-read-all");
    var $empty = $("#gk-notif-empty");
    var $ul = $("#gk-notif-list");

    $toggle.toggleClass("has-notif", count > 0);
    $dot.prop("hidden", count === 0);
    $count.text(count).prop("hidden", count === 0);
    $readAll.prop("hidden", count === 0);
    $empty.prop("hidden", count > 0);
    $ul.prop("hidden", count === 0);

    if (!count) {
      $ul.empty();
      return;
    }

    var html = list
      .map(function (n) {
        var title = $("<div>").text(n.title || "Notifikasi").html();
        var msg = $("<div>").text(n.message || "").html();
        var href = $("<div>").text(n.href || "#").html();
        var key = $("<div>").text(n.key || "").html();
        var type = $("<div>").text(n.type || "").html();
        return (
          '<li><a href="' +
          href +
          '" data-notif-key="' +
          key +
          '" data-notif-type="' +
          type +
          '"><strong>' +
          title +
          "</strong><span>" +
          msg +
          "</span></a></li>"
        );
      })
      .join("");
    $ul.html(html);
  }

  function markAdminNotifRead(payload) {
    var $meta = $("#gk-session-meta");
    var apiBase = $meta.attr("data-api-base") || "https://api.go-kantin.id";
    var token = $meta.attr("data-api-token") || "";
    if (!token) return;

    fetch(apiBase + "/api/notifikasi", {
      method: "POST",
      keepalive: true,
      headers: {
        "Content-Type": "application/json",
        Accept: "application/json",
        Authorization: "Bearer " + token,
      },
      body: JSON.stringify(payload),
    }).catch(function () {});
  }

  function refreshAdminQueueContent() {
    var path = window.location.pathname.toLowerCase();
    if (path.indexOf("/admin/antrian") === -1) return;
    if ($(".modal.show, .gk-modal.is-open").length) return;
    if ($(document.activeElement).is("input, textarea, select")) return;
    if (window.__gkAdminContentRefreshing) return;

    var contentEl = document.querySelector(".gk-content");
    if (!contentEl) return;

    window.__gkAdminContentRefreshing = true;
    var baseHref = window.location.href.split("#")[0];
    var sep = baseHref.indexOf("?") === -1 ? "?" : "&";
    var freshUrl = baseHref + sep + "_gk_ts=" + Date.now();

    fetch(freshUrl, {
      method: "GET",
      cache: "no-store",
      credentials: "same-origin",
      headers: {
        "Cache-Control": "no-cache",
        Pragma: "no-cache",
      },
    })
      .then(function (res) {
        return res.ok ? res.text() : null;
      })
      .then(function (html) {
        if (!html) return;
        var doc = new DOMParser().parseFromString(html, "text/html");
        var nextContent = doc.querySelector(".gk-content");
        if (!nextContent) return;

        var currentNorm = contentEl.textContent.replace(/\s+/g, " ").trim();
        var nextNorm = nextContent.textContent.replace(/\s+/g, " ").trim();
        if (currentNorm !== nextNorm) {
          var activeTab = contentEl.querySelector("[data-filter].is-active, [data-status-filter].is-active, .gk-filter-pill.is-active");
          var activeFilterVal = activeTab ? (activeTab.getAttribute("data-filter") || activeTab.getAttribute("data-status-filter") || "") : "";
          var slotSelect = contentEl.querySelector("select");
          var slotVal = slotSelect ? slotSelect.value : "";

          contentEl.innerHTML = nextContent.innerHTML;

          if (slotVal) {
            var newSelect = contentEl.querySelector("select");
            if (newSelect) {
              newSelect.value = slotVal;
              newSelect.dispatchEvent(new Event("change", { bubbles: true }));
            }
          }
          if (activeFilterVal) {
            var newTab = contentEl.querySelector('[data-filter="' + activeFilterVal + '"], [data-status-filter="' + activeFilterVal + '"]');
            if (newTab) {
              newTab.click();
            }
          }
        }
      })
      .catch(function () {})
      .finally(function () {
        window.__gkAdminContentRefreshing = false;
      });
  }

  function pollAdminNotifications() {
    refreshAdminQueueContent();

    var $meta = $("#gk-session-meta");
    if (!$meta.length || $meta.attr("data-scope") !== "admin") return;

    var apiBase = $meta.attr("data-api-base") || "https://api.go-kantin.id";
    var token = $meta.attr("data-api-token") || "";
    if (!token) return;

    fetch(apiBase + "/api/notifikasi?_t=" + Date.now(), {
      method: "GET",
      cache: "no-store",
      headers: {
        Accept: "application/json",
        Authorization: "Bearer " + token,
      },
    })
      .then(function (res) {
        return res.ok ? res.json() : null;
      })
      .then(function (json) {
        if (!json || !json.success) return;

        if (typeof json.queue_badge !== "undefined") {
          updateSidebarQueueBadge(parseInt(json.queue_badge, 10) || 0);
        }

        var items = Array.isArray(json.data) ? json.data : [];
        var seenKey = "gk_seen_admin_notif_keys";
        var seenMap = {};
        try {
          seenMap = JSON.parse(sessionStorage.getItem(seenKey) || "{}");
        } catch (e) {}

        var newestOrderTitle = "";
        items.forEach(function (it) {
          if (it.key && !seenMap[it.key]) {
            seenMap[it.key] = 1;
            if (it.type === "order" && !newestOrderTitle) {
              newestOrderTitle = it.title || "Pesanan baru masuk";
            }
          }
        });

        try {
          sessionStorage.setItem(seenKey, JSON.stringify(seenMap));
        } catch (e) {}

        renderAdminBellList(items);

        if (newestOrderTitle) {
          showBellTicker(newestOrderTitle);
          refreshAdminQueueContent();
        }
      })
      .catch(function () {});
  }

  $(function () {
    var $toggle = $("#gk-notif-toggle");
    var $panel = $("#gk-notif-panel");

    if ($toggle.length && $panel.length) {
      closeNotif();

      $toggle.off("click.gkNotif").on("click.gkNotif", function (e) {
        e.preventDefault();
        e.stopPropagation();

        var isOpen = !$panel.prop("hidden");
        $panel.prop("hidden", isOpen);
        $(this).attr("aria-expanded", String(!isOpen));
      });

      $(document)
        .off("click.gkNotif")
        .on("click.gkNotif", function (e) {
          if (!$(e.target).closest(".gk-topbar-notif").length) {
            closeNotif();
          }
        });

      $(document)
        .off("keydown.gkNotif")
        .on("keydown.gkNotif", function (e) {
          if (e.key === "Escape") {
            closeNotif();
          }
        });

      $(document).on("click", "#gk-notif-list a[data-notif-key]", function () {
        var key = $(this).attr("data-notif-key") || "";
        if (key) {
          markAdminNotifRead({ action: "read", key: key });
          $(this).closest("li").remove();
          var remaining = $("#gk-notif-list li").length;
          $("#gk-notif-count").text(remaining).prop("hidden", remaining === 0);
          $("#gk-notif-dot").prop("hidden", remaining === 0);
          $("#gk-notif-read-all").prop("hidden", remaining === 0);
          $("#gk-notif-empty").prop("hidden", remaining > 0);
          $("#gk-notif-list").prop("hidden", remaining === 0);
          $("#gk-notif-toggle").toggleClass("has-notif", remaining > 0);
        }
      });

      $(document).on("click", "#gk-notif-read-all", function (e) {
        e.preventDefault();
        e.stopPropagation();
        var keys = [];
        $("#gk-notif-list a[data-notif-key]").each(function () {
          var k = $(this).attr("data-notif-key");
          if (k) keys.push(k);
        });
        if (keys.length) {
          markAdminNotifRead({ action: "read_all", keys: keys });
        }
        renderAdminBellList([]);
      });
    }

    pollAdminNotifications();
    if (!window.__gkAdminPollInterval) {
      window.__gkAdminPollInterval = setInterval(pollAdminNotifications, 3000);
    }
    if (!window.__gkAdminVisBound) {
      window.__gkAdminVisBound = true;
      document.addEventListener("visibilitychange", function () {
        if (document.visibilityState === "visible") {
          pollAdminNotifications();
        }
      });
    }

    renderCart();
    if ($("#dt-produk").length) {
      window.gkDataTable("#dt-produk", { order: [[1, "asc"]] });
    }
    if ($("#dt-mutasi").length) {
      window.gkDataTable("#dt-mutasi", {
        columnDefs: [{ orderable: false, targets: -1 }],
      });
    }
    if ($("#dt-laporan").length) {
      window.gkDataTable("#dt-laporan", {
        columnDefs: [{ orderable: false, targets: -1 }],
      });
    }
    if ($("#dt-pengguna").length) {
      window.gkDataTable("#dt-pengguna", {
        order: [[0, "asc"]],
        columnDefs: [{ orderable: false, targets: -1 }],
      });
    }
    if ($("#dt-pendapatan").length) {
      window.gkDataTable("#dt-pendapatan", {
        order: [[1, "desc"]],
      });
    }
    if ($("#dt-pendapatan-riwayat").length) {
      window.gkDataTable("#dt-pendapatan-riwayat", {
        order: [[0, "desc"]],
        columnDefs: [{ orderable: false, targets: -1 }],
      });
    }
    var $reopen = $("#modal-pengguna[data-reopen]");
    if ($reopen.length) {
      openUserModal($reopen.data());
    }
  });
})(jQuery, window);