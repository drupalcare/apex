<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Block;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * A strip of day links: Today, Tomorrow, then the next days by weekday.
 *
 * Each link goes to the configured listing page on this site with
 * `?<param>=YYYY-MM-DD`; the listing's own filter does the rest. The link
 * for the day named in the current request is marked `aria-current`.
 *
 * "Today" moves at midnight, so the block expires then: max-age is the
 * seconds to the next midnight in the timezone Drupal resolved for the
 * request (the user's timezone when users may set one, otherwise the
 * site's), and the `timezone` context keeps the two apart. It also varies
 * by `url.path` and by the one query argument it reads.
 *
 * Rule 12b: the markup renders under every theme; the CSS only under an
 * APEX theme, and the build varies by the `theme` cache context.
 *
 * @package Drupal\apex_widgets\Plugin\Block
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Block(
  id: 'wg_date_strip',
  admin_label: new TranslatableMarkup('Date strip'),
  category: new TranslatableMarkup('APEX'),
)]
final class WgDateStripBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Gives the request time.
   *
   * Plugin service properties are protected and writable, never readonly
   * (DependencySerializationTrait, docs/requirements/php.md).
   */
  protected TimeInterface $time;

  /**
   * Formats the weekday and day number in the interface language.
   */
  protected DateFormatterInterface $dateFormatter;

  /**
   * Gives the current request's query string.
   */
  protected RequestStack $requestStack;

  /**
   * Decides which listing paths the strip may link to.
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
    $instance->dateFormatter = $container->get('date.formatter');
    $instance->requestStack = $container->get('request_stack');
    $instance->urlPolicy = $container->get(UrlPolicyInterface::class);
    $instance->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array{label_display: string, wg_strip_path: string, wg_strip_param: string, wg_strip_days: int}
   *   The defaults, owned by ApexWidgetsDefaults; keys and types are
   *   block.settings.wg_date_strip in config/schema/apex_widgets.schema.yml.
   */
  public function defaultConfiguration(): array {
    return [
      'label_display' => ApexWidgetsDefaults::DATE_STRIP_LABEL_DISPLAY,
      'wg_strip_path' => '',
      'wg_strip_param' => ApexWidgetsDefaults::DATE_STRIP_PARAM,
      'wg_strip_days' => ApexWidgetsDefaults::DATE_STRIP_DAYS,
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
    $form['wg_strip_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Listing page'),
      '#description' => $this->t('A path on this site starting with /, for example /whats-on. Each day links here with the date added.'),
      '#default_value' => $this->configuration['wg_strip_path'],
      '#required' => TRUE,
      '#maxlength' => 255,
    ];
    $form['wg_strip_param'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Query parameter'),
      '#description' => $this->t('The name the listing reads the date from. Start with a letter; then letters, numbers, dashes or underscores, up to 32.'),
      '#default_value' => $this->param(),
      '#required' => TRUE,
      '#maxlength' => ApexWidgetsDefaults::SEARCH_PARAM_MAX,
    ];
    $form['wg_strip_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Number of days'),
      '#description' => $this->t('Today, tomorrow and the days after, @min to @max in all.', [
        '@min' => ApexWidgetsDefaults::DATE_STRIP_DAYS_MIN,
        '@max' => ApexWidgetsDefaults::DATE_STRIP_DAYS_MAX,
      ]),
      '#default_value' => $this->days(),
      '#min' => ApexWidgetsDefaults::DATE_STRIP_DAYS_MIN,
      '#max' => ApexWidgetsDefaults::DATE_STRIP_DAYS_MAX,
      '#step' => 1,
      '#required' => TRUE,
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
    $path = trim((string) $form_state->getValue('wg_strip_path'));
    $param = trim((string) $form_state->getValue('wg_strip_param'));
    $days = $form_state->getValue('wg_strip_days');

    if (!$this->isListingPath($path)) {
      $form_state->setErrorByName('wg_strip_path', $this->t('Enter a path on this site starting with one /, with no web address, ? or #.'));
    }
    if (preg_match(ApexWidgetsDefaults::SEARCH_PARAM_PATTERN, $param) !== 1) {
      $form_state->setErrorByName('wg_strip_param', $this->t('Start with a letter; then use only letters, numbers, dashes or underscores, up to @max characters.', ['@max' => ApexWidgetsDefaults::SEARCH_PARAM_MAX]));
    }
    if (!is_numeric($days) || (int) $days != $days || (int) $days < ApexWidgetsDefaults::DATE_STRIP_DAYS_MIN || (int) $days > ApexWidgetsDefaults::DATE_STRIP_DAYS_MAX) {
      $form_state->setErrorByName('wg_strip_days', $this->t('Enter a whole number from @min to @max.', [
        '@min' => ApexWidgetsDefaults::DATE_STRIP_DAYS_MIN,
        '@max' => ApexWidgetsDefaults::DATE_STRIP_DAYS_MAX,
      ]));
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
    $this->configuration['wg_strip_path'] = trim((string) $form_state->getValue('wg_strip_path'));
    $this->configuration['wg_strip_param'] = trim((string) $form_state->getValue('wg_strip_param'));
    $this->configuration['wg_strip_days'] = (int) $form_state->getValue('wg_strip_days');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The component element, or cache metadata only when the listing path
   *   is not allowed.
   */
  public function build(): array {
    $cacheMetadata = $this->cacheMetadata();
    $build = [];

    $path = trim((string) ($this->configuration['wg_strip_path'] ?? ''));
    // Configuration can arrive by import without passing blockValidate(),
    // so the path is checked again here; a refused one renders nothing.
    if ($this->isListingPath($path)) {
      $param = $this->param();
      $chosen = $this->chosenDate($param);
      $zone = new \DateTimeZone(date_default_timezone_get());
      $midnight = (new \DateTimeImmutable('@' . $this->time->getRequestTime()))
        ->setTimezone($zone)
        ->setTime(0, 0);

      $items = [];
      for ($index = 0; $index < $this->days(); $index++) {
        $day = $midnight->modify('+' . $index . ' day');
        $date = $day->format('Y-m-d');
        $weekday = $this->dateFormatter->format($day->getTimestamp(), 'custom', 'D', $zone->getName());
        $number = $day->format('j');
        $url = Url::fromUserInput($path, ['query' => [$param => $date]])->toString(TRUE);
        $cacheMetadata->addCacheableDependency($url);
        $items[] = [
          'label' => match ($index) {
            0 => (string) $this->t('Today'),
            1 => (string) $this->t('Tomorrow'),
            default => $weekday . ' ' . $number,
          },
          'date' => $date,
          'url' => $url->getGeneratedUrl(),
          'current' => $date === $chosen,
        ];
      }

      $build = [
        '#type' => 'component',
        '#component' => 'apex_widgets:date-strip',
        '#props' => [
          'label' => (string) $this->label(),
          'items' => $items,
          'styled' => $this->themeDetection->isApexTheme(),
        ],
      ];
    }

    $cacheMetadata->applyTo($build);
    return $build;
  }

  /**
   * {@inheritdoc}
   *
   * @return int
   *   Seconds to the next midnight.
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
   * The cache metadata every render of this block carries.
   *
   * Max-age is the seconds to the next midnight in the request's timezone
   * (at least 1), because "Today" and the listed days change then.
   *
   * @return \Drupal\Core\Cache\CacheableMetadata
   *   The metadata.
   */
  private function cacheMetadata(): CacheableMetadata {
    $now = $this->time->getRequestTime();
    $zone = new \DateTimeZone(date_default_timezone_get());
    $next = (new \DateTimeImmutable('@' . $now))
      ->setTimezone($zone)
      ->setTime(0, 0)
      ->modify('+1 day');

    return (new CacheableMetadata())
      ->setCacheMaxAge(max(1, $next->getTimestamp() - $now))
      ->addCacheContexts([
        'theme',
        'languages:language_interface',
        'timezone',
        'url.path',
        'url.query_args:' . $this->param(),
      ]);
  }

  /**
   * The date named in the current request, or '' when none is valid.
   *
   * @param string $param
   *   The query parameter name.
   *
   * @return string
   *   A Y-m-d date, or ''.
   */
  private function chosenDate(string $param): string {
    $value = $this->requestStack->getCurrentRequest()?->query->get($param);
    if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
      return '';
    }
    return $value;
  }

  /**
   * Whether a stored value is a listing path this block may link to.
   *
   * A site path only: one leading slash, no web address, no `?` or `#`.
   * The shared policy decides; an `entity:node/N` reference is not a path
   * and is refused here.
   *
   * @param string $path
   *   The stored path.
   *
   * @return bool
   *   TRUE when the strip may link to it.
   */
  private function isListingPath(string $path): bool {
    return str_starts_with($path, '/') && $this->urlPolicy->isAllowedFormAction($path);
  }

  /**
   * The configured query parameter, or the default when it is not valid.
   *
   * @return string
   *   A name matching ApexWidgetsDefaults::SEARCH_PARAM_PATTERN.
   */
  private function param(): string {
    $value = trim((string) ($this->configuration['wg_strip_param'] ?? ''));
    return preg_match(ApexWidgetsDefaults::SEARCH_PARAM_PATTERN, $value) === 1
      ? $value
      : ApexWidgetsDefaults::DATE_STRIP_PARAM;
  }

  /**
   * The configured number of days, or the default when out of range.
   *
   * @return int
   *   From DATE_STRIP_DAYS_MIN to DATE_STRIP_DAYS_MAX.
   */
  private function days(): int {
    $value = (int) ($this->configuration['wg_strip_days'] ?? 0);
    return $value >= ApexWidgetsDefaults::DATE_STRIP_DAYS_MIN && $value <= ApexWidgetsDefaults::DATE_STRIP_DAYS_MAX
      ? $value
      : ApexWidgetsDefaults::DATE_STRIP_DAYS;
  }

}
