<?php

declare(strict_types=1);

namespace Drupal\apex_layout_builder\Plugin\Layout;

use Drupal\Core\Form\FormStateInterface;

/**
 * APEX four-column layout with configurable column widths.
 *
 * Follows Drupal core's MultiWidthLayoutBase pattern: a single layout
 * plugin with a "Column widths" select dropdown. The chosen width is
 * converted to CSS Grid fr values and injected as an inline
 * --apex-layout-builder-columns custom property, matching the apex_layout
 * module's approach with --apex-grid-dynamic. A single CSS rule per
 * breakpoint reads this variable — no per-width CSS rules needed.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFourColumnLayout extends ApexLayoutBase {

  /**
   * Column width options (key => human-readable label).
   *
   * Keys use dash-separated ratio values matching the fr proportions.
   *
   * @var array<string, string>
   */
  private const WIDTH_OPTIONS = [
    '1-1-1-1' => '25% / 25% / 25% / 25%',
    '2-1-1-1' => '40% / 20% / 20% / 20%',
    '1-1-1-2' => '20% / 20% / 20% / 40%',
    '2-3-3-2' => '20% / 30% / 30% / 20%',
    '3-2-2-3' => '30% / 20% / 20% / 30%',
  ];

  /**
   * Default column-widths value when none is configured.
   */
  private const DEFAULT_WIDTH = '1-1-1-1';

  /**
   * {@inheritdoc}
   */
  public function defaultConfiguration(): array {
    return parent::defaultConfiguration() + [
      'column_widths' => self::DEFAULT_WIDTH,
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
   *   The plugin configuration form with the column-width control added.
   */
  public function buildConfigurationForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildConfigurationForm($form, $form_state);
    $configuration = $this->getConfiguration();

    $form['column_widths'] = [
      '#type' => 'select',
      '#title' => $this->t('Column widths'),
      '#description' => $this->t('Choose the column widths for this layout.'),
      '#default_value' => $configuration['column_widths']
        ?? self::DEFAULT_WIDTH,
      '#options' => self::WIDTH_OPTIONS,
      '#weight' => 5,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The plugin configuration form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitConfigurationForm(array &$form, FormStateInterface $form_state): void {
    parent::submitConfigurationForm($form, $form_state);

    $widths = (string) $form_state->getValue('column_widths');
    $this->configuration['column_widths'] = isset(self::WIDTH_OPTIONS[$widths])
      ? $widths
      : self::DEFAULT_WIDTH;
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

    $widths = $this->configuration['column_widths'] ?? self::DEFAULT_WIDTH;
    $gridColumns = self::widthToGridColumns($widths);

    // Append to existing inline style (parent may have set padding/gap).
    $existing = $build['#attributes']['style'] ?? '';
    $build['#attributes']['style'] = $existing
      ? $existing . ';--apex-layout-builder-columns:' . $gridColumns
      : '--apex-layout-builder-columns:' . $gridColumns;

    return $build;
  }

  /**
   * Converts a width key to CSS Grid column values.
   *
   * @param string $widths
   *   The width key (e.g., "2-1-1-1", "1-1-1-1").
   *
   * @return string
   *   CSS grid-template-columns value (e.g., "minmax(0,2fr) minmax(0,1fr)
   *   minmax(0,1fr) minmax(0,1fr)").
   */
  private static function widthToGridColumns(string $widths): string {
    return implode(' ', array_map(
      static fn(string $f): string => 'minmax(0,' . $f . 'fr)',
      explode('-', $widths),
    ));
  }

}
