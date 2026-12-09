<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldFormatter;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders all wg_definition items as ONE `apex_widgets:definition-list`.
 *
 * One `<dl>` for the whole field, not one per item: the rows are a single
 * list to assistive technology. Rule 12b as in ApexFigureFormatter: markup
 * under every theme, CSS only under an APEX theme, `theme` cache context.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexDefinitionItem>>
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldFormatter
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldFormatter(
  id: 'wg_definition_list',
  label: new TranslatableMarkup('Definition list'),
  field_types: ['wg_definition'],
)]
final class ApexDefinitionListFormatter extends FormatterBase implements ContainerFactoryPluginInterface {

  /**
   * Answers whether the active theme is an APEX theme.
   *
   * Protected and writable: formatters are serialized with the form state
   * (DependencySerializationTrait), docs/requirements/php.md.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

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
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexDefinitionItem> $items
   *   The field values.
   * @param string $langcode
   *   The language code.
   *
   * @return array<int|string, mixed>
   *   One component element at delta 0, or none when there are no rows.
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $rows = [];
    foreach ($items as $item) {
      $rows[] = $item->toProps();
    }

    $elements = ['#cache' => ['contexts' => ['theme']]];
    if ($rows !== []) {
      $elements[0] = [
        '#type' => 'component',
        '#component' => 'apex_widgets:definition-list',
        '#props' => [
          'items' => $rows,
          'styled' => $this->themeDetection->isApexTheme(),
        ],
      ];
    }
    return $elements;
  }

}
