<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The compare paragraph renders one list of figures, or nothing.
 *
 * Plan acceptance 3: a <dl> with before and after, the arrow an inline SVG
 * carrying `apex-icon` and `aria-hidden="true"`. Exercises the shipped
 * config, the paragraph__wg_compare_bundle template, its preprocess hook,
 * the component and the shared value partial.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class CompareParagraphRenderTest extends KernelTestBase {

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
   * Three figures: one list, three terms, two decorative arrows.
   */
  public function testThreeFiguresRenderOneList(): void {
    $html = $this->renderCompare([
      'wg_content_compare_label' => 'Response time',
      'wg_content_compare_before' => [['value' => '4.2', 'unit' => 's', 'label' => 'Before']],
      'wg_content_compare_after' => [[
        'value' => '1.1',
        'unit' => 'seconds',
        'unit_is_word' => TRUE,
        'label' => 'After',
        'source_url' => 'https://www.example.com/audit',
      ],
      ],
      'wg_content_compare_third' => [['prefix' => '<', 'value' => '1', 'unit' => 's', 'label' => 'Target']],
    ]);

    $this->assertSame(1, substr_count($html, '<dl'));
    $this->assertSame(3, substr_count($html, '<dt'));
    $this->assertStringContainsString('<h2 class="apex-wg-compare__heading">Response time</h2>', $html);
    preg_match_all('/<svg\b[^>]*>/', $html, $svgs);
    $this->assertCount(2, $svgs[0]);
    foreach ($svgs[0] as $svg) {
      $this->assertStringContainsString('class="apex-icon apex-wg-compare__arrow"', $svg);
      $this->assertStringContainsString('aria-hidden="true"', $svg);
    }
    // The shared partial: a word unit takes a space, a symbol does not.
    $this->assertMatchesRegularExpression('#>1\.1</span> <span class="apex-wg-figure__unit">seconds#', $html);
    $this->assertMatchesRegularExpression('#>4\.2</span><span class="apex-wg-figure__unit">s<#', $html);
    $this->assertStringContainsString('&lt;</span>', $html);
    $this->assertStringContainsString('href="https://www.example.com/audit"', $html);
  }

  /**
   * Without an after value there is no comparison, so nothing renders.
   */
  public function testMissingAfterRendersNothing(): void {
    $html = $this->renderCompare([
      'wg_content_compare_label' => 'Response time',
      'wg_content_compare_before' => [['value' => '4.2', 'label' => 'Before']],
    ]);

    $this->assertStringNotContainsString('<dl', $html);
    $this->assertStringNotContainsString('Response time', $html);
  }

  /**
   * Renders a saved compare paragraph as the anonymous user.
   *
   * @param array<string, mixed> $values
   *   Field values.
   *
   * @return string
   *   The HTML.
   */
  private function renderCompare(array $values): string {
    $paragraph = Paragraph::create(['type' => 'wg_compare_bundle'] + $values);
    $paragraph->save();
    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('paragraph')
      ->view($paragraph);
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

}
