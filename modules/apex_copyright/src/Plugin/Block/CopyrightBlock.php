<?php

declare(strict_types=1);

namespace Drupal\apex_copyright\Plugin\Block;

use Drupal\apex\Service\Security\CssClassValidatorInterface;
use Drupal\apex_copyright\CopyrightDefaults;
use Drupal\apex_copyright\Service\Copyright\LinkTypeRegistryInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\BubbleableMetadata;
use Drupal\Core\Render\Markup;
use Drupal\Core\Render\RenderContext;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Theme\ThemeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Provides a configurable Copyright block.
 *
 * Allows users to configure copyright text, legal links, branding,
 * and display options with Schema.org support.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
#[Block(
  id: 'apex_copyright_block',
  admin_label: new TranslatableMarkup('Copyright'),
  category: new TranslatableMarkup('APEX'),
)]
final class CopyrightBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Full-form parents of the "Add New Link" sub-form.
   *
   * Ajax handlers see the whole block-configure form, so their value paths
   * carry the leading "settings" segment that blockSubmit() paths do not.
   *
   * @var list<string>
   */
  private const ADD_LINK_PARENTS = [
    'settings',
    'legal_links_tab',
    'add_link',
  ];

  /**
   * Constructs a CopyrightBlock instance.
   *
   * @param array<string, mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\apex_copyright\Service\Copyright\LinkTypeRegistryInterface $linkTypeRegistry
   *   The link type registry service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory service.
   * @param \Symfony\Component\HttpFoundation\RequestStack $requestStack
   *   The request stack service.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager (for resolving logo).
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Security\CssClassValidatorInterface $cssClassValidator
   *   Validates admin-entered CSS class strings.
   * @param \Drupal\Core\Render\RendererInterface $renderer
   *   Renders the `processed_text` element that replaced check_markup().
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The request time, which decides the printed year and when it expires.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly LinkTypeRegistryInterface $linkTypeRegistry,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly RequestStack $requestStack,
    private readonly ThemeManagerInterface $themeManager,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly CssClassValidatorInterface $cssClassValidator,
    private readonly RendererInterface $renderer,
    private readonly TimeInterface $time,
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
      $container->get('apex_copyright.link_type.registry'),
      $container->get('config.factory'),
      $container->get('request_stack'),
      $container->get('theme.manager'),
      $container->get('Drupal\Core\Extension\ThemeSettingsProvider'),
      $container->get('apex.security.css_class_validator'),
      $container->get('renderer'),
      $container->get('datetime.time'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The block's default configuration, keyed by setting name. The keys and
   *   value types are the ones declared for block.settings.apex_copyright_block
   *   in config/schema/apex_copyright.schema.yml.
   */
  public function defaultConfiguration(): array {
    // Every feature ON by default (owner 2026-10-24): a site owner can switch
    // any of them off, but cannot discover a feature that never shows.
    return [
      'copyright__text' => '© %year% %site_name%. All rights reserved.',
      'copyright__start_year' => '',
      'copyright__auto_year_on' => TRUE,
      'copyright__organization_name' => '',
      'copyright__organization_url' => '',
      'copyright__legal_links' => $this->getDefaultLegalLinks(),
      'copyright__powered_by_text' => 'Powered by APEX',
      'copyright__developer_name' => 'Flash Web Center, LLC',
      'copyright__developer_url' => 'https://flashwebcenter.com/',
      'copyright__use_formatted_on' => FALSE,
      'copyright__formatted_text' => ['value' => '', 'format' => 'basic_html'],
      'copyright__show_logo_on' => TRUE,
      'copyright__layout' => 'inline',
      'copyright__separator' => '|',
      'copyright__alignment' => 'center',
      'copyright__collapse_breakpoint' => CopyrightDefaults::DEFAULT_BREAKPOINT,
      'copyright__show_icons_on' => TRUE,
      'copyright__extra_classes' => '',
      'copyright__schema_org_enabled_on' => TRUE,
      'copyright__schema_org_type' => 'Organization',
      'copyright__business_registration' => '',
    ];
  }

  /**
   * {@inheritdoc}
   *
   * Legal links may arrive as a list (recipes, Hatchout packages). Core's
   * mergeDeep() appends list entries after the typed defaults, so they are
   * folded into string keys here: the one place that stored config, the
   * block form and build() all read from.
   *
   * @param array<string, mixed> $configuration
   *   The block configuration.
   */
  public function setConfiguration(array $configuration): void {
    parent::setConfiguration($configuration);
    $this->configuration['copyright__legal_links'] = self::normalizeLegalLinks(
      (array) ($this->configuration['copyright__legal_links'] ?? []),
    );
  }

  /**
   * Folds list-keyed legal links into the type-keyed shape.
   *
   * A list entry for a typed link replaces the entry stored under that type.
   * Custom links, a second entry of one type and entries without a type get a
   * unique string key, so no entry is lost. String-keyed links pass unchanged.
   *
   * @param array<int|string, mixed> $links
   *   The legal links, keyed by type, by list index, or both.
   *
   * @return array<string, array<string, mixed>>
   *   The legal links, every one under a string key.
   */
  public static function normalizeLegalLinks(array $links): array {
    $normalized = [];
    $listed = [];
    foreach ($links as $key => $link) {
      if (!is_array($link)) {
        continue;
      }
      if (is_string($key)) {
        $normalized[$key] = $link;
        continue;
      }
      $listed[$key] = $link;
    }

    $folded = [];
    foreach ($listed as $index => $link) {
      $type = (string) ($link['type'] ?? '');
      if ($type !== '' && $type !== 'custom' && !isset($folded[$type])) {
        $normalized[$type] = $link + ($normalized[$type] ?? []);
        $folded[$type] = TRUE;
        continue;
      }
      $base = $type !== '' ? $type : 'link';
      $key = $base . '_' . $index;
      while (isset($normalized[$key])) {
        $key .= '_' . $index;
      }
      $normalized[$key] = $link;
    }

    return $normalized;
  }

  /**
   * Returns default legal links configuration.
   *
   * @return array<string, array{
   *   type: string,
   *   label: string,
   *   url: string,
   *   weight: int,
   *   enabled: bool,
   *   new_tab: bool,
   *   }>
   *   Array of default legal links, keyed by link type ID.
   */
  private function getDefaultLegalLinks(): array {
    $links = [];
    $weight = 0;

    foreach ($this->linkTypeRegistry->getLinkTypes() as $typeId => $typeData) {
      if ($typeId === 'custom') {
        continue;
      }

      $links[$typeId] = [
        'type' => $typeId,
        'label' => $typeData['label'],
        'url' => $typeData['default_url'],
        'weight' => $weight++,
        'enabled' => FALSE,
        'new_tab' => FALSE,
      ];
    }

    return $links;
  }

  /**
   * {@inheritdoc}
   *
   * Only string keys are acted on; integer keys are skipped.
   *
   * @param array<string, mixed> $form
   *   The block plugin subform structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return array<string, mixed>
   *   The populated block plugin subform.
   */
  public function blockForm(
    $form,
    FormStateInterface $form_state,
  ): array {
    $form = parent::blockForm($form, $form_state);

    // The admin JS gets link types and site name from here, so it keeps no
    // second copy.
    $form['#attached']['library'][] =
      'apex_copyright/admin';

    $linkTypes = [];
    foreach ($this->linkTypeRegistry->getLinkTypes() as $typeId => $typeData) {
      $linkTypes[$typeId] = [
        'label' => $typeData['label'],
        'defaultUrl' => $typeData['default_url'],
      ];
    }
    $form['#attached']['drupalSettings']['apexCopyright'] = [
      'linkTypes' => $linkTypes,
      'siteName' => (string) $this->configFactory
        ->get('system.site')->get('name'),
    ];

    // Vertical tabs container.
    $form['settings_tabs'] = [
      '#type' => 'vertical_tabs',
      '#parents' => ['settings_tabs'],
      '#attached' => [
        'library' => ['core/drupal.vertical-tabs'],
      ],
    ];

    $config = $this->configuration;

    $this->buildFormTabCopyright($form, $config);
    $this->buildFormTabLegalLinks(
      $form,
      $config,
      $form_state,
    );
    $this->buildFormTabBranding($form, $config);
    $this->buildFormTabDisplay($form, $config);
    $this->buildFormTabSchema($form, $config);

    return $form;
  }

  /**
   * Builds the Copyright tab fields.
   *
   * @param array<string, mixed> &$form
   *   The form array to populate.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabCopyright(
    array &$form,
    array $config,
  ): void {
    $form['copyright_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Copyright'),
      '#group' => 'settings_tabs',
      '#open' => TRUE,
    ];

    $tab = &$form['copyright_tab'];

    $tab['copyright__text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Copyright Text'),
      '#description' => $this->t('Use %year% for current year and %site_name% for site name. Example: © %year% %site_name%. All rights reserved.'),
      '#default_value' => $config['copyright__text'],
      '#maxlength' => 512,
    ];

    $tab['copyright__start_year'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Start Year'),
      '#description' => $this->t('Optional. The year the site started, used only as the opening year of a range: 2020 becomes "2020-@year". It appears where the Copyright Text above contains %year%; without %year% no year is shown.', ['@year' => date('Y')]),
      '#default_value' => $config['copyright__start_year'],
      '#size' => 6,
      '#maxlength' => 4,
    ];

    // The current year is used either way: the start year only opens a range.
    // See processCopyrightText().
    $tab['copyright__auto_year_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show a year range when a start year is set'),
      '#description' => $this->t('With a start year above, shows "2020-@year". Unchecked, only the current year is shown. The year always tracks the current year — it cannot be frozen.', ['@year' => date('Y')]),
      '#default_value' => $config['copyright__auto_year_on'],
    ];

    $tab['copyright__organization_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Organization Name'),
      '#description' => $this->t('Override the site name in copyright text. Leave empty to use site name. It appears where the Copyright Text above contains %site_name%.'),
      '#default_value' => $config['copyright__organization_name'],
      '#maxlength' => 255,
    ];

    $tab['copyright__organization_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Organization URL'),
      '#description' => $this->t('Optional. When set, the organization name in the Copyright Text links to this address.'),
      '#default_value' => $config['copyright__organization_url'] ?? '',
      '#maxlength' => 2048,
    ];
  }

  /**
   * Builds the Legal Links tab fields.
   *
   * @param array<string, mixed> &$form
   *   The form array to populate.
   * @param array<string, mixed> $config
   *   The block configuration values.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  private function buildFormTabLegalLinks(
    array &$form,
    array $config,
    FormStateInterface $form_state,
  ): void {
    // Get links from form state storage or config.
    if ($form_state->has('copyright__legal_links')) {
      $links = $form_state->get(
        'copyright__legal_links',
      );
    }
    else {
      $links = $config['copyright__legal_links'] ?? [];
      $form_state->set(
        'copyright__legal_links',
        $links,
      );
    }

    // Sort links by weight.
    uasort(
      $links,
      static fn(array $a, array $b): int
        => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0),
    );

    $form['legal_links_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Legal Links'),
      '#group' => 'settings_tabs',
    ];

    $tab = &$form['legal_links_tab'];

    // The Ajax wrapper spans the table only: if it also covered the Add Link
    // button, the button stopped working after the first click. The add
    // fields therefore keep their values after an add (see addLinkSubmit()).
    $tab['copyright__legal_links'] = [
      '#type' => 'table',
      '#header' => [
        $this->t('Type'),
        $this->t('Label'),
        $this->t('URL'),
        $this->t('Weight'),
        $this->t('Enabled'),
        $this->t('New Tab'),
        $this->t('Operations'),
      ],
      '#empty' => $this->t(
        'No legal links configured.',
      ),
      '#tabledrag' => [
        [
          'action' => 'order',
          'relationship' => 'sibling',
          'group' => 'link-weight',
        ],
      ],
      '#attributes' => [
        'id' => 'legal-links-table',
      ],
      '#prefix' => '<div id="legal-links-wrapper">',
      '#suffix' => '</div>',
    ];

    $weight = 0;
    foreach ($links as $key => $link) {
      // setConfiguration() gives every stored link a string key; this guards
      // links added to form state by other code.
      if (!is_string($key)) {
        continue;
      }
      $tab['copyright__legal_links'][$key] =
        $this->buildLinkRow($key, $link, $weight);
      $weight++;
    }

    // Add link section.
    $tab['add_link'] = [
      '#type' => 'details',
      '#title' => $this->t('Add New Link'),
      '#open' => FALSE,
    ];

    $typeOptions = [
      '' => $this->t('- Select Type -'),
    ] + $this->linkTypeRegistry->getLinkTypeOptions();

    $tab['add_link']['new_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Link Type'),
      '#options' => $typeOptions,
    ];

    $tab['add_link']['new_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#description' => $this->t(
        'Override the default label if needed.',
      ),
      '#maxlength' => 128,
    ];

    $tab['add_link']['new_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('URL'),
      '#description' => $this->t('Enter URL or path (e.g., /privacy-policy or https://example.com/privacy).'),
      '#maxlength' => 2048,
    ];

    $tab['add_link']['add_button'] = [
      '#type' => 'submit',
      '#value' => $this->t('Add Link'),
      '#name' => 'add_link',
      '#submit' => [[$this, 'addLinkSubmit']],
      '#ajax' => [
        'callback' => [
          $this,
          'ajaxRefreshLinks',
        ],
        'wrapper' => 'legal-links-wrapper',
      ],
      '#limit_validation_errors' => [
        self::ADD_LINK_PARENTS,
      ],
    ];
  }

  /**
   * Builds the Branding & Credit tab fields.
   *
   * @param array<string, mixed> &$form
   *   The form array to populate.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabBranding(
    array &$form,
    array $config,
  ): void {
    // #states selectors must match the HTML name attribute, which Drupal
    // builds from #parents only, not from the form id.
    $prefix = 'settings';

    $form['branding_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Branding & Credit'),
      '#description' => $this->t('Optional footer lines shown with the copyright block (beside the logo if enabled). Use either the three simple fields below, or one formatted HTML field—not both.'),
      '#group' => 'settings_tabs',
    ];

    $tab = &$form['branding_tab'];

    $tab['copyright__use_formatted_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Use one formatted text field for branding and credit'),
      '#description' => $this->t('When checked, a rich text field replaces the Powered by, Developer name, and Developer URL fields below.'),
      '#default_value' => $config['copyright__use_formatted_on'],
    ];

    $formatted = $config['copyright__formatted_text'] ?? [];
    $selector = ':input[name="' . $prefix
      . '[branding_tab]'
      . '[copyright__use_formatted_on]"]';
    $formattedWrapperStates = [
      'visible' => [
        $selector => ['checked' => TRUE],
      ],
    ];
    $simpleFieldStates = [
      'visible' => [
        $selector => ['checked' => FALSE],
      ],
    ];

    // Wrap text_format in a container so #states
    // hides the whole composite (textarea + format).
    $tab['formatted_wrapper'] = [
      '#type' => 'container',
      '#states' => $formattedWrapperStates,
    ];
    $tab['formatted_wrapper']['copyright__formatted_text'] = [
      '#type' => 'text_format',
      '#title' => $this->t('Branding and credit (replaces the simple fields below)'),
      '#description' => $this->t('Enter your branding and credit text. Links and basic HTML are allowed.'),
      '#default_value' => $formatted['value'] ?? '',
      '#format' => $formatted['format'] ?? 'basic_html',
    ];

    $tab['copyright__powered_by_text'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Powered By Text'),
      '#description' => $this->t('E.g., "Built with Drupal" or "Powered by APEX".'),
      '#default_value' => $config['copyright__powered_by_text'],
      '#maxlength' => 255,
      '#states' => $simpleFieldStates,
    ];

    $tab['copyright__developer_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t(
        'Developer/Agency Name',
      ),
      '#description' => $this->t(
        'Name of the developer or agency.',
      ),
      '#default_value' => $config['copyright__developer_name'],
      '#maxlength' => 255,
      '#states' => $simpleFieldStates,
    ];

    $tab['copyright__developer_url'] = [
      '#type' => 'url',
      '#title' => $this->t(
        'Developer/Agency URL',
      ),
      '#description' => $this->t(
        'Link to developer or agency website.',
      ),
      '#default_value' => $config['copyright__developer_url'],
      '#maxlength' => 2048,
      '#states' => $simpleFieldStates,
    ];

    $tab['copyright__show_logo_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show small site logo'),
      '#description' => $this->t('Display a small version of the site logo in the copyright area.'),
      '#default_value' => $config['copyright__show_logo_on'],
    ];
  }

  /**
   * Builds the Display Settings tab fields.
   *
   * @param array<string, mixed> &$form
   *   The form array to populate.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabDisplay(
    array &$form,
    array $config,
  ): void {
    $prefix = 'settings';

    $form['display_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Display Settings'),
      '#group' => 'settings_tabs',
    ];

    $tab = &$form['display_tab'];

    $tab['copyright__layout'] = [
      '#type' => 'select',
      '#title' => $this->t('Layout'),
      '#options' => [
        'inline' => $this->t(
          'Inline (single line)',
        ),
        'stacked' => $this->t(
          'Stacked (vertical)',
        ),
        'two-column' => $this->t('Two Column'),
      ],
      '#default_value' => $config['copyright__layout'],
    ];

    $tab['copyright__separator'] = [
      '#type' => 'select',
      '#title' => $this->t('Link Separator'),
      '#description' => $this->t('Character shown between legal links (Pipe, Bullet, Dash, Slash) or none. Applies to Inline, Stacked, and Two Column layouts.'),
      '#options' => [
        '|' => $this->t('Pipe ( | )'),
        '•' => $this->t('Bullet ( • )'),
        '-' => $this->t('Dash ( - )'),
        '/' => $this->t('Slash ( / )'),
        ' ' => $this->t('Space'),
        'none' => $this->t('None'),
      ],
      '#default_value' => $config['copyright__separator'],
    ];

    $tab['copyright__alignment'] = [
      '#type' => 'select',
      '#title' => $this->t('Text Alignment'),
      '#options' => [
        'left' => $this->t('Left'),
        'center' => $this->t('Center'),
        'right' => $this->t('Right'),
      ],
      '#default_value' => $config['copyright__alignment'],
    ];

    $layoutSelector = ':input[name="' . $prefix
      . '[display_tab][copyright__layout]"]';
    // Clamped like the render side: an out-of-range stored value (schema-legal)
    // would make the whole block form fail browser validation.
    $storedBreakpoint = (int) $config['copyright__collapse_breakpoint'];
    $tab['copyright__collapse_breakpoint'] = [
      '#type' => 'number',
      '#title' => $this->t(
        'Collapse breakpoint (px)',
      ),
      '#description' => $this->t('Below this width everything collapses and stacks vertically.'),
      '#default_value' => max(
        CopyrightDefaults::MIN_BREAKPOINT,
        min(CopyrightDefaults::MAX_BREAKPOINT, $storedBreakpoint),
      ),
      '#min' => CopyrightDefaults::MIN_BREAKPOINT,
      '#max' => CopyrightDefaults::MAX_BREAKPOINT,
      '#step' => 1,
      '#field_suffix' => 'px',
      '#states' => [
        'invisible' => [
          $layoutSelector => [
            'value' => 'stacked',
          ],
        ],
      ],
    ];

    $tab['copyright__show_icons_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t(
        'Show icons for legal links',
      ),
      '#description' => $this->t(
        'Display small icons next to legal links.',
      ),
      '#default_value' => $config['copyright__show_icons_on'],
    ];

    $tab['copyright__extra_classes'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Extra CSS Classes'),
      '#description' => $this->t(
        'Additional CSS classes for styling.',
      ),
      '#default_value' => $config['copyright__extra_classes'],
      '#maxlength' => 255,
    ];
  }

  /**
   * Builds the Schema.org (SEO) tab fields.
   *
   * @param array<string, mixed> &$form
   *   The form array to populate.
   * @param array<string, mixed> $config
   *   The block configuration values.
   */
  private function buildFormTabSchema(
    array &$form,
    array $config,
  ): void {
    $prefix = 'settings';

    $form['schema_tab'] = [
      '#type' => 'details',
      '#title' => $this->t('Schema.org (SEO)'),
      '#group' => 'settings_tabs',
    ];

    $tab = &$form['schema_tab'];

    $tab['copyright__schema_org_enabled_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t(
        'Enable Schema.org structured data',
      ),
      '#description' => $this->t(
        'Add Organization schema markup for SEO.',
      ),
      '#default_value' => $config['copyright__schema_org_enabled_on'],
    ];

    $schemaSelector = ':input[name="' . $prefix
      . '[schema_tab]'
      . '[copyright__schema_org_enabled_on]"]';
    $tab['copyright__schema_org_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Organization Type'),
      '#options' => [
        'Organization' => $this->t(
          'Organization',
        ),
        'Corporation' => $this->t('Corporation'),
        'LocalBusiness' => $this->t(
          'Local Business',
        ),
        'NGO' => $this->t('Non-Profit (NGO)'),
        'EducationalOrganization' => $this->t(
          'Educational Organization',
        ),
        'GovernmentOrganization' => $this->t(
          'Government Organization',
        ),
      ],
      '#default_value' => $config['copyright__schema_org_type'],
      '#states' => [
        'visible' => [
          $schemaSelector => ['checked' => TRUE],
        ],
      ],
    ];

    // Only used by the Schema.org data, so hidden with that toggle.
    $tab['copyright__business_registration'] = [
      '#type' => 'textfield',
      '#title' => $this->t(
        'Business Registration / License Number',
      ),
      '#description' => $this->t('Optional registration or license number to display.'),
      '#default_value' => $config['copyright__business_registration'],
      '#maxlength' => 128,
      '#states' => [
        'visible' => [
          $schemaSelector => ['checked' => TRUE],
        ],
      ],
    ];
  }

  /**
   * Builds a table row for a legal link.
   *
   * @param string $key
   *   The link key.
   * @param array<string, mixed> $link
   *   The link configuration. Every key is read with a fallback, so a
   *   partially populated row is valid input.
   * @param int $weight
   *   The link weight.
   *
   * @return array<string, mixed>
   *   The form element for the table row.
   */
  private function buildLinkRow(string $key, array $link, int $weight): array {
    $typeId = ($link['type'] ?? '') ?: 'custom';
    $typeData = $this->linkTypeRegistry->getLinkType($typeId);
    $typeLabel = $typeData['label'] ?? $typeId;

    $row = [
      '#attributes' => ['class' => ['draggable']],
      '#weight' => $weight,
    ];

    $row['type'] = [
      '#type' => 'container',
      'label' => [
        '#markup' => '<strong>' . $typeLabel . '</strong>',
      ],
      'type_value' => [
        '#type' => 'hidden',
        '#value' => $typeId,
      ],
    ];

    $row['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Label'),
      '#title_display' => 'invisible',
      '#default_value' => $link['label'] ?? $typeLabel,
      '#size' => 20,
      '#maxlength' => 128,
    ];

    $row['url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('URL'),
      '#title_display' => 'invisible',
      '#default_value' => $link['url'] ?? '',
      '#size' => 30,
      '#maxlength' => 2048,
      '#placeholder' => $this->t('URL or path'),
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
      '#default_value' => $link['enabled'] ?? FALSE,
    ];

    $row['new_tab'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('New Tab'),
      '#title_display' => 'invisible',
      '#default_value' => $link['new_tab'] ?? FALSE,
    ];

    $row['operations'] = [
      '#type' => 'submit',
      '#value' => $this->t('Remove'),
      '#name' => 'remove_' . $key,
      '#submit' => [[$this, 'removeLinkSubmit']],
      '#ajax' => [
        'callback' => [$this, 'ajaxRefreshLinks'],
        'wrapper' => 'legal-links-wrapper',
      ],
      '#limit_validation_errors' => [],
      '#attributes' => [
        'class' => ['button--danger'],
      ],
    ];

    return $row;
  }

  /**
   * Submit handler for adding a new link.
   *
   * @param array<string, mixed> $form
   *   The complete form structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  public function addLinkSubmit(array &$form, FormStateInterface $form_state): void {
    $addLink = $form_state->getValue(self::ADD_LINK_PARENTS);
    $type = $addLink['new_type'] ?? '';
    $url = $addLink['new_url'] ?? '';

    if (empty($type)) {
      return;
    }

    $links = $form_state->get('copyright__legal_links') ?? [];

    // Generate unique key.
    $key = $type . '_' . time();

    // Get default label from registry.
    $typeData = $this->linkTypeRegistry->getLinkType($type);
    $defaultLabel = $typeData['label'] ?? $type;
    $defaultUrl = $typeData['default_url'] ?? '';

    $links[$key] = [
      'type' => $type,
      'label' => $addLink['new_label'] ?: $defaultLabel,
      'url' => $url ?: $defaultUrl,
      'weight' => count($links),
      'enabled' => TRUE,
      'new_tab' => FALSE,
    ];

    $form_state->set('copyright__legal_links', $links);

    // The add-form inputs are not cleared: they sit outside the Ajax wrapper
    // (see buildFormTabLegalLinks()), so nothing re-renders them.
    $form_state->setRebuild();
  }

  /**
   * Submit handler for removing a link.
   *
   * @param array<string, mixed> $form
   *   The complete form structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  public function removeLinkSubmit(array &$form, FormStateInterface $form_state): void {
    $trigger = $form_state->getTriggeringElement();
    $buttonName = $trigger['#name'] ?? '';

    if (str_starts_with($buttonName, 'remove_')) {
      $key = substr($buttonName, 7);
      $links = $form_state->get('copyright__legal_links') ?? [];
      unset($links[$key]);
      $form_state->set('copyright__legal_links', $links);
    }

    $form_state->setRebuild();
  }

  /**
   * Ajax callback to refresh the links table.
   *
   * @param array<string, mixed> $form
   *   The complete form structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return array<string, mixed>
   *   The legal links table render array to replace in the page.
   */
  public function ajaxRefreshLinks(array &$form, FormStateInterface $form_state): array {
    return $form['settings']['legal_links_tab']['copyright__legal_links'];
  }

  /**
   * {@inheritdoc}
   *
   * The start year is printed as the opening year of a range, so it must be
   * a four-digit year no later than the current one; anything else would
   * print a range that runs backwards or is not a year at all.
   *
   * @param array<string, mixed> $form
   *   The block plugin subform structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $year = trim((string) $form_state->getValue(
      ['copyright_tab', 'copyright__start_year'],
    ));
    if ($year === '') {
      return;
    }
    $current = (int) date('Y', $this->time->getRequestTime());
    if (preg_match('/^\d{4}$/', $year) !== 1 || (int) $year > $current) {
      $form_state->setError(
        $form['copyright_tab']['copyright__start_year'],
        $this->t('The start year must be a four-digit year no later than @year.', [
          '@year' => $current,
        ]),
      );
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The block plugin subform structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    // Values are relative to the block plugin subform (no "settings" prefix).
    $this->configuration['copyright__text'] = $form_state->getValue(['copyright_tab', 'copyright__text']);
    $this->configuration['copyright__start_year'] = $form_state->getValue(['copyright_tab', 'copyright__start_year']);
    $this->configuration['copyright__auto_year_on'] = $form_state->getValue(['copyright_tab', 'copyright__auto_year_on']);
    $this->configuration['copyright__organization_name'] = $form_state->getValue([
      'copyright_tab', 'copyright__organization_name',
    ]);
    $this->configuration['copyright__organization_url'] = $form_state->getValue([
      'copyright_tab', 'copyright__organization_url',
    ]);

    // Process legal links.
    $linksData = $form_state->getValue([
      'legal_links_tab', 'copyright__legal_links',
    ]) ?? [];
    $processedLinks = [];

    foreach ($linksData as $key => $link) {
      $type = $link['type']['type_value'] ?? '';
      if (empty($type)) {
        continue;
      }

      $processedLinks[$key] = [
        'type' => $type,
        'label' => $link['label'] ?? '',
        'url' => $link['url'] ?? '',
        'weight' => (int) ($link['weight'] ?? 0),
        'enabled' => !empty($link['enabled']),
        'new_tab' => !empty($link['new_tab']),
      ];
    }

    uasort(
      $processedLinks,
      static fn(array $a, array $b): int
        => $a['weight'] <=> $b['weight'],
    );
    $this->configuration['copyright__legal_links'] = $processedLinks;

    // The toggle picks one of two exclusive branches; the other is reset.
    $useFormatted = (bool) $form_state->getValue([
      'branding_tab', 'copyright__use_formatted_on',
    ]);
    $this->configuration['copyright__use_formatted_on'] = $useFormatted;

    if ($useFormatted) {
      $formattedText = $form_state->getValue([
        'branding_tab', 'formatted_wrapper', 'copyright__formatted_text',
      ]);
      $this->configuration['copyright__formatted_text'] = [
        'value' => $formattedText['value'] ?? '',
        'format' => $formattedText['format'] ?? 'basic_html',
      ];
      $this->resetToDefaults([
        'copyright__powered_by_text',
        'copyright__developer_name',
        'copyright__developer_url',
      ]);
    }
    else {
      $this->configuration['copyright__powered_by_text'] = $form_state->getValue([
        'branding_tab', 'copyright__powered_by_text',
      ]);
      $this->configuration['copyright__developer_name'] = $form_state->getValue([
        'branding_tab', 'copyright__developer_name',
      ]);
      $this->configuration['copyright__developer_url'] = $form_state->getValue([
        'branding_tab', 'copyright__developer_url',
      ]);
      $this->resetToDefaults(['copyright__formatted_text']);
    }

    $this->configuration['copyright__show_logo_on'] = $form_state->getValue(['branding_tab', 'copyright__show_logo_on']);

    // Display settings.
    $this->configuration['copyright__layout'] = $form_state->getValue(['display_tab', 'copyright__layout']);
    $this->configuration['copyright__separator'] = $form_state->getValue(['display_tab', 'copyright__separator']);
    $this->configuration['copyright__alignment'] = $form_state->getValue(['display_tab', 'copyright__alignment']);
    $this->configuration['copyright__collapse_breakpoint'] = (int) ($form_state->getValue([
      'display_tab', 'copyright__collapse_breakpoint',
    ]) ?? CopyrightDefaults::DEFAULT_BREAKPOINT);
    $this->configuration['copyright__show_icons_on'] = $form_state->getValue(['display_tab', 'copyright__show_icons_on']);
    $this->configuration['copyright__extra_classes'] = $form_state->getValue(['display_tab', 'copyright__extra_classes']);

    // Both fields are used only while the toggle is on; off clears them.
    $schemaEnabled = (bool) $form_state->getValue([
      'schema_tab', 'copyright__schema_org_enabled_on',
    ]);
    $this->configuration['copyright__schema_org_enabled_on'] = $schemaEnabled;

    if ($schemaEnabled) {
      $this->configuration['copyright__schema_org_type'] = $form_state->getValue([
        'schema_tab', 'copyright__schema_org_type',
      ]);
      $this->configuration['copyright__business_registration'] = $form_state->getValue([
        'schema_tab', 'copyright__business_registration',
      ]);
    }
    else {
      $this->resetToDefaults([
        'copyright__schema_org_type',
        'copyright__business_registration',
      ]);
    }
  }

  /**
   * Restores the given configuration keys to their default values.
   *
   * #states hides an input but does not stop it POSTing, so values gated by an
   * off toggle must be reset or they reappear when it is switched on again.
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
    $config = $this->configuration;

    // Process copyright text.
    $copyrightText = $this->processCopyrightText($config);

    // Filter and sort enabled legal links.
    $legalLinks = array_filter(
      $config['copyright__legal_links'] ?? [],
      static fn(array $link): bool => !empty($link['enabled'])
    );
    uasort($legalLinks, static fn(array $a, array $b): int => ($a['weight'] ?? 0) <=> ($b['weight'] ?? 0));

    // Add icons to links if enabled.
    if ($config['copyright__show_icons_on']) {
      foreach ($legalLinks as $key => $link) {
        $legalLinks[$key]['icon'] = $this->linkTypeRegistry->getIcon($link['type'] ?? 'custom');
      }
    }

    // Twig attribute escaping does not neutralize javascript:/data: schemes,
    // so strip them before the URL reaches the SDC href.
    foreach ($legalLinks as $key => $link) {
      $legalLinks[$key]['url'] = UrlHelper::stripDangerousProtocols(
        (string) ($link['url'] ?? ''),
      );
    }

    // Build branding data.
    $branding = [];
    $useFormatted = !empty($config['copyright__use_formatted_on']);

    // Cacheability the text format contributes; see renderFormattedText().
    $formattedTextMetadata = new BubbleableMetadata();

    if ($useFormatted) {
      $formatted = $config['copyright__formatted_text'] ?? [];
      $formattedValue = $formatted['value'] ?? '';
      if ($formattedValue !== '') {
        $formattedFormat = $formatted['format'] ?? 'basic_html';
        $branding['formatted_markup'] = $this->renderFormattedText(
          (string) $formattedValue,
          (string) $formattedFormat,
          $formattedTextMetadata,
        );
      }
    }
    else {
      if (!empty($config['copyright__powered_by_text'])) {
        $branding['powered_by'] = $config['copyright__powered_by_text'];
      }
      if (!empty($config['copyright__developer_name'])) {
        $branding['developer'] = [
          'name' => $config['copyright__developer_name'],
          'url' => UrlHelper::stripDangerousProtocols(
            (string) ($config['copyright__developer_url'] ?? ''),
          ),
        ];
      }
    }
    if (!empty($config['copyright__show_logo_on'])) {
      $branding['show_logo'] = TRUE;
    }

    // Formatted branding replaces the copyright line, avoiding a duplicate.
    if ($useFormatted && !empty($branding['formatted_markup'])) {
      $copyrightText = '';
    }

    // Build Schema.org data.
    $schemaOrg = [];
    if (!empty($config['copyright__schema_org_enabled_on'])) {
      $schemaOrg = [
        'enabled' => TRUE,
        'type' => $config['copyright__schema_org_type'] ?? 'Organization',
        'name' => $this->organizationName($config),
        // The site's own URL, base path included, so a site served from a
        // subdirectory names itself correctly (url.site varies by both).
        'url' => $this->siteUrl(),
      ];
      if (!empty($config['copyright__business_registration'])) {
        $schemaOrg['registration'] = $config['copyright__business_registration'];
      }
    }

    // The logo comes from the active theme's settings, so output varies by
    // theme.
    $activeTheme = $this->themeManager->getActiveTheme()->getName();
    $siteLogo = $this->getSiteLogoMarkup();

    $layout = $config['copyright__layout'] ?? 'inline';

    // Admin-entered classes go through the shared validator.
    $extraClasses = $this->cssClassValidator->sanitize(
      (string) ($config['copyright__extra_classes'] ?? ''),
    );

    $build = [
      '#type' => 'component',
      '#component' => 'apex_copyright:block',
      '#props' => [
        'copyright_text' => $copyrightText,
        'organization' => [
          'name' => $this->organizationName($config),
          'url' => UrlHelper::stripDangerousProtocols(
            (string) ($config['copyright__organization_url'] ?? ''),
          ),
        ],
        'legal_links' => array_values($legalLinks),
        'branding' => $branding,
        'layout' => $layout,
        'separator' => $config['copyright__separator'] ?? '|',
        'alignment' => $config['copyright__alignment'] ?? 'center',
        'show_icons' => $config['copyright__show_icons_on'] ?? FALSE,
        'schema_org' => $schemaOrg,
        'extra_classes' => $extraClasses !== '' ? $extraClasses : NULL,
        'site_logo' => $siteLogo !== '' ? (string) $siteLogo : NULL,
      ],
      '#cache' => [
        'contexts' => ['languages', 'url.site', 'theme'],
        'tags' => [
          'config:system.site',
          'config:' . $activeTheme . '.settings',
        ],
        // The text prints the current year, so the cached copy must not
        // outlive it.
        'max-age' => $this->secondsUntilNextYear(),
      ],
    ];

    // Add what the text format bubbled (config tag, filter libraries) to the
    // #cache above; core's pattern is
    // EarlyRenderingControllerWrapperSubscriber.php:136-138.
    BubbleableMetadata::createFromRenderArray($build)
      ->merge($formattedTextMetadata)
      ->applyTo($build);

    return $build;
  }

  /**
   * Runs admin-entered rich text through its text format.
   *
   * Replaces the deprecated `check_markup()` (see
   * `core/modules/filter/filter.module:208-210`). The SDC prop is a string
   * printed with `|raw` and tested for truthiness, so the element is rendered
   * here and its metadata captured from the render context.
   *
   * @param string $value
   *   The stored rich-text value.
   * @param string $format
   *   The text format machine name to run it through.
   * @param \Drupal\Core\Render\BubbleableMetadata $metadata
   *   Collects the cacheability and attachments the format bubbles. By
   *   reference because merge() returns a new object.
   *
   * @return \Drupal\Component\Render\MarkupInterface|string
   *   The filtered markup, as `check_markup()` returned it.
   */
  private function renderFormattedText(
    string $value,
    string $format,
    BubbleableMetadata &$metadata,
  ): MarkupInterface|string {
    $element = [
      '#type' => 'processed_text',
      '#text' => $value,
      '#format' => $format,
    ];

    $context = new RenderContext();
    $markup = $this->renderer->executeInRenderContext(
      $context,
      fn (): MarkupInterface|string => $this->renderer->render($element),
    );

    if (!$context->isEmpty()) {
      $metadata = $metadata->merge($context->pop());
    }

    return $markup;
  }

  /**
   * Returns the site logo markup for the active theme, or empty string.
   *
   * @return \Drupal\Core\Render\Markup|string
   *   Rendered logo img tag or empty string.
   */
  private function getSiteLogoMarkup(): Markup|string {
    $themeName = $this->themeManager->getActiveTheme()->getName();
    $logo = $this->themeSettingsProvider->getSetting('logo', $themeName);
    if (empty($logo) || !is_array($logo)) {
      return '';
    }
    $url = $logo['url'] ?? NULL;
    if (empty($url)) {
      return '';
    }
    // Core's `logo` setting has no `alt` key; the alt text comes from
    // apex_theme_settings' own header logo alt setting.
    $alt = (string) $this->themeSettingsProvider->getSetting(
      'theme_settings__header_logo_alt',
      $themeName,
    );
    if (trim($alt) === '') {
      $alt = (string) $this->configFactory->get('system.site')->get('name');
    }
    // The file's real size, when it can be read, so the <img> reserves its
    // space. The URL comes from the same theme setting whose config tag the
    // block already carries; no size means no attributes, as before.
    $size = $this->logoFileSize((string) $url);
    $dimensions = $size === NULL ? '' : ' width="' . $size['width'] . '" height="' . $size['height'] . '"';
    return Markup::create('<img src="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" alt="' . htmlspecialchars($alt, ENT_QUOTES, 'UTF-8') . '" class="apex-copyright-block__logo-img"' . $dimensions . ' />');
  }

  /**
   * The site's base URL: scheme, host and base path, without a trailing slash.
   *
   * @return string
   *   For example `https://example.com` or `https://example.com/web`, or an
   *   empty string when there is no request.
   */
  private function siteUrl(): string {
    $request = $this->requestStack->getCurrentRequest();
    return $request === NULL ? '' : $request->getSchemeAndHttpHost() . $request->getBasePath();
  }

  /**
   * Reads the intrinsic size of a local logo file from its URL.
   *
   * A raster file is read with getimagesize(); an SVG from the width/height
   * or viewBox of its root element (regex only, no XML parser). Only a file
   * inside the Drupal root is read.
   *
   * @param string $url
   *   A root-relative URL such as `/sites/default/files/logo.png`.
   *
   * @return array{width: int, height: int}|null
   *   The size in pixels, or NULL when it cannot be read (the markup then
   *   carries no size attributes, as before).
   */
  private function logoFileSize(string $url): ?array {
    if (!defined('DRUPAL_ROOT') || parse_url($url, PHP_URL_HOST) !== NULL) {
      return NULL;
    }
    $path = parse_url($url, PHP_URL_PATH);
    $root = realpath(DRUPAL_ROOT);
    if (!is_string($path) || !str_starts_with($path, '/') || $root === FALSE) {
      return NULL;
    }
    $file = realpath($root . rawurldecode($path));
    if ($file === FALSE || !str_starts_with($file, $root . '/') || !is_file($file)) {
      return NULL;
    }
    if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'svg') {
      $head = (string) file_get_contents($file, FALSE, NULL, 0, 8192);
      if (!preg_match('/<svg\b[^>]*>/is', $head, $tag)) {
        return NULL;
      }
      $width = preg_match('/\swidth\s*=\s*["\']\s*([0-9.]+)(?:px)?\s*["\']/i', $tag[0], $w) ? (float) $w[1] : 0.0;
      $height = preg_match('/\sheight\s*=\s*["\']\s*([0-9.]+)(?:px)?\s*["\']/i', $tag[0], $h) ? (float) $h[1] : 0.0;
      if (($width <= 0 || $height <= 0) && preg_match('/\sviewBox\s*=\s*["\']\s*-?[0-9.]+[\s,]+-?[0-9.]+[\s,]+([0-9.]+)[\s,]+([0-9.]+)\s*["\']/i', $tag[0], $v)) {
        [$width, $height] = [(float) $v[1], (float) $v[2]];
      }
    }
    else {
      $info = @getimagesize($file);
      [$width, $height] = $info === FALSE ? [0.0, 0.0] : [(float) $info[0], (float) $info[1]];
    }
    $width = (int) round($width);
    $height = (int) round($height);
    return $width > 0 && $height > 0 ? ['width' => $width, 'height' => $height] : NULL;
  }

  /**
   * Processes copyright text with placeholders.
   *
   * @param array<string, mixed> $config
   *   The block configuration.
   *
   * @return string
   *   The processed copyright text.
   */
  private function processCopyrightText(array $config): string {
    $text = $config['copyright__text'] ?? '';

    // Get year.
    $currentYear = date('Y', $this->time->getRequestTime());
    $startYear = $config['copyright__start_year'] ?? '';
    $autoYear = $config['copyright__auto_year_on'] ?? TRUE;

    if ($autoYear) {
      $year = !empty($startYear) && $startYear !== $currentYear
        ? $startYear . '-' . $currentYear
        : $currentYear;
    }
    else {
      $year = $currentYear;
    }

    // Get site name.
    $siteName = $this->organizationName($config);

    // Replace placeholders.
    $text = str_replace('%year%', $year, $text);
    $text = str_replace('%site_name%', $siteName, $text);

    return $text;
  }

  /**
   * Returns the organization name: the configured one, else the site name.
   *
   * @param array<string, mixed> $config
   *   The block configuration.
   *
   * @return string
   *   The name printed by %site_name%, the JSON-LD name and the link text.
   */
  private function organizationName(array $config): string {
    return (string) (($config['copyright__organization_name'] ?? '') ?: $this->configFactory->get('system.site')->get('name'));
  }

  /**
   * Returns the seconds from this request until the next January 1.
   *
   * @return int
   *   The cache max-age that expires the printed year on time, in the site's
   *   timezone (Drupal sets PHP's default timezone per request).
   */
  private function secondsUntilNextYear(): int {
    $now = $this->time->getRequestTime();
    $nextYear = mktime(0, 0, 0, 1, 1, (int) date('Y', $now) + 1);

    return max(1, $nextYear - $now);
  }

}
