<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Form;

use Drupal\apex\Service\Color\HexColorInterface;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex\Service\Security\CssColorSanitizerInterface;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\PaletteRole;
use Drupal\apex_schemes\SchemeMode;
use Drupal\apex_schemes\Service\ColorScheme\ColorHarmonyGeneratorInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\apex_schemes\Service\ColorScheme\GroundSetOptionsInterface;
use Drupal\apex_schemes\Service\Ai\AiColorServiceInterface;
use Drupal\apex_schemes\Service\Ai\AiSchemeResult;
use Drupal\apex_schemes\Service\ColorScheme\SchemeModeOptionsInterface;
use Drupal\apex_schemes\Service\Form\RegionColorFormBuilderInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGenerationResult;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Ajax\PrependCommand;
use Drupal\Core\Ajax\ReplaceCommand;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StreamWrapper\StreamWrapperManager;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form controller for the color scheme add/edit forms.
 *
 * An accordion of all APEX regions with the 15 color fields each, and three
 * ways to fill them: a color-harmony algorithm, the v3 OKLCH scheme engine,
 * and — when an AI transport is installed and keyed — a description or an
 * image.
 *
 * apex_schemes owns the whole form, AI section included, and asks an optional
 * service whether AI is available. AiColorService is always present and
 * reports unavailable when apex_ai_gateway is absent, so "no AI module" and
 * "AI module with no key" are one branch.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ColorSchemeEditForm extends EntityForm {

  /**
   * The generation method that needs an AI transport.
   */
  private const METHOD_AI = 'ai';

  /**
   * The permission that gates every AI call (apex_schemes.permissions.yml).
   *
   * The two AI routes check it; the panel and its Ajax callbacks live on the
   * create/edit form, whose route checks only the scheme permissions, so they
   * check it here as well. Each call spends the site's provider quota.
   */
  private const AI_PERMISSION = 'use ai color generation';

  /**
   * The two shared selects every Ajax generate button reads.
   *
   * `#limit_validation_errors` on those buttons: core validates, and hands
   * the callback, only the parents listed (FormValidator::
   * finalizeValidation()), so each button lists exactly what its callback
   * reads. Mode via ::submittedSchemeMode(), ground set via
   * ::submittedGroundSet().
   */
  private const AJAX_SHARED_PARENTS = [
    ['basic', 'scheme_mode'],
    ['basic', 'ground_set'],
  ];

  /**
   * Form-state key: the regions a save re-generated during validation.
   */
  private const REGENERATED_REGIONS = 'apex_schemes_regenerated_regions';

  /**
   * Form-state key: an AI scheme saved with no five colors to re-generate.
   */
  private const AI_COLORS_MISSING = 'apex_schemes_ai_colors_missing';

  /**
   * Default seeds for the v3 engine palette.
   *
   * @var array<string, string>
   */
  private const PALETTE_DEFAULTS = [
    'primary' => '#1d4ed8',
    'secondary' => '#0ea5e9',
    'accent' => '#f97316',
    'ink_light' => '#f8fafc',
    'ink_dark' => '#0f172a',
  ];

  /**
   * The color harmony generator service.
   *
   * @var \Drupal\apex_schemes\Service\ColorScheme\ColorHarmonyGeneratorInterface
   */
  protected ColorHarmonyGeneratorInterface $colorHarmonyGenerator;

  /**
   * The CSS color value sanitizer.
   *
   * @var \Drupal\apex\Service\Security\CssColorSanitizerInterface
   */
  protected CssColorSanitizerInterface $colorSanitizer;

  /**
   * The one owner of the APEX stored hex color form.
   *
   * Not interchangeable with the sanitizer: that one accepts any safe CSS
   * color; this one checks the six-digit stored form and extracts a hex from
   * a gradient.
   *
   * @var \Drupal\apex\Service\Color\HexColorInterface
   */
  protected HexColorInterface $hexColor;

  /**
   * The regions provider.
   *
   * @var \Drupal\apex\Service\RegionsProviderInterface
   */
  protected RegionsProviderInterface $regionsProvider;

  /**
   * The region color form builder.
   *
   * @var \Drupal\apex_schemes\Service\Form\RegionColorFormBuilderInterface
   */
  protected RegionColorFormBuilderInterface $regionFormBuilder;

  /**
   * Derives form bounds from the config schema instead of hard-coding them.
   *
   * @var \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface
   */
  protected SchemaBoundResolverInterface $schemaBounds;

  /**
   * Builds the five palette seed inputs.
   *
   * @var \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface
   */
  protected ColorFieldBuilderInterface $colorFieldBuilder;

  /**
   * The v3 scheme color generator.
   *
   * @var \Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface
   */
  protected SchemeColorGeneratorInterface $schemeColorGenerator;

  /**
   * The shared page-mode control.
   *
   * @var \Drupal\apex_schemes\Service\ColorScheme\SchemeModeOptionsInterface
   */
  protected SchemeModeOptionsInterface $modeOptionsService;

  /**
   * The shared Region backgrounds control.
   *
   * @var \Drupal\apex_schemes\Service\ColorScheme\GroundSetOptionsInterface
   */
  protected GroundSetOptionsInterface $groundSetOptions;

  /**
   * AI scheme generation, unavailable when apex_ai_gateway is absent.
   *
   * @var \Drupal\apex_schemes\Service\Ai\AiColorServiceInterface
   */
  protected AiColorServiceInterface $aiColorService;

  /**
   * Knows every scheme id in use, of every kind.
   *
   * @var \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface
   */
  protected ColorSchemeRegistryInterface $schemeRegistry;

  /**
   * The file system service, used to resolve an uploaded image's local path.
   *
   * @var \Drupal\Core\File\FileSystemInterface
   */
  protected FileSystemInterface $fileSystem;

  /**
   * The current user, checked against an uploaded image's owner.
   *
   * @var \Drupal\Core\Session\AccountInterface
   */
  protected AccountInterface $currentUserAccount;

  /**
   * {@inheritdoc}
   */
  public static function create(
    ContainerInterface $container,
  ): static {
    $instance = new static();
    $instance->colorHarmonyGenerator = $container->get(
      'apex_schemes.color_harmony_generator'
    );
    $instance->colorSanitizer = $container->get(
      'apex.security.css_color_sanitizer'
    );
    $instance->entityTypeManager = $container->get(
      'entity_type.manager'
    );
    $instance->regionsProvider = $container->get(
      'apex.regions_provider'
    );
    $instance->regionFormBuilder = $container->get(
      'apex_schemes.region_color_form_builder'
    );
    $instance->schemeColorGenerator = $container->get(
      'apex_schemes.scheme_generator'
    );
    $instance->modeOptionsService = $container->get(
      SchemeModeOptionsInterface::class
    );
    $instance->groundSetOptions = $container->get(
      GroundSetOptionsInterface::class
    );
    $instance->aiColorService = $container->get(
      'apex_schemes.ai_color_service'
    );
    $instance->schemaBounds = $container->get(
      'apex.form.schema_bound_resolver'
    );
    $instance->colorFieldBuilder = $container->get(
      'apex.form.color_field_builder'
    );
    $instance->hexColor = $container->get('apex.color.hex');
    $instance->fileSystem = $container->get('file_system');
    $instance->schemeRegistry = $container->get('apex_schemes.registry');
    $instance->currentUserAccount = $container->get('current_user');
    // Fills EntityForm's inherited $moduleHandler; used to ask whether
    // apex_ai_gateway (and so its settings page) is installed.
    $instance->setModuleHandler($container->get('module_handler'));
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The built form.
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    /** @var \Drupal\apex_schemes\Entity\ColorScheme $entity */
    $entity = $this->entity;

    $form['#tree'] = TRUE;

    // Basic info section.
    $form['basic'] = [
      '#type' => 'details',
      '#title' => $this->t('Basic Information'),
      '#open' => TRUE,
    ];

    $form['basic']['label'] = $this->schemaBounds->applyStringBound(
      [
        '#type' => 'textfield',
        '#title' => $this->t('Scheme Name'),
        '#default_value' => $entity->label() ?? '',
        '#description' => $this->t('A descriptive name for this color scheme (e.g., "Corporate Blue", "Dark Mode").'),
        '#required' => TRUE,
      ],
      'apex_schemes.scheme.*',
      'label',
    );

    $form['basic']['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $entity->id() ?? '',
      '#machine_name' => [
        'exists' => [$this, 'exists'],
      ],
      '#disabled' => !$entity->isNew(),
    ];

    // "Scheme notes", not "Description", to stay distinct from the AI prompt
    // field. Stored metadata for every method; matches the Notes column in
    // ColorSchemeListBuilder::buildHeader().
    $form['basic']['description'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Scheme notes'),
      '#default_value' => $entity->getDescription() ?? '',
      '#description' => $this->t('Optional. Saved with the scheme and shown in the Notes column of the color schemes list. This is not the AI prompt — to describe a scheme for AI to generate, set Generation Method to "Generate with AI" and use "Describe your color scheme".'),
      '#rows' => 2,
    ];

    // Weighted last: it is about whether the scheme is offered, not what it is.
    $form['basic']['status'] = [
      '#weight' => 100,
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      // @phpstan-ignore nullCoalesce.expr
      '#default_value' => $entity->status() ?? TRUE,
      '#description' => $this->t('Only enabled schemes can be selected in theme settings.'),
    ];

    $storedMethod = $entity->getGenerationMethod();
    $storedHarmonyType = $entity->getHarmonyType();
    $storedEnginePalette = $entity->getEnginePalette();
    $storedMode = $entity->getSchemeMode();

    $aiProviders = $this->aiColorService->getAvailableProviders();

    // The AI option is always offered, keyed or not, so the feature is
    // discoverable. Selecting it without a key shows the reason and a link;
    // submitting it without a key is refused in validation.
    // Color harmony is a helper for choosing colors, not a method; it sits
    // with the five colors.
    $methods = [
      'scheme_engine' => $this->t('APEX scheme engine - define the five-color palette'),
      self::METHOD_AI => $this->t('AI - propose a palette from a description or an image'),
    ];

    $form['basic']['generation_method'] = [
      '#weight' => 50,
      '#type' => 'select',
      '#title' => $this->t('Generation Method'),
      '#options' => $methods,
      // A stored 'ai' with no AI transport matches no option; the browser
      // then submits the first, so the scheme re-saves as 'scheme_engine'.
      '#default_value' => $storedMethod,
      '#description' => $this->t('Only where the five colors come from. Everything after that point is identical.'),
    ];

    // Mode and ground set are properties of the scheme, not of one method,
    // so they sit beside the method select rather than in a method panel.
    // Same control as the theme-settings picker, so one help text.
    $form['basic']['scheme_mode'] = $this->modeOptionsService->element(
      $storedMode,
    ) + ['#weight' => 20];

    // A second axis: mode picks the band each region reads from, ground set
    // picks the color source (docs/architecture/LIGHT-DARK-MIXED.md). Same
    // control as the theme-settings picker. It gates nothing.
    $form['basic']['ground_set'] = $this->groundSetOptions->element(
      $entity->getGroundSet()->value,
    ) + ['#weight' => 30];

    // Color Generation Section.
    $form['generation_section'] = [
      '#type' => 'details',
      '#title' => $this->t('Color Generation'),
      '#open' => TRUE,
    ];

    // One action: resolve all 32 regions from the five colors as they stand.
    $generateFromPalette = [
      '#type' => 'button',
      '#value' => $this->t('Generate from palette'),
      // ::ajaxGenerateFromSchemeEngine() reads the five colors
      // (::collectEnginePalette()), mode and ground set; not the name.
      '#limit_validation_errors' => [
        ['generation_section', 'palette_wrapper', 'engine_palette'],
        ...self::AJAX_SHARED_PARENTS,
      ],
      '#ajax' => [
        'callback' => '::ajaxGenerateFromSchemeEngine',
        'wrapper' => 'regions-wrapper',
        'progress' => [
          'type' => 'throbber',
          'message' => $this->t('Generating colors…'),
        ],
      ],
      '#attributes' => ['class' => ['button--primary']],
    ];

    // One seed, one job. The ink names say which band each serves.
    $paletteLabels = [
      'primary' => $this->t('Primary'),
      'secondary' => $this->t('Secondary'),
      'accent' => $this->t('Accent'),
      'ink_light' => $this->t('Ink (light)'),
      'ink_dark' => $this->t('Ink (dark)'),
    ];
    // Same color-coded categories as the region grid: one legend, both grids.
    $paletteCategories = [
      'primary' => 'background',
      'secondary' => 'links',
      'accent' => 'buttons',
      'ink_light' => 'background',
      'ink_dark' => 'background',
    ];
    $paletteDescriptions = [
      'primary' => $this->t('Headings — and the hue of every region background when Region backgrounds is Tinted.'),
      'secondary' => $this->t('Links, and a menu link on hover.'),
      'accent' => $this->t('Buttons.'),
      'ink_light' => $this->t('Body text in the regions that sit in the dark band. Its hue and chroma are used; its lightness is solved against each background.'),
      'ink_dark' => $this->t('Body text in the regions that sit in the light band. Its hue and chroma are used; its lightness is solved against each background.'),
    ];

    // The five colors are the contract, so they live outside any one method's
    // panel: typed directly or derived by the harmony helper, then resolved
    // through the same button.
    $form['generation_section']['palette_wrapper'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'apex-palette-wrapper'],
      '#states' => [
        'visible' => [
          ':input[name="basic[generation_method]"]' => ['value' => 'scheme_engine'],
        ],
      ],
    ];

    $form['generation_section']['palette_wrapper']['engine_palette'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('The five colors'),
      '#description' => $this->t('Every scheme is five colors and two dropdowns, whichever way the five were arrived at.'),
    ];

    // Same grid layout as the 32 regions.
    $form['generation_section']['palette_wrapper']['engine_palette']['grid'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['apex-color__fields-grid']],
    ];

    // The harmony helper, beside the fields it fills.
    $form['generation_section']['palette_wrapper']['harmony_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Harmony'),
      '#options' => $this->colorHarmonyGenerator->getHarmonyTypes(),
      '#default_value' => $storedHarmonyType ?? 'complementary',
      '#description' => $this->t('Which color-theory relationship the other four take to Primary. Set it before deriving.'),
      '#weight' => -10,
    ];

    // No separate base color: the derivation source is the scheme's Primary.
    $form['generation_section']['palette_wrapper']['random_button'] = [
      '#type' => 'button',
      '#value' => $this->t('Derive the other four from Primary'),
      // ::ajaxRandomColors() reads the harmony, Primary, mode and ground set.
      '#limit_validation_errors' => [
        ['generation_section', 'palette_wrapper', 'harmony_type'],
        [
          'generation_section',
          'palette_wrapper',
          'engine_palette',
          PaletteRole::Primary->value,
        ],
        ...self::AJAX_SHARED_PARENTS,
      ],
      '#ajax' => [
        'callback' => '::ajaxRandomColors',
        'wrapper' => 'regions-wrapper',
        'progress' => [
          'type' => 'throbber',
          'message' => $this->t('Generating colors…'),
        ],
      ],
      '#attributes' => ['class' => ['button--primary']],
      '#weight' => 11,
    ];

    $form['generation_section']['palette_wrapper']['engine_generate'] =
      $generateFromPalette + ['#weight' => 12];
    foreach (self::PALETTE_DEFAULTS as $key => $default) {
      // Key-type guard: $key reaches a method argument. PHPStan sees it as
      // always true, but the guard stays as the domain-guard convention.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }
      // Shared builder: swatch, native color input, server-side hex check.
      // `#required` because the engine needs all five; validatePalette()
      // owns the method-specific refusal.
      $category = $paletteCategories[$key];
      $categoryClass = 'apex-color-field__wrapper--' . $category;
      $form['generation_section']['palette_wrapper']['engine_palette']['grid'][$key] =
        $this->colorFieldBuilder->build(
          $paletteLabels[$key],
          $storedEnginePalette[$key] ?? $default,
          'apex_schemes.engine_palette',
          $key,
          properties: [
            '#description' => $paletteDescriptions[$key],
            '#required' => TRUE,
            // Keeps the submitted shape flat despite the layout wrapper.
            '#parents' => [
              'generation_section',
              'palette_wrapper',
              'engine_palette',
              $key,
            ],
          ],
          attributes: [
            'data-field' => $key,
            'data-group' => $category,
          ],
          wrapperAttributes: [
            'class' => [$categoryClass],
            'data-group' => $category,
          ],
        );
    }

    // Built either way: the generation panel, or the reason there is none.
    $form['generation_section']['ai_wrapper'] = $this->buildAiPanel(
      $entity->getAiProvider(),
      $aiProviders,
      $aiProviders === []
        ? (string) $this->aiColorService->getUnavailabilityReason()
        : NULL,
    );

    // Region colors accordion — delegated to builder service.
    $form['regions_section'] = $this->regionFormBuilder
      ->buildRegionsSection($entity->getRegions());

    // Attach library for accordion behavior.
    $form['#attached']['library'][] = 'apex_schemes/scheme-form';

    return $form;
  }

  /**
   * Turns apex_ai_gateway's unavailability reason into something actionable.
   *
   * Links apex_ai_gateway's settings page when installed; otherwise no link,
   * since a route to a missing page throws. The link is render-array
   * context, not markup inside t().
   *
   * @param string $reason
   *   The reason from apex_ai_gateway (or from this module, when
   *   apex_ai_gateway is absent).
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function aiSetupMessage(string $reason): array {
    $hasSettings = $this->moduleHandler->moduleExists('apex_ai_gateway');

    return [
      '#type' => 'inline_template',
      '#template' => '<div class="messages messages--warning"><p>{{ reason }}{% if url %} <a href="{{ url }}">{{ link_text }}</a>{% endif %}</p></div>',
      '#context' => [
        'reason' => $reason,
        'url' => $hasSettings
          ? Url::fromRoute('apex_ai_gateway.settings')->toString()
          : NULL,
        'link_text' => $this->t('Open the APEX AI settings'),
      ],
    ];
  }

  /**
   * Builds the AI generation panel, or the reason there isn't one.
   *
   * Always rendered, because the method select always offers AI. With no keyed
   * provider it is one sentence and, where possible, a link. Deliberately not
   * a disabled prompt box.
   *
   * @param string|null $storedProvider
   *   The provider saved on this scheme, if any.
   * @param array<string, string> $availableProviders
   *   Provider id => label. Empty when nothing is keyed.
   * @param string|null $unavailabilityReason
   *   Why AI cannot run, or NULL when it can. Written by apex_ai_gateway and
   *   safe to show — unlike a provider's own error text, which is log-only.
   *
   * @return array<string, mixed>
   *   The panel render array.
   */
  private function buildAiPanel(
    ?string $storedProvider,
    array $availableProviders,
    ?string $unavailabilityReason = NULL,
  ): array {
    $wrapper = [
      '#type' => 'container',
      '#attributes' => ['class' => ['ai-generation-wrapper']],
      '#states' => [
        'visible' => [
          ':input[name="basic[generation_method]"]' => ['value' => self::METHOD_AI],
        ],
      ],
    ];

    if ($availableProviders === []) {
      $wrapper['unavailable'] = $this->aiSetupMessage(
        (string) $unavailabilityReason,
      );

      return $wrapper;
    }

    if (!$this->currentUserAccount->hasPermission(self::AI_PERMISSION)) {
      $wrapper['unavailable'] = [
        '#type' => 'inline_template',
        '#template' => '<div class="messages messages--warning"><p>{{ reason }}</p></div>',
        '#context' => [
          'reason' => $this->t('Your account does not have the %permission permission.', [
            '%permission' => $this->t('Use AI color generation'),
          ]),
        ],
      ];

      return $wrapper;
    }

    $defaultProvider = $storedProvider;
    if (empty($defaultProvider) || !isset($availableProviders[$defaultProvider])) {
      $defaultProvider = array_key_first($availableProviders);
    }

    $wrapper['ai_provider'] = [
      '#type' => 'select',
      '#title' => $this->t('AI Provider'),
      '#options' => $availableProviders,
      '#default_value' => $defaultProvider,
      '#description' => $this->t('Select the AI provider to use.'),
    ];

    // A select narrows the panel to the one input path chosen.
    $wrapper['ai_input'] = [
      '#type' => 'select',
      '#title' => $this->t('Generate by'),
      '#options' => [
        'prompt' => $this->t('Prompt - describe the colors you want'),
        'image' => $this->t('Image - upload a picture to take them from'),
      ],
      '#default_value' => 'prompt',
    ];

    $wrapper['prompt_tab'] = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          ':input[name="generation_section[ai_wrapper][ai_input]"]' => ['value' => 'prompt'],
        ],
      ],
    ];

    // Page mode is asked once, beside the generation method, not per tab.
    $heading = $this->t('Example Prompts:');
    $example1 = $this->t('A warm sunset theme for a travel blog with orange and coral accents');
    $example2 = $this->t('Professional corporate blue, clean and minimal');
    $example3 = $this->t('Neon green accents with high contrast for gaming');
    $example4 = $this->t('Nature green colors, forest and earth tones');
    $example5 = $this->t('Elegant luxury brand, gold and black, sophisticated');
    $example6 = $this->t('Healthcare/medical site, calming blues and whites');
    // Render array, not Markup::create(): the translated text is escaped.
    $promptItems = [];
    foreach ([$example1, $example2, $example3, $example4, $example5, $example6] as $delta => $example) {
      $promptItems['example_' . $delta] = [
        '#type' => 'html_tag',
        '#tag' => 'li',
        'text' => ['#plain_text' => '"' . $example . '"'],
      ];
    }
    $wrapper['prompt_tab']['prompt_help'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['prompt-examples']],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        'strong' => [
          '#type' => 'html_tag',
          '#tag' => 'strong',
          'text' => ['#plain_text' => (string) $heading],
        ],
      ],
      'examples' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
      ] + $promptItems,
    ];

    $wrapper['prompt_tab']['ai_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Describe your color scheme'),
      '#description' => $this->t('Describe the mood, colors, and feeling you want. The website style is set above.'),
      '#rows' => 4,
    ];

    $wrapper['prompt_tab']['ai_generate_button'] = [
      '#type' => 'button',
      '#value' => $this->t('Generate from Prompt'),
      // ::ajaxGenerateFromPrompt() reads the prompt, the provider
      // (::submittedProvider()), mode and ground set.
      '#limit_validation_errors' => [
        ['generation_section', 'ai_wrapper', 'prompt_tab', 'ai_prompt'],
        ['generation_section', 'ai_wrapper', 'ai_provider'],
        ...self::AJAX_SHARED_PARENTS,
      ],
      '#ajax' => [
        'callback' => '::ajaxGenerateFromPrompt',
        'wrapper' => 'regions-wrapper',
        'progress' => [
          'type' => 'throbber',
          'message' => $this->t('AI is generating colors…'),
        ],
      ],
      '#attributes' => ['class' => ['button--primary']],
    ];

    $wrapper['image_tab'] = [
      '#type' => 'container',
      '#states' => [
        'visible' => [
          ':input[name="generation_section[ai_wrapper][ai_input]"]' => ['value' => 'image'],
        ],
      ],
    ];

    $imageIntro = $this->t('Upload an image and AI will extract colors to create a matching scheme.');
    $imageHeading = $this->t('Best image types:');
    $imageType1 = $this->t('Brand logos or existing website screenshots');
    $imageType2 = $this->t('Nature photos (sunsets, forests, oceans)');
    $imageType3 = $this->t('Mood boards or color palettes');
    $imageType4 = $this->t('Product photos to match brand colors');
    $imageItems = [];
    foreach ([$imageType1, $imageType2, $imageType3, $imageType4] as $delta => $imageType) {
      $imageItems['type_' . $delta] = [
        '#type' => 'html_tag',
        '#tag' => 'li',
        'text' => ['#plain_text' => (string) $imageType],
      ];
    }
    $wrapper['image_tab']['image_help'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => ['class' => ['image-upload-help']],
      'intro' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        'text' => ['#plain_text' => (string) $imageIntro],
      ],
      'heading' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        'strong' => [
          '#type' => 'html_tag',
          '#tag' => 'strong',
          'text' => ['#plain_text' => (string) $imageHeading],
        ],
      ],
      'types' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
      ] + $imageItems,
    ];

    $wrapper['image_tab']['ai_image'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Upload an Image'),
      '#description' => $this->t('Supported formats: PNG, JPG, GIF, WebP. Max 5MB.'),
      '#upload_location' => 'public://apex_scheme_ai',
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'png jpg jpeg gif webp'],
        'FileSizeLimit' => ['fileLimit' => 5 * 1024 * 1024],
      ],
      '#multiple' => FALSE,
    ];

    $wrapper['image_tab']['ai_image_button'] = [
      '#type' => 'button',
      '#value' => $this->t('Generate from Image'),
      // ::ajaxGenerateFromImage() reads the uploaded file, the provider
      // (::submittedProvider()), mode and ground set.
      '#limit_validation_errors' => [
        ['generation_section', 'ai_wrapper', 'image_tab', 'ai_image'],
        ['generation_section', 'ai_wrapper', 'ai_provider'],
        ...self::AJAX_SHARED_PARENTS,
      ],
      '#ajax' => [
        'callback' => '::ajaxGenerateFromImage',
        'wrapper' => 'regions-wrapper',
        'progress' => [
          'type' => 'throbber',
          'message' => $this->t('AI is analyzing image…'),
        ],
      ],
      '#attributes' => ['class' => ['button--primary']],
    ];

    return $wrapper;
  }

  /**
   * Whether a machine name is taken, by a scheme of any kind.
   *
   * Not only other custom schemes: the picker and the theme setting carry a
   * custom scheme by its bare id, and ColorSchemeRegistry::getScheme()
   * resolves a bare id by walking the categories, so a custom scheme named
   * like a predefined or signature one would resolve to the other kind.
   * Storage is asked too, as the registry lists enabled custom schemes only.
   *
   * @param string $id
   *   The proposed machine name.
   *
   * @return bool
   *   TRUE when the id is in use.
   */
  public function exists(string $id): bool {
    return $this->schemeRegistry->schemeExists($id)
      || $this->entityTypeManager->getStorage('color_scheme')->load($id) !== NULL;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<array-key, mixed> $form
   *   The form array. Not narrowed to string keys: this overrides a by-ref
   *   parameter core declares as a bare array, and a by-ref type cannot be
   *   narrowed by a subclass.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    parent::validateForm($form, $form_state);

    $label = $form_state->getValue(['basic', 'label']);
    if (empty($label)) {
      $form_state->setErrorByName(
        'basic][label',
        $this->t('Scheme name is required.'),
      );
    }

    $this->validateGenerationMethod($form, $form_state);
    $this->validateRegionColors($form_state);

    // Last, and only for a save that is otherwise valid: an engine failure
    // here refuses the save, so every stored value stays as it was.
    if (!$form_state->hasAnyErrors() && $this->isSaveSubmit($form_state)) {
      $this->regenerateRegionsIfInputsChanged($form_state);
    }
  }

  /**
   * Whether the form is being saved, not refreshed by an Ajax button.
   *
   * The generate and upload buttons validate the whole form too; only the
   * save button carries EntityForm's `::save` handler.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return bool
   *   TRUE for the save button.
   */
  private function isSaveSubmit(FormStateInterface $form_state): bool {
    $submit = $form_state->getTriggeringElement()['#submit'] ?? [];

    return is_array($submit) && in_array('::save', $submit, TRUE);
  }

  /**
   * Re-generates the regions when one of their five inputs changed.
   *
   * The 32 region colors are an output of five inputs: the five palette
   * colors, harmony type, generation method, region background (ground set)
   * and page mode. Each is compared with what the scheme had stored before
   * this submit. Any difference re-generates through the same engine path as
   * the "Generate from palette" button; no difference keeps every region
   * color, hand edits included. A new scheme has nothing stored, so its first
   * save always generates.
   *
   * An AI scheme saved before the AI's five colors were kept has none to
   * re-generate from: its regions are kept and the editor is told to run AI
   * again. Its five fields then hold this form's defaults, which is how it
   * is told apart from one where AI was run again in this edit.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  private function regenerateRegionsIfInputsChanged(
    FormStateInterface $form_state,
  ): void {
    $entity = $this->entity;
    $method = $this->submittedGenerationMethod($form_state);
    $palette = $this->collectEnginePalette($form_state);
    $harmonyType = $this->submittedHarmonyType($form_state, $method);
    $mode = $this->submittedSchemeMode($form_state);
    $groundSet = $this->submittedGroundSet($form_state);

    $stored = $entity->isNew()
      ? NULL
      : $this->entityTypeManager
        ->getStorage($entity->getEntityTypeId())
        ->loadUnchanged($entity->id());

    if ($stored instanceof ColorSchemeInterface) {
      if (
        $method === self::METHOD_AI
        && $stored->getGenerationMethod() === self::METHOD_AI
        && $stored->getEnginePalette() === []
        && self::samePalette($palette, self::PALETTE_DEFAULTS)
      ) {
        $form_state->set(self::AI_COLORS_MISSING, TRUE);
        return;
      }

      $unchanged = $stored->getGenerationMethod() === $method
        && self::samePalette($palette, $stored->getEnginePalette())
        && $stored->getHarmonyType() === $harmonyType
        && $stored->getSchemeMode() === $mode
        && $stored->getGroundSet() === $groundSet;

      if ($unchanged) {
        return;
      }
    }

    $invalidRole = $this->invalidPaletteRole($palette);
    if ($invalidRole !== NULL) {
      $form_state->setErrorByName(
        'generation_section][palette_wrapper][engine_palette][' . $invalidRole,
        $this->t(
          'Enter a valid hex color for @label before generating.',
          ['@label' => $invalidRole],
        ),
      );
      return;
    }

    $result = $this->generateFromPalette($palette, $mode, $groundSet);
    if (!$result->success) {
      $form_state->setErrorByName('', $this->t(
        'Scheme generation failed, so nothing was saved: @errors',
        ['@errors' => implode('; ', $result->errors)],
      ));
      return;
    }

    $form_state->set(self::REGENERATED_REGIONS, $result->scheme);
  }

  /**
   * Whether two palettes name the same five colors.
   *
   * Case-insensitive: the color input and the AI parser both lowercase, but
   * a stored value may not, and casing is not a change of color.
   *
   * @param array<string, string> $a
   *   Role => hex.
   * @param array<string, string> $b
   *   Role => hex.
   *
   * @return bool
   *   TRUE when every role holds the same color in both.
   */
  private static function samePalette(array $a, array $b): bool {
    foreach (PaletteRole::keys() as $role) {
      if (
        strtolower(trim($a[$role] ?? ''))
        !== strtolower(trim($b[$role] ?? ''))
      ) {
        return FALSE;
      }
    }

    return TRUE;
  }

  /**
   * Validates the generation method and the inputs it owns.
   *
   * The allowed set is read back off the built select, so the option list is
   * the single statement of what the form offers. The select offers AI
   * unconditionally, so this is where an AI submit with no keyed provider is
   * refused, with "add a key" rather than a generic failure.
   *
   * @param array<string, mixed> $form
   *   The built form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  protected function validateGenerationMethod(
    array $form,
    FormStateInterface $form_state,
  ): void {
    $method = $form_state->getValue(
      ['basic', 'generation_method'],
    );

    $options = $form['basic']['generation_method']['#options'] ?? [];
    $allowedMethods = is_array($options) ? array_keys($options) : [];

    if (
      !empty($method)
      && !in_array($method, $allowedMethods, TRUE)
    ) {
      $form_state->setErrorByName(
        'basic][generation_method',
        $this->t('Invalid generation method selected.'),
      );
      return;
    }

    // The mode is shared, so a tampered value is rejected for every method.
    $this->validateSchemeMode($form_state);

    if ($method === 'scheme_engine') {
      $this->validateHarmonyType($form_state);
      $this->validatePalette($form_state);
    }

    if ($method === self::METHOD_AI) {
      if (!$this->aiColorService->isAvailable()) {
        $form_state->setErrorByName(
          'basic][generation_method',
          $this->t('AI generation is not set up yet. @reason', [
            '@reason' => (string) $this->aiColorService
              ->getUnavailabilityReason(),
          ]),
        );
        return;
      }

      $this->validateAiProvider($form_state);
    }
  }

  /**
   * Rejects a page mode that names no SchemeMode.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  protected function validateSchemeMode(
    FormStateInterface $form_state,
  ): void {
    $mode = $form_state->getValue(['basic', 'scheme_mode']);

    if (!empty($mode) && !SchemeMode::isValid($mode)) {
      $form_state->setErrorByName(
        'basic][scheme_mode',
        $this->t('The selected page mode is not valid.'),
      );
    }
  }

  /**
   * Rejects an AI provider that is not configured.
   *
   * Reachable when a key is revoked between the form being built and being
   * submitted, and when the select is tampered with.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  protected function validateAiProvider(
    FormStateInterface $form_state,
  ): void {
    $provider = $form_state->getValue([
      'generation_section',
      'ai_wrapper',
      'ai_provider',
    ]);

    if (empty($provider)) {
      return;
    }

    if (!isset($this->aiColorService->getAvailableProviders()[$provider])) {
      $form_state->setErrorByName(
        'generation_section][ai_wrapper][ai_provider',
        $this->t('The selected AI provider is not available.'),
      );
    }
  }

  /**
   * Validates the harmony type selection.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  protected function validateHarmonyType(
    FormStateInterface $form_state,
  ): void {
    $harmonyType = $form_state->getValue([
      'generation_section',
      'palette_wrapper',
      'harmony_type',
    ]);

    if (empty($harmonyType)) {
      return;
    }

    $validTypes = $this->colorHarmonyGenerator
      ->getHarmonyTypes();

    if (!isset($validTypes[$harmonyType])) {
      $form_state->setErrorByName(
        'generation_section][palette_wrapper][harmony_type',
        $this->t(
          'The selected harmony type is not valid.'
        ),
      );
    }
  }

  /**
   * Validates the five color fields both showing methods share.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  protected function validatePalette(
    FormStateInterface $form_state,
  ): void {
    $paletteKeys = PaletteRole::keys();
    foreach ($paletteKeys as $key) {
      $hex = $form_state->getValue([
        'generation_section',
        'palette_wrapper',
        'engine_palette',
        $key,
      ]);
      $trimmed = is_string($hex) ? trim($hex) : '';
      if ($trimmed === '' || !$this->colorSanitizer->isValid($trimmed)) {
        $form_state->setErrorByName(
          'generation_section][palette_wrapper][engine_palette][' . $key,
          $this->t(
            'Enter a valid 6-digit hex color for @label.',
            ['@label' => $key],
          ),
        );
      }
    }

  }

  /**
   * Validates region color values via the color sanitizer.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  protected function validateRegionColors(
    FormStateInterface $form_state,
  ): void {
    $regionGroups = $this->getRegionGroups();
    $regions = $this->regionsProvider->getRegionLabels();

    foreach ($regionGroups as $groupName => $groupRegions) {
      if (!is_string($groupName)) {
        continue;
      }
      foreach ($groupRegions as $regionId) {
        if (!isset($regions[$regionId])) {
          continue;
        }
        $this->validateSingleRegionColors(
          $form_state,
          $groupName,
          $regionId,
        );
      }
    }
  }

  /**
   * Validates color values for a single region.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $groupName
   *   The region group name.
   * @param string $regionId
   *   The region identifier.
   */
  protected function validateSingleRegionColors(
    FormStateInterface $form_state,
    string $groupName,
    string $regionId,
  ): void {
    $colorsData = $form_state->getValue([
      'regions_section',
      'regions',
      $groupName . '_group',
      $regionId,
      'colors',
    ]);

    if (!is_array($colorsData)) {
      return;
    }

    foreach ($colorsData as $fieldId => $value) {
      if (!is_string($fieldId) || !is_string($value)) {
        continue;
      }

      $trimmed = trim($value);
      if ($trimmed === '') {
        continue;
      }

      if (!$this->colorSanitizer->isValid($trimmed)) {
        $fieldPath = implode('][', [
          'regions_section',
          'regions',
          $groupName . '_group',
          $regionId,
          'colors',
          $fieldId,
        ]);
        $form_state->setErrorByName(
          $fieldPath,
          $this->t(
            'Invalid color value for %field in %region.',
            [
              '%field' => $fieldId,
              '%region' => $regionId,
            ],
          ),
        );
      }
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<array-key, mixed> $form
   *   The form array. Not narrowed to string keys: this overrides a by-ref
   *   parameter core declares as a bare array, and a by-ref type cannot be
   *   narrowed by a subclass.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);

    /** @var \Drupal\apex_schemes\Entity\ColorScheme $entity */
    $entity = $this->entity;

    // Set ID for new entities.
    if ($entity->isNew()) {
      $entity->set('id', $form_state->getValue(['basic', 'id']));
    }

    // Set basic info.
    $entity->set('label', $form_state->getValue(['basic', 'label']));
    $entity->set('description', $form_state->getValue(['basic', 'description']) ?? '');
    $entity->set('status', (bool) $form_state->getValue(['basic', 'status']));

    $generationMethod = $this->submittedGenerationMethod($form_state);
    $entity->setGenerationMethod($generationMethod);

    // Shared controls: written once, outside the match.
    $entity->setSchemeMode(
      SchemeMode::coerce($form_state->getValue(['basic', 'scheme_mode']))->value,
    );
    $entity->setGroundSet($this->submittedGroundSet($form_state));

    // Each branch clears what the others own, so no stale seed survives a
    // method change. The default arm resets a stored method the form no
    // longer offers (such as 'ai' without a transport).
    match ($generationMethod) {
      'scheme_engine' => $this->applySchemeEngineValues($entity, $form_state),
      self::METHOD_AI => $this->applyAiValues($entity, $form_state),
      default => $this->clearOwnedGenerationValues($entity),
    };

    // Collect region colors.
    $regions = [];
    $regionGroups = $this->getRegionGroups();

    foreach ($regionGroups as $groupName => $groupRegions) {
      if (!is_string($groupName)) {
        continue;
      }
      foreach ($groupRegions as $regionId) {
        $colorsData = $form_state->getValue([
          'regions_section', 'regions', $groupName . '_group', $regionId, 'colors',
        ]);

        if (is_array($colorsData)) {
          $regions[$regionId] = $colorsData;
        }
      }
    }

    $entity->setRegions($this->applyRegeneratedRegions($regions, $form_state));
  }

  /**
   * Puts the regions validation re-generated over the submitted ones.
   *
   * Field by field, exactly as the "Generate from palette" button writes into
   * the region inputs before a save: a field the engine has a value for takes
   * it; any other field keeps what was submitted.
   *
   * @param array<string, mixed> $regions
   *   Region id => submitted colors.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return array<string, mixed>
   *   The regions to store.
   */
  private function applyRegeneratedRegions(
    array $regions,
    FormStateInterface $form_state,
  ): array {
    if ($form_state->get(self::AI_COLORS_MISSING)) {
      $this->messenger()->addWarning($this->t(
        'This AI scheme was saved before its five colors were kept, so its region colors cannot follow a change of page mode or region background. Run AI generation again to keep its five colors.',
      ));
      return $regions;
    }

    $regenerated = $form_state->get(self::REGENERATED_REGIONS);
    if (!is_array($regenerated)) {
      return $regions;
    }

    foreach ($regions as $regionId => $colors) {
      if (!is_array($colors)) {
        continue;
      }
      foreach (array_keys($colors) as $fieldId) {
        $value = $regenerated[$regionId][$fieldId] ?? NULL;
        if (is_string($value)) {
          $regions[$regionId][$fieldId] = $this->normalizeColorForInput($value);
        }
      }
    }

    $this->messenger()->addStatus($this->entity->isNew()
      ? $this->t('The region colors were generated from the scheme settings. Any hand-edited region colors were replaced.')
      : $this->t('The region colors were re-generated from the new settings. Any hand-edited region colors were replaced.'));

    return $regions;
  }

  /**
   * Stores the v3 engine palette and mode, clearing the other methods.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $entity
   *   The scheme being saved.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  private function applySchemeEngineValues(
    ColorSchemeInterface $entity,
    FormStateInterface $form_state,
  ): void {
    $entity->setAiProvider(NULL);
    // Kept so re-opening the form shows the same harmony choice.
    $entity->setHarmonyType(
      $this->submittedHarmonyType($form_state, 'scheme_engine'),
    );
    $entity->setEnginePalette(
      $this->collectEnginePalette($form_state),
    );
  }

  /**
   * Stores the chosen AI provider and the AI's five colors.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $entity
   *   The scheme being saved.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   */
  private function applyAiValues(
    ColorSchemeInterface $entity,
    FormStateInterface $form_state,
  ): void {
    $provider = $form_state->getValue([
      'generation_section',
      'ai_wrapper',
      'ai_provider',
    ]);
    $entity->setAiProvider(is_string($provider) ? $provider : NULL);
    $entity->setHarmonyType(NULL);
    // The AI's five colors, written into the five fields when it ran, so
    // the scheme re-generates through the engine with no second AI call.
    // An older AI scheme stored none; its fields hold only the defaults.
    $entity->setEnginePalette(
      $form_state->get(self::AI_COLORS_MISSING)
        ? []
        : $this->collectEnginePalette($form_state),
    );
  }

  /**
   * Clears the generation values this module owns.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $entity
   *   The scheme being saved.
   */
  private function clearOwnedGenerationValues(ColorSchemeInterface $entity): void {
    $entity->setAiProvider(NULL);
    $entity->setHarmonyType(NULL);
    $entity->setEnginePalette([]);
  }

  /**
   * Reads the generation-method select.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return string
   *   The submitted method; `scheme_engine` when none was submitted.
   */
  private function submittedGenerationMethod(
    FormStateInterface $form_state,
  ): string {
    $method = $form_state->getValue(['basic', 'generation_method']);

    return is_string($method) && $method !== '' ? $method : 'scheme_engine';
  }

  /**
   * Reads the harmony select, which only the scheme engine stores.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   * @param string $method
   *   The submitted generation method.
   *
   * @return string|null
   *   The harmony type, or NULL for any other method.
   */
  private function submittedHarmonyType(
    FormStateInterface $form_state,
    string $method,
  ): ?string {
    if ($method !== 'scheme_engine') {
      return NULL;
    }
    $harmonyType = $form_state->getValue([
      'generation_section',
      'palette_wrapper',
      'harmony_type',
    ]);

    return is_string($harmonyType) ? $harmonyType : NULL;
  }

  /**
   * Reads the shared ground-set select.
   *
   * Coerces rather than validates: the Ajax generate handlers read it too,
   * and an unknown value should yield the default, not an error mid-generation.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return \Drupal\apex_schemes\GroundSet
   *   The submitted ground set, or the shipping default.
   */
  private function submittedGroundSet(
    FormStateInterface $form_state,
  ): GroundSet {
    return GroundSet::coerce($form_state->getValue(['basic', 'ground_set']));
  }

  /**
   * Reads the shared page-mode select.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return string
   *   A valid mode value; `mixed` when the submitted value names none.
   */
  private function submittedSchemeMode(
    FormStateInterface $form_state,
  ): string {
    return SchemeMode::coerce(
      $form_state->getValue(['basic', 'scheme_mode']),
    )->value;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return int
   *   Either SAVED_NEW or SAVED_UPDATED.
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\apex_schemes\Entity\ColorScheme $entity */
    $entity = $this->entity;
    $status = $entity->save();

    // The insert/update hooks refresh the style sheet when the scheme is in
    // use (CustomSchemeHooks::colorSchemeInsert()); an unused scheme gets no
    // file (owner, step d).
    $message = $status === SAVED_NEW
      ? $this->t('Created the %label custom color scheme.', ['%label' => $entity->label()])
      : $this->t('Updated the %label custom color scheme.', ['%label' => $entity->label()]);

    $this->messenger()->addStatus($message);

    $form_state->setRedirect('entity.color_scheme.collection');

    return $status;
  }

  /**
   * Ajax callback for scheme_engine (OKLCH seed pipeline).
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The regions wrapper element.
   */
  public function ajaxGenerateFromSchemeEngine(
    array &$form,
    FormStateInterface $form_state,
  ): array {
    $palette = $this->collectEnginePalette($form_state);
    $invalidRole = $this->invalidPaletteRole($palette);
    if ($invalidRole !== NULL) {
      $this->messenger()->addError($this->t(
        'Enter a valid hex color for @label before generating.',
        ['@label' => $invalidRole],
      ));
      return $form['regions_section']['regions'];
    }

    $mode = $this->submittedSchemeMode($form_state);

    $result = $this->generateFromPalette(
      $palette,
      $mode,
      $this->submittedGroundSet($form_state),
    );

    if (!$result->success) {
      $this->messenger()->addError($this->t(
        'Scheme generation failed: @errors',
        ['@errors' => implode('; ', $result->errors)],
      ));
      return $form['regions_section']['regions'];
    }

    $this->applyGeneratedColors($form, $result->scheme);

    $this->messenger()->addStatus($this->t(
      'Colors generated using the APEX scheme engine (@mode mode).',
      ['@mode' => $mode],
    ));

    return $form['regions_section']['regions'];
  }

  /**
   * The first palette role whose color the engine cannot take, if any.
   *
   * @param array<string, string> $palette
   *   Role => hex, as submitted.
   *
   * @return string|null
   *   The role, or NULL when all five are valid.
   */
  private function invalidPaletteRole(array $palette): ?string {
    // Walk PaletteRole's canonical list, so no submitted key needs a guard.
    foreach (PaletteRole::keys() as $key) {
      if (!$this->colorSanitizer->isValid($palette[$key] ?? '')) {
        return $key;
      }
    }

    return NULL;
  }

  /**
   * Resolves the 32 regions from five colors: the one engine path.
   *
   * Shared by the "Generate from palette" button and by a save whose inputs
   * changed, so the two can never produce different regions.
   *
   * @param array<string, string> $palette
   *   Role => hex for the five seeds, already checked by
   *   ::invalidPaletteRole().
   * @param string $mode
   *   A valid page mode.
   * @param \Drupal\apex_schemes\GroundSet $groundSet
   *   The region background.
   *
   * @return \Drupal\apex_schemes\Service\SchemeEngine\SchemeGenerationResult
   *   The engine's result.
   */
  private function generateFromPalette(
    array $palette,
    string $mode,
    GroundSet $groundSet,
  ): SchemeGenerationResult {
    // No id: the template id is metadata only, and the engine requires it
    // to start with a letter (SchemeTemplateParser::validateStructure()),
    // which a Drupal machine name such as "2026_spring" does not.
    return $this->schemeColorGenerator->generate(
      self::buildEngineTemplate(NULL, $this->entity->label(), $palette),
      $mode,
      $groundSet,
    );
  }

  /**
   * Builds the v3 template the scheme engine parses.
   *
   * The palette belongs under `curator`: SchemeTemplateParser requires
   * `curator` and `palette` within it, and rejects a top-level `palette`.
   * Extracted so the shape can be asserted against the real parser without a
   * container.
   *
   * @param string|null $id
   *   The scheme's machine name, or NULL while it is still unsaved.
   * @param string|null $label
   *   The scheme's label, or NULL while it is still unsaved.
   * @param array<string, string> $palette
   *   Role => hex for the five v3 seeds.
   *
   * @return array<string, mixed>
   *   A template ready for SchemeColorGeneratorInterface::generate().
   */
  public static function buildEngineTemplate(
    ?string $id,
    ?string $label,
    array $palette,
  ): array {
    return [
      'schema_version' => 3,
      'id' => $id ?: 'custom-scheme',
      'name' => $label ?: 'Custom scheme',
      'category' => 'enterprise',
      'curator' => [
        'palette' => $palette,
      ],
    ];
  }

  /**
   * Collects the v3 5-color palette from the form state.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current form state.
   *
   * @return array<string, string>
   *   Map of palette role to trimmed hex value (may be invalid; the
   *   caller is responsible for validation).
   */
  protected function collectEnginePalette(
    FormStateInterface $form_state,
  ): array {
    $keys = PaletteRole::keys();
    $palette = [];
    foreach ($keys as $key) {
      $raw = $form_state->getValue([
        'generation_section',
        'palette_wrapper',
        'engine_palette',
        $key,
      ]);
      $palette[$key] = is_string($raw) ? trim($raw) : '';
    }
    return $palette;
  }

  /**
   * Ajax callback for JavaScript-based random color generation.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   Replacements for the five color fields and the region grid.
   */
  public function ajaxRandomColors(
    array &$form,
    FormStateInterface $form_state,
  ): AjaxResponse {
    $harmonyType = $form_state->getValue([
      'generation_section',
      'palette_wrapper',
      'harmony_type',
    ]) ?? 'complementary';
    // The base color is the primary, read from the five shared fields.
    $baseColor = $form_state->getValue([
      'generation_section',
      'palette_wrapper',
      'engine_palette',
      PaletteRole::Primary->value,
    ]);
    $harmonyType = is_string($harmonyType) ? $harmonyType : 'complementary';

    // Harmony only chooses five colors from one; the engine turns them into
    // a scheme (LIGHT-DARK-MIXED § 7).
    $palette = $this->colorHarmonyGenerator->harmonySeeds(
      is_string($baseColor) && $baseColor !== '' ? $baseColor : '#3498db',
      $harmonyType,
    );

    $result = $this->generateFromPalette(
      $palette,
      $this->submittedSchemeMode($form_state),
      $this->submittedGroundSet($form_state),
    );

    if (!$result->success) {
      $this->messenger()->addError($this->t(
        'Scheme generation failed: @errors',
        ['@errors' => implode('; ', $result->errors)],
      ));
      return $this->regionsResponse($form, FALSE);
    }

    // The derived colors land in the five fields, to be adjusted and
    // re-resolved before saving.
    $this->applyPaletteToForm($form, $palette);

    $this->applyGeneratedColors($form, $result->scheme);

    $this->messenger()->addStatus($this->t('Colors generated using @harmony harmony.', [
      '@harmony' => $harmonyType,
    ]));

    return $this->regionsResponse($form, TRUE);
  }

  /**
   * Ajax callback for prompt-based AI generation.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>|\Drupal\Core\Ajax\AjaxResponse
   *   The regions wrapper element, or a response replacing the five palette
   *   fields and the regions.
   */
  public function ajaxGenerateFromPrompt(
    array &$form,
    FormStateInterface $form_state,
  ): array|AjaxResponse {
    if (!$this->currentUserAccount->hasPermission(self::AI_PERMISSION)) {
      $this->messenger()->addError(
        $this->t('Your account does not have the %permission permission.', [
          '%permission' => $this->t('Use AI color generation'),
        ]),
      );
      return $form['regions_section']['regions'];
    }

    $prompt = $form_state->getValue([
      'generation_section', 'ai_wrapper', 'prompt_tab', 'ai_prompt',
    ]);

    if (empty($prompt) || !is_string($prompt)) {
      $this->messenger()->addError(
        $this->t('Enter a description of the color scheme you want.'),
      );
      return $form['regions_section']['regions'];
    }

    $result = $this->aiColorService->generateFromPrompt(
      $prompt,
      $this->submittedSchemeMode($form_state),
      $this->submittedProvider($form_state),
      $this->submittedGroundSet($form_state),
    );

    return $this->applyAiResult($form, $result);
  }

  /**
   * Ajax callback for image-based AI generation.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>|\Drupal\Core\Ajax\AjaxResponse
   *   The regions wrapper element, or a response replacing the five palette
   *   fields and the regions.
   */
  public function ajaxGenerateFromImage(
    array &$form,
    FormStateInterface $form_state,
  ): array|AjaxResponse {
    if (!$this->currentUserAccount->hasPermission(self::AI_PERMISSION)) {
      $this->messenger()->addError(
        $this->t('Your account does not have the %permission permission.', [
          '%permission' => $this->t('Use AI color generation'),
        ]),
      );
      return $form['regions_section']['regions'];
    }

    $fids = $form_state->getValue([
      'generation_section', 'ai_wrapper', 'image_tab', 'ai_image',
    ]);

    if (empty($fids)) {
      $this->messenger()->addError($this->t('Upload an image first.'));
      return $form['regions_section']['regions'];
    }

    $imagePath = $this->resolveOwnedImagePath(
      is_array($fids) ? reset($fids) : $fids,
    );
    if ($imagePath === NULL) {
      return $form['regions_section']['regions'];
    }

    $result = $this->aiColorService->generateFromImage(
      $imagePath,
      $this->submittedSchemeMode($form_state),
      $this->submittedProvider($form_state),
      $this->submittedGroundSet($form_state),
    );

    return $this->applyAiResult($form, $result);
  }

  /**
   * Resolves a file id to a local path the requester is allowed to send.
   *
   * Applies the same three guards as SchemeAiController::generateFromImage():
   * the id is request input and the file is about to be POSTed to a third
   * party, so owner, stream scheme and MIME type are checked.
   *
   * @param mixed $fid
   *   The submitted file id.
   *
   * @return string|null
   *   The absolute local path, or NULL when the file is missing or refused.
   *   An error message has been set in that case.
   */
  private function resolveOwnedImagePath(mixed $fid): ?string {
    if (!is_numeric($fid)) {
      $this->messenger()->addError($this->t('Could not load the uploaded file.'));
      return NULL;
    }

    $file = $this->entityTypeManager->getStorage('file')->load((int) $fid);

    if ($file === NULL) {
      $this->messenger()->addError($this->t('Could not load the uploaded file.'));
      return NULL;
    }

    $scheme = StreamWrapperManager::getScheme((string) $file->getFileUri());
    $ownsFile = (int) $file->getOwnerId() === (int) $this->currentUserAccount->id();
    $isImage = str_starts_with((string) $file->getMimeType(), 'image/');

    if (!$ownsFile
      || !in_array($scheme, ['public', 'temporary'], TRUE)
      || !$isImage) {
      $this->logger('apex_schemes')->warning(
        'Refused image fid @fid for AI generation: owner=@owner scheme=@scheme mime=@mime',
        [
          '@fid' => (int) $fid,
          '@owner' => (int) $file->getOwnerId(),
          '@scheme' => (string) $scheme,
          '@mime' => (string) $file->getMimeType(),
        ],
      );
      $this->messenger()->addError($this->t('Invalid image file.'));
      return NULL;
    }

    $path = $this->fileSystem->realpath($file->getFileUri());

    if (!is_string($path) || !is_file($path)) {
      $this->messenger()->addError($this->t('Image file not accessible.'));
      return NULL;
    }

    return $path;
  }

  /**
   * Reads the chosen AI provider from the panel.
   *
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return string|null
   *   The provider id, or NULL to use the site default.
   */
  private function submittedProvider(
    FormStateInterface $form_state,
  ): ?string {
    $provider = $form_state->getValue([
      'generation_section', 'ai_wrapper', 'ai_provider',
    ]);
    return is_string($provider) && $provider !== '' ? $provider : NULL;
  }

  /**
   * Writes an AI result into the region fields, or reports the failure.
   *
   * The failure message is deliberately generic; see AiSchemeResult::$error
   * for what the detail can contain and why it only goes to the log.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\apex_schemes\Service\Ai\AiSchemeResult $result
   *   The outcome.
   *
   * @return array<string, mixed>|\Drupal\Core\Ajax\AjaxResponse
   *   The regions wrapper element on failure; on success, a response that
   *   replaces both the five palette fields and the regions.
   */
  private function applyAiResult(
    array &$form,
    AiSchemeResult $result,
  ): array|AjaxResponse {
    if (!$result->success) {
      $this->logger('apex_schemes')->error(
        'AI color generation failed: @error',
        ['@error' => $result->error ?? 'Unknown error'],
      );
      $this->messenger()->addError($this->t(
        'AI generation failed. The details were written to the log.',
      ));
      return $form['regions_section']['regions'];
    }

    $this->applyGeneratedColors($form, $result->regions);
    // The AI's five colors go into the five fields, so the save stores them
    // and the scheme can later re-generate with no second AI call.
    $this->applyPaletteToForm($form, $result->palette);

    $this->messenger()->addStatus($this->t('Colors generated by AI.'));

    if ($result->warnings !== []) {
      $this->messenger()->addWarning($this->t(
        'Some color combinations may not meet WCAG contrast requirements. Review them.',
      ));
    }

    return $this->regionsResponse($form, TRUE);
  }

  /**
   * The response for a callback that refreshes the regions, and the palette.
   *
   * Core prepends the status messages only when a callback returns a render
   * array (AjaxRenderer::renderResponse()); a callback returning a response
   * gets none, so they are prepended here, where core would have put them.
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param bool $withPalette
   *   Whether the five palette fields changed too.
   *
   * @return \Drupal\Core\Ajax\AjaxResponse
   *   The response.
   */
  private function regionsResponse(
    array $form,
    bool $withPalette,
  ): AjaxResponse {
    $response = new AjaxResponse();
    if ($withPalette) {
      $response->addCommand(new ReplaceCommand(
        '#apex-palette-wrapper',
        $form['generation_section']['palette_wrapper'],
      ));
    }

    return $response
      ->addCommand(new ReplaceCommand(
        '#regions-wrapper',
        $form['regions_section']['regions'],
      ))
      ->addCommand(new PrependCommand(
        '#regions-wrapper',
        ['#type' => 'status_messages'],
      ));
  }

  /**
   * Writes five colors into the five palette fields.
   *
   * @param array<string, mixed> $form
   *   The form array, by reference.
   * @param array<string, string> $palette
   *   Role => hex.
   */
  private function applyPaletteToForm(array &$form, array $palette): void {
    foreach ($palette as $key => $hex) {
      if (isset($form['generation_section']['palette_wrapper']['engine_palette']['grid'][$key])) {
        $form['generation_section']['palette_wrapper']['engine_palette']['grid'][$key]['#value'] = $hex;
      }
    }
  }

  /**
   * Writes a generated set of colors into the region fields.
   *
   * The extension point for a module that adds a generation method: hand it
   * a region map and return `$form['regions_section']['regions']` from the
   * Ajax callback. Public for that reason.
   *
   * @param array<string, mixed> $form
   *   The form array, by reference.
   * @param array<string, array<string, string>> $colors
   *   Generated colors: [region_id => [field_id => value]].
   */
  public function applyGeneratedColors(array &$form, array $colors): void {
    $regionGroups = $this->getRegionGroups();

    foreach ($regionGroups as $groupName => $groupRegions) {
      if (!is_string($groupName)) {
        continue;
      }
      foreach ($groupRegions as $regionId) {
        if (!isset($colors[$regionId])) {
          continue;
        }

        foreach ($colors[$regionId] as $fieldId => $value) {
          if (isset($form['regions_section']['regions'][$groupName . '_group'][$regionId]['colors'][$fieldId])) {
            $form['regions_section']['regions'][$groupName . '_group'][$regionId]['colors'][$fieldId]['#value'] = $this->normalizeColorForInput($value);
          }
        }
      }
    }
  }

  /**
   * Gets region groups for organizing the accordion.
   *
   * RegionsProviderInterface owns the region-to-group mapping; apex_page is
   * split into its own leading group as the CSS cascade root.
   *
   * @return array<array-key, list<string>>
   *   Group label => region ID list. Keys are not narrowed to string because
   *   they come from outside this module; consumers keep an is_string() guard.
   */
  protected function getRegionGroups(): array {
    $labeled = $this->regionsProvider
      ->getRegionsByUiGroupLabeled();

    // apex_page comes first so editors set it before its child regions.
    $pageGroup = 'Apex Page';
    $pageRegion = 'apex_page';
    $result = [$pageGroup => [$pageRegion]];

    foreach ($labeled as $groupLabel => $regionIds) {
      $filtered = array_values(
        array_filter(
          $regionIds,
          static fn (string $id): bool
            => $id !== $pageRegion,
        ),
      );
      if ($filtered !== []) {
        $result[$groupLabel] = $filtered;
      }
    }

    return $result;
  }

  /**
   * Normalizes a color value for use in a color input.
   *
   * @param string $color
   *   The color value.
   *
   * @return string
   *   A valid hex color for the input.
   */
  protected function normalizeColorForInput(string $color): string {
    // Order matters: normalize() handles a plain color; otherwise the value is
    // a gradient or rgba() and a hex is extracted. `#666666` is the caller's
    // fallback (a neutral swatch); the accessibility validator wants white.
    return $this->hexColor->normalize($color)
      ?? $this->hexColor->extractFirstHex($color, '#666666');
  }

}
