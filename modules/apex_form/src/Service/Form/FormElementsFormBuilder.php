<?php

declare(strict_types=1);

namespace Drupal\apex_form\Service\Form;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\apex\Form\ApexFormLocation;
use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex_form\ApexFormDefaults;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldRange;
use Drupal\apex\Service\Security\CssDimensionSanitizerInterface;
use Drupal\apex\Service\Security\CssKeywordSanitizerInterface;
use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Render\Markup;
use Drupal\Core\StringTranslation\StringTranslationTrait;

/**
 * Provides form elements settings form builder.
 *
 * Builds the admin form fields for configuring form element styling
 * (border width, border style, border radius, padding-x, padding-y).
 *
 * The resolved values map to the theme's existing CSS custom properties:
 *   --apex-form-border-width, --apex-form-border-style,
 *   --apex-form-radius, --apex-form-padding-x, --apex-form-padding-y.
 *
 * @package Drupal\apex_form\Service\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class FormElementsFormBuilder implements FormElementsFormBuilderInterface {

  use StringTranslationTrait;
  use ThemeSettingsAccessTrait;

  /**
   * The form location this fieldset is placed in.
   *
   * Used to build the #states selector for the auto-mode checkbox.
   */
  private const LOCATION = ApexFormLocation::GLOBAL_FORM_ELEMENTS;

  /**
   * CSS border-style keywords permitted for form elements.
   *
   * Single source of truth for the set: buildBorderStyleField() builds its
   * `#options` labels from it and sanitizeBorderStyle() allowlists against
   * it, so a value outside the set falls back to the default before reaching
   * inline CSS and cannot be offered by the form either.
   *
   * @var list<string>
   */
  private const BORDER_STYLES = [
    'solid',
    'dashed',
    'dotted',
    'double',
    'groove',
    'ridge',
    'inset',
    'outset',
    'none',
  ];

  /**
   * Constructs a FormElementsFormBuilder.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\apex\Service\Security\CssDimensionSanitizerInterface $cssDimensionSanitizer
   *   The CSS dimension sanitizer (allowlists units, clamps ranges).
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface $dimensionFieldBuilder
   *   The shared px/rem dimension field builder.
   * @param \Drupal\apex\Service\Security\CssKeywordSanitizerInterface $cssKeywordSanitizer
   *   The canonical CSS keyword allowlist check.
   * @param \Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface $colorFieldBuilder
   *   The suite's one color field.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly CssDimensionSanitizerInterface $cssDimensionSanitizer,
    private readonly DimensionFieldBuilderInterface $dimensionFieldBuilder,
    private readonly CssKeywordSanitizerInterface $cssKeywordSanitizer,
    private readonly ColorFieldBuilderInterface $colorFieldBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildFormElementsFieldset(string $themeName): array {
    $autoOn = $this->isAutoOn($themeName);

    $fieldset = [
      '#type' => 'fieldset',
      '#title' => Markup::create("<strong>Form Element Styling</strong>"),
      '#attributes' => [
        'class' => ['apex-admin-fieldset'],
        'data-apex-admin-fieldset' => 'wrapper',
      ],
    ];

    // Pinned id for the #states selector (ApexFormLocation::fieldNameToId).
    $fieldset['form__elements_auto_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('form__elements_auto_on'),
      '#title' => $this->t('Auto mode (fluid defaults)'),
      '#description' => $this->t("When enabled, the theme's defaults apply: fluid spacing and the global border radius, with a 1px solid border. Uncheck to override with fixed values."),
      '#default_value' => $autoOn ? 1 : 0,
      '#attributes' => [
        'class' => ['apex-admin-auto-toggle'],
      ],
    ];

    // Float labels are a behavior independent of auto mode, so they stay
    // outside the #states group below.
    $fieldset['form__float_label_on'] = [
      '#type' => 'checkbox',
      '#id' => ApexFormLocation::fieldNameToId('form__float_label_on'),
      '#title' => $this->t('Float labels'),
      '#description' => $this->t('Labels start inside the field and float above it once the field is focused or filled. Applies to text-like inputs and textareas. Selects, date and time fields, fields with a prefix or suffix, and checkboxes, radios and file fields keep the label above.'),
      '#default_value' => $this->isFloatLabelOn($themeName) ? 1 : 0,
    ];

    // Manual fields are visible only while auto mode is off (core #states).
    $manualStates = [
      'visible' => [
        self::LOCATION->getCheckboxSelector('form__elements_auto_on') => [
          'checked' => FALSE,
        ],
      ],
    ];

    // Border row: border-width + border-style + border-radius.
    $fieldset['border_row'] = [
      '#type' => 'container',
      '#states' => $manualStates,
      '#attributes' => [
        'class' => ['apex-admin-row', 'apex-admin-row--border'],
      ],
    ];

    $fieldset['border_row']['border_width'] = $this->buildDimensionField(
      'form__border_width',
      $this->t('Border Width'),
      $themeName,
      self::DEFAULT_BORDER_WIDTH,
      self::DEFAULT_BORDER_WIDTH_UNIT,
      ApexFormDefaults::rangeFor('form__border_width')['min'],
      ApexFormDefaults::rangeFor('form__border_width')['max'],
      $this->t('Width of the border around form elements.'),
    );

    $fieldset['border_row']['border_style'] = $this->buildBorderStyleField($themeName);

    $fieldset['border_row']['border_radius'] = $this->buildDimensionField(
      'form__border_radius',
      $this->t('Border Radius'),
      $themeName,
      self::DEFAULT_BORDER_RADIUS,
      self::DEFAULT_BORDER_RADIUS_UNIT,
      ApexFormDefaults::rangeFor('form__border_radius')['min'],
      ApexFormDefaults::rangeFor('form__border_radius')['max'],
      $this->t('Corner rounding of form elements.'),
    );

    // Padding row: padding-x + padding-y.
    $fieldset['padding_row'] = [
      '#type' => 'container',
      '#states' => $manualStates,
      '#attributes' => [
        'class' => ['apex-admin-row', 'apex-admin-row--padding'],
      ],
    ];

    $fieldset['padding_row']['padding_x'] = $this->buildDimensionField(
      'form__padding_inline',
      $this->t('Padding X (inline)'),
      $themeName,
      self::DEFAULT_PADDING_X,
      self::DEFAULT_PADDING_X_UNIT,
      ApexFormDefaults::rangeFor('form__padding_inline')['min'],
      ApexFormDefaults::rangeFor('form__padding_inline')['max'],
      $this->t('Horizontal padding inside form elements (start and end).'),
    );

    $fieldset['padding_row']['padding_y'] = $this->buildDimensionField(
      'form__padding_block',
      $this->t('Padding Y (block)'),
      $themeName,
      self::DEFAULT_PADDING_Y,
      self::DEFAULT_PADDING_Y_UNIT,
      ApexFormDefaults::rangeFor('form__padding_block')['min'],
      ApexFormDefaults::rangeFor('form__padding_block')['max'],
      $this->t('Vertical padding inside form elements (top and bottom).'),
    );

    return $fieldset;
  }

  /**
   * {@inheritdoc}
   */
  public function resolveValues(string $themeName): array {
    return [
      'border_width' => $this->sanitizeDimension(
        'form__border_width',
        $themeName,
        self::DEFAULT_BORDER_WIDTH,
        self::DEFAULT_BORDER_WIDTH_UNIT,
        (float) ApexFormDefaults::rangeFor('form__border_width')['max'],
      ),
      'border_style' => $this->sanitizeBorderStyle($themeName),
      'border_radius' => $this->sanitizeDimension(
        'form__border_radius',
        $themeName,
        self::DEFAULT_BORDER_RADIUS,
        self::DEFAULT_BORDER_RADIUS_UNIT,
        (float) ApexFormDefaults::rangeFor('form__border_radius')['max'],
      ),
      'padding_x' => $this->sanitizeDimension(
        'form__padding_inline',
        $themeName,
        self::DEFAULT_PADDING_X,
        self::DEFAULT_PADDING_X_UNIT,
        (float) ApexFormDefaults::rangeFor('form__padding_inline')['max'],
      ),
      'padding_y' => $this->sanitizeDimension(
        'form__padding_block',
        $themeName,
        self::DEFAULT_PADDING_Y,
        self::DEFAULT_PADDING_Y_UNIT,
        (float) ApexFormDefaults::rangeFor('form__padding_block')['max'],
      ),
    ];
  }

  /**
   * Sanitizes a stored dimension (value + unit) for inline CSS emission.
   *
   * Config can be imported or hand-edited outside the settings form, so the
   * raw value+unit is untrusted. Only px/rem units are allowed and the number
   * is clamped to [0, $max]; anything unparseable falls back to the default.
   *
   * @param string $name
   *   The base setting name (e.g. 'form__border_width').
   * @param string $themeName
   *   The theme machine name.
   * @param int $defaultValue
   *   The default numeric value used in the fallback.
   * @param string $defaultUnit
   *   The default unit used in the fallback.
   * @param float $max
   *   The maximum numeric value permitted before clamping.
   *
   * @return string
   *   A canonical, allowlisted, clamped CSS length.
   */
  private function sanitizeDimension(
    string $name,
    string $themeName,
    int $defaultValue,
    string $defaultUnit,
    float $max,
  ): string {
    $value = $this->getFloatSetting($name . '_value', $themeName)
      ?? (float) $defaultValue;
    $unit = $this->getStringSetting($name . '_unit', $themeName)
      ?? $defaultUnit;

    // Clamp against the bound for the stored unit: $max is px, so a rem value
    // is measured against the limit converted to rem.
    $range = DimensionFieldRange::fromPx(0, $max);
    $unitMax = $range->maxFor($unit);

    return $this->cssDimensionSanitizer->sanitizeLength(
      $value . $unit,
      ['px', 'rem'],
      0.0,
      $unitMax,
      $defaultValue . $defaultUnit,
    );
  }

  /**
   * Resolves the border-style keyword, allowlisted to the known set.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return string
   *   A CSS border-style keyword; the default when the stored value is
   *   unknown or unset.
   */
  private function sanitizeBorderStyle(string $themeName): string {
    return $this->cssKeywordSanitizer->sanitize(
      $this->getStringSetting('form__border_style', $themeName),
      self::BORDER_STYLES,
      self::DEFAULT_BORDER_STYLE,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function isFloatLabelOn(string $themeName): bool {
    $value = $this->themeSettingsProvider
      ->getSetting('form__float_label_on', $themeName);

    // NULL means "never saved" and reads as the default.
    if ($value === NULL) {
      return ApexFormDefaults::FLOAT_LABEL_ON;
    }

    return $value === TRUE || $value === 1 || $value === '1';
  }

  /**
   * {@inheritdoc}
   */
  public function isAutoOn(string $themeName): bool {
    $value = $this->themeSettingsProvider
      ->getSetting('form__elements_auto_on', $themeName);
    return $value === TRUE || $value === NULL || $value === 1 || $value === '1';
  }

  /**
   * Builds a dimension field (value + unit) with color-coded borders.
   *
   * @param string $name
   *   The base setting name (e.g., 'form__border_width').
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The field label.
   * @param string $themeName
   *   The theme machine name.
   * @param int $defaultValue
   *   Default numeric value.
   * @param string $defaultUnit
   *   Default unit ('px' or 'rem').
   * @param int $min
   *   Minimum allowed value.
   * @param int $max
   *   Maximum allowed value.
   * @param string|\Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   Field description text.
   *
   * @return array<string, mixed>
   *   Render array for the dimension field.
   */
  private function buildDimensionField(
    string $name,
    string|TranslatableMarkup $label,
    string $themeName,
    int $defaultValue,
    string $defaultUnit,
    int $min,
    int $max,
    string|TranslatableMarkup $description,
  ): array {
    // Read as float: rem values are fractional.
    $currentValue = $this->getFloatSetting($name . '_value', $themeName)
      ?? (float) $defaultValue;
    $currentUnit = $this->getStringSetting($name . '_unit', $themeName)
      ?? $defaultUnit;

    // Px bounds are owned here; the rem bounds are derived via fromPx() so
    // repeated unit flips do not lose value.
    $range = DimensionFieldRange::fromPx($min, $max);

    return $this->dimensionFieldBuilder->build(
      $name,
      $label,
      $description,
      $currentValue,
      $currentUnit,
      $range,
      [],
      ['data-apex-form-field' => $name],
    );
  }

  /**
   * Builds the border style select field.
   *
   * @param string $themeName
   *   The theme machine name.
   *
   * @return array<string, mixed>
   *   Render array for the border style field.
   */
  private function buildBorderStyleField(string $themeName): array {
    $currentStyle = $this->getStringSetting('form__border_style', $themeName) ?? self::DEFAULT_BORDER_STYLE;

    // Derived from the render allowlist const; labels stay t() literals for
    // POT extraction.
    $translatedOptions = [];
    foreach (self::BORDER_STYLES as $style) {
      $translatedOptions[$style] = match ($style) {
        'solid' => $this->t('Solid'),
        'dashed' => $this->t('Dashed'),
        'dotted' => $this->t('Dotted'),
        'double' => $this->t('Double'),
        'groove' => $this->t('Groove'),
        'ridge' => $this->t('Ridge'),
        'inset' => $this->t('Inset'),
        'outset' => $this->t('Outset'),
        default => $this->t('None'),
      };
    }

    return [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-dim', 'apex-admin-dim--unit-gray'],
      ],
      '#after_build' => [[DimensionFieldBuilder::class, 'linkLabel']],
      'label' => [
        '#type' => 'label',
        '#title' => $this->t('Border Style'),
        '#attributes' => ['class' => ['apex-admin-dim__label']],
      ],
      'inputs' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['apex-admin-dim__inputs']],
        'form__border_style' => [
          '#type' => 'select',
          '#title' => $this->t('Border Style'),
          '#title_display' => 'invisible',
          '#options' => $translatedOptions,
          '#default_value' => $currentStyle,
          '#attributes' => ['class' => ['apex-admin-dim__style-select']],
        ],
      ],
      'description' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['apex-admin-dim__description']],
        'text' => ['#markup' => '<small>' . $this->t('Style of the border around form elements.') . '</small>'],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildMessageColorsFieldset(string $themeName): array {
    $defaults = [
      MessageColorAnalyzerInterface::TYPE_ERROR => MessageColorAnalyzerInterface::DEFAULT_ERROR,
      MessageColorAnalyzerInterface::TYPE_WARNING => MessageColorAnalyzerInterface::DEFAULT_WARNING,
      MessageColorAnalyzerInterface::TYPE_STATUS => MessageColorAnalyzerInterface::DEFAULT_STATUS,
      MessageColorAnalyzerInterface::TYPE_INFO => MessageColorAnalyzerInterface::DEFAULT_INFO,
    ];

    $fieldset = [
      '#type' => 'fieldset',
      '#title' => Markup::create("<strong>Message Colors</strong>"),
      '#description' => $this->t('Pick one base color per message type. Text, background, border, and shadow colors are all derived automatically. These four colors also style toast notifications, which reuse the message styling — so changing a color here changes it in both places.'),
      '#attributes' => [
        'class' => ['apex-admin-fieldset'],
      ],
    ];

    // 4-column responsive grid container.
    $fieldset['colors_grid'] = [
      '#type' => 'container',
      '#attributes' => [
        'class' => ['apex-admin-color-grid'],
      ],
    ];

    foreach ($defaults as $type => $defaultColor) {
      $settingKey = 'form__msg_' . $type;
      $currentValue = $this->getStringSetting($settingKey, $themeName) ?? $defaultColor;

      $title = match ($type) {
        MessageColorAnalyzerInterface::TYPE_ERROR => $this->t('Error'),
        MessageColorAnalyzerInterface::TYPE_WARNING => $this->t('Warning'),
        MessageColorAnalyzerInterface::TYPE_STATUS => $this->t('Status (success)'),
        // @phpstan-ignore match.alwaysTrue
        MessageColorAnalyzerInterface::TYPE_INFO => $this->t('Info'),
        default => $this->t('Message'),
      };

      // The shared builder owns the textfield, `pattern`, picker classes and
      // the `#element_validate` hex check; a theme-settings save never runs
      // schema constraints, so that check is the guard. `#maxlength` derives
      // from the schema's `Length: max: 7` so form and schema cannot disagree.
      // The key is hoisted out of the call for
      // Apex.Arrays.RecursiveDomainGuard: $defaults is a local literal keyed by
      // four string constants.
      $variantClass = 'apex-color-field__wrapper--msg-' . $type;

      $fieldset['colors_grid'][$settingKey] = $this->colorFieldBuilder->build(
        $title,
        $currentValue,
        'apex_apex_form.theme_settings',
        $settingKey,
        ['#parents' => [$settingKey]],
        [],
        ['class' => [$variantClass]],
      );
    }

    return $fieldset;
  }

}
