<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\Unit;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Cache\Context\CacheContextsManager;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Drupal\Core\Datetime\DateFormatter;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ActiveTheme;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\apex_comment\Service\Comment\CommentPreprocessor;
use Drupal\apex_comment\Service\Comment\CommentPreprocessorInterface;
use Drupal\comment\CommentInterface;
use Drupal\comment\CommentStorageInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Relative "@time ago" output carries a max-age that ends when it changes.
 *
 * `preprocess()` always writes `created` as "@time ago" and, with the
 * relative format, `formatted_date` too, both from the request time. The
 * comment render cache is keyed per comment, so with no max-age the first
 * render ("5 min 30 sec ago") is served unchanged for as long as the entry
 * lives.
 *
 * @group apex_comment
 */
#[CoversClass(CommentPreprocessor::class)]
#[Group('apex_comment')]
final class RelativeDateMaxAgeTest extends UnitTestCase {

  /**
   * The request time every case is measured from.
   */
  private const NOW = 1_700_000_000;

  /**
   * The cache max-age is the last second the interval text is correct.
   *
   * Core serves an entry through its expire second, so this is the seconds
   * until the text changes minus one.
   *
   * If this fails with -1, the time-dependent text is cached permanently.
   */
  #[DataProvider('ageProvider')]
  public function testMaxAgeEndsWhenTheIntervalTextChanges(int $age, int $expected, string $format): void {
    $variables = $this->preprocessed(self::NOW - $age, $format);

    $this->assertSame(
      $expected,
      $variables['#cache']['max-age'] ?? Cache::PERMANENT,
      "A comment posted {$age} seconds ago renders '@time ago' text from the "
      . 'request time, but its cache max-age does not end when that text '
      . 'changes, so a stale "… ago" is served from the render cache.',
    );
  }

  /**
   * The restated unit lengths match core's DateFormatter::$units.
   *
   * CommentPreprocessor::INTERVAL_UNITS copies a protected core property; if
   * core changes its units, the computed max-age is no longer exact.
   */
  public function testIntervalUnitsMatchCore(): void {
    $coreUnits = (new \ReflectionProperty(DateFormatter::class, 'units'))
      ->getValue((new \ReflectionClass(DateFormatter::class))->newInstanceWithoutConstructor());
    $apexUnits = (new \ReflectionClassConstant(CommentPreprocessor::class, 'INTERVAL_UNITS'))
      ->getValue();

    $this->assertSame(
      array_values($coreUnits),
      $apexUnits,
      'CommentPreprocessor::INTERVAL_UNITS no longer matches the units of '
      . "core's DateFormatter::formatInterval(), so the '@time ago' max-age "
      . 'is computed from the wrong unit lengths.',
    );
  }

  /**
   * Ages, the expected max-age, and the date format in effect.
   *
   * Two-part granularity as core's formatInterval() emits it.
   *
   * @return array<string, array{int, int, string}>
   *   Age in seconds, expected max-age, comment__date_format.
   */
  public static function ageProvider(): array {
    $relative = CommentPreprocessorInterface::DATE_FORMAT_RELATIVE;
    return [
      // "5 min 30 sec": the seconds part changes next second, so the entry
      // is valid for this second only (max-age 0).
      '5 min 30 sec' => [330, 0, $relative],
      // "1 hour" (no minutes): "1 hour 1 min" appears at 3660.
      '1 hour 30 sec' => [3630, 29, $relative],
      // "2 days 3 hours": the hours part changes at the next full hour.
      '2 days 3 hours 10 min' => [2 * 86400 + 3 * 3600 + 600, 2999, $relative],
      // "0 sec" until the first second has passed.
      'just now' => [0, 0, $relative],
      // A future created time (clock skew) stays "0 sec" until it is past.
      'future' => [-5, 5, $relative],
      // Core's units do not divide evenly (a month is 30 days, a year 365),
      // so a higher unit can tick over before the last printed one does.
      // "12 months" (360 days) becomes "1 year" at 365 days, not in a week.
      '12 months' => [31104000, 431999, $relative],
      // "3 months 4 weeks" (118 days) becomes "4 months" at 120 days.
      '3 months 4 weeks' => [10195200, 172799, $relative],
      // Still "3 months 4 weeks" a day and 2617 s later (119 days 43 min):
      // "4 months" in 23 h 16 min 23 s, not when the 5th week would start.
      '3 months 4 weeks, a day later' => [10284217, 83782, $relative],
      // Exact unit boundaries: the text gains the next smaller unit.
      '59 sec' => [59, 0, $relative],
      '1 min exactly' => [60, 0, $relative],
      '1 hour exactly' => [3600, 59, $relative],
      '1 day exactly' => [86400, 3599, $relative],
      // "1 week" (1 s past): the empty day level stops the walk, so the text
      // holds until a full day has passed.
      '1 week 1 sec' => [604801, 86398, $relative],
      // "3 years" exactly: "3 years 1 month" appears after 30 days.
      '3 years' => [94608000, 2591999, $relative],
      // A fixed format does not depend on request time: permanent.
      'fixed format' => [330, Cache::PERMANENT, 'medium'],
    ];
  }

