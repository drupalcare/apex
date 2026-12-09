<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldFormatter;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\Service\DateTiles\DateTilesBuilderInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItem;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows a date or a date range as day tiles: a number and a weekday each.
 *
 * Usable on any date or date range field. Up to seven days show as one tile
 * each; a longer range shows its first and last day. The month and year
 * follow as a line. Each tile wraps a `<time datetime>`.
 *
 * Reuse check (rule 30): core's datetime formatters print one formatted
 * string; none splits a range into day tiles with machine-readable `<time>`
 * elements. The days are static, so the render has no max-age; a date-only
 * field is a calendar day and needs no timezone context, a date-and-time
 * field varies by `timezone`.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface>>
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldFormatter
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldFormatter(
  id: 'wg_date_tiles',
  label: new TranslatableMarkup('Date tiles'),
  field_types: ['datetime', 'daterange'],
)]
final class ApexDateTilesFormatter extends FormatterBase implements ContainerFactoryPluginInterface {

  /**
   * Answers whether the active theme is an APEX theme.
   *
   * Plugin service properties are protected and writable
   * (DependencySerializationTrait, docs/requirements/php.md).
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Builds the tiles and the month line.
   */
  protected DateTilesBuilderInterface $tiles;

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $definition = $configuration['field_definition'];
    assert($definition instanceof FieldDefinitionInterface);
    $instance = new static(
      $plugin_id,
      $plugin_definition,
      $definition,
      (array) $configuration['settings'],
      (string) $configuration['label'],
      (string) $configuration['view_mode'],
      (array) $configuration['third_party_settings'],
    );
    $instance->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    $instance->tiles = $container->get(DateTilesBuilderInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface> $items
   *   The field values.
   * @param string $langcode
   *   The language code.
   *
   * @return array<int|string, mixed>
   *   One component element per item that has a readable date.
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $dateOnly = $this->getFieldSetting('datetime_type') === DateTimeItem::DATETIME_TYPE_DATE;
    $styled = $this->themeDetection->isApexTheme();

    $elements = [];
    foreach ($items as $delta => $item) {
      $values = $item->getValue();
      $end = isset($values['end_value']) ? (string) $values['end_value'] : NULL;
      $built = $this->tiles->build((string) ($values['value'] ?? ''), $end, $dateOnly);
      if ($built === NULL) {
        continue;
      }
      $elements[$delta] = [
        '#type' => 'component',
        '#component' => 'apex_widgets:date-tiles',
        '#props' => [
          'tiles' => $built['tiles'],
          'month' => $built['month'],
          'place' => '',
          'styled' => $styled,
        ],
      ];
    }

    $elements['#cache'] = [
      'contexts' => $dateOnly
        ? ['theme', 'languages:language_interface']
        : ['theme', 'languages:language_interface', 'timezone'],
    ];
    return $elements;
  }

}
