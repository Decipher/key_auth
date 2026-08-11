<?php

namespace Drupal\key_auth\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\OpenModalDialogCommand;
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
   * Builds an AJAX response which displays the key in a modal.
   *
   * @param string $key
   *   The API key to display.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The AJAX response which opens the modal dialog.
   */
  public function displayKeyInModal($key) {
    $response = new AjaxResponse();
    $modal_form = [
      '#markup' => '<pre><code>' . $key . '</code></pre>',
      // Attach a small script to refresh the page when this dialog
      // is closed, to update the page with API key usage instructions.
      '#attached' => [
        'library' => [
          'key_auth/modal',
        ],
      ],
    ];
    $options = [
      'width' => '75%',
    ];
    $response->addCommand(new OpenModalDialogCommand('API Key', $modal_form, $options));
    return $response;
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

    // Attach dialog AJAX library so OpenModalDialogCommand works.
    $form['#attached']['library'][] = 'core/drupal.dialog.ajax';

    $form['key'] = [
      'label' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Key'),
      ],
      'description' => [
        '#type' => 'item',
        '#markup' => '<small>Your key is only viewable once, when you click "Generate new key"</small>',
      ],
      'key' => [
        '#type' => 'item',
        '#markup' => $key ? '******************************' : $this->t('You currently do not have a key'),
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
          '#markup' => $this->t('Include the following header in your API requests.<br><small>Note that &lt;your key&gt; should be the value provided when you click "Generate new key"</small>'),
        ],
        'example' => [
          '#type' => 'html_tag',
          '#tag' => 'pre',
          '#value' => $config->get('param_name') . ': &lt;your key&gt;',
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
          '#markup' => $this->t('Include the following query in the URL of your API requests.<br><small>Note that &lt;your key&gt; should be the value provided when you click "Generate new key</small>"'),
        ],
        'example' => [
          '#type' => 'html_tag',
          '#tag' => 'pre',
          '#value' => '?' . $config->get('param_name') . '=&lt;your key&gt;',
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
          '#submit' => ['::generateNewKeySubmit'],
          '#ajax' => [
            'callback' => '::ajaxGenerateNewKey',
          ],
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
    // Intentionally left empty. Each button has its own submit handler.
  }

  /**
   * Submit handler for generating a new key.
   *
   * @param array $form
   *   Form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Form state.
   */
  public function generateNewKeySubmit(array &$form, FormStateInterface $form_state) {
    /** @var \Drupal\user\UserInterface|null $user */
    $user = $this->entityTypeManager->getStorage('user')->load($form['#uid']);

    if ($user instanceof UserInterface) {
      // Generate a new key.
      $key = $this->keyAuth->generateKey();
      $prefix = substr(hash('sha256', $key), 0, 8);

      // Save it to the user.
      $user->set('api_key', $key);
      $user->set('api_key_prefix', $prefix);
      $user->save();

      // Store the key on the form state so the AJAX callback can access it.
      $form_state->set('generated_api_key', $key);

      // Alert the user.
      $this->messenger()->addMessage($this->t('A new key has been generated. You can only view this once:<br>@key', ["@key" => $key]));
    }
    else {
      $this->messenger()->addError($this->t('The user could not be loaded; no key was generated.'));
    }
  }

  /**
   * AJAX callback for the "Generate new key" button.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The AJAX response that opens the modal dialog.
   */
  public function ajaxGenerateNewKey(array &$form, FormStateInterface $form_state) {
    $key = $form_state->get('generated_api_key');
    $form_state->setRebuild();
    return $this->displayKeyInModal($key);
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
      $user->set('api_key_prefix', NULL);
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
