<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Field\FieldFormatter;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Service\DateStatus\DateStatusCalculatorInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Field\Attribute\FieldFormatter;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FormatterBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItem;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Shows where now stands against a date: "Opens in 23 days", "Ended".
 *
 * WIDGET-CATALOGUE.md W02. On a single date the date is a deadline
 * ("Closes in 4 days", "Closing soon", "Ended"); on a date range it opens
 * and closes ("Opens in 23 days", "Open", "Closing soon", "Ended").
 *
 * The wording is computed on the server and is TIME-DEPENDENT, so each
 * render carries a max-age that expires at the next change (see
 * DateStatusCalculator). A date-only value is a whole day in the viewer's
 * timezone, so that render also varies by the `timezone` cache context.
 *
 * Reuse check (rule 30): core's datetime formatters print the date or a
 * time difference ("3 days ago") with no open/closing/ended wording; the
 * events countdown SDC has no data source (catalog W02).
 *
 * @extends \Drupal\Core\Field\FormatterBase<\Drupal\Core\Field\FieldItemListInterface<\Drupal\Core\Field\FieldItemInterface>>
 *
 * @package Drupal\apex_widgets\Plugin\Field\FieldFormatter
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FieldFormatter(
  id: 'wg_date_status',
  label: new TranslatableMarkup('Date status'),
  field_types: ['datetime', 'daterange'],
)]
final class ApexDateStatusFormatter extends FormatterBase implements ContainerFactoryPluginInterface {

  /**
   * Answers whether the active theme is an APEX theme.
   *
   * Plugin service properties are protected and writable
   * (DependencySerializationTrait, docs/requirements/php.md).
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Decides the state and its max-age.
   */
  protected DateStatusCalculatorInterface $calculator;

  /**
   * The request time.
   */
  protected TimeInterface $time;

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
    $instance->calculator = $container->get(DateStatusCalculatorInterface::class);
    $instance->time = $container->get('datetime.time');
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array{soon_days: int}
   *   The defaults, owned by ApexWidgetsDefaults.
   */
  public static function defaultSettings(): array {
    return ['soon_days' => ApexWidgetsDefaults::DATE_STATUS_SOON_DAYS]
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
      'soon_days' => [
        '#type' => 'number',
        '#title' => $this->t('Say "Closing soon" this many days before the end'),
        '#min' => ApexWidgetsDefaults::DATE_STATUS_SOON_MIN,
        '#max' => ApexWidgetsDefaults::DATE_STATUS_SOON_MAX,
        '#default_value' => $this->soonDays(),
        '#required' => TRUE,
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
    return [
      $this->formatPlural($this->soonDays(), '"Closing soon" from 1 day before the end', '"Closing soon" from @count days before the end'),
    ];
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
   *   One component element per item that has a date.
   */
  public function viewElements(FieldItemListInterface $items, $langcode): array {
    $dateOnly = $this->getFieldSetting('datetime_type') === DateTimeItem::DATETIME_TYPE_DATE;
    $now = $this->time->getCurrentTime();
    $styled = $this->themeDetection->isApexTheme();
    $maxAge = Cache::PERMANENT;

    $elements = [];
    foreach ($items as $delta => $item) {
      $moments = $this->moments($item, $dateOnly);
      if ($moments === NULL) {
        continue;
      }
      [$start, $end] = $moments;
      $status = $this->calculator->status($start, $end, $now, $this->soonDays());
      $maxAge = Cache::mergeMaxAges($maxAge, $status['max_age']);
      $towards = $status['state'] === 'upcoming' ? (int) $start : $end;
      $elements[$delta] = [
        '#type' => 'component',
        '#component' => 'apex_widgets:date-status',
        '#props' => [
          'state' => $status['state'],
          'label' => (string) $this->label($status['state'], $status['days']),
          'datetime' => gmdate('Y-m-d\TH:i:s\Z', $towards),
          'styled' => $styled,
        ],
      ];
    }

    $elements['#cache'] = [
      'contexts' => $dateOnly ? ['theme', 'timezone'] : ['theme'],
      'max-age' => $maxAge,
    ];
    return $elements;
  }

  /**
   * The opening and closing moments of one item.
   *
   * @param \Drupal\Core\Field\FieldItemInterface $item
   *   A datetime or daterange item.
   * @param bool $dateOnly
   *   Whether the field stores dates without a time.
   *
   * @return array{int|null, int}|null
   *   [start or NULL for a plain deadline, end], or NULL when unreadable.
   *   A date-only end closes at the END of that day in the viewer's
   *   timezone; a date-only start opens at its beginning.
   */
  private function moments(FieldItemInterface $item, bool $dateOnly): ?array {
    $values = $item->getValue();
    $first = $this->timestamp((string) ($values['value'] ?? ''), $dateOnly);
    if ($first === NULL) {
      return NULL;
    }
    if (!array_key_exists('end_value', $values)) {
      return [NULL, $dateOnly ? $first + 86400 : $first];
    }
    $last = $this->timestamp((string) ($values['end_value'] ?? ''), $dateOnly);
    if ($last === NULL) {
      return NULL;
    }
    return [$first, $dateOnly ? $last + 86400 : $last];
  }

  /**
   * A stored value as a timestamp.
   *
   * @param string $value
   *   The stored value.
   * @param bool $dateOnly
   *   TRUE: midnight at the start of that day in the viewer's timezone.
   *   FALSE: the stored UTC moment.
   *
   * @return int|null
   *   The timestamp, or NULL when the value does not parse exactly.
   */
  private function timestamp(string $value, bool $dateOnly): ?int {
    $format = $dateOnly
      ? '!' . DateTimeItemInterface::DATE_STORAGE_FORMAT
      : '!' . DateTimeItemInterface::DATETIME_STORAGE_FORMAT;
    $zone = new \DateTimeZone($dateOnly ? date_default_timezone_get() : DateTimeItemInterface::STORAGE_TIMEZONE);
    $parsed = \DateTimeImmutable::createFromFormat($format, $value, $zone);
    return $parsed !== FALSE && $parsed->format(substr($format, 1)) === $value
      ? $parsed->getTimestamp()
      : NULL;
  }

  /**
   * The visible wording of a state.
   *
   * @param string $state
   *   The state from DateStatusCalculator.
   * @param int $days
   *   The day count for counting states.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   One translatable sentence; plurals through formatPlural().
   */
  private function label(string $state, int $days): TranslatableMarkup {
    return match ($state) {
      'upcoming' => $this->formatPlural($days, 'Opens in 1 day', 'Opens in @count days'),
      'due' => $this->formatPlural($days, 'Closes in 1 day', 'Closes in @count days'),
      'open' => $this->t('Open'),
      'closing' => $this->t('Closing soon'),
      default => $this->t('Ended'),
    };
  }

  /**
   * The configured window, clamped to its bounds.
   *
   * @return int
   *   Days.
   */
  private function soonDays(): int {
    return max(
      ApexWidgetsDefaults::DATE_STATUS_SOON_MIN,
      min(ApexWidgetsDefaults::DATE_STATUS_SOON_MAX, (int) $this->getSetting('soon_days')),
    );
  }

}
