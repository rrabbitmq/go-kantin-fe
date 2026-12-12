<footer class="gk-footer">
        <div class="sb-footer-frame justify-content-center">
          <div class="sb-copy">&copy; 2026 Go Kantin. Semua hak dilindungi.</div>
        </div>
      </footer>
    </div>
  </div>

  <?php
    $docRoot   = $_SERVER['DOCUMENT_ROOT'] ?? '';
    $gkJsVer   = @filemtime($docRoot . '/js/go-kantin.js') ?: '20261212';
    $cartJsVer = @filemtime($docRoot . '/js/cart-action.js') ?: '20261212';
  ?>
  <script src="/js/plugins/jquery.min.js"></script>
  <script src="/js/plugins/smooth-scroll.js"></script>
  <script src="/js/plugins/swup.min.js"></script>
  <script src="/js/plugins/swiper.min.js"></script>
  <script src="/js/plugins/datepicker.js"></script>
  <script src="/js/plugins/isotope.js"></script>
  <script src="/js/plugins/sticky.js"></script>
  <script src="/js/plugins/mapbox.min.js"></script>
  <script src="/js/plugins/fancybox.min.js"></script>
  <script src="/js/main.js"></script>
  <script src="https://app.sandbox.midtrans.com/snap/snap.js"
          data-client-key="Mid-client-XhAjZ-c5DqfgReI1"></script>
  <script src="/js/go-kantin.js?v=<?= $gkJsVer ?>"></script>
  <script src="/js/cart-action.js?v=<?= $cartJsVer ?>"></script>
</body>
</html>