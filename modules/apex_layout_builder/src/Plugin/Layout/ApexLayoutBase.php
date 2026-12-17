<?php

declare(strict_types=1);

namespace Drupal\apex_layout_builder\Plugin\Layout;

use Drupal\apex\Service\Css\ApexInlineCssInjectorInterface;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex_layout_builder\ApexLayoutBuilderDefaults;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Layout\LayoutDefault;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shared base class for all APEX Layout Builder layout plugins.
 *
 * Provides per-section configuration: extra CSS classes, inline padding,
 * block padding, gap, and collapse breakpoint. Padding and gap values are
 * applied as scoped CSS custom properties on the section element.
 *
 * Collapse breakpoints are stored as integers (px) and converted to rem
 * at render time. Each unique breakpoint value generates a deduplicated
 * inline style tag with a scoped media query, allowing multiple sections
 * on the same page to collapse at different viewport widths.
 *
 * Non-final so multi-column subclasses (ApexTwoColumnLayout, etc.) can
 * extend it with column width options, following Drupal core's
 * MultiWidthLayoutBase pattern.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
class ApexLayoutBase extends LayoutDefault implements ContainerFactoryPluginInterface {

  use StringTranslationTrait;

  /**
   * Base font size for px-to-rem conversion.
   *
   * Derived from FluidScaleCalculatorInterface, which owns px-per-rem.
   */
  private const BASE_FONT_SIZE = FluidScaleCalculatorInterface::ROOT_FONT_SIZE;

  /**
   * Default collapse breakpoint (px).
   *
   * Derived from ApexLayoutBuilderDefaults, the one owner.
   */
  protected const DEFAULT_BREAKPOINT = ApexLayoutBuilderDefaults::COLLAPSE_BREAKPOINT;

  /**
   * Minimum allowed breakpoint value (px).
   */
  protected const BREAKPOINT_MIN = ApexLayoutBuilderDefaults::BREAKPOINT_MIN;

  /**
   * Maximum allowed breakpoint value (px).
   */
  protected const BREAKPOINT_MAX = ApexLayoutBuilderDefaults::BREAKPOINT_MAX;

  /**
   * Maximum allowed value for padding and gap fields (px).
   */
  protected const SPACING_MAX = ApexLayoutBuilderDefaults::SPACING_MAX;

  /**
   * The inline CSS injector service.
   */
  protected readonly ApexInlineCssInjectorInterface $inlineCssInjector;

  /**
   * The config factory.
   */
  protected readonly ConfigFactoryInterface $configFactory;

  /**
   * The theme settings provider.
   */
  protected readonly ThemeSettingsProvider $themeSettingsProvider;

