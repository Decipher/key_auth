<?php

namespace Drupal\key_auth;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Password\PasswordInterface;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Class KeyAuth.
 *
 * Handles all functionality regarding key authentication.
 */
class KeyAuth implements KeyAuthInterface {

  /**
   * Key detection method: Header.
   *
   * @var string
   */
  const DETECTION_METHOD_HEADER = 'header';

  /**
   * Key detection method: Query.
   *
   * @var string
   */
  const DETECTION_METHOD_QUERY = 'query';

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected PasswordInterface $passwordChecker,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getKey(Request $request) {
    $config = $this->configFactory->get('key_auth.settings');

    // Extract the configured detection methods.
    $methods = $config->get('detection_methods');

    // Extract the parameter name.
    $param_name = $config->get('param_name');

    // Check if header detection is enabled.
    if (in_array(self::DETECTION_METHOD_HEADER, $methods)) {
      if ($key = $request->headers->get($param_name)) {
        return $key;
      }
    }

    // Check if query detection is enabled.
    if (in_array(self::DETECTION_METHOD_QUERY, $methods)) {
      if ($key = $request->query->get($param_name)) {
        return $key;
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function getUserByKey(#[\SensitiveParameter] $key) {
    // Load user storage.
    $storage = $this->entityTypeManager->getStorage('user');

    $prefix = substr(hash('sha256', $key), 0, 8);

    // Query to find UIDs matching hashed key prefix.
    $uids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('api_key_prefix', $prefix)
      ->condition('status', 1)
      ->execute();

    /** @var \Drupal\user\UserInterface $user */
    foreach ($storage->loadMultiple($uids) as $user) {
      // Check if this user matches API key.
      if ($this->passwordChecker->check($key, $user->api_key->value)) {
        // Return the user.
        return $user;
      }
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function access(UserInterface $user) {
    return $user->hasPermission('use key authentication');
  }

  /**
   * {@inheritdoc}
   */
  public function generateKey() {
    $config = $this->configFactory->get('key_auth.settings');

    // Determine the key length.
    $length = $config->get('key_length');

    // Load user storage.
    $storage = $this->entityTypeManager->getStorage('user');

    do {
      // Generate a key.
      $key = substr(bin2hex(random_bytes($length)), 0, $length);

      // Query to see if this key is in use.
      $in_use = $storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('api_key', $key)
        ->execute();
    } while ($in_use);

    return $key;
  }

}
