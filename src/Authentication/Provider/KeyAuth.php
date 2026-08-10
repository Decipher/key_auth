<?php

namespace Drupal\key_auth\Authentication\Provider;

use Drupal\Core\Authentication\AuthenticationProviderInterface;
use Drupal\key_auth\KeyAuthInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Key authentication provider.
 */
class KeyAuth implements AuthenticationProviderInterface {

  public function __construct(
    protected KeyAuthInterface $keyAuth,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(Request $request) {
    return (bool) $this->keyAuth->getKey($request);
  }

  /**
   * {@inheritdoc}
   */
  public function authenticate(Request $request) {
    // Get the provided key.
    if ($key = $this->keyAuth->getKey($request)) {
      // Find the linked user.
      if ($user = $this->keyAuth->getUserByKey($key)) {
        // Check access.
        if ($this->keyAuth->access($user)) {
          // Return the user.
          return $user;
        }
      }
    }
    return NULL;
  }

}
