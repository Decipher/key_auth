(function (Drupal, once) {
  Drupal.behaviors.keyAuthModalRefresh = {
    attach(context) {
      once('key-auth-modal-refresh', 'html', context).forEach(() => {
        document.addEventListener('dialog:afterclose', () => {
          window.location.reload();
        });
      });
    },
  };
})(Drupal, once);
