<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The timeline paragraph: validated milestones, one ordered list.
 *
 * WIDGET-CATALOGUE.md W03: dated entries with a machine date, text and an
 * optional state shown as words; nothing when empty. Exercises the shipped
 * config, template, formatter and component.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class TimelineParagraphTest extends KernelTestBase {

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
    $this->installEntitySchema('paragraph');
    $this->installConfig(['system', 'field', 'paragraphs', 'apex_widgets']);
    Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Anonymous'])
      ->grantPermission('access content')
      ->save();
  }

  /**
   * Three milestones: one <ol>, machine dates, the state as words.
   */
  public function testRendersOneOrderedList(): void {
    $html = $this->renderTimeline([
      ['date' => '2026-03-01', 'text' => 'Applications open', 'state' => 'done'],
      ['date' => '2026-04-15', 'text' => 'Shortlist published'],
      ['date' => '2026-05-31', 'text' => 'Applications close', 'state' => 'open'],
    ]);

    $this->assertSame(1, substr_count($html, '<ol'));
    $this->assertSame(3, substr_count($html, 'class="apex-wg-timeline__entry'));
    $this->assertStringContainsString('<time class="apex-wg-timeline__date" datetime="2026-04-15">15 April 2026</time>', $html);
    $this->assertStringContainsString('<p class="apex-wg-timeline__state">Done</p>', $html);
    $this->assertStringContainsString('apex-wg-timeline__entry--done', $html);
    // Editor order is kept.
    $this->assertLessThan(strpos($html, 'Applications close'), strpos($html, 'Applications open'));
  }

  /**
   * No milestones: no list, no empty chrome.
   */
  public function testEmptyRendersNothing(): void {
    $this->assertStringNotContainsString('<ol', $this->renderTimeline([]));
  }

  /**
   * A bad date or state stored without validation is not printed.
   */
  public function testUnvalidatedBadValuesAreNotPrinted(): void {
    $html = $this->renderTimeline([
      ['date' => '2026-02-30', 'text' => 'Impossible day', 'state' => 'exploded'],
    ]);
    $this->assertStringContainsString('Impossible day', $html);
    $this->assertStringNotContainsString('<time', $html);
    $this->assertStringNotContainsString('exploded', $html);
  }

  /**
   * Validation refuses each bad milestone on the right property.
   *
   * @param array<string, string> $value
   *   The milestone.
   * @param string $property
   *   The property the violation must name.
   */
  #[DataProvider('refused')]
  public function testValidationRefuses(array $value, string $property): void {
    $paragraph = Paragraph::create([
      'type' => 'wg_timeline_bundle',
      'wg_content_timeline_items' => [$value],
    ]);
    $paths = [];
    foreach ($paragraph->validate()->getByField('wg_content_timeline_items') as $violation) {
      $paths[] = $violation->getPropertyPath();
    }
    $this->assertContains('wg_content_timeline_items.0.' . $property, $paths);
  }

  /**
   * Refused milestones.
   *
   * @return array<string, array{array<string, string>, string}>
   *   Value and the property flagged.
   */
  public static function refused(): array {
    return [
      'impossible date' => [['date' => '2026-02-30', 'text' => 'x'], 'date'],
      // The datetime_iso8601 type accepts a time; a milestone is a day.
      'date with a time' => [['date' => '2026-01-01T10:00:00', 'text' => 'x'], 'date'],
      'no date' => [['text' => 'x'], 'date'],
      'no text' => [['date' => '2026-01-01'], 'text'],
      'unknown state' => [['date' => '2026-01-01', 'text' => 'x', 'state' => 'late'], 'state'],
    ];
  }

  /**
   * Saves (without validation) and renders a timeline paragraph.
   *
   * @param list<array<string, string>> $milestones
   *   The milestones.
   *
   * @return string
   *   The HTML.
   */
  private function renderTimeline(array $milestones): string {
    $paragraph = Paragraph::create([
      'type' => 'wg_timeline_bundle',
      'wg_content_timeline_items' => $milestones,
    ]);
    $paragraph->save();
    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('paragraph')
      ->view($paragraph);
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

}
