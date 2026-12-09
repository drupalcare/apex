<?php

declare(strict_types=1);

namespace Drupal\apex_social\Plugin\Block;

use Drupal\apex\Service\Color\HexColorInterface;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Security\SvgSanitizerInterface;
use Drupal\apex_social\ApexSocialDefaults;
use Drupal\apex_social\Service\Platform\PlatformRegistryInterface;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a configurable Social Icons block.
 *
 * Allows users to add, edit, reorder, and remove social media links with
 * support for both built-in platforms and custom SVG icons.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
#[Block(
  id: 'apex_social_icons',
  admin_label: new TranslatableMarkup('Social Icons'),
  category: new TranslatableMarkup('APEX'),
)]
final class SocialIconsBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a SocialIconsBlock instance.
   *
   * @param array<string, mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\apex_social\Service\Platform\PlatformRegistryInterface $platformRegistry
   *   The platform registry service.
   * @param \Drupal\apex\Service\Security\SvgSanitizerInterface $svgSanitizer
   *   The SVG sanitizer service.
   * @param \Drupal\apex\Service\Color\HexColorInterface $hexColor
   *   The one owner of the APEX stored hex form.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   Builds both color inputs.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly PlatformRegistryInterface $platformRegistry,
    private readonly SvgSanitizerInterface $svgSanitizer,
    private readonly HexColorInterface $hexColor,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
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
    $instance = new self(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('apex_social.platform.registry'),
      $container->get('apex.security.svg_sanitizer'),
      $container->get('apex.color.hex'),
      $container->get('apex.form.color_field_builder'),
    );
    $instance->setStringTranslation($container->get('string_translation'));
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array{social__links: array<string, array{platform: string, url: string, weight: int, enabled: bool}>, social__size: string, social__color_mode: string, social__custom_color: string, social__shape: string, social__style: string, social__fill: string, social__hover: string, social__entrance: string, social__tooltip_on: bool}
   *   The block's default configuration.
   */
  public function defaultConfiguration(): array {
    return [
      'social__links' => $this->getDefaultLinks(),
      'social__size' => ApexSocialDefaults::SIZE,
      'social__color_mode' => ApexSocialDefaults::COLOR_MODE,
      'social__custom_color' => ApexSocialDefaults::CUSTOM_COLOR,
      'social__shape' => ApexSocialDefaults::SHAPE,
      'social__style' => ApexSocialDefaults::STYLE,
      'social__fill' => ApexSocialDefaults::FILL,
      'social__hover' => ApexSocialDefaults::HOVER,
      'social__entrance' => ApexSocialDefaults::ENTRANCE,
      'social__tooltip_on' => ApexSocialDefaults::TOOLTIP,
    ];
  }

  /**
   * Returns default social links configuration.
   *
   * These match the default social links from apex_theme settings,
   * providing a ready-to-use configuration for new block instances.
   *
   * @return array<string, array{platform: string, url: string, weight: int, enabled: bool}>
   *   Array of default social links with keys:
   *   - platform: The platform identifier.
   *   - url: The default URL (placeholder).
   *   - weight: Display order weight.
   *   - enabled: Whether the link is enabled.
   */
  private function getDefaultLinks(): array {
    $weight = 0;
    $defaults = [
      'facebook' => 'https://www.facebook.com/yourpage',
      'twitter' => 'https://x.com/yourhandle',
      'bluesky' => 'https://bsky.app/profile/yourhandle',
      'linkedin' => 'https://www.linkedin.com/company/yourcompany',
      'instagram' => 'https://www.instagram.com/yourhandle',
      'youtube' => 'https://www.youtube.com/user/yourchannel',
      'pinterest' => 'https://www.pinterest.com/yourprofile',
      'mastodon' => 'https://mastodon.social/@yourhandle',
      'threads' => 'https://www.threads.net/@yourhandle',
      'tiktok' => 'https://www.tiktok.com/@yourhandle',
      'reddit' => 'https://www.reddit.com/user/yourprofile',
      'whatsapp' => 'https://wa.me/yourphonenumber',
      'telegram' => 'https://t.me/yourhandle',
      'snapchat' => 'https://www.snapchat.com/add/yourhandle',
      'drupal' => 'https://www.drupal.org/u/yourprofile',
      'rss' => 'rss.xml',
      'email' => 'contact@example.com',
    ];

    $links = [];
    foreach ($defaults as $platform => $url) {
      $links[$platform] = [
        'platform' => $platform,
        'url' => $url,
        'weight' => $weight++,
        'enabled' => FALSE,
      ];
    }

    return $links;
  }

  /**
   * {@inheritdoc}
   *
   * Only string keys are processed; integer keys are skipped.
   *
   * @param array<string, mixed> $form
   *   The block configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @return array<string, mixed>
   *   The built block configuration form.
   */
  public function blockForm(
    $form,
    FormStateInterface $form_state,
  ): array {
    $form = parent::blockForm($form, $form_state);

    // Attach admin library for color picker and styling.
    $form['#attached']['library'][] = 'apex_social/admin';
    $form['#attached']['library'][] =
      'apex/admin-color-picker';

    // Form state storage carries links across Ajax rebuilds.
    if ($form_state->has('social_links')) {
      $links = $form_state->get('social_links');
    }
    else {
      $links = $this->configuration['social__links']
        ?? [];
      $form_state->set('social_links', $links);
    }

    // Sort links by weight.
    uasort(
      $links,
      static fn(array $a, array $b): int
        => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0),
    );

    // Vertical tabs container — use #parents to fix
    // nesting under 'settings'.
    $form['settings_tabs'] = [
      '#type' => 'vertical_tabs',
      '#parents' => ['settings_tabs'],
      '#attached' => [
        'library' => ['core/drupal.vertical-tabs'],
      ],
    ];

    $config = $this->configuration;
    $this->buildFormTabSocialLinks($form, $links);
    $this->buildFormTabDisplay($form, $config);
    $this->buildFormTabEffects($form, $config);

    return $form;
  }

  /**
   * Builds the Social Links tab for the block form.
   *
   * Contains the draggable links table, add-link form
   * with custom platform support, and Ajax controls.
   *
   * @param array<string, mixed> &$form
   *   The form array to populate.
   * @param array<array-key, array<string, mixed>> $links
   *   The current social links configuration,
   *   sorted by weight.
   */
  private function buildFormTabSocialLinks(
    array &$form,
    array $links,
  ): void {
    $form['links_section'] = [
      '#type' => 'details',
      '#title' => $this->t('Social Links'),
      '#group' => 'settings_tabs',
      '#open' => TRUE,
    ];

    $form['links_section']['social__links'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Platform'),
        $this->t('URL'),
        $this->t('Weight'),
        $this->t('Enabled'),
        $this->t('Operations'),
      ],
      '#empty' => $this->t(
        'No social links added yet. Click "Add Link" to add one.',
      ),
      '#tabledrag' => [
        [
          'action' => 'order',
          'relationship' => 'sibling',
          'group' => 'link-weight',
        ],
      ],
      '#attributes' => [
        'id' => 'social-links-table',
      ],
      '#prefix' => '<div id="social-links-wrapper">',
      '#suffix' => '</div>',
    ];

    $weight = 0;
    foreach ($links as $key => $link) {
      // Skip integer keys (indexed arrays).
      if (!is_string($key)) {
        continue;
      }
      $form['links_section']['social__links'][$key] =
        $this->buildLinkRow($key, $link, $weight);
      $weight++;
    }

    // Add link button and form.
    $form['links_section']['add_link'] = [
      '#type' => 'details',
      '#title' => $this->t('Add New Link'),
      '#open' => FALSE,
    ];

    $platformOptions =
      ['' => $this->t('- Select Platform -')]
      + $this->platformRegistry->getPlatformOptions()
      + ['custom' => $this->t('Custom')];

    $form['links_section']['add_link']['new_platform'] = [
      '#type' => 'select',
      '#title' => $this->t('Platform'),
      '#options' => $platformOptions,
      '#attributes' => [
        'class' => [
          'apex-social__platform-select',
        ],
      ],
    ];

    $form['links_section']['add_link']['new_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('URL'),
      '#description' => $this->t(
        'Enter URL, relative path (e.g., rss.xml), or email address.',
      ),
      '#maxlength' => 2048,
      // The Add Link button limits validation to this subtree, so
      // blockValidate() never sees the field; an element validator does.
      '#element_validate' => [[static::class, 'validateNewUrl']],
    ];

    $selectorName = 'settings[links_section]'
      . '[add_link][new_platform]';

    $form['links_section']['add_link']['custom_settings'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => [
          'apex-social__custom-settings',
        ],
      ],
      '#states' => [
        'visible' => [
          ':input[name="' . $selectorName . '"]' => [
            'value' => 'custom',
          ],
        ],
      ],
    ];

    $form['links_section']['add_link']['custom_settings']['new_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#description' => $this->t(
        'Display name for this platform.',
      ),
      '#maxlength' => 128,
    ];

    $form['links_section']['add_link']['custom_settings']['new_icon'] = [
      '#type' => 'textarea',
      '#title' => $this->t('SVG Icon'),
      '#description' => $this->t(
        'Paste the SVG code for this icon. The SVG should use fill="currentColor" for color inheritance.',
      ),
      '#rows' => 4,
    ];

    // Transient input with no schema key; its validator sits inside the
    // Add Link validation subtree, so a bad color is refused on add.
    $form['links_section']['add_link']['custom_settings']['new_color'] =
      $this->colorFieldBuilder->build(
        $this->t('Brand Color'),
        '',
        properties: [
          '#description' => $this->t('Hex color code (e.g., #1877f2).'),
          '#weight' => 50,
        ],
      );

    $form['links_section']['add_link']['add_button'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add Link'),
      '#name' => 'add_link',
      '#submit' => [
        [static::class, 'addLinkSubmit'],
      ],
      '#ajax' => [
        'callback' => [
          static::class,
          'ajaxRefreshLinks',
        ],
        'wrapper' => 'social-links-wrapper',
      ],
      '#limit_validation_errors' => [
        ['settings', 'links_section', 'add_link'],
      ],
    ];
  }

  /**
   * Builds the Display Settings tab for the block form.
   *
   * Contains icon size, color mode, custom color,
   * shape, and fill style controls.
   *
   * @param array<string, mixed> &$form
   *   The form array to populate.
   * @param array<string, mixed> $config
   *   The block configuration array.
   */
  private function buildFormTabDisplay(
    array &$form,
    array $config,
  ): void {
    $form['display_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Display Settings'),
      '#group' => 'settings_tabs',
    ];

    $form['display_settings']['social__size'] = [
      '#type' => 'select',
      '#title' => $this->t('Icon Size'),
      '#options' => [
        'small' => $this->t('Small'),
        'medium' => $this->t('Medium'),
        'large' => $this->t('Large'),
      ],
      '#default_value' => $config['social__size'],
      '#weight' => 10,
    ];

    $form['display_settings']['social__color_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Color Mode'),
      '#options' => [
        'brand' => $this->t(
          'Brand Colors (each icon uses its platform color)',
        ),
        'custom' => $this->t(
          'Custom Color (all icons use one color)',
        ),
      ],
      '#default_value' => $config['social__color_mode'],
      '#weight' => 40,
    ];

    $colorSelector =
      'settings[display_settings][social__color_mode]';

    $form['display_settings']['social__custom_color'] = $this->colorFieldBuilder->build(
      $this->t('Custom Color'),
      (string) $config['social__custom_color'],
      'block.settings.apex_social_icons',
      'social__custom_color',
      properties: [
        '#description' => $this->t('Hex color code (e.g., #333333).'),
        '#states' => [
          'visible' => [
            ':input[name="' . $colorSelector . '"]' => [
              'value' => 'custom',
            ],
          ],
          'required' => [
            ':input[name="' . $colorSelector . '"]' => [
              'value' => 'custom',
            ],
          ],
        ],
      ],
    );

    $form['display_settings']['social__shape'] = [
      '#type' => 'select',
      '#title' => $this->t('Icon Shape'),
      '#options' => [
        'circle' => $this->t('Circle'),
        'rounded' => $this->t('Rounded Square'),
        'square' => $this->t('Square'),
        'pill' => $this->t('Pill'),
      ],
      '#default_value' => $config['social__shape'],
      '#weight' => 20,
    ];

    $form['display_settings']['social__style'] = [
      '#type' => 'select',
      '#title' => $this->t('Display Style'),
      '#description' => $this->t('Tooltips apply only to the icon-only style.'),
      '#options' => [
        'icon_only' => $this->t('Icon only'),
        'icon_label' => $this->t('Icon and label'),
        'label_only' => $this->t('Label only'),
      ],
      '#default_value' => $config['social__style'] ?? ApexSocialDefaults::STYLE,
      '#weight' => 21,
    ];

    $form['display_settings']['social__fill'] = [
      '#type' => 'select',
      '#title' => $this->t('Fill Style'),
      '#options' => [
        'none' => $this->t('None (default)'),
        'solid' => $this->t('Solid'),
        'outline' => $this->t('Outline'),
      ],
      '#default_value' => $config['social__fill'],
      '#weight' => 30,
    ];
  }

  /**
   * Builds the Effects tab for the block form.
   *
   * Contains hover effect, entrance animation, and
   * tooltip toggle controls.
   *
   * @param array<string, mixed> &$form
   *   The form array to populate.
   * @param array<string, mixed> $config
   *   The block configuration array.
   */
  private function buildFormTabEffects(
    array &$form,
    array $config,
  ): void {
    $form['effects'] = [
      '#type' => 'details',
      '#title' => $this->t('Effects'),
      '#group' => 'settings_tabs',
    ];

    $form['effects']['social__hover'] = [
      '#type' => 'select',
      '#title' => $this->t('Hover Effect'),
      '#options' => [
        'scale' => $this->t('Scale (default)'),
        'bounce' => $this->t('Bounce'),
        'lift' => $this->t('Lift'),
        'glow' => $this->t('Glow'),
      ],
      '#default_value' => $config['social__hover'],
    ];

    $form['effects']['social__entrance'] = [
      '#type' => 'select',
      '#title' => $this->t('Entrance Animation'),
      '#description' => $this->t(
        'Animation when icons first appear in the viewport.',
      ),
      '#options' => [
        'none' => $this->t('None'),
        'fade' => $this->t('Fade'),
        'slide' => $this->t('Slide Up'),
      ],
      '#default_value' => $config['social__entrance'],
    ];

    $form['effects']['social__tooltip_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show tooltips'),
      '#description' => $this->t(
        'Show platform name on hover.',
      ),
      '#default_value' => $config['social__tooltip_on'],
    ];
  }

  /**
   * Builds a table row for a social link.
   *
   * @param string $key
   *   The link key.
   * @param array<string, mixed> $link
   *   The link configuration.
   * @param int $weight
   *   The link weight.
   *
   * @return array<string, mixed>
   *   The form element for the table row.
   */
  private function buildLinkRow(string $key, array $link, int $weight): array {
    $platform = $link['platform'] ?? '';
    $isCustom = $platform === 'custom';
    $label = $isCustom
      ? ($link['label'] ?? $this->t('Custom'))
      : ($this->platformRegistry->getPlatform($platform)['label'] ?? $platform);

    // Escape label to prevent XSS.
    $escapedLabel = Html::escape((string) $label);

    $row = [
      '#attributes' => ['class' => ['draggable']],
      '#weight' => $weight,
    ];

    $row['platform'] = [
      '#type' => 'container',
      'label' => [
        '#markup' => '<strong>' . $escapedLabel . '</strong>',
      ],
      'platform_value' => [
        '#type' => 'hidden',
        '#value' => Html::escape($platform),
      ],
    ];

    // Store custom data in hidden fields.
    // Note: Hidden field values are escaped by Drupal's form API on output.
    // Additional sanitization happens in blockSubmit before saving.
    if ($isCustom) {
      $row['platform']['custom_label'] = [
        '#type' => 'hidden',
        '#value' => $link['label'] ?? '',
      ];
      $row['platform']['custom_icon'] = [
        '#type' => 'hidden',
        '#value' => $link['icon'] ?? '',
      ];
      $row['platform']['custom_color'] = [
        '#type' => 'hidden',
        '#value' => $link['color'] ?? '',
      ];
    }

    $row['url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('URL'),
      '#title_display' => 'invisible',
      '#default_value' => $link['url'] ?? '',
      '#size' => 40,
      '#maxlength' => 2048,
      '#placeholder' => $this->t('URL, path, or email'),
    ];

    $row['weight'] = [
      '#type' => 'weight',
      '#title' => $this->t('Weight'),
      '#title_display' => 'invisible',
      '#default_value' => $weight,
      '#attributes' => ['class' => ['link-weight']],
    ];

    $row['enabled'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      '#title_display' => 'invisible',
      '#default_value' => $link['enabled'] ?? TRUE,
    ];

    $row['operations'] = [
      '#type' => 'submit',
      '#value' => $this->t('Remove'),
      '#name' => 'remove_' . $key,
      '#submit' => [[static::class, 'removeLinkSubmit']],
      '#ajax' => [
        'callback' => [static::class, 'ajaxRefreshLinks'],
        'wrapper' => 'social-links-wrapper',
      ],
      '#limit_validation_errors' => [],
      '#attributes' => [
        'class' => ['button--danger'],
      ],
    ];

    return $row;
  }

  /**
   * Validates the Add Link URL before the row is stored.
   *
   * Runs inside the Add Link subtree so a bad URL is refused on add.
   *
   * @param array<mixed, mixed> $element
   *   The new_url form element.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function validateNewUrl(array &$element, FormStateInterface $form_state): void {
    $url = trim((string) ($element['#value'] ?? ''));

    // Empty is not an error here: addLinkSubmit() returns early, and the
    // field is equally the "nothing to add" state on every other submit.
    if ($url === '') {
      return;
    }

    if (!self::isValidUrl($url)) {
      $form_state->setError(
        $element,
        new TranslatableMarkup('Invalid URL or email address.'),
      );
    }
  }

  /**
   * Submit handler for adding a new link.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function addLinkSubmit(array &$form, FormStateInterface $form_state): void {
    $addLink = $form_state->getValue(['settings', 'links_section', 'add_link']);
    $platform = $addLink['new_platform'] ?? '';
    $url = $addLink['new_url'] ?? '';

    if (empty($platform) || empty($url)) {
      return;
    }

    // Get existing links from form state storage.
    $links = $form_state->get('social_links') ?? [];

    // Fill a shipped empty row for this platform rather than add a dead
    // duplicate, keeping its position.
    $key = NULL;
    foreach ($links as $existingKey => $existing) {
      if (($existing['platform'] ?? '') === $platform
        && trim((string) ($existing['url'] ?? '')) === '') {
        $key = $existingKey;
        break;
      }
    }

    // A populated platform row may gain a second one (two accounts).
    $weight = $key === NULL
      ? count($links)
      : (int) ($links[$key]['weight'] ?? count($links));
    $key ??= $platform . '_' . time();

    // Build the new link.
    $newLink = [
      'platform' => $platform,
      'url' => $url,
      'weight' => $weight,
      'enabled' => TRUE,
    ];

    // Add custom fields if it's a custom platform.
    if ($platform === 'custom') {
      $customSettings = $addLink['custom_settings'] ?? [];
      $newLink['label'] = $customSettings['new_label'] ?? '';
      $newLink['icon'] = $customSettings['new_icon'] ?? '';
      $newLink['color'] = $customSettings['new_color'] ?? '';
    }

    $links[$key] = $newLink;

    // Update form state storage.
    $form_state->set('social_links', $links);

    // A filled row already has posted (empty) user input, which Drupal
    // prefers over #default_value on rebuild; overwrite it.
    $userInput = $form_state->getUserInput();
    if (isset($userInput['settings']['links_section']['social__links'][$key])) {
      $userInput['settings']['links_section']['social__links'][$key]['url'] = $url;
      $userInput['settings']['links_section']['social__links'][$key]['enabled'] = 1;
      $form_state->setUserInput($userInput);
    }

    // Clear the add form user input.
    $userInput = $form_state->getUserInput();
    if (isset($userInput['settings']['links_section']['add_link'])) {
      $userInput['settings']['links_section']['add_link']['new_platform'] = '';
      $userInput['settings']['links_section']['add_link']['new_url'] = '';
      if (isset($userInput['settings']['links_section']['add_link']['custom_settings'])) {
        $userInput['settings']['links_section']['add_link']['custom_settings']['new_label'] = '';
        $userInput['settings']['links_section']['add_link']['custom_settings']['new_icon'] = '';
        $userInput['settings']['links_section']['add_link']['custom_settings']['new_color'] = '';
      }
      $form_state->setUserInput($userInput);
    }

    $form_state->setRebuild();
  }

  /**
   * Submit handler for removing a link.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public static function removeLinkSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $buttonName = $trigger['#name'] ?? '';

    if (str_starts_with($buttonName, 'remove_')) {
      $key = substr($buttonName, 7);
      $links = $form_state->get('social_links') ?? [];
      unset($links[$key]);
      $form_state->set('social_links', $links);
    }

    $form_state->setRebuild();
  }

  /**
   * Ajax callback to refresh the links table.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The links table element.
   */
  public static function ajaxRefreshLinks(array &$form, FormStateInterface $form_state): array {
    return $form['settings']['links_section']['social__links'];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The block configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    // Validate custom color.
    $colorMode = $form_state->getValue(['display_settings', 'social__color_mode']);
    $customColor = $form_state->getValue(['display_settings', 'social__custom_color']);

    if ($colorMode === 'custom' && empty($customColor)) {
      $form_state->setErrorByName(
        'settings][display_settings][social__custom_color',
        $this->t('Custom color is required when using custom color mode.')
      );
    }

    // The hex check is the color builder's '#element_validate', deliberately
    // not gated on the mode (testInvalidCustomColorIsRejected).
    // Validate links.
    $linksData = $form_state->getValue(['links_section', 'social__links']) ?? [];
    foreach ($linksData as $key => $link) {
      // Scalar gate: skip integer keys (indexed arrays from sequences).
      if (!is_string($key)) {
        continue;
      }
      $platform = $link['platform']['platform_value'] ?? '';
      $url = $link['url'] ?? '';

      // Validate URL field.
      if (!empty($url)) {
        if (!self::isValidUrl($url)) {
          $form_state->setErrorByName(
            'settings][links_section][social__links][' . $key . '][url',
            $this->t('Invalid URL or email address for @platform.', ['@platform' => $platform])
          );
        }
      }

      // Validate custom platform fields.
      if ($platform === 'custom') {
        $icon = $link['platform']['custom_icon'] ?? '';
        $label = $link['platform']['custom_label'] ?? '';
        $color = $link['platform']['custom_color'] ?? '';

        // Validate SVG icon.
        if (!empty($icon) && !$this->svgSanitizer->isValidSvg($icon)) {
          $form_state->setErrorByName(
            'settings][links_section][social__links][' . $key . '][platform][custom_icon',
            $this->t('The SVG icon contains invalid or unsafe content.')
          );
        }

        // Validate label (prevent HTML injection).
        if (!empty($label) && $label !== strip_tags($label)) {
          $form_state->setErrorByName(
            'settings][links_section][social__links][' . $key . '][platform][custom_label',
            $this->t('The label cannot contain HTML tags.')
          );
        }

        // Validate custom brand color.
        if (!empty($color) && !$this->hexColor->isStoredHex($color)) {
          $form_state->setErrorByName(
            'settings][links_section][social__links][' . $key . '][platform][custom_color',
            $this->t('Enter a valid hex color code (e.g., #1877f2).')
          );
        }
      }
    }
  }

  /**
   * Validates a URL, email address, or relative path.
   *
   * @param string $url
   *   The URL to validate.
   *
   * @return bool
   *   TRUE if valid, FALSE otherwise.
   */
  private static function isValidUrl(string $url): bool {
    $url = trim($url);

    if (empty($url)) {
      return FALSE;
    }

    // Block dangerous URI schemes.
    $dangerousSchemes = ['javascript:', 'data:', 'vbscript:', 'file:'];
    $urlLower = strtolower($url);
    foreach ($dangerousSchemes as $scheme) {
      if (str_starts_with($urlLower, $scheme)) {
        return FALSE;
      }
    }

    // Valid email address.
    if (filter_var($url, FILTER_VALIDATE_EMAIL)) {
      return TRUE;
    }

    // Valid absolute URL (http/https).
    if (UrlHelper::isValid($url, TRUE)) {
      return TRUE;
    }

    // Valid relative path (e.g. rss.xml, /feed, /#anchor, /page?x=1).
    // isExternal() treats a leading `//` as external (UrlHelper.php:269),
    // which rejects protocol-relative URLs. The scheme check above is still
    // needed: core's relative regex allows `:`, so `javascript:` matches it.
    if (!UrlHelper::isExternal($url) && UrlHelper::isValid($url, FALSE)) {
      return TRUE;
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The block configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $linksData = $form_state->getValue(['links_section', 'social__links']) ?? [];

    // Process links to extract proper structure.
    $processedLinks = [];
    foreach ($linksData as $key => $link) {
      $platform = $link['platform']['platform_value'] ?? '';
      if (empty($platform)) {
        continue;
      }

      // Sanitize URL - trim whitespace.
      $url = trim($link['url'] ?? '');

      $processedLink = [
        'platform' => $platform,
        'url' => $url,
        'weight' => (int) ($link['weight'] ?? 0),
        'enabled' => !empty($link['enabled']),
      ];

      // Include custom fields with sanitization.
      if ($platform === 'custom') {
        // Sanitize label - escape HTML entities.
        $label = trim($link['platform']['custom_label'] ?? '');
        $processedLink['label'] = Html::escape($label);

        // Sanitize SVG - remove dangerous elements/attributes.
        $icon = trim($link['platform']['custom_icon'] ?? '');
        $processedLink['icon'] = $this->svgSanitizer->sanitize($icon);

        // Sanitize color - only allow valid hex colors.
        $color = trim($link['platform']['custom_color'] ?? '');
        $processedLink['color'] = $this->hexColor->isStoredHex($color)
          ? $color
          : '';
      }

      $processedLinks[$key] = $processedLink;
    }

    // Sort by weight.
    uasort(
      $processedLinks,
      static fn(array $a, array $b): int
        => $a['weight'] <=> $b['weight'],
    );

    $this->configuration['social__links'] = $processedLinks;
    $this->configuration['social__size'] = $form_state->getValue(['display_settings', 'social__size']);
    $colorMode = $form_state->getValue(['display_settings', 'social__color_mode']);
    $this->configuration['social__color_mode'] = $colorMode;

    // `#states` is client-side only, so the hidden color still POSTs; reset
    // it to the default when the mode is not Custom.
    $this->configuration['social__custom_color'] = $colorMode === 'custom'
      ? $form_state->getValue(['display_settings', 'social__custom_color'])
      : ApexSocialDefaults::CUSTOM_COLOR;
    $this->configuration['social__shape'] = $form_state->getValue(['display_settings', 'social__shape']);
    $this->configuration['social__style'] = $form_state->getValue(['display_settings', 'social__style']);
    $this->configuration['social__fill'] = $form_state->getValue(['display_settings', 'social__fill']);
    $this->configuration['social__hover'] = $form_state->getValue(['effects', 'social__hover']);
    $this->configuration['social__entrance'] = $form_state->getValue(['effects', 'social__entrance']);
    $this->configuration['social__tooltip_on'] = (bool) $form_state->getValue(['effects', 'social__tooltip_on']);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The block render array.
   */
  public function build(): array {
    $links = $this->configuration['social__links'] ?? [];
    $size = $this->configuration['social__size'] ?? ApexSocialDefaults::SIZE;
    $colorMode = $this->configuration['social__color_mode']
      ?? ApexSocialDefaults::COLOR_MODE;
    $customColor = $this->configuration['social__custom_color']
      ?? ApexSocialDefaults::CUSTOM_COLOR;
    $shape = $this->configuration['social__shape']
      ?? ApexSocialDefaults::SHAPE;
    $fill = $this->configuration['social__fill'] ?? ApexSocialDefaults::FILL;
    $style = $this->configuration['social__style'] ?? ApexSocialDefaults::STYLE;
    // Clamped: config import reaches this with no form involved.
    if (!in_array($style, ['icon_only', 'icon_label', 'label_only'], TRUE)) {
      $style = ApexSocialDefaults::STYLE;
    }
    $hover = $this->configuration['social__hover']
      ?? ApexSocialDefaults::HOVER;
    $entrance = $this->configuration['social__entrance']
      ?? ApexSocialDefaults::ENTRANCE;
    // As in apex_share: a tooltip repeats the visible label otherwise.
    $tooltip = $style === 'icon_only' && (bool) ($this->configuration['social__tooltip_on']
      ?? ApexSocialDefaults::TOOLTIP);

    // Filter enabled links and sort by weight.
    $enabledLinks = array_filter($links, static fn(array $link): bool => !empty($link['enabled']));
    uasort($enabledLinks, static fn(array $a, array $b): int => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0));

    if (empty($enabledLinks)) {
      return [];
    }

    // Build feature libraries for lazy attachment in Twig.
    $featureLibraries = $this->buildFeatureLibraries($shape, $fill, $hover, $entrance, $tooltip);

    // Build link data for each item.
    // Container template will render icons and apply platform class to <li>.
    $linkItems = [];
    foreach ($enabledLinks as $link) {
      $platform = $link['platform'] ?? '';
      $isCustom = $platform === 'custom';
      $rawUrl = $link['url'] ?? '';

      // Determine if URL is an email address.
      $isEmail = filter_var($rawUrl, FILTER_VALIDATE_EMAIL) !== FALSE;

      // Format URL appropriately.
      $url = $this->formatUrl($rawUrl, $isEmail);

      // Get icon and label.
      if ($isCustom) {
        // Re-sanitize SVG on output (defense in depth).
        $icon = $this->svgSanitizer->sanitize($link['icon'] ?? '');
        // Label was escaped on save, but ensure safety.
        $label = Html::escape($link['label'] ?? (string) $this->t('Custom'));
        // Custom platforms need their configured color for brand mode.
        // Trust boundary: icons.twig interpolates this into a style
        // attribute, and config import can bypass blockValidate(), so only a
        // stored hex is passed on.
        $brandColor = $link['color'] ?? '';
        if (!$this->hexColor->isStoredHex($brandColor)) {
          $brandColor = '';
        }
      }
      else {
        $icon = $this->platformRegistry->getIcon($platform, $fill);
        $platformData = $this->platformRegistry->getPlatform($platform);
        $label = $platformData['label'] ?? $platform;
        $brandColor = '';
      }

      $linkItems[] = [
        'platform' => Html::escape($platform),
        'url' => $url,
        'label' => $label,
        'svg' => $icon,
        'brand_color' => $brandColor,
        'is_email' => $isEmail,
        // Only off-site links open in a new tab.
        'new_tab' => !$isEmail && UrlHelper::isExternal($rawUrl),
      ];
    }

    return [
      '#type' => 'component',
      '#component' => 'apex_social:icons',
      '#props' => [
        'links' => $linkItems,
        'size' => $size,
        'color_mode' => $colorMode,
        'custom_color' => $customColor !== '' ? $customColor : NULL,
        'shape' => $shape,
        'style' => $style,
        'fill' => $fill,
        'hover' => $hover,
        'entrance' => $entrance,
        'tooltip' => $tooltip,
      ],
      '#attached' => [
        'library' => $featureLibraries,
      ],
      '#cache' => [
        'contexts' => ['languages'],
      ],
    ];
  }

  /**
   * Builds the list of feature libraries to lazy-load.
   *
   * @param string $shape
   *   The icon shape (circle, rounded, square, pill).
   * @param string $fill
   *   The fill style (none, solid, outline).
   * @param string $hover
   *   The hover effect (scale, bounce, lift, glow).
   * @param string $entrance
   *   The entrance animation (none, fade, slide).
   * @param bool $tooltip
   *   Whether tooltips are enabled.
   *
   * @return list<string>
   *   Array of library IDs to attach.
   */
  private function buildFeatureLibraries(string $shape, string $fill, string $hover, string $entrance, bool $tooltip): array {
    $libraries = [];

    if ($shape !== 'circle') {
      $libraries[] = 'apex_social/shape-' . $shape;
    }

    if ($fill !== 'none') {
      $libraries[] = 'apex_social/fill-' . $fill;
    }

    if ($hover !== 'scale') {
      $libraries[] = 'apex_social/hover-' . $hover;
    }

    if ($entrance !== 'none') {
      $libraries[] = 'apex_social/entrance-' . $entrance;
      $libraries[] = 'apex_social/entrance';
    }

    if ($tooltip) {
      $libraries[] = 'apex_social/tooltip';
    }

    return $libraries;
  }

  /**
   * Formats a URL for safe output.
   *
   * @param string $url
   *   The raw URL.
   * @param bool $isEmail
   *   Whether the URL is an email address.
   *
   * @return string
   *   The formatted URL safe for href attribute.
   */
  private function formatUrl(string $url, bool $isEmail): string {
    $url = trim($url);

    if (empty($url)) {
      return '#';
    }

    // Block dangerous URI schemes.
    $urlLower = strtolower($url);
    $dangerousSchemes = ['javascript:', 'data:', 'vbscript:', 'file:'];
    foreach ($dangerousSchemes as $scheme) {
      if (str_starts_with($urlLower, $scheme)) {
        return '#';
      }
    }

    // Email addresses are returned bare: the icon component adds `mailto:`
    // itself (icon.twig:19).
    if ($isEmail) {
      return Html::escape($url);
    }

    // Absolute URLs are returned as-is (already validated).
    if (str_starts_with($urlLower, 'http://') || str_starts_with($urlLower, 'https://')) {
      return UrlHelper::stripDangerousProtocols($url);
    }

    // Relative paths are returned as-is.
    return Html::escape($url);
  }

}
