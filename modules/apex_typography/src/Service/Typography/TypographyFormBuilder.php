<?php

declare(strict_types=1);

namespace Drupal\apex_typography\Service\Typography;

use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface;
use Drupal\apex\Service\Form\Dimension\DimensionValueValidator;
use Drupal\apex\Service\Security\CssDimensionSanitizerInterface;
use Drupal\apex_typography\ApexTypographyDefaults;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Render\Element\Number;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Provides typography form builder service.
 *
 * Builds the typography settings fields. The px/rem font-size fields are
 * rendered by the shared apex.form.dimension_field_builder, so the markup and
 * the unit-toggle behavior have one owner across every APEX module; this
 * service supplies only what is typography's own: the resolved current values
 * and the bounds from ApexTypographyDefaults.
 *
 * Site name and page title each store one unit for two screen sizes, so they
 * are built as a value group that converts and clamps together.
 *
 * The caller passes the edited theme's stored values; a NULL falls back to
 * the ApexTypographyDefaults constant. It used to fall back to
 * TypographyConfig, which then read the site's default theme, so editing any
 * other theme showed the default theme's values for its unset keys.
 *
 * Validation is the parent's, both callbacks: declaring '#element_validate'
 * replaces core's element default (merged with "+=", FormBuilder::
 * doBuildForm()), so Number::validateNumber would otherwise be lost and
 * '#min'/'#max' unenforced server-side. Zero is not exempt: a 0px font size is
 * below the floor.
 *
 * @package Drupal\apex_typography\Service\Typography
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class TypographyFormBuilder implements TypographyFormBuilderInterface {

  use StringTranslationTrait;

  /**
   * The '#element_validate' stack every px/rem font-size field carries.
   *
   * A field carrying only half of it would lose bounds or decimals silently.
   *
   * @var list<array{string, string}>
   */
  private const DIMENSION_VALIDATE = [
    [DimensionValueValidator::class, 'validateDimensionValue'],
    [DimensionValueValidator::class, 'preserveFloatValue'],
  ];

  /**
   * Constructs a TypographyFormBuilder service.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter service.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\apex\Service\Form\Dimension\DimensionFieldBuilderInterface $dimensionFieldBuilder
   *   The shared px/rem dimension field builder.
   * @param \Drupal\apex\Service\Security\CssDimensionSanitizerInterface $cssDimensionSanitizer
   *   The CSS dimension sanitizer, used to clamp the unitless line height (the
   *   dimension fields are clamped by the shared builder).
   */
  public function __construct(
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
    private readonly DimensionFieldBuilderInterface $dimensionFieldBuilder,
    private readonly CssDimensionSanitizerInterface $cssDimensionSanitizer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function buildBaseFontSizeField(float|int|null $defaultValue = NULL, ?string $defaultUnit = NULL): array {
    $defaultValue = $defaultValue ?? ApexTypographyDefaults::GLOBAL_FONT_SIZE;
    $defaultUnit = $defaultUnit ?? ApexTypographyDefaults::SIZE_UNIT;

    return $this->dimensionFieldBuilder->build(
      'typography__base_size',
      $this->t('Base Font Size'),
      $this->t('Base font size for body text; every other size derives from it. Default: @default@unit.', [
        '@default' => ApexTypographyDefaults::GLOBAL_FONT_SIZE,
        '@unit' => ApexTypographyDefaults::SIZE_UNIT,
      ]),
      $defaultValue,
      $defaultUnit,
      ApexTypographyDefaults::dimensionRange('typography__base_size'),
      ['#element_validate' => self::DIMENSION_VALIDATE],
      ['data-apex-typography-field' => 'typography__base_size'],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildLineHeightField(?float $defaultValue = NULL): array {
    // A unitless multiplier, so not part of the px/rem font size field. It
    // gets no clamp from the shared builder, so clamp here: an out-of-range
    // stored value makes the element invalid, which blocks the whole form
    // (and #states hides the field, so the browser cannot focus it).
    $lineHeight = $this->cssDimensionSanitizer->sanitizeNumber(
      $defaultValue ?? ApexTypographyDefaults::LINE_HEIGHT,
      ApexTypographyDefaults::LINE_HEIGHT_MIN,
      ApexTypographyDefaults::LINE_HEIGHT_MAX,
      ApexTypographyDefaults::LINE_HEIGHT,
    );

    return [
      '#type' => 'number',
      '#title' => $this->t('Line Height'),
      '#description' => $this->t('Unitless multiplier for body text. Default: @default.', [
        '@default' => ApexTypographyDefaults::LINE_HEIGHT,
      ]),
      '#min' => ApexTypographyDefaults::LINE_HEIGHT_MIN,
      '#max' => ApexTypographyDefaults::LINE_HEIGHT_MAX,
      // "any", like every APEX dimension field: a 0.1 grid refuses an ordinary
      // 1.75 and an invalid number blocks the whole form (see
      // DimensionFieldBuilder and the STEP CONTRACT in
      // apex-admin-dimension.js). Arrow keys therefore step by 1;
      // LINE_HEIGHT_STEP keeps 0.1 but has no consumer until the shared JS
      // gains a unitless mode.
      '#step' => 'any',
      '#default_value' => $lineHeight,
      // No DimensionFieldRange here, so the parent's validateDimensionValue
      // finds no bounds; core's validateNumber supplies the server-side
      // is_numeric + '#min' + '#max' check (browser validation can be
      // disabled, FormPreprocess.php:37). With step 'any' it skips the step
      // branch.
      '#element_validate' => [
        [DimensionValueValidator::class, 'preserveFloatValue'],
        [Number::class, 'validateNumber'],
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildSiteNameFontSizeField(float|int|null $defaultSm = NULL, float|int|null $defaultLg = NULL, ?string $defaultUnit = NULL): array {
    return $this->buildScreenSizeGroup(
      'typography__site_name',
      $this->t('Site Name Font Size'),
      $this->t('Font size for the site name on small and large screens, switching at the responsive breakpoints defined in Layout settings. Default: @sm@unit / @lg@unit.', [
        '@sm' => ApexTypographyDefaults::SITE_NAME_SM,
        '@lg' => ApexTypographyDefaults::SITE_NAME_LG,
        '@unit' => ApexTypographyDefaults::SIZE_UNIT,
      ]),
      'typography__site_name_font_size_sm',
      $defaultSm ?? ApexTypographyDefaults::SITE_NAME_SM,
      'typography__site_name_font_size_lg',
      $defaultLg ?? ApexTypographyDefaults::SITE_NAME_LG,
      $defaultUnit ?? ApexTypographyDefaults::SIZE_UNIT,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildPageTitleFontSizeField(float|int|null $defaultSm = NULL, float|int|null $defaultLg = NULL, ?string $defaultUnit = NULL): array {
    return $this->buildScreenSizeGroup(
      'typography__title',
      $this->t('Title Font Size'),
      $this->t('Font size for page titles on small and large screens, switching at the responsive breakpoints defined in Layout settings. Default: @sm@unit / @lg@unit.', [
        '@sm' => ApexTypographyDefaults::TITLE_SM,
        '@lg' => ApexTypographyDefaults::TITLE_LG,
        '@unit' => ApexTypographyDefaults::SIZE_UNIT,
      ]),
      'typography__title_font_size_sm',
      $defaultSm ?? ApexTypographyDefaults::TITLE_SM,
      'typography__title_font_size_lg',
      $defaultLg ?? ApexTypographyDefaults::TITLE_LG,
      $defaultUnit ?? ApexTypographyDefaults::SIZE_UNIT,
    );
  }

  /**
   * Builds a small-screen / large-screen font size pair sharing one unit.
   *
   * @param string $name
   *   The setting base name, used for the bounds category, the shared unit key
   *   and the module field hook.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $label
   *   The field label.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $description
   *   The field description.
   * @param string $smKey
   *   Form element key of the small-screen size.
   * @param float|int $smValue
   *   Resolved small-screen size.
   * @param string $lgKey
   *   Form element key of the large-screen size.
   * @param float|int $lgValue
   *   Resolved large-screen size.
   * @param string $unit
   *   The resolved unit shared by both sizes.
   *
   * @return array<string, mixed>
   *   The dimension field group render array.
   */
  private function buildScreenSizeGroup(
    string $name,
    TranslatableMarkup $label,
    TranslatableMarkup $description,
    string $smKey,
    float|int $smValue,
    string $lgKey,
    float|int $lgValue,
    string $unit,
  ): array {
    $validate = ['#element_validate' => self::DIMENSION_VALIDATE];

    return $this->dimensionFieldBuilder->buildGroup(
      $label,
      $description,
      [
        $smKey => [
          'label' => $this->t('Small'),
          'value' => $smValue,
          'properties' => $validate,
        ],
        $lgKey => [
          'label' => $this->t('Large'),
          'value' => $lgValue,
          'properties' => $validate,
        ],
      ],
      $name . '_unit',
      $unit,
      ApexTypographyDefaults::dimensionRange($name . '_font_size'),
      ['data-apex-typography-field' => $name],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function buildDateFormatSelect(?string $defaultValue = NULL): array {
    $default = $defaultValue ?? ApexTypographyDefaults::DATE_FORMAT;

    // Get example dates for the format options.
    $time = $this->time->getRequestTime();

    return [
      '#type' => 'select',
      '#title' => $this->t('Node Date Format'),
      '#description' => $this->t("Select the date format for content creation dates. Choose 'None' to use the site's default format."),
      '#options' => $this->getDateFormatOptions($time),
      '#default_value' => $default,
    ];
  }

  /**
   * Gets date format options with example dates.
   *
   * @param int $timestamp
   *   The timestamp to use for examples.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Date format options keyed by format ID.
   */
  private function getDateFormatOptions(int $timestamp): array {
    $short = $this->dateFormatter->format($timestamp, 'apex_date_s');
    $medium = $this->dateFormatter->format($timestamp, 'apex_date_m');
    $long = $this->dateFormatter->format($timestamp, 'apex_date_l');

    return [
      'none' => $this->t('- None (use site default) -'),
      'apex_date_s' => $this->t('Short: @date', ['@date' => $short]),
      'apex_date_m' => $this->t('Medium: @date', ['@date' => $medium]),
      'apex_date_l' => $this->t('Long: @date', ['@date' => $long]),
    ];
  }

}
