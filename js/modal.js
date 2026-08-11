(function (Drupal, once) {
  Drupal.behaviors.keyAuthModalRefresh = {
    attach: function (context) {
      once('key-auth-modal-refresh', 'html', context).forEach(() => {
        document.addEventListener('dialog:afterclose', () => {
          location.reload();
        });
      });
    }
  };
})(Drupal, once);
