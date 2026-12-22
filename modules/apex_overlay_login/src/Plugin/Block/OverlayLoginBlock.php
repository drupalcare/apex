<?php

declare(strict_types=1);

namespace Drupal\apex_overlay_login\Plugin\Block;

use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex_overlay_login\ApexOverlayLoginDefaults;
use Drupal\block\BlockInterface;
use Drupal\Component\Utility\Color;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Block\BlockManagerInterface;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Utility\Error;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a configurable Login Overlay block.
 *
 * This block is placed in the overlay_login region. The theme's
 * _overlay-login.html.twig partial provides the dialog wrapper structure.
 * This block just renders the login form and attaches JS/settings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
#[Block(
  id: 'apex_overlay_login',
  admin_label: new TranslatableMarkup('Login Overlay'),
  category: new TranslatableMarkup('APEX'),
)]
final class OverlayLoginBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a OverlayLoginBlock instance.
   *
   * @param array<string, mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\Core\Block\BlockManagerInterface $blockManager
   *   The block manager service.
   * @param \Drupal\Core\Session\AccountProxyInterface $currentUser
   *   The current user.
   * @param \Drupal\Core\Routing\RouteMatchInterface $routeMatch
   *   The current route match, used to stand this block down on the routes
   *   that already render a login form of their own.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds the overlay color input with the shared pattern and hex check.
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_overlay_login logger channel.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Used by blockForm() to warn when another enabled placement exists.
   *   build() is never told its own block entity ID (core's
   *   DefaultLazyPluginCollection passes only the settings), so the render
   *   side is handled in ApexOverlayLoginHooks::blockBuildAlter().
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly BlockManagerInterface $blockManager,
    private readonly AccountProxyInterface $currentUser,
    private readonly RouteMatchInterface $routeMatch,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
    private readonly LoggerInterface $logger,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   */
  public static function create(
    ContainerInterface $container,
    array $configuration,
    $plugin_id,
    $plugin_definition,
  ): self {
    return new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('plugin.manager.block'),
      $container->get('current_user'),
      $container->get('current_route_match'),
      $container->get('apex.form.color_field_builder'),
      $container->get('logger.factory')->get('apex_overlay_login'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function blockAccess(AccountInterface $account): AccessResult {
    // Stand down where a login form already exists, using core's own list:
    // UserLoginBlock::blockAccess() forbids itself on `user.login` and
    // `user.logout`
    // (core/modules/user/src/Plugin/Block/UserLoginBlock.php:71-78).
    // renderUserLoginBlock() skips core's access check, so without this the
    // page has two login forms (duplicate field names break autofill). The
    // check lives here, not there, so the trigger button is suppressed too.
    // `route.name` is required so the result is cached per route.
    $onALoginRoute = in_array(
      $this->routeMatch->getRouteName(),
      ['user.login', 'user.logout'],
      TRUE,
    );

    return AccessResult::allowedIf($account->isAnonymous() && !$onALoginRoute)
      ->addCacheContexts(['user.roles:authenticated', 'route.name']);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The block's default configuration.
   */
  public function defaultConfiguration(): array {
    return [
      'use_menu_login_link' => ApexOverlayLoginDefaults::USE_MENU_LOGIN_LINK,
      'trigger_text' => ApexOverlayLoginDefaults::TRIGGER_TEXT,
      'custom_triggers' => ApexOverlayLoginDefaults::CUSTOM_TRIGGERS,
      'animation_duration' => ApexOverlayLoginDefaults::ANIMATION_DURATION,
      'close_on_escape' => ApexOverlayLoginDefaults::CLOSE_ON_ESCAPE,
      'close_on_outside_click' => ApexOverlayLoginDefaults::CLOSE_ON_OUTSIDE_CLICK,
      'focus_trap' => ApexOverlayLoginDefaults::FOCUS_TRAP,
      'announce_to_screen_readers' => ApexOverlayLoginDefaults::ANNOUNCE_TO_SCREEN_READERS,
      'return_focus_on_close' => ApexOverlayLoginDefaults::RETURN_FOCUS_ON_CLOSE,
      'overlay_color' => ApexOverlayLoginDefaults::OVERLAY_COLOR,
      'overlay_opacity' => ApexOverlayLoginDefaults::OVERLAY_OPACITY,
      'panel_max_width' => ApexOverlayLoginDefaults::PANEL_MAX_WIDTH,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The block configuration form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The block configuration form array.
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form = parent::blockForm($form, $form_state);

    // Block intro text.
    $form['intro'] = [
      '#type' => 'markup',
      '#markup' => '<p>' . $this->t('This block displays a login overlay dialog that wraps the core login form. Place this block in the "Overlay Login" region. Configure the trigger, behavior, accessibility, and appearance settings below.') . '</p>',
      '#weight' => -100,
    ];

    // A second placement renders nothing (blockBuildAlter() stands it down);
    // warn the site builder before they save it.
    if ($this->anotherEnabledInstanceExists($form_state)) {
      $form['multiple_instance_warning'] = [
        '#type' => 'inline_template',
        '#template' => '<div class="messages messages--warning">{{ warning }}</div>',
        '#context' => [
          'warning' => $this->t('Another Login Overlay block is already placed and enabled in this theme. Only one instance renders at a time — the one placed first, ordered by weight then block ID — so this placement will render nothing while that one stays enabled.'),
        ],
        '#weight' => -99,
      ];
    }

    // Vertical tabs container.
    $form['settings_tabs'] = [
      '#type' => 'vertical_tabs',
      '#parents' => ['settings_tabs'],
      '#attached' => [
        'library' => [
          'core/drupal.vertical-tabs',
          'apex/admin-color-picker',
        ],
      ],
    ];

    // Trigger Settings Tab.
    $form['trigger_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Trigger Settings'),
      '#group' => 'settings_tabs',
      '#open' => TRUE,
    ];

    $form['trigger_settings']['use_menu_login_link'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use login link in user menu as trigger'),
      '#description' => $this->t('When enabled, the login link in the user account menu will be modified to open this overlay instead of navigating to the login page.'),
      '#default_value' => $this->configuration['use_menu_login_link'],
    ];

    $form['trigger_settings']['trigger_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Trigger Text'),
      '#description' => $this->t('The text displayed on the login trigger (e.g., "Login", "Sign In"). This text is translatable.'),
      '#default_value' => $this->configuration['trigger_text'],
      '#states' => [
        'visible' => [
          ':input[name="settings[trigger_settings][use_menu_login_link]"]' => ['checked' => TRUE],
        ],
        'required' => [
          ':input[name="settings[trigger_settings][use_menu_login_link]"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $form['trigger_settings']['custom_triggers'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Custom Trigger Selectors'),
      '#description' => $this->t('Comma-separated CSS selectors for additional elements that should open the overlay (e.g., ".my-login-link, #custom-trigger"). Allowed: letters, digits, spaces and %chars', [
        '%chars' => '. , # - _ [ ] = " \' ( ) : > + ~ * ^ $ |',
      ]),
      '#default_value' => $this->configuration['custom_triggers'],
      '#maxlength' => ApexOverlayLoginDefaults::MAX_LENGTHS['custom_triggers'],
    ];

    // Behavior Settings Tab.
    $form['behavior_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Behavior Settings'),
      '#group' => 'settings_tabs',
    ];

    $form['behavior_settings']['animation_duration'] = [
      '#type' => 'number',
      '#title' => $this->t('Animation Duration'),
      '#description' => $this->t('Duration of open/close animation in milliseconds.'),
      '#default_value' => $this->configuration['animation_duration'],
      '#min' => ApexOverlayLoginDefaults::min('animation_duration'),
      '#max' => ApexOverlayLoginDefaults::max('animation_duration'),
      '#step' => 50,
      '#field_suffix' => 'ms',
    ];

    $form['behavior_settings']['close_on_escape'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Close on Escape key'),
      '#description' => $this->t('Close the overlay when the Escape key is pressed.'),
      '#default_value' => $this->configuration['close_on_escape'],
    ];

    $form['behavior_settings']['close_on_outside_click'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Close on outside click'),
      '#description' => $this->t('Close the overlay when clicking outside of it.'),
      '#default_value' => $this->configuration['close_on_outside_click'],
    ];

    // Accessibility Settings Tab.
    $form['accessibility_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Accessibility Settings'),
      '#group' => 'settings_tabs',
    ];

    $form['accessibility_settings']['focus_trap'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable focus trap'),
      '#description' => $this->t('Keep keyboard focus within the overlay while open. This is recommended for accessibility.'),
      '#default_value' => $this->configuration['focus_trap'],
    ];

    $form['accessibility_settings']['announce_to_screen_readers'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Announce to screen readers'),
      '#description' => $this->t('Announce overlay open/close state to screen readers using ARIA live regions.'),
      '#default_value' => $this->configuration['announce_to_screen_readers'],
    ];

    $form['accessibility_settings']['return_focus_on_close'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Return focus on close'),
      '#description' => $this->t('Return focus to the trigger element when the overlay is closed.'),
      '#default_value' => $this->configuration['return_focus_on_close'],
    ];

    // Advanced Settings Tab.
    $form['advanced_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Advanced Settings'),
      '#group' => 'settings_tabs',
    ];

    // No z-index setting: the overlay is a popover, and the top layer it
    // opens into ignores z-index, so such a setting could never take effect.
    // `#required`: this backdrop always paints, so empty is not "inherit".
    // The server-side guard refuses anything but `#rrggbb`.
    $form['advanced_settings']['overlay_color'] = $this->colorFieldBuilder->build(
      $this->t('Overlay Background Color'),
      (string) $this->configuration['overlay_color'],
      'block.settings.apex_overlay_login',
      'overlay_color',
      properties: [
        '#description' => $this->t('The background color of the modal overlay (hex format).'),
        '#required' => TRUE,
      ],
    );

    $form['advanced_settings']['overlay_opacity'] = [
      '#type' => 'number',
      '#title' => $this->t('Overlay Opacity'),
      '#description' => $this->t('Opacity of the background overlay (0-100%).'),
      '#default_value' => $this->configuration['overlay_opacity'],
      '#min' => ApexOverlayLoginDefaults::min('overlay_opacity'),
      '#max' => ApexOverlayLoginDefaults::max('overlay_opacity'),
      '#field_suffix' => '%',
    ];

    $form['advanced_settings']['panel_max_width'] = [
      '#type' => 'number',
      '#title' => $this->t('Panel Max Width'),
      '#description' => $this->t('Maximum width of the login panel in pixels. Default: 450px'),
      '#default_value' => $this->configuration['panel_max_width'],
      '#min' => ApexOverlayLoginDefaults::min('panel_max_width'),
      '#max' => ApexOverlayLoginDefaults::max('panel_max_width'),
      '#field_suffix' => 'px',
    ];

    return $form;
  }

  /**
   * Whether another enabled placement of this plugin already exists.
   *
   * Excludes the block being edited, so re-saving it never warns about
   * itself. A new, unsaved placement has no id to exclude. Only placements in
   * the edited block's own theme count: core renders one theme's blocks per
   * page, so a placement in another theme never collides with this one.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The block configuration form state.
   *
   * @return bool
   *   TRUE if an enabled `apex_overlay_login` placement other than this one
   *   exists.
   */
  private function anotherEnabledInstanceExists(FormStateInterface $form_state): bool {
    $selfId = NULL;
    $theme = NULL;
    // FormState::getFormObject() warns when a form is built without a
    // callback object; read it defensively.
    $formObject = $form_state->getBuildInfo()['callback_object'] ?? NULL;
    if ($formObject instanceof EntityFormInterface) {
      $entity = $formObject->getEntity();
      if ($entity instanceof BlockInterface) {
        $theme = $entity->getTheme();
        if (!$entity->isNew()) {
          $selfId = $entity->id();
        }
      }
    }

    $properties = ['plugin' => 'apex_overlay_login', 'status' => TRUE];
    if (is_string($theme) && $theme !== '') {
      $properties['theme'] = $theme;
    }
    $blocks = $this->entityTypeManager
      ->getStorage('block')
      ->loadByProperties($properties);

    foreach (array_keys($blocks) as $id) {
      if ($id !== $selfId) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The block configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    // Validate trigger text is not empty when menu login link is enabled.
    $useMenuLoginLink = $form_state->getValue(['trigger_settings', 'use_menu_login_link']);
    $triggerText = $form_state->getValue(['trigger_settings', 'trigger_text']);
    if ($useMenuLoginLink && empty(trim((string) $triggerText))) {
      $form_state->setErrorByName(
        'settings][trigger_settings][trigger_text',
        $this->t('Trigger text is required when using the menu login link.')
      );
    }

    // Validate custom triggers contain only safe CSS selector characters.
    $customTriggers = $form_state->getValue(['trigger_settings', 'custom_triggers']);
    if (!empty($customTriggers) && !preg_match('/^[a-zA-Z0-9\s.,#\-_\[\]="\'():>+~*^$|]+$/', $customTriggers)) {
      $form_state->setErrorByName(
        'settings][trigger_settings][custom_triggers',
        $this->t('Custom trigger selectors contain invalid characters.')
      );
    }

    $this->validateRange(
      $form_state,
      'animation_duration',
      ['behavior_settings', 'animation_duration'],
      'settings][behavior_settings][animation_duration',
      $this->t('Animation duration must be between @min and @max milliseconds.', [
        '@min' => ApexOverlayLoginDefaults::min('animation_duration'),
        '@max' => ApexOverlayLoginDefaults::max('animation_duration'),
      ]),
    );

    $this->validateRange(
      $form_state,
      'overlay_opacity',
      ['advanced_settings', 'overlay_opacity'],
      'settings][advanced_settings][overlay_opacity',
      $this->t('Overlay opacity must be between @min and @max.', [
        '@min' => ApexOverlayLoginDefaults::min('overlay_opacity'),
        '@max' => ApexOverlayLoginDefaults::max('overlay_opacity'),
      ]),
    );

    // The schema Range does not run on config import, and this value reaches
    // `inner.style.maxWidth` in overlay-login.js unclamped.
    $this->validateRange(
      $form_state,
      'panel_max_width',
      ['advanced_settings', 'panel_max_width'],
      'settings][advanced_settings][panel_max_width',
      $this->t('Panel max width must be between @min and @max.', [
        '@min' => ApexOverlayLoginDefaults::min('panel_max_width'),
        '@max' => ApexOverlayLoginDefaults::max('panel_max_width'),
      ]),
    );
  }

  /**
   * Rejects a submitted number that falls outside its canonical range.
   *
   * Bounds and message both come from ApexOverlayLoginDefaults.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The submitted form state.
   * @param string $key
   *   The setting name, used to look up the range.
   * @param list<string> $valuePath
   *   The path to read the submitted value from.
   * @param string $errorName
   *   The element name to attach the error to.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $message
   *   The message shown when the value is out of range.
   */
  private function validateRange(
    FormStateInterface $form_state,
    string $key,
    array $valuePath,
    string $errorName,
    TranslatableMarkup $message,
  ): void {
    $value = $form_state->getValue($valuePath);

    if (!is_numeric($value)
      || $value < ApexOverlayLoginDefaults::min($key)
      || $value > ApexOverlayLoginDefaults::max($key)) {
      $form_state->setErrorByName($errorName, $message);
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The block configuration form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $useMenuLoginLink = (bool) $form_state->getValue([
      'trigger_settings', 'use_menu_login_link',
    ]);
    $this->configuration['use_menu_login_link'] = $useMenuLoginLink;

    // The trigger text is read only when the toggle is on; #states still
    // POSTs the hidden input, so switching off restores the default.
    if ($useMenuLoginLink) {
      $this->configuration['trigger_text'] = (string) $form_state->getValue([
        'trigger_settings', 'trigger_text',
      ]);
    }
    else {
      $this->resetToDefaults(['trigger_text']);
    }

    // Custom triggers are deliberately NOT gated by the toggle: the JS binds
    // them regardless, so they stay a live setting on their own.
    $this->configuration['custom_triggers'] = (string) $form_state->getValue([
      'trigger_settings', 'custom_triggers',
    ]);
    $this->configuration['animation_duration'] = (int) $form_state->getValue([
      'behavior_settings', 'animation_duration',
    ]);
    $this->configuration['close_on_escape'] = (bool) $form_state->getValue([
      'behavior_settings', 'close_on_escape',
    ]);
    $this->configuration['close_on_outside_click'] = (bool) $form_state->getValue([
      'behavior_settings', 'close_on_outside_click',
    ]);
    $this->configuration['focus_trap'] = (bool) $form_state->getValue([
      'accessibility_settings', 'focus_trap',
    ]);
    $this->configuration['announce_to_screen_readers'] = (bool) $form_state->getValue([
      'accessibility_settings', 'announce_to_screen_readers',
    ]);
    $this->configuration['return_focus_on_close'] = (bool) $form_state->getValue([
      'accessibility_settings', 'return_focus_on_close',
    ]);
    $this->configuration['overlay_color'] = (string) $form_state->getValue([
      'advanced_settings', 'overlay_color',
    ]);
    $this->configuration['overlay_opacity'] = (int) $form_state->getValue([
      'advanced_settings', 'overlay_opacity',
    ]);
    $this->configuration['panel_max_width'] = (int) $form_state->getValue([
      'advanced_settings', 'panel_max_width',
    ]);
  }

  /**
   * Restores the given configuration keys to their default values.
   *
   * #states hides an input but still POSTs it, so a toggled-off feature's
   * values are reset rather than left stored.
   *
   * @param list<string> $keys
   *   The configuration keys to reset.
   */
  private function resetToDefaults(array $keys): void {
    $defaults = $this->defaultConfiguration();

    foreach ($keys as $key) {
      $this->configuration[$key] = $defaults[$key];
    }
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The block render array.
   */
  public function build(): array {
    // Don't render for authenticated users.
    if ($this->currentUser->isAuthenticated()) {
      return [];
    }

    // Render the core user_login_block.
    $loginBlockContent = $this->renderUserLoginBlock();

    if (empty($loginBlockContent)) {
      return [];
    }

    $defaultConfiguration = $this->defaultConfiguration();

    // Convert hex color and opacity to RGBA.
    $overlayRgba = $this->hexToRgba(
      $this->configuration['overlay_color'] ?? '#000000',
      $this->configuration['overlay_opacity'] ?? 50
    );

    // Prepare settings for JavaScript.
    $jsSettings = [
      'useMenuLoginLink' => $this->configuration['use_menu_login_link'],
      'triggerText' => $this->configuration['trigger_text'],
      'customTriggers' => $this->configuration['custom_triggers'],
      'closeOnEscape' => $this->configuration['close_on_escape'],
      'closeOnOutsideClick' => $this->configuration['close_on_outside_click'],
      'focusTrap' => $this->configuration['focus_trap'],
      'announceToScreenReaders' => $this->configuration['announce_to_screen_readers'],
      'returnFocusOnClose' => $this->configuration['return_focus_on_close'],
      'overlayColor' => $overlayRgba,
      'panelMaxWidth' => $this->configuration['panel_max_width'],
    ];

    // A default duration is omitted: the CSS token falls to 0ms under
    // prefers-reduced-motion, and an inline value from the JS would outrank it.
    if ($this->configuration['animation_duration'] !== $defaultConfiguration['animation_duration']) {
      $jsSettings['animationDuration'] = $this->configuration['animation_duration'];
    }

    // Just render the login form content directly.
    // The theme's _overlay-login.html.twig partial provides the dialog wrapper.
    return [
      'login_form' => $loginBlockContent,
      '#attached' => [
        'library' => ['apex_overlay_login/overlay'],
        'drupalSettings' => [
          'apexOverlayLogin' => $jsSettings,
        ],
      ],
      '#cache' => [
        'contexts' => ['user.roles:authenticated'],
        'tags' => ['config:user.settings'],
      ],
    ];
  }

  /**
   * Converts hex color and opacity to RGBA string.
   *
   * @param string $hex
   *   Hex color code (e.g., #000000).
   * @param int $opacity
   *   Opacity value, clamped to 0-100.
   *
   * @return string
   *   RGBA color string (e.g., rgba(0, 0, 0, 0.5)).
   */
  private function hexToRgba(string $hex, int $opacity): string {
    $hex = ltrim($hex, '#');

    // Only a full six-digit hex is honored; 3-digit and non-hex values
    // degrade to the fallback (see the overlay_color schema comment).
    if (strlen($hex) !== 6 || !Color::validateHex($hex)) {
      return 'rgba(0, 0, 0, 0.5)';
    }

    $rgb = Color::hexToRgb($hex);
    $r = $rgb['red'];
    $g = $rgb['green'];
    $b = $rgb['blue'];

    // Config import bypasses the form and schema validation, so clamp here.
    $a = max(0, min(100, $opacity)) / 100;

    return sprintf('rgba(%d, %d, %d, %.2f)', $r, $g, $b, $a);
  }

  /**
   * Renders the core user_login_block.
   *
   * Skipping the core block's access check is safe because blockAccess()
   * already limits this to anonymous users off the login routes.
   *
   * @return array<string, mixed>
   *   The render array for the user login block.
   */
  private function renderUserLoginBlock(): array {
    try {
      $block = $this->blockManager->createInstance('user_login_block', []);
      return $block->build();
    }
    catch (\Exception $e) {
      // The overlay renders empty rather than breaking the page, but a login
      // form that cannot be built is a defect somebody must see.
      Error::logException($this->logger, $e);
      return [];
    }
  }

}
