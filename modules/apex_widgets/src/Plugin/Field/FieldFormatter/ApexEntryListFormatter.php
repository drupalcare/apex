<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldFormatter;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Plugin\Field\FieldType\ApexEntryItem;
use Drupal\apex_widgets\Service\Entry\EntryPropsBuilderInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders all wg_entry items as ONE `apex_widgets:links` list.
 *
 * One list for the whole field, as ApexDefinitionListFormatter does for a
 * definition list. Rule 12b: markup under every theme, CSS only under an
 * APEX theme, `theme` cache context. The layout is a formatter setting.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexEntryItem>>
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldFormatter
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldFormatter(
  id: 'wg_entry_list',
  label: new TranslatableMarkup('Link list'),
  field_types: ['wg_entry'],
)]
final class ApexEntryListFormatter extends FormatterBase implements ContainerFactoryPluginInterface {

  /**
   * Answers whether the active theme is an APEX theme.
   *
   * Protected and writable: formatters are serialized with the form state
   * (DependencySerializationTrait), docs/requirements/php.md.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Shapes each stored entry into render-safe props.
   *
   * Protected and writable, for the same reason as $themeDetection.
   */
  protected EntryPropsBuilderInterface $entryProps;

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
    $instance->entryProps = $container->get(EntryPropsBuilderInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The default settings.
   */
  public static function defaultSettings(): array {
    return ['layout' => ApexWidgetsDefaults::LINKS_LAYOUT] + parent::defaultSettings();
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The settings form.
   */
  public function settingsForm(array $form, FormStateInterface $form_state): array {
    $element = parent::settingsForm($form, $form_state);
    $element['layout'] = [
      '#type' => 'select',
      '#title' => $this->t('Layout'),
      '#options' => $this->layoutOptions(),
      '#default_value' => $this->getSetting('layout'),
    ];
    return $element;
  }

  /**
   * {@inheritdoc}
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The summary lines.
   */
  public function settingsSummary(): array {
    return [$this->t('Layout: @layout', ['@layout' => $this->layoutOptions()[$this->getSetting('layout')] ?? $this->getSetting('layout')])];
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexEntryItem> $items
   *   The field values.
   * @param string $langcode
   *   The language code.
   *
   * @return array<int|string, mixed>
   *   One component element at delta 0, or none when there are no entries.
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $cacheMetadata = (new CacheableMetadata())->addCacheContexts(['theme']);
    $entries = [];
    foreach ($items as $item) {
      if ($item instanceof ApexEntryItem && !$item->isEmpty()) {
        $props = $this->entryProps->props($item, $cacheMetadata);
        if ($props['label'] !== '') {
          $entries[] = $props;
        }
      }
    }

    $elements = [];
    if ($entries !== []) {
      $layout = (string) $this->getSetting('layout');
      if (!in_array($layout, ApexWidgetsDefaults::LINKS_LAYOUTS, TRUE)) {
        $layout = ApexWidgetsDefaults::LINKS_LAYOUT;
      }
      $props = [
        'layout' => $layout,
        'entries' => $entries,
        'letters' => [],
        'groups' => [],
        'styled' => $this->themeDetection->isApexTheme(),
      ];
      if ($layout === 'az') {
        $entity = $items->getEntity();
        $prefix = 'apex-wg-links-' . $entity->uuid() . '-' . $items->getName();
        $index = $this->entryProps->groups($entries, (string) $langcode, $prefix);
        $props['letters'] = $index['letters'];
        $props['groups'] = $index['groups'];
      }
      $elements[0] = [
        '#type' => 'component',
        '#component' => 'apex_widgets:links',
        '#props' => $props,
      ];
    }
    $cacheMetadata->applyTo($elements);
    return $elements;
  }

  /**
   * The layout choices, by machine name.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The labels.
   */
  private function layoutOptions(): array {
    return [
      'rows' => $this->t('Rows'),
      'chips' => $this->t('Chips'),
      'inline' => $this->t('Inline'),
      'legend' => $this->t('Legend'),
      'az' => $this->t('A to Z index'),
    ];
  }

}
