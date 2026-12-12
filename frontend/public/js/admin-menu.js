/*
 * Go Kantin admin: modal menu multi-varian + stok & foto per varian.
 */
(function ($) {
  'use strict';

  function setPreview(url) {
    var $img = $('#form-produk-preview');
    if (url) {
      $img.attr('src', url).show();
    } else {
      $img.attr('src', '').hide();
    }
  }

  function parseVariants(raw) {
    if (!raw) { return []; }
    try {
      var data = typeof raw === 'string' ? JSON.parse(raw) : raw;
      return Array.isArray(data) ? data : [];
    } catch (e) {
      return [];
    }
  }

  function escapeHtml(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function variantRowHtml(variant, index) {
    variant = variant || {};
    var hargaVal = (variant.harga !== undefined && variant.harga !== null && variant.harga !== '')
      ? Math.round(Number(variant.harga))
      : '';
    var stokVal = (variant.stok !== undefined && variant.stok !== null && variant.stok !== '')
      ? parseInt(variant.stok, 10)
      : '';
    var gambarLama = variant.gambar || '';

    return (
      '<div class="gk-admin-varian-row" data-index="' + index + '" style="display:grid;grid-template-columns:1.6fr 1fr 0.8fr 1.6fr auto;gap:8px;align-items:end;margin-bottom:10px;">' +
        '<input type="hidden" class="js-varian-id" value="' + (parseInt(variant.id, 10) || 0) + '">' +
        '<input type="hidden" class="js-varian-gambar-lama" value="' + escapeHtml(gambarLama) + '">' +
        '<div class="gk-admin-field">' +
          '<label>Nama varian</label>' +
          '<input type="text" class="gk-admin-input js-varian-nama" maxlength="100" required ' +
            'value="' + escapeHtml(variant.nama || '') + '" placeholder="Contoh: Matcha">' +
        '</div>' +
        '<div class="gk-admin-field">' +
          '<label>Harga (Rp)</label>' +
          '<input type="number" class="gk-admin-input js-varian-harga" min="0" required value="' + hargaVal + '" placeholder="0">' +
        '</div>' +
        '<div class="gk-admin-field">' +
          '<label>Stok</label>' +
          '<input type="number" class="gk-admin-input js-varian-stok" min="0" required value="' + stokVal + '" placeholder="0">' +
        '</div>' +
        '<div class="gk-admin-field">' +
          '<label>Foto varian (maks 2 MB)</label>' +
          '<input type="file" name="varian_gambar[]" class="gk-admin-input js-varian-gambar" accept="image/jpeg,image/png,image/webp">' +
          '<img class="js-varian-preview" src="' + escapeHtml(gambarLama) + '" alt="Pratinjau varian" ' +
            'style="' + (gambarLama ? 'display:block;' : 'display:none;') + 'margin-top:6px;width:52px;height:52px;object-fit:cover;border-radius:8px;">' +
        '</div>' +
        '<button type="button" class="gk-admin-btn gk-admin-btn-ghost gk-admin-btn-sm js-varian-remove" title="Hapus varian">' +
          '<i class="fas fa-trash"></i>' +
        '</button>' +
      '</div>'
    );
  }

  function renderVariants(variants) {
    var list = (variants && variants.length)
      ? variants
      : [{ id: 0, nama: 'Reguler', harga: '', stok: '', gambar: '' }];
    var $wrap = $('#form-produk-varian-list').empty();
    list.forEach(function (v, i) {
      $wrap.append(variantRowHtml(v, i));
    });
    syncRemoveButtons();
  }

  function syncRemoveButtons() {
    var $rows = $('#form-produk-varian-list .gk-admin-varian-row');
    $rows.find('.js-varian-remove').prop('disabled', $rows.length <= 1);
  }

  function collectVariants() {
    var out = [];
    $('#form-produk-varian-list .gk-admin-varian-row').each(function () {
      var $row = $(this);
      out.push({
        id: parseInt($row.find('.js-varian-id').val(), 10) || 0,
        nama: String($row.find('.js-varian-nama').val() || '').trim(),
        harga: parseInt($row.find('.js-varian-harga').val(), 10) || 0,
        stok: parseInt($row.find('.js-varian-stok').val(), 10) || 0,
        gambar_lama: String($row.find('.js-varian-gambar-lama').val() || '').trim(),
      });
    });
    return out;
  }

  function fillStockSelect(variants) {
    var $sel = $('#form-stok-varian').empty();
    (variants || []).forEach(function (v) {
      var label = (v.nama || 'Varian') + ' · stok ' + (v.stok != null ? v.stok : 0);
      $sel.append($('<option>', { value: v.id, text: label }));
    });
  }

  // Gunakan capture phase (true) agar tidak diblokir handler lama di admin.js
  document.addEventListener('click', function (e) {
    var btnTambah = e.target.closest('#btn-tambah-produk');
    if (btnTambah) {
      e.preventDefault();
      e.stopImmediatePropagation();
      $('#modal-produk-title').text('Tambah Menu');
      $('#form-produk-id').val('');
      $('#form-produk-nama').val('');
      var $kategori = $('#form-produk-kategori');
      $kategori.val($kategori.find('option').first().val());
      $('#form-produk-status').val('aktif');
      $('#form-produk-deskripsi').val('');
      $('#form-produk-gambar').val('');
      setPreview('');
      renderVariants([{ id: 0, nama: 'Reguler', harga: '', stok: '', gambar: '' }]);
      $('#modal-produk').modal('show');
      return;
    }

    var btnEdit = e.target.closest('[data-edit-product]');
    if (btnEdit) {
      e.preventDefault();
      e.stopImmediatePropagation();
      var $b = $(btnEdit);
      $('#modal-produk-title').text('Edit Menu');
      $('#form-produk-id').val($b.attr('data-id') || '');
      $('#form-produk-nama').val($b.attr('data-nama') || '');
      $('#form-produk-deskripsi').val($b.attr('data-deskripsi') || '');
      $('#form-produk-gambar').val('');
      setPreview($b.attr('data-gambar') || '');
      var kategoriId = $b.attr('data-kategori-id');
      if (kategoriId) {
        $('#form-produk-kategori').val(String(kategoriId));
      }
      $('#form-produk-status').val($b.attr('data-status') || 'aktif');
      renderVariants(parseVariants($b.attr('data-variants')));
      $('#modal-produk').modal('show');
      return;
    }

    var btnStok = e.target.closest('[data-adjust-stock]');
    if (btnStok) {
      e.preventDefault();
      e.stopImmediatePropagation();
      var $s = $(btnStok);
      var variants = parseVariants($s.attr('data-variants'));
      $('#form-stok-nama').val($s.attr('data-nama') || '');
      fillStockSelect(variants);
      $('#form-stok-jumlah').val(1);
      $('#form-stok-keterangan').val('');
      $('#modal-stok').modal('show');
      return;
    }
  }, true);

  $(document).on('click', '#btn-tambah-varian', function () {
    $('#form-produk-varian-list').append(variantRowHtml({ id: 0, nama: '', harga: '', stok: '', gambar: '' }, Date.now()));
    syncRemoveButtons();
  });

  $(document).on('click', '.js-varian-remove', function () {
    var $rows = $('#form-produk-varian-list .gk-admin-varian-row');
    if ($rows.length <= 1) { return; }
    $(this).closest('.gk-admin-varian-row').remove();
    syncRemoveButtons();
  });

  $(document).on('submit', '#form-produk', function (e) {
    var variants = collectVariants();
    if (!variants.length) {
      e.preventDefault();
      window.alert('Minimal satu varian.');
      return;
    }
    for (var i = 0; i < variants.length; i++) {
      if (!variants[i].nama) {
        e.preventDefault();
        window.alert('Nama varian wajib diisi.');
        return;
      }
    }
    $('#form-produk-varian-json').val(JSON.stringify(variants));
  });

  $(document).on('change', '.js-varian-gambar', function () {
    var f = this.files && this.files[0];
    var $preview = $(this).siblings('.js-varian-preview');
    if (!f) {
      var lama = $(this).closest('.gk-admin-varian-row').find('.js-varian-gambar-lama').val();
      if (lama) {
        $preview.attr('src', lama).show();
      } else {
        $preview.attr('src', '').hide();
      }
      return;
    }
    if (f.size > 2 * 1024 * 1024) {
      window.alert('Ukuran gambar varian maksimal 2 MB.');
      this.value = '';
      return;
    }
    $preview.attr('src', URL.createObjectURL(f)).show();
  });
})(window.jQuery);