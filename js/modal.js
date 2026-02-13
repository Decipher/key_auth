(function (Drupal, once) {
  Drupal.behaviors.keyAuthModalRefresh = {
    attach: function (context) {
      once('key-auth-modal-refresh', 'html').forEach(function () {
        jQuery(window).on('dialog:afterclose', function () {
          location.reload();
        });
      });
    }
  };
})(Drupal, once);