  /**
   * With the date hidden nothing relative is printed: max-age stays permanent.
   */
  public function testHiddenDateIsPermanent(): void {
    $variables = $this->preprocessed(
      self::NOW - 330,
      CommentPreprocessorInterface::DATE_FORMAT_RELATIVE,
      FALSE,
    );

    $this->assertSame(
      Cache::PERMANENT,
      $variables['#cache']['max-age'] ?? Cache::PERMANENT,
      'show_date is off, so no relative text is rendered, yet the cache '
      . 'max-age was bounded.',
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    \Drupal::unsetContainer();
    parent::tearDown();
  }

  /**
   * Runs preprocess() for one comment and returns the variables.
   *
   * @param int $created
   *   The comment's created timestamp.
   * @param string $format
   *   The comment__date_format theme setting.
   * @param bool $showDate
   *   The comment__show_date_on theme setting.
   *
   * @return array<mixed>
   *   The preprocessed variables.
   */
  private function preprocessed(int $created, string $format, bool $showDate = TRUE): array {
    // Cache::mergeContexts() asserts tokens through this service when
    // zend.assertions is on (the CI setting).
    $contextsManager = $this->createMock(CacheContextsManager::class);
    $contextsManager->method('assertValidTokens')->willReturn(TRUE);
    $container = new ContainerBuilder();
    $container->set('cache_contexts_manager', $contextsManager);
    \Drupal::setContainer($container);

    $comment = $this->createMock(CommentInterface::class);
    $comment->method('id')->willReturn('7');
    $comment->method('getCreatedTime')->willReturn($created);

    $query = $this->createMock(QueryInterface::class);
    $query->method('accessCheck')->willReturnSelf();
    $query->method('condition')->willReturnSelf();
    $query->method('count')->willReturnSelf();
    $query->method('execute')->willReturn(0);
    $storage = $this->createMock(CommentStorageInterface::class);
    $storage->method('getQuery')->willReturn($query);
    $entityTypeManager = $this->createMock(EntityTypeManagerInterface::class);
    $entityTypeManager->method('getStorage')->willReturn($storage);

    $activeTheme = $this->createMock(ActiveTheme::class);
    $activeTheme->method('getName')->willReturn('apex_theme');
    $themeManager = $this->createMock(ThemeManagerInterface::class);
    $themeManager->method('getActiveTheme')->willReturn($activeTheme);

    $themeSettings = $this->createMock(ThemeSettingsProvider::class);
    $themeSettings->method('getSetting')->willReturnCallback(
      static fn (string $key): mixed => match ($key) {
        'comment__date_format' => $format,
        'comment__title_tag' => 'h3',
        'comment__show_date_on' => $showDate,
        default => TRUE,
      },
    );

    $formatter = $this->createMock(DateFormatterInterface::class);
    $formatter->method('formatInterval')->willReturn('some time');
    $formatter->method('format')->willReturn('a date');

    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(self::NOW);

    $preprocessor = new CommentPreprocessor(
      $formatter,
      $time,
      $entityTypeManager,
      $themeManager,
      $this->getStringTranslationStub(),
      $themeSettings,
      $this->createMock(ModuleHandlerInterface::class),
    );
    // The boolean settings are read through ThemeSettingsAccessTrait, which
    // otherwise falls back to the container.
    $preprocessor->setThemeSettingsProvider($themeSettings);

    $variables = ['elements' => ['#comment' => $comment]];
    $preprocessor->preprocess($variables);

    return $variables;
  }

}
