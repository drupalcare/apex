<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\entity_test\Entity\EntityTest;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The date status formatter on real datetime and daterange fields.
 *
 * The clock is stubbed, so each sentence and the render max-age are pinned
 * at a known "now". WIDGET-CATALOGUE.md W02.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class DateStatusFormatterTest extends KernelTestBase {

  /**
   * The settable clock the formatter reads.
   *
   * @var \Drupal\Component\Datetime\TimeInterface&object{now: int}
   */
  private TimeInterface $clock;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'file',
    'entity_test',
    'datetime',
    'datetime_range',
    'entity_reference_revisions',
    'paragraphs',
    'apex',
    'apex_widgets',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('entity_test');
    $this->config('system.date')->set('timezone.default', 'UTC')->save();
    date_default_timezone_set('UTC');
    $this->field('wg_test_deadline', 'datetime', ['datetime_type' => 'datetime']);
    $this->field('wg_test_run', 'daterange', ['datetime_type' => 'date']);

    // One settable clock for the whole test: core's EntityViewBuilder keeps
    // the formatter of a field view between calls, so a clock swapped per
    // call would never reach it.
    $this->clock = new class() implements TimeInterface {

      /**
       * The stubbed now.
       */
      public int $now = 0;

      /**
       * {@inheritdoc}
       */
      public function getRequestTime(): int {
        return $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getRequestMicroTime(): float {
        return (float) $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getCurrentTime(): int {
        return $this->now;
      }

      /**
       * {@inheritdoc}
       */
      public function getCurrentMicroTime(): float {
        return (float) $this->now;
      }

    };
    $this->container->set('datetime.time', $this->clock);
  }

  /**
   * A datetime deadline: due, closing, ended; max-age to the next change.
   */
  public function testDeadline(): void {
    $deadline = ['value' => '2026-10-20T12:00:00'];

    [$html, $maxAge, $contexts] = $this->renderStatus('wg_test_deadline', $deadline, '2026-10-01T12:00:00');
    $this->assertStringContainsString('Closes in 19 days', $html);
    $this->assertStringContainsString('datetime="2026-10-20T12:00:00Z"', $html);
    $this->assertSame(86400, $maxAge);
    $this->assertNotContains('timezone', $contexts);

    [$html, $maxAge] = $this->renderStatus('wg_test_deadline', $deadline, '2026-10-18T12:00:00');
    $this->assertStringContainsString('Closing soon', $html);
    $this->assertSame(2 * 86400, $maxAge);

    [$html, $maxAge] = $this->renderStatus('wg_test_deadline', $deadline, '2026-10-20T12:00:00');
    $this->assertStringContainsString('Ended', $html);
    $this->assertSame(-1, $maxAge);
  }

  /**
   * A date-only range: opens, open, whole end day counted, timezone varies.
   */
  public function testDateOnlyRange(): void {
    $run = ['value' => '2026-11-01', 'end_value' => '2026-12-31'];

    [$html, $maxAge, $contexts] = $this->renderStatus('wg_test_run', $run, '2026-10-09T00:00:00');
    $this->assertStringContainsString('Opens in 23 days', $html);
    $this->assertSame(86400, $maxAge);
    $this->assertContains('timezone', $contexts);

    [$html] = $this->renderStatus('wg_test_run', $run, '2026-11-15T09:00:00');
    $this->assertStringContainsString('>Open<', $html);

    // The last day is still open until it ends.
    [$html, $maxAge] = $this->renderStatus('wg_test_run', $run, '2026-12-31T23:00:00');
    $this->assertStringContainsString('Closing soon', $html);
    $this->assertSame(3600, $maxAge);
  }

  /**
   * Creates a field on entity_test.
   *
   * @param string $name
   *   The field name.
   * @param string $type
   *   The field type.
   * @param array<string, string> $settings
   *   Storage settings.
   */
  private function field(string $name, string $type, array $settings): void {
    FieldStorageConfig::create([
      'field_name' => $name,
      'entity_type' => 'entity_test',
      'type' => $type,
      'settings' => $settings,
    ])->save();
    FieldConfig::create([
      'field_name' => $name,
      'entity_type' => 'entity_test',
      'bundle' => 'entity_test',
    ])->save();
  }

  /**
   * Renders one value through the formatter at a stubbed "now".
   *
   * @param string $field
   *   The field.
   * @param array<string, string> $value
   *   The stored value.
   * @param string $now
   *   Now, as a UTC datetime string.
   *
   * @return array{string, int, list<string>}
   *   HTML, the max-age the formatter declared, its cache contexts.
   */
  private function renderStatus(string $field, array $value, string $now): array {
    $this->clock->now = (int) strtotime($now . 'Z');

    $entity = EntityTest::create([$field => [$value]]);
    $build = $entity->get($field)->view(['type' => 'wg_date_status', 'label' => 'hidden']);
    $maxAge = $build['#cache']['max-age'] ?? NULL;
    $contexts = array_values($build['#cache']['contexts'] ?? []);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    return [$html, (int) $maxAge, $contexts];
  }

}
