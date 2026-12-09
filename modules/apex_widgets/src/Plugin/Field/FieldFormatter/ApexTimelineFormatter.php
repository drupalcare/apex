<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldFormatter;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\MilestoneStates;
use Drupal\apex_widgets\Service\Date\WidgetDateInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders all wg_milestone items as ONE `apex_widgets:timeline` list.
 *
 * Milestones keep the editor's order. Each date is re-checked at render
 * (a value stored without validation that is not a real day prints no
 * `<time>`), and a state outside the allowed set prints no state. Rule 12b
 * as in ApexFigureFormatter: markup under every theme, CSS only under an
 * APEX theme, `theme` cache context.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexMilestoneItem>>
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldFormatter
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldFormatter(
  id: 'wg_timeline',
  label: new TranslatableMarkup('Timeline'),
  field_types: ['wg_milestone'],
)]
final class ApexTimelineFormatter extends FormatterBase implements ContainerFactoryPluginInterface {

  /**
   * Answers whether the active theme is an APEX theme.
   *
   * Protected and writable: formatters are serialized with the form state
   * (DependencySerializationTrait), docs/requirements/php.md.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Checks and formats the milestone dates.
   */
  protected WidgetDateInterface $widgetDate;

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
    $instance->widgetDate = $container->get(WidgetDateInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexMilestoneItem> $items
   *   The field values.
   * @param string $langcode
   *   The language code.
   *
   * @return array<int|string, mixed>
   *   One component element at delta 0, or none when there are no entries.
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $labels = MilestoneStates::options();
    $entries = [];
    foreach ($items as $item) {
      $values = $item->toValues();
      if ($values['text'] === '') {
        continue;
      }
      $dateLabel = $this->widgetDate->label($values['date']);
      $state = isset($labels[$values['state']]) ? $values['state'] : '';
      $entries[] = [
        'date' => $dateLabel === '' ? '' : $values['date'],
        'date_label' => $dateLabel,
        'text' => $values['text'],
        'state' => $state,
        'state_label' => $state === '' ? '' : (string) $labels[$state],
      ];
    }

    $elements = ['#cache' => ['contexts' => ['theme']]];
    if ($entries !== []) {
      $elements[0] = [
        '#type' => 'component',
        '#component' => 'apex_widgets:timeline',
        '#props' => [
          'entries' => $entries,
          'styled' => $this->themeDetection->isApexTheme(),
        ],
      ];
    }
    return $elements;
  }

}