  /**
   * Constructs an ApexLayoutBase instance.
   *
   * @param array<string, mixed> $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\apex\Service\Css\ApexInlineCssInjectorInterface $inlineCssInjector
   *   The inline CSS injector service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory, for resolving the site's default theme.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface $schemaBoundResolver
   *   Derives this form's string bounds from the config schema that owns them.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    ApexInlineCssInjectorInterface $inlineCssInjector,
    ConfigFactoryInterface $configFactory,
    ThemeSettingsProvider $themeSettingsProvider,
    protected readonly ?SchemaBoundResolverInterface $schemaBoundResolver = NULL,
  ) {
    // Assign injected services before the parent constructor runs: it calls
    // setConfiguration(), which merges defaultConfiguration(), and the
    // columnar layouts read $this->themeSettingsProvider from there.
    $this->inlineCssInjector = $inlineCssInjector;
    $this->configFactory = $configFactory;
    $this->themeSettingsProvider = $themeSettingsProvider;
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
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    // @phpstan-ignore new.static
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get(ApexInlineCssInjectorInterface::class),
      $container->get(ConfigFactoryInterface::class),
      $container->get(ThemeSettingsProvider::class),
      $container->get(SchemaBoundResolverInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array{extra_class: string, padding_inline: int, padding_block: int, gap: int, collapse_breakpoint: int}
   *   Default configuration keys for spacing, gap, breakpoint, and extra class.
   */
  public function defaultConfiguration(): array {
    return parent::defaultConfiguration() + [
      'extra_class' => '',
      'padding_inline' => 0,
      'padding_block' => 0,
      'gap' => 0,
      'collapse_breakpoint' => $this->getDefaultBreakpoint(),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The plugin configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The plugin configuration form with the APEX layout controls added.
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);
    $configuration = $this->getConfiguration();

    $form['extra_class'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Extra CSS classes'),
      '#description' => $this->t('Space-separated CSS classes. Letters, numbers, hyphens, and underscores only.'),
      '#default_value' => $configuration['extra_class'] ?? '',
      '#weight' => 10,
    ];

    // #maxlength is derived from the schema and the stored value is clamped
    // to it, so a longer imported value cannot block later saves. The
    // resolver is nullable; without the container there is simply no bound.
    if ($this->schemaBoundResolver !== NULL) {
      $form['extra_class'] = $this->schemaBoundResolver->applyStringBound(
        $form['extra_class'],
        'apex_layout_builder.section',
        'extra_class',
      );
    }

    $form['padding_inline'] = [
      '#type' => 'number',
      '#title' => $this->t('Inline padding'),
      '#field_suffix' => 'px',
      '#description' => $this->t('Horizontal padding in pixels. 0 uses the region default.'),
      '#default_value' => $configuration['padding_inline'] ?? 0,
      '#min' => 0,
      '#max' => self::SPACING_MAX,
      '#step' => 1,
      '#weight' => 20,
    ];

    $form['padding_block'] = [
      '#type' => 'number',
      '#title' => $this->t('Block padding'),
      '#field_suffix' => 'px',
      '#description' => $this->t('Vertical padding in pixels. 0 uses the region default.'),
      '#default_value' => $configuration['padding_block'] ?? 0,
      '#min' => 0,
      '#max' => self::SPACING_MAX,
      '#step' => 1,
      '#weight' => 30,
    ];

    // Gap and breakpoint only apply to columnar layouts (regions side-by-side).
    // Stacked layouts like card vertical do not collapse or need inter-column
    // gap.
    if ($this->isColumnarLayout()) {
      $form['gap'] = [
        '#type' => 'number',
        '#title' => $this->t('Gap'),
        '#field_suffix' => 'px',
        '#description' => $this->t('Space between columns in pixels. 0 uses the layout default.'),
        '#default_value' => $configuration['gap'] ?? 0,
        '#min' => 0,
        '#max' => self::SPACING_MAX,
        '#step' => 1,
        '#weight' => 40,
      ];

      $form['collapse_breakpoint'] = [
        '#type' => 'number',
        '#title' => $this->t('Collapse breakpoint'),
        '#field_suffix' => 'px',
        '#description' => $this->t('Viewport width in pixels below which columns collapse to single column.'),
        '#default_value' => $configuration['collapse_breakpoint'] ?? self::DEFAULT_BREAKPOINT,
        '#min' => self::BREAKPOINT_MIN,
        '#max' => self::BREAKPOINT_MAX,
        '#step' => 1,
        '#weight' => 50,
      ];
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The plugin configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @param-out array<mixed> $form
   */
  public function validateConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::validateConfigurationForm($form, $form_state);

    $extraClass = trim((string) $form_state->getValue('extra_class'));
    if ($extraClass !== '' && !preg_match('/^[a-zA-Z0-9\-_ ]+$/', $extraClass)) {
      $form_state->setErrorByName('extra_class', $this->t('Extra CSS classes may only contain letters, numbers, hyphens, underscores, and spaces.'));
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The plugin configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @param-out array<mixed> $form
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::submitConfigurationForm($form, $form_state);

    $this->configuration['extra_class'] = trim((string) $form_state->getValue('extra_class'));
    $this->configuration['padding_inline'] = $this->clampSpacing((int) $form_state->getValue('padding_inline'));
    $this->configuration['padding_block'] = $this->clampSpacing((int) $form_state->getValue('padding_block'));

    if ($this->isColumnarLayout()) {
      $this->configuration['gap'] = $this->clampSpacing((int) $form_state->getValue('gap'));
      $this->configuration['collapse_breakpoint'] = $this->clampBreakpoint((int) $form_state->getValue('collapse_breakpoint'));
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $regions
   *   Render arrays keyed by region name.
   *
   * @return array<string, mixed>
   *   The layout build array including regions and attributes.
   */
  public function build(array $regions): array {
    $build = parent::build($regions);
    $configuration = $this->getConfiguration();

    // Extra CSS classes (sanitized).
    $extraClass = trim($configuration['extra_class'] ?? '');
    if ($extraClass !== '') {
      foreach (explode(' ', $extraClass) as $class) {
        $class = trim($class);
        if ($class !== '' && preg_match('/^[a-zA-Z0-9\-_]+$/', $class)) {
          $build['#attributes']['class'][] = $class;
        }
      }
    }

    // Scoped CSS custom properties for padding and gap.
    $styleParts = [];
    $paddingInline = (int) ($configuration['padding_inline'] ?? 0);
    if ($paddingInline > 0) {
      $styleParts[] = '--apex-layout-builder-padding-inline:' . $paddingInline . 'px';
    }

    $paddingBlock = (int) ($configuration['padding_block'] ?? 0);
    if ($paddingBlock > 0) {
      $styleParts[] = '--apex-layout-builder-padding-block:' . $paddingBlock . 'px';
    }

    // Gap and breakpoint only apply to columnar layouts (side-by-side regions).
    if ($this->isColumnarLayout()) {
      $gap = (int) ($configuration['gap'] ?? 0);
      if ($gap > 0) {
        $styleParts[] = '--apex-layout-builder-gap:' . $gap . 'px';
      }

      // Collapse breakpoint — scoped per-section via CSS class + inline style.
      $breakpoint = $this->clampBreakpoint((int) ($configuration['collapse_breakpoint'] ?? self::DEFAULT_BREAKPOINT));
      $collapseClass = 'apex-layout-builder-collapse--' . $breakpoint;
      $build['#attributes']['class'][] = $collapseClass;

      // Inject deduplicated inline style tag for this breakpoint value.
      $rem = $this->pxToRem($breakpoint);
      $css = '@media(min-width:' . $rem . '){'
        . '.apex-page .apex-layout-builder.' . $collapseClass . '{'
        . 'grid-template-columns:var(--apex-layout-builder-columns,1fr)'
        . '}}';

      $this->inlineCssInjector->inject($build, $css, 'apex_layout_builder', 'collapse-' . $breakpoint, 'layout');
    }

    if ($styleParts !== []) {
      $build['#attributes']['style'] = implode(';', $styleParts);
    }

    return $build;
  }

  /**
   * Gets the default breakpoint for this layout's column count.
   *
   * Reads the theme setting for the appropriate column count.
   * Falls back to DEFAULT_BREAKPOINT if no setting is configured.
   *
   * Read from the site's default theme, never the active one: core declares
   * `layout_builder.configure_section` with `_admin_route: TRUE`, so the form
   * renders under the admin theme, which does not declare the key. The
   * default theme is also the one the section renders in.
   *
   * @return int
   *   The default breakpoint in pixels.
   */
  protected function getDefaultBreakpoint(): int {
    if (!$this->isColumnarLayout()) {
      return self::DEFAULT_BREAKPOINT;
    }

    $themeName = $this->configFactory->get('system.theme')->get('default');
    if (!is_string($themeName) || $themeName === '') {
      return self::DEFAULT_BREAKPOINT;
    }

    $cols = $this->getColumnCount();
    $key = 'layout_builder__' . $cols . 'col_collapse_breakpoint';
    $value = $this->themeSettingsProvider->getSetting($key, $themeName);

    if ($value !== NULL && $value !== '') {
      return $this->clampBreakpoint((int) $value);
    }

    return self::DEFAULT_BREAKPOINT;
  }

  /**
   * Gets the number of columns in this layout.
   *
   * Detected from the layout definition's icon map: the maximum number
   * of regions in any single row.
   *
   * @return int
   *   The column count (e.g., 2, 3, 4).
   */
  protected function getColumnCount(): int {
    $definition = $this->getPluginDefinition();
    $iconMap = $definition->getIconMap() ?? [];
    $max = 1;

    foreach ($iconMap as $row) {
      $max = max($max, count($row));
    }

    return $max;
  }

  /**
   * Converts pixels to rem for media queries.
   *
   * @param int $px
   *   The pixel value.
   *
   * @return string
   *   The rem value (e.g., '62rem').
   */
  protected function pxToRem(int $px): string {
    $rem = $px / self::BASE_FONT_SIZE;
    return rtrim(rtrim(number_format($rem, 5), '0'), '.') . 'rem';
  }

  /**
   * Clamps a breakpoint value to the valid range.
   *
   * @param int $px
   *   The pixel value.
   *
   * @return int
   *   The clamped value (BREAKPOINT_MIN to BREAKPOINT_MAX).
   */
  protected function clampBreakpoint(int $px): int {
    return max(self::BREAKPOINT_MIN, min(self::BREAKPOINT_MAX, $px));
  }

  /**
   * Clamps a spacing value to the allowed range.
   *
   * @param int $value
   *   The input value.
   *
   * @return int
   *   The clamped value between 0 and SPACING_MAX.
   */
  protected function clampSpacing(int $value): int {
    return max(0, min(self::SPACING_MAX, $value));
  }

  /**
   * Checks whether this layout arranges regions side-by-side in columns.
   *
   * Columnar layouts (2-col, 3-col, 4-col, card horizontal) need gap and
   * collapse breakpoint configuration. Stacked layouts like card vertical
   * have multiple regions but arrange them top-to-bottom, so they never
   * collapse and do not need inter-column gap.
   *
   * Detection uses the icon_map from the layout definition: if any row
   * contains more than one region, the layout is columnar.
   *
   * @return bool
   *   TRUE if the layout has regions arranged side-by-side.
   */
  protected function isColumnarLayout(): bool {
    $definition = $this->getPluginDefinition();
    $iconMap = $definition->getIconMap() ?? [];

    foreach ($iconMap as $row) {
      if (count($row) > 1) {
        return TRUE;
      }
    }

    return FALSE;
  }

}
