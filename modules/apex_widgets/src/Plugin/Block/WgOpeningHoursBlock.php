<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Block;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\OpeningHours\WeeklySchedule;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\ImmutableConfig;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Datetime\DateHelper;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The site's opening hours: today's sentence, or the hours of the week.
 *
 * Both displays read the one config object apex_widgets.opening_hours, set
 * on the Opening hours settings form, so the sentence and the list cannot
 * disagree. Nothing renders until at least one day is open.
 *
 * "today": one sentence (open until, closing soon, closed now and when it
 * opens next) plus the notes and an optional button to a page on this
 * site. Its max-age is the seconds to the next change of state (opens,
 * closing soon starts, closes) or to the next midnight, whichever comes
 * first, because "today" and "tomorrow" in the sentence move at midnight.
 *
 * "week": the hours as a description list, days with the same hours next
 * to each other joined ("Tuesday to Thursday"), in the order of the site's
 * first day of the week. It does not depend on the time, so it is cached
 * until the hours change.
 *
 * The hours belong to the place, not the visitor: they are read in the
 * timezone set on the form, or the site timezone, never the visitor's, so
 * the block does not vary by the `timezone` context (unlike the date
 * strip, which follows the visitor's day). Cache tags: the hours config and
 * system.date (site timezone, first day of the week).
 *
 * Rule 12b: the markup renders under every theme; the CSS only under an
 * APEX theme, and the build varies by the `theme` cache context.
 *
 * @package Drupal\apex_widgets\Plugin\Block
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Block(
  id: 'wg_opening_hours',
  admin_label: new TranslatableMarkup('Opening hours'),
  category: new TranslatableMarkup('APEX'),
)]
final class WgOpeningHoursBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Gives the request time.
   *
   * Plugin service properties are protected and writable, never readonly
   * (DependencySerializationTrait, docs/requirements/php.md).
   */
  protected TimeInterface $time;

  /**
   * Reads the opening hours and the site's date settings.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * Formats times and weekday names in the interface language.
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * Decides which pages the button may link to.
   */
  protected UrlPolicyInterface $urlPolicy;

  /**
   * Answers whether the active theme is an APEX theme.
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
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->time = $container->get('datetime.time');
    $instance->configFactory = $container->get('config.factory');
    $instance->dateFormatter = $container->get('date.formatter');
    $instance->urlPolicy = $container->get(UrlPolicyInterface::class);
    $instance->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array{wg_hours_display: string, wg_hours_action_label: string, wg_hours_action_path: string}
   *   The defaults, owned by ApexWidgetsDefaults; keys and types are
   *   block.settings.wg_opening_hours in config/schema/apex_widgets.schema.yml.
   */
  public function defaultConfiguration(): array {
    return [
      'wg_hours_display' => ApexWidgetsDefaults::OPENING_HOURS_DISPLAY,
      'wg_hours_action_label' => '',
      'wg_hours_action_path' => '',
    ];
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
   *   The form.
   */
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['wg_hours_help'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('The hours themselves are set once for the site, on the Opening hours settings page.'),
    ];
    $form['wg_hours_display'] = [
      '#type' => 'radios',
      '#title' => $this->t('Display'),
      '#options' => [
        'today' => $this->t('Today: one sentence, for example "Open today until 6pm."'),
        'week' => $this->t('Week: the hours of every day as a list'),
      ],
      '#default_value' => $this->display(),
      '#required' => TRUE,
    ];
    $todayOnly = [
      'visible' => [':input[name="settings[wg_hours_display]"]' => ['value' => 'today']],
    ];
    $form['wg_hours_action_label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Button label'),
      '#description' => $this->t('Optional, for example Plan your visit. The button shows only when it has both a label and a link.'),
      '#default_value' => $this->configuration['wg_hours_action_label'],
      '#maxlength' => ApexWidgetsDefaults::OPENING_HOURS_ACTION_LABEL_MAX,
      '#states' => $todayOnly,
    ];
    $form['wg_hours_action_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Button link'),
      '#description' => $this->t('A path on this site starting with /, for example /visit.'),
      '#default_value' => $this->configuration['wg_hours_action_path'],
      '#maxlength' => 255,
      '#states' => $todayOnly,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $display = (string) $form_state->getValue('wg_hours_display');
    $label = trim((string) $form_state->getValue('wg_hours_action_label'));
    $path = trim((string) $form_state->getValue('wg_hours_action_path'));

    if (!in_array($display, ApexWidgetsDefaults::OPENING_HOURS_DISPLAYS, TRUE)) {
      $form_state->setErrorByName('wg_hours_display', $this->t('Choose a display.'));
    }
    if ($label !== '' && $path === '') {
      $form_state->setErrorByName('wg_hours_action_path', $this->t('Enter a link for the button, or clear its label.'));
    }
    if ($path !== '' && $label === '') {
      $form_state->setErrorByName('wg_hours_action_label', $this->t('Enter a label for the button, or clear its link.'));
    }
    if ($path !== '' && !$this->isSitePath($path)) {
      $form_state->setErrorByName('wg_hours_action_path', $this->t('Enter a path on this site starting with one /, with no web address.'));
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['wg_hours_display'] = (string) $form_state->getValue('wg_hours_display');
    $this->configuration['wg_hours_action_label'] = trim((string) $form_state->getValue('wg_hours_action_label'));
    $this->configuration['wg_hours_action_path'] = trim((string) $form_state->getValue('wg_hours_action_path'));
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The component element, or cache metadata only when no day is open.
   */
  public function build(): array {
    $hours = $this->hoursConfig();
    $cacheMetadata = $this->cacheMetadata();
    $schedule = new WeeklySchedule((array) ($hours->get('days') ?? []));
    $build = [];

    if (!$schedule->isEmpty()) {
      $props = [
        'display' => $this->display(),
        'notes' => trim((string) ($hours->get('notes') ?? '')),
        'styled' => $this->themeDetection->isApexTheme(),
      ];
      if ($props['display'] === 'week') {
        $props['rows'] = $this->weekRows($schedule);
      }
      else {
        $today = $this->today($schedule, $hours);
        if ($today !== NULL) {
          $props['status'] = $today['status'];
          $props['sentence'] = $today['sentence'];
          $props += $this->action($cacheMetadata);
        }
      }

      if (!empty($props['rows']) || !empty($props['sentence'])) {
        $build = [
          '#type' => 'component',
          '#component' => 'apex_widgets:opening-hours',
          '#props' => $props,
        ];
      }
    }

    $cacheMetadata->applyTo($build);
    return $build;
  }

  /**
   * {@inheritdoc}
   *
   * @return int
   *   Seconds to the next change of the sentence, or permanent for the week.
   */
  public function getCacheMaxAge(): int {
    return $this->cacheMetadata()->getCacheMaxAge();
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   The contexts the block varies by.
   */
  public function getCacheContexts(): array {
    return Cache::mergeContexts(parent::getCacheContexts(), $this->cacheMetadata()->getCacheContexts());
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   The hours config and system.date tags.
   */
  public function getCacheTags(): array {
    return Cache::mergeTags(parent::getCacheTags(), $this->cacheMetadata()->getCacheTags());
  }

  /**
   * The cache metadata every render of this block carries.
   *
   * Tags: the hours config and system.date. Contexts: theme (rule 12b) and
   * the interface language (translated sentence, day names, notes through
   * config translation). Max-age: for "today", the seconds to the next
   * change of state or the next midnight, whichever is first (at least 1);
   * for "week", permanent.
   *
   * @return \Drupal\Core\Cache\CacheableMetadata
   *   The metadata.
   */
  private function cacheMetadata(): CacheableMetadata {
    $hours = $this->hoursConfig();
    $metadata = (new CacheableMetadata())
      ->addCacheableDependency($hours)
      ->addCacheableDependency($this->configFactory->get('system.date'))
      ->addCacheContexts(['theme', 'languages:language_interface']);

    if ($this->display() === 'today') {
      $now = $this->now($hours);
      $schedule = new WeeklySchedule((array) ($hours->get('days') ?? []));
      $state = $schedule->stateAt($now, $this->closesSoon($hours));
      $next = $now->setTime(0, 0)->modify('+1 day');
      if ($state !== NULL && $state['change'] < $next) {
        $next = $state['change'];
      }
      $metadata->setCacheMaxAge(max(1, $next->getTimestamp() - $now->getTimestamp()));
    }
    return $metadata;
  }

  /**
   * Today's state as a sentence and a status word for the CSS.
   *
   * @param \Drupal\apex_widgets\OpeningHours\WeeklySchedule $schedule
   *   The schedule.
   * @param \Drupal\Core\Config\ImmutableConfig $hours
   *   The hours config.
   *
   * @return array{status: string, sentence: string}|null
   *   `status` is open, closing or closed. NULL when no day is open.
   */
  private function today(WeeklySchedule $schedule, ImmutableConfig $hours): ?array {
    $now = $this->now($hours);
    $state = $schedule->stateAt($now, $this->closesSoon($hours));
    if ($state === NULL) {
      return NULL;
    }
    $minutes = (int) $state['at']->format('G') * 60 + (int) $state['at']->format('i');
    $args = ['@time' => $this->formatMinutes($minutes)];
    $ahead = $state['days_ahead'];
    if ($ahead > 1) {
      $args['@day'] = DateHelper::weekDays(TRUE)[(int) $state['at']->format('w')];
    }

    $sentence = match ($state['state']) {
      WeeklySchedule::STATE_OPEN => $this->t('Open today until @time.', $args),
      WeeklySchedule::STATE_CLOSING => $this->t('Open today until @time. Closing soon.', $args),
      WeeklySchedule::STATE_BEFORE => $this->t('Closed now. Opens today at @time.', $args),
      WeeklySchedule::STATE_AFTER => $ahead === 1
        ? $this->t('Closed now. Opens tomorrow at @time.', $args)
        : $this->t('Closed now. Opens @day at @time.', $args),
      default => $ahead === 1
        ? $this->t('Closed today. Opens tomorrow at @time.', $args)
        : $this->t('Closed today. Opens @day at @time.', $args),
    };
    $status = match ($state['state']) {
      WeeklySchedule::STATE_OPEN => 'open',
      WeeklySchedule::STATE_CLOSING => 'closing',
      default => 'closed',
    };
    return ['status' => $status, 'sentence' => (string) $sentence];
  }

  /**
   * The week as rows of days and hours, equal neighbouring days joined.
   *
   * @param \Drupal\apex_widgets\OpeningHours\WeeklySchedule $schedule
   *   The schedule.
   *
   * @return list<array{days: string, hours: string, closed: bool}>
   *   One row per run of days with the same hours.
   */
  private function weekRows(WeeklySchedule $schedule): array {
    $names = DateHelper::weekDays(TRUE);
    $first = (int) $this->configFactory->get('system.date')->get('first_day');
    $runs = [];
    for ($offset = 0; $offset < 7; $offset++) {
      $index = ($first + $offset) % 7;
      $day = $schedule->hoursFor(WeeklySchedule::DAYS[$index]);
      $text = $day === NULL
        ? (string) $this->t('Closed')
        : (string) $this->t('@open to @close', [
          '@open' => $this->formatMinutes($day['open']),
          '@close' => $this->formatMinutes($day['close']),
        ]);
      $last = array_key_last($runs);
      if ($last !== NULL && $runs[$last]['hours'] === $text) {
        $runs[$last]['to'] = $index;
        continue;
      }
      $runs[] = ['from' => $index, 'to' => $index, 'hours' => $text, 'closed' => $day === NULL];
    }

    $rows = [];
    foreach ($runs as $run) {
      $rows[] = [
        'days' => $run['from'] === $run['to']
          ? (string) $names[$run['from']]
          : (string) $this->t('@first to @last', ['@first' => $names[$run['from']], '@last' => $names[$run['to']]]),
        'hours' => $run['hours'],
        'closed' => $run['closed'],
      ];
    }
    return $rows;
  }

  /**
   * The button props, when the block has a label and an allowed link.
   *
   * The link is checked again here: block config can arrive by import
   * without passing blockValidate(). A refused link drops the button only.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the generated URL's cacheability.
   *
   * @return array{action_label?: string, action_url?: string}
   *   Both keys, or neither.
   */
  private function action(CacheableMetadata $cacheMetadata): array {
    $label = trim((string) ($this->configuration['wg_hours_action_label'] ?? ''));
    $path = trim((string) ($this->configuration['wg_hours_action_path'] ?? ''));
    if ($label === '' || !$this->isSitePath($path)) {
      return [];
    }
    $url = Url::fromUserInput($path)->toString(TRUE);
    $cacheMetadata->addCacheableDependency($url);
    return ['action_label' => $label, 'action_url' => $url->getGeneratedUrl()];
  }

  /**
   * Whether a stored value is a page on this site the button may link to.
   *
   * One leading slash and allowed by the shared link policy, which refuses
   * "//host" and every scheme for a value starting with a slash.
   *
   * @param string $path
   *   The stored path.
   */
  private function isSitePath(string $path): bool {
    return str_starts_with($path, '/')
      && !str_starts_with($path, '//')
      && $this->urlPolicy->isAllowedLink($path)
      && !$this->urlPolicy->isAllowedExternal($path);
  }

  /**
   * A time of day as text in the interface language, "10am" or "9:30pm".
   *
   * Formatted on a fixed day in UTC so the text depends on the minutes
   * only, never on today's date or a daylight saving change.
   *
   * @param int $minutes
   *   Minutes after midnight.
   */
  private function formatMinutes(int $minutes): string {
    $moment = (new \DateTimeImmutable('2001-01-01 00:00:00', new \DateTimeZone('UTC')))
      ->setTime(intdiv($minutes, 60), $minutes % 60);
    return $this->dateFormatter->format($moment->getTimestamp(), 'custom', $minutes % 60 === 0 ? 'ga' : 'g:ia', 'UTC');
  }

  /**
   * The request time in the timezone of the hours.
   *
   * @param \Drupal\Core\Config\ImmutableConfig $hours
   *   The hours config.
   */
  private function now(ImmutableConfig $hours): \DateTimeImmutable {
    return (new \DateTimeImmutable('@' . $this->time->getRequestTime()))->setTimezone($this->zone($hours));
  }

  /**
   * The timezone of the hours: the one on the form, else the site's.
   *
   * A stored zone that PHP does not know (imported config) falls back to
   * the site timezone, then to PHP's default.
   *
   * @param \Drupal\Core\Config\ImmutableConfig $hours
   *   The hours config.
   */
  private function zone(ImmutableConfig $hours): \DateTimeZone {
    $candidates = [
      (string) ($hours->get('timezone') ?? ''),
      (string) ($this->configFactory->get('system.date')->get('timezone.default') ?? ''),
    ];
    foreach ($candidates as $name) {
      if ($name !== '' && in_array($name, \DateTimeZone::listIdentifiers(), TRUE)) {
        return new \DateTimeZone($name);
      }
    }
    return new \DateTimeZone(date_default_timezone_get());
  }

  /**
   * The stored closing soon minutes, or the default when not valid.
   *
   * @param \Drupal\Core\Config\ImmutableConfig $hours
   *   The hours config.
   */
  private function closesSoon(ImmutableConfig $hours): int {
    $value = $hours->get('closes_soon');
    return WeeklySchedule::isValidClosesSoon($value) ? (int) $value : ApexWidgetsDefaults::OPENING_HOURS_CLOSES_SOON;
  }

  /**
   * The configured display, or the default when not valid.
   */
  private function display(): string {
    $value = (string) ($this->configuration['wg_hours_display'] ?? '');
    return in_array($value, ApexWidgetsDefaults::OPENING_HOURS_DISPLAYS, TRUE) ? $value : ApexWidgetsDefaults::OPENING_HOURS_DISPLAY;
  }

  /**
   * The opening hours config object.
   */
  private function hoursConfig(): ImmutableConfig {
    return $this->configFactory->get(ApexWidgetsDefaults::OPENING_HOURS_CONFIG);
  }

}
