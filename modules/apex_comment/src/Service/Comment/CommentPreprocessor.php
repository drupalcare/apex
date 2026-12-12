<?php

declare(strict_types=1);

namespace Drupal\apex_comment\Service\Comment;

use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\apex_comment\ApexCommentDefaults;
use Drupal\comment\CommentInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Theme\ThemeManagerInterface;

/**
 * Provides comment preprocessing for APEX theme.
 *
 * This service enhances comment display with configurable heading order,
 * date formatting, and element visibility. Settings are read from the
 * active theme configuration.
 *
 * @package Drupal\apex_comment\Service\Comment
 */
final class CommentPreprocessor implements CommentPreprocessorInterface {

  use ThemeSettingsAccessTrait;

  /**
   * The unit lengths, in seconds, of core's DateFormatter::formatInterval().
   *
   * Year, month, week, day, hour, minute, second; core's own list is a
   * protected property, so it is restated here for ::intervalMaxAge().
   */
  private const INTERVAL_UNITS = [31536000, 2592000, 604800, 86400, 3600, 60, 1];

  /**
   * Constructs a CommentPreprocessor service.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $dateFormatter
   *   The date formatter service.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager service.
   * @param \Drupal\Core\Theme\ThemeManagerInterface $themeManager
   *   The theme manager service.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler, used to gate the "new" badge on core's history
   *   module — see ApexCommentDefaults::NEW_INDICATOR_MODULE.
   */
  public function __construct(
    private readonly DateFormatterInterface $dateFormatter,
    private readonly TimeInterface $time,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ThemeManagerInterface $themeManager,
    private readonly TranslationInterface $stringTranslation,
    private readonly ThemeSettingsProvider $themeSettingsProvider,
    private readonly ModuleHandlerInterface $moduleHandler,
  ) {}

  /**
   * {@inheritdoc}
   *
   * @param-out array<mixed> $variables
   */
  public function preprocess(array &$variables): void {
    /** @var \Drupal\comment\CommentInterface $comment */
    $comment = $variables['elements']['#comment'];
    $commentId = $comment->id();

    $settings = $this->getDisplaySettings();

    $variables['heading_first'] = $settings['heading_first'];
    $variables['show_permalink'] = $settings['show_permalink'];
    $variables['show_author'] = $settings['show_author'];
    $variables['show_date'] = $settings['show_date'];
    $variables['show_picture'] = $settings['show_picture'];
    $variables['show_new_indicator'] = $settings['show_new_indicator'];
    $variables['title_tag'] = $settings['title_tag'];

    $createdTime = (int) $comment->getCreatedTime();

    if ($settings['show_date']) {
      $variables['formatted_date'] = $this->formatDate(
        $createdTime,
        $settings['date_format']
      );

      // Provide ISO 8601 date for the <time> element datetime attribute.
      $variables['datetime'] = $this->dateFormatter->format(
        $createdTime,
        'custom',
        'c'
      );
    }

    // Update 'created' variable for backwards compatibility.
    $requestTime = $this->time->getRequestTime();
    $variables['created'] = $this->stringTranslation->translate('@time ago', [
      '@time' => $this->dateFormatter->formatInterval($requestTime - $createdTime),
    ]);

    // Unique title ID for aria-labelledby.
    $variables['title_id'] = 'comment-' . $commentId . '-title';

    $repliesCount = $this->getReplyCount($comment);
    $variables['has_replies'] = $repliesCount > 0;
    $variables['replies_count'] = $repliesCount;

    $themeName = $this->themeManager->getActiveTheme()->getName();
    $cacheMetadata = new CacheableMetadata();
    $cacheMetadata->addCacheTags(['comment_list', 'config:' . $themeName . '.settings']);
    $cacheMetadata->addCacheContexts(['theme']);
    // A relative `formatted_date` is "@time ago" text, so the cached render
    // is valid only until that text changes. Core serves an entry through its
    // expire second (DatabaseBackend: expire >= REQUEST_TIME), so the max-age
    // is the seconds until the change minus one, and may be 0. Any other
    // format (or the date hidden) does not depend on request time and stays
    // permanent. `created`
    // is also "@time ago" but only for templates that print it directly: a
    // sub-theme doing so must add its own max-age. This does not cover the
    // anonymous page cache, which takes its expiry from site settings.
    if ($settings['show_date'] && $settings['date_format'] === self::DATE_FORMAT_RELATIVE) {
      $cacheMetadata->setCacheMaxAge(
        $this->intervalMaxAge($requestTime - $createdTime) - 1,
      );
    }
    CacheableMetadata::createFromRenderArray($variables)
      ->merge($cacheMetadata)
      ->applyTo($variables);
  }

