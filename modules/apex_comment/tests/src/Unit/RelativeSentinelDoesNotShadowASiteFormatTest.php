<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_comment\Unit;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Theme\ThemeManagerInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\apex_comment\Service\Comment\CommentPreprocessor;
use Drupal\apex_comment\Service\Comment\CommentPreprocessorInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Exactly one format id is synthetic; every other id reaches core's formatter.
 *
 * `comment__date_format` holds a core `date_format` config-entity id, which a
 * site builder may name freely at
 * `/admin/config/regional/date-time/formats/add`; core ships no `relative`
 * format and reserves no machine name. A bare `'relative'` branch in
 * `formatDate()` would seize that name, so a site's own `relative` format would
 * render "3 hours ago" instead of its pattern.
 *
 * Only an id that a site invented can tell the two worlds apart; the existing
 * date tests pass `'medium'`, `'short'` or `'apex_relative'`.
 *
 * @group apex_comment
 */
#[CoversClass(CommentPreprocessor::class)]
#[Group('apex_comment')]
final class RelativeSentinelDoesNotShadowASiteFormatTest extends UnitTestCase {

  /**
   * A site-defined format named `relative` reaches core's date formatter.
   *
   * If this fails, the module has taken a machine name that belongs to the
   * site builder.
   */
  public function testASiteFormatCalledRelativeIsNotHijacked(): void {
    $formatter = $this->createMock(DateFormatterInterface::class);
    $formatter->method('format')
      ->with(1_700_000_000, 'relative')
      ->willReturn('THE SITE PATTERN');
    // Stubbed though the passing path never calls it: if the collision
    // returns, the interval branch must run so the assertion fails, not a
    // TypeError from an unstubbed NULL.
    $formatter->method('formatInterval')->willReturn('3 hours');

    $this->assertSame(
      'THE SITE PATTERN',
      $this->preprocessor($formatter)->formatDate(1_700_000_000, 'relative'),
      "A date format the SITE created and called 'relative' was rendered as an "
      . 'interval instead of with its own pattern. The module has seized a '
      . 'machine name core leaves free for site builders.',
    );
  }

  /**
   * The control: the reserved sentinel still renders an interval.
   *
   * Without this, the test above would pass against a `formatDate()` that had
   * lost the relative feature altogether.
   */
  public function testTheReservedSentinelStillRendersAnInterval(): void {
    $formatter = $this->createMock(DateFormatterInterface::class);
    $formatter->expects($this->never())->method('format');
    $formatter->expects($this->once())
      ->method('formatInterval')
      ->willReturn('3 hours');

    $this->assertStringContainsString(
      '3 hours',
      $this->preprocessor($formatter)->formatDate(
        1_700_000_000,
        CommentPreprocessorInterface::DATE_FORMAT_RELATIVE,
      ),
      'The reserved sentinel no longer produces a relative interval, so the '
      . 'feature the setting offers has gone missing.',
    );
  }

  /**
   * The sentinel is namespaced, so it cannot collide with a site format.
   *
   * The guarantee above holds only while the reserved id is one a site builder
   * would never reach for; a bare word would restore the collision.
   */
  public function testTheReservedIdIsNamespacedToThisProject(): void {
    $this->assertStringStartsWith(
      'apex_',
      CommentPreprocessorInterface::DATE_FORMAT_RELATIVE,
      'The synthetic date-format id is not namespaced. Core reserves no '
      . 'machine names, so an un-prefixed id can be claimed by a site '
      . "builder's own date format and this module would shadow it.",
    );
  }

  /**
   * Returns the service with one mocked date formatter.
   *
   * @param \Drupal\Core\Datetime\DateFormatterInterface $formatter
   *   The formatter whose calls the test asserts on.
   *
   * @return \Drupal\apex_comment\Service\Comment\CommentPreprocessor
   *   The service under test.
   */
  private function preprocessor(
    DateFormatterInterface $formatter,
  ): CommentPreprocessor {
    $time = $this->createMock(TimeInterface::class);
    $time->method('getRequestTime')->willReturn(1_700_010_000);

    return new CommentPreprocessor(
      $formatter,
      $time,
      $this->createMock(EntityTypeManagerInterface::class),
      $this->createMock(ThemeManagerInterface::class),
      $this->getStringTranslationStub(),
      $this->createMock(ThemeSettingsProvider::class),
      $this->createMock(ModuleHandlerInterface::class),
    );
  }

}
