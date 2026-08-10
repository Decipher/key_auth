<?php

namespace Drupal\key_auth\PageCache;

use Drupal\Core\PageCache\RequestPolicyInterface;
use Drupal\key_auth\KeyAuthInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Cache policy for pages served from key auth.
 *
 * This policy disallows caching of requests that use key_auth for security
 * reasons. Otherwise responses for authenticated requests can get into the
 * page cache and could be delivered to unprivileged users.
 */
class DisallowKeyAuthRequests implements RequestPolicyInterface {

  public function __construct(
    protected KeyAuthInterface $keyAuth,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function check(Request $request) {
    if ($this->keyAuth->getKey($request)) {
      return self::DENY;
    }

    return NULL;
  }

}