  /**
   * {@inheritdoc}
   *
   * @return array{heading_first: bool, date_format: string, title_tag: string, show_permalink: bool, show_author: bool, show_date: bool, show_picture: bool, show_new_indicator: bool}
   *   The resolved display settings.
   */
  public function getDisplaySettings(): array {
    $theme = $this->themeManager->getActiveTheme()->getName();

    // author_first_on defaults to FALSE, so heading_first defaults to TRUE.
    $authorFirst = $this->getBoolSetting(
      'comment__author_first_on',
      $theme,
      ApexCommentDefaults::AUTHOR_FIRST_ON,
    );

    $dateFormat = $this->themeSettingsProvider
      ->getSetting('comment__date_format', $theme);
    $titleTag = $this->themeSettingsProvider
      ->getSetting('comment__title_tag', $theme);

    return [
      'heading_first' => !$authorFirst,
      'date_format' => (string) ($dateFormat ?? ApexCommentDefaults::DATE_FORMAT),
      'title_tag' => (string) ($titleTag ?? ApexCommentDefaults::TITLE_TAG),
      'show_permalink' => $this->getBoolSetting(
        'comment__show_permalink_on',
        $theme,
        ApexCommentDefaults::SHOW_PERMALINK_ON,
      ),
      'show_author' => $this->getBoolSetting(
        'comment__show_author_on',
        $theme,
        ApexCommentDefaults::SHOW_AUTHOR_ON,
      ),
      'show_date' => $this->getBoolSetting(
        'comment__show_date_on',
        $theme,
        ApexCommentDefaults::SHOW_DATE_ON,
      ),
      'show_picture' => $this->getBoolSetting(
        'comment__show_picture_on',
        $theme,
        ApexCommentDefaults::SHOW_PICTURE_ON,
      ),
      // Only core's history module reveals the badge; without it the markup
      // would render permanently hidden, so emit nothing.
      'show_new_indicator' => $this->moduleHandler
        ->moduleExists(ApexCommentDefaults::NEW_INDICATOR_MODULE)
        && $this->getBoolSetting(
        'comment__show_new_indicator_on',
        $theme,
        ApexCommentDefaults::SHOW_NEW_INDICATOR_ON,
      ),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function formatDate(int $timestamp, string $format): string {
    // Only the reserved sentinel is special: `comment__date_format` holds a
    // core `date_format` config entity id that a site builder may name freely
    // (core reserves no 'relative'), so every other value reaches core's
    // formatter as written.
    if ($format === self::DATE_FORMAT_RELATIVE) {
      $requestTime = $this->time->getRequestTime();
      return (string) $this->stringTranslation->translate('@time ago', [
        '@time' => $this->dateFormatter->formatInterval($requestTime - $timestamp),
      ]);
    }

    return $this->dateFormatter->format($timestamp, $format);
  }

  /**
   * Seconds until formatInterval()'s text for an interval next changes.
   *
   * Walks the units the way core's DateFormatter::formatInterval() does at
   * its default granularity of 2: the text changes when any unit it examined
   * ticks over, whether that unit was printed ("5 min 30 sec") or was the
   * empty one that stopped the walk ("1 hour", until "1 hour 1 min"). The
   * units do not divide evenly (a month is 30 days, a year 365), so a higher
   * unit can tick over first: "12 months" becomes "1 year" after 5 days, not
   * when the weeks roll over. Hence the minimum over every examined unit.
   *
   * @param int $interval
   *   The interval in seconds; negative (a future timestamp) prints "0 sec".
   *
   * @return int
   *   The seconds until the text changes, at least 1. This is NOT a max-age:
   *   core serves a cache entry through its expire second, so the caller
   *   subtracts 1 to get the last second the current text is correct.
   */
  private function intervalMaxAge(int $interval): int {
    if ($interval < 1) {
      return 1 - $interval;
    }

    $granularity = 2;
    $printed = FALSE;
    $maxAge = PHP_INT_MAX;
    foreach (self::INTERVAL_UNITS as $unit) {
      $maxAge = min($maxAge, $unit - ($interval % $unit));
      if ($interval >= $unit) {
        if (--$granularity === 0) {
          return $maxAge;
        }
        $interval %= $unit;
        $printed = TRUE;
      }
      elseif ($printed) {
        return $maxAge;
      }
    }

    // The last unit is one second, so a walk that ends here ends on it.
    return 1;
  }

  /**
   * {@inheritdoc}
   */
  public function getReplyCount(CommentInterface $comment): int {
    /** @var \Drupal\comment\CommentStorageInterface $commentStorage */
    $commentStorage = $this->entityTypeManager->getStorage('comment');

    $query = $commentStorage->getQuery()
      ->accessCheck(TRUE)
      ->condition('entity_id', $comment->getCommentedEntityId())
      ->condition('entity_type', $comment->getCommentedEntityTypeId())
      ->condition('field_name', $comment->getFieldName())
      ->condition('pid', $comment->id())
      ->condition('status', 1)
      ->count();

    return (int) $query->execute();
  }

}
