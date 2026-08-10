<?php

namespace Drupal\key_auth\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\key_auth\KeyAuth;
use Drupal\key_auth\KeyAuthInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Class UserKeyAuthForm.
 *
 * Provides a form to manage the user's key for authentication.
 */
class UserKeyAuthForm extends FormBase {

  public function __construct(
    protected AccountProxyInterface $currentUser,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected KeyAuthInterface $keyAuth,
    ConfigFactory $configFactory,
  ) {
    $this->setConfigFactory($configFactory);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('current_user'),
      $container->get('entity_type.manager'),
      $container->get('key_auth'),
      $container->get('config.factory')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'user_key_auth_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?UserInterface $user = NULL) {
    if (!$user) {
      throw new \InvalidArgumentException('A user must be provided to build the key authentication form.');
    }
    // Extract the user's key.
    $key = $user->api_key->value;

    // Store the user ID.
    $form['#uid'] = $user->id();

    $form['key'] = [
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Key'),
      ],
      'key' => [
        '#type' => 'item',
        '#markup' => $key ? $key : $this->t('You currently do not have a key'),
      ],
    ];

    $form['auth'] = [
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Authentication options'),
      ],
      '#access' => (bool) $key,
    ];

    $config = $this->configFactory->get('key_auth.settings');

    // Check if header detection is enabled.
    if (in_array(KeyAuth::DETECTION_METHOD_HEADER, $config->get('detection_methods'))) {
      $form['auth']['header'] = [
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'h5',
          '#value' => $this->t('Header'),
        ],
        'instructions' => [
          '#type' => 'item',
          '#markup' => $this->t('Include the following header in your API requests.'),
        ],
        'example' => [
          '#type' => 'html_tag',
          '#tag' => 'pre',
          '#value' => $config->get('param_name') . ': ' . $key,
        ],
      ];
    }

    // Check if query detection is enabled.
    if (in_array(KeyAuth::DETECTION_METHOD_QUERY, $config->get('detection_methods'))) {
      $form['auth']['query'] = [
        'label' => [
          '#type' => 'html_tag',
          '#tag' => 'h5',
          '#value' => $this->t('Query'),
        ],
        'instructions' => [
          '#type' => 'item',
          '#markup' => $this->t('Include the following query in the URL of your API requests.'),
        ],
        'example' => [
          '#type' => 'html_tag',
          '#tag' => 'pre',
          '#value' => '?' . $config->get('param_name') . '=' . $key,
        ],
      ];
    }

    if (
      (
        $user->id() == $this->currentUser->id()
        && $this->currentUser->hasPermission('manage own auth keys')
      )
      || $this->currentUser->hasPermission('manage any auth keys')
    ) {
      $form['actions'] = [
        'new' => [
          '#type' => 'submit',
          '#value' => $this->t('Generate new key'),
        ],
        'delete' => [
          '#type' => 'submit',
          '#value' => $this->t('Delete current key'),
          '#access' => (bool) $key,
          '#submit' => ['::deleteKey'],
        ],
      ];
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    // Generate a new key.
    /** @var \Drupal\user\UserInterface|null $user */
    $user = $this->entityTypeManager->getStorage('user')->load($form['#uid']);

    if ($user instanceof UserInterface) {
      $user->set('api_key', $this->keyAuth->generateKey());
      $user->save();
      $this->messenger()->addMessage($this->t('A new key has been generated.'));
    }
    else {
      $this->messenger()->addError($this->t('The user could not be loaded; no key was generated.'));
    }
  }

  /**
   * Submit handler to delete the key.
   */
  public function deleteKey(array &$form, FormStateInterface $form_state) {
    // Delete the key.
    /** @var \Drupal\user\UserInterface|null $user */
    $user = $this->entityTypeManager->getStorage('user')->load($form['#uid']);

    if ($user instanceof UserInterface) {
      $user->set('api_key', NULL);
      $user->save();
      $this->messenger()->addMessage($this->t('Your key has been deleted.'));
    }
    else {
      $this->messenger()->addError($this->t('The user could not be loaded; no key was deleted.'));
    }
  }

  /**
   * Access handler for the form.
   *
   * @param \Drupal\user\UserInterface $user
   *   The user entity being edited.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   The access result.
   */
  public function checkAccess(UserInterface $user) {
    // Check if the user being edited is not the current user.
    if ($user->id() != $this->currentUser->id()) {
      // Check admin-access.
      $access = AccessResult::allowedIfHasPermissions($this->currentUser, ['manage any auth keys'], 'OR');
    }
    else {
      $access = AccessResult::allowedIfHasPermissions($this->currentUser, ['manage any auth keys', 'view own auth keys'], 'OR');
    }

    // Add caching.
    $access->addCacheContexts(['user.permissions']);
    $access->addCacheableDependency($user);

    return $access;
  }

}
