<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldFormatter;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Service\Figure\FigurePropsBuilderInterface;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders each wg_figure item through the `apex_widgets:figure` component.
 *
 * Rule 12b: the markup renders under every theme (plan D5, content is never
 * hidden); only the component's CSS is gated, by the `styled` prop, which is
 * TRUE only when the active theme is apex_theme or descends from it. The
 * render varies by theme, so it carries the `theme` cache context.
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexFigureItem>>
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldFormatter
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldFormatter(
  id: 'wg_figure_default',
  label: new TranslatableMarkup('Figure'),
  field_types: ['wg_figure'],
)]
final class ApexFigureFormatter extends FormatterBase implements ContainerFactoryPluginInterface {

  /**
   * Answers whether the active theme is an APEX theme.
   *
   * Protected and writable: formatters are serialized with the form state
   * (DependencySerializationTrait), docs/requirements/php.md.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Shapes each stored figure into render-safe props (URL re-checked).
   */
  protected FigurePropsBuilderInterface $figureProps;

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
    $instance->figureProps = $container->get(FigurePropsBuilderInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array{arrangement: string}
   *   The defaults, owned by ApexWidgetsDefaults.
   */
  public static function defaultSettings(): array {
    return ['arrangement' => ApexWidgetsDefaults::FIGURE_ARRANGEMENT]
      + parent::defaultSettings();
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
    return [
      'arrangement' => [
        '#type' => 'select',
        '#title' => $this->t('Arrangement'),
        '#options' => $this->arrangementOptions(),
        '#default_value' => $this->getSetting('arrangement'),
      ],
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   The summary lines.
   */
  public function settingsSummary(): array {
    $options = $this->arrangementOptions();
    $current = (string) $this->getSetting('arrangement');
    return [
      $this->t('Arrangement: @arrangement', [
        '@arrangement' => $options[$current] ?? $current,
      ]),
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Field\FieldItemListInterface<\Drupal\apex_widgets\Plugin\Field\FieldType\ApexFigureItem> $items
   *   The field values.
   * @param string $langcode
   *   The language code.
   *
   * @return array<int|string, mixed>
   *   One component render element per item.
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $arrangement = (string) $this->getSetting('arrangement');
    if (!in_array($arrangement, ApexWidgetsDefaults::FIGURE_ARRANGEMENTS, TRUE)) {
      $arrangement = ApexWidgetsDefaults::FIGURE_ARRANGEMENT;
    }
    $styled = $this->themeDetection->isApexTheme();

    $elements = [];
    foreach ($items as $delta => $item) {
      $elements[$delta] = [
        '#type' => 'component',
        '#component' => 'apex_widgets:figure',
        '#props' => $this->figureProps->props($item) + [
          'arrangement' => $arrangement,
          'styled' => $styled,
        ],
      ];
    }
    $elements['#cache']['contexts'][] = 'theme';
    return $elements;
  }

  /**
   * The arrangement choices, keyed by ApexWidgetsDefaults::FIGURE_ARRANGEMENTS.
   *
   * @return array<string, \Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Labels keyed by arrangement.
   */
  private function arrangementOptions(): array {
    $labels = [
      'stacked' => $this->t('Value above the label'),
      'inline' => $this->t('Value beside the label'),
    ];
    return array_intersect_key(
      $labels,
      array_flip(ApexWidgetsDefaults::FIGURE_ARRANGEMENTS),
    );
  }

}
