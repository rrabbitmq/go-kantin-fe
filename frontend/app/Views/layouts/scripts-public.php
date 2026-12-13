<?php
$docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/\\');
$pubRoot = dirname(__DIR__, 3) . '/public';

$gkJsPath   = is_file($docRoot . '/js/go-kantin.js') ? ($docRoot . '/js/go-kantin.js') : ($pubRoot . '/js/go-kantin.js');
$cartJsPath = is_file($docRoot . '/js/cart-action.js') ? ($docRoot . '/js/cart-action.js') : ($pubRoot . '/js/cart-action.js');

$gkJsVer   = @filemtime($gkJsPath) ?: '20261213v5';
$cartJsVer = @filemtime($cartJsPath) ?: '20261213v5';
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