<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\paragraphs\Entity\ParagraphsType;
use Drupal\user\Entity\Role;
use Drupal\user\RoleInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The spec paragraph renders one definition list, or nothing.
 *
 * Exercises the real path: shipped config, the paragraph__wg_spec_bundle
 * template and its preprocess hook, the component. Plan acceptance 4: three
 * rows give one <dl> with three dt/dd pairs; zero rows give no <dl>.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class SpecParagraphRenderTest extends KernelTestBase {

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
    // Paragraph view access follows the host; a standalone paragraph needs
    // the permission paragraphs checks for unpublished/unattached ones.
    Role::create(['id' => RoleInterface::ANONYMOUS_ID, 'label' => 'Anonymous'])
      ->grantPermission('access content')
      ->save();
  }

  /**
   * Three rows: one list, three pairs, title and note around it.
   */
  public function testThreeRowsRenderOneList(): void {
    $html = $this->renderSpec([
      ['term' => 'Founded', 'description' => '1998'],
      ['term' => 'Offices', 'description' => '14'],
      ['term' => 'People', 'description' => "About 2,000\nworldwide"],
    ], 'At a glance', 'Figures as of 2026.');

    $this->assertSame(1, substr_count($html, '<dl'));
    $this->assertSame(3, substr_count($html, '<dt'));
    $this->assertSame(3, substr_count($html, '<dd'));
    // Top level (no parent paragraph): directly under the page h1.
    $this->assertStringContainsString('<h2 class="apex-wg-definition-list__title">At a glance</h2>', $html);
    $this->assertStringContainsString('Figures as of 2026.', $html);
    $this->assertStringContainsString('About 2,000<br />', $html);
  }

  /**
   * Nested in another paragraph, the heading is one level further down.
   */
  public function testNestedSpecHeadingIsH3(): void {
    ParagraphsType::create(['id' => 'wg_test_wrapper', 'label' => 'Wrapper'])->save();
    $paragraph = Paragraph::create([
      'type' => 'wg_spec_bundle',
      'wg_content_spec_title' => 'At a glance',
      'wg_content_spec_items' => [['term' => 'Founded', 'description' => '1998']],
    ]);
    $wrapper = Paragraph::create(['type' => 'wg_test_wrapper']);
    $wrapper->save();
    $paragraph->setParentEntity($wrapper, 'wg_test_children');
    $paragraph->save();

    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('paragraph')
      ->view($paragraph);
    $html = (string) $this->container->get('renderer')->renderInIsolation($build);
    $this->assertStringContainsString('<h3 class="apex-wg-definition-list__title">At a glance</h3>', $html);
  }

  /**
   * No row: no list, no title, no empty chrome.
   */
  public function testNoRowsRenderNoList(): void {
    $html = $this->renderSpec([], 'At a glance', '');

    $this->assertStringNotContainsString('<dl', $html);
    $this->assertStringNotContainsString('At a glance', $html);
  }

  /**
   * Text is escaped, never interpreted.
   */
  public function testValuesAreEscaped(): void {
    $html = $this->renderSpec([
      ['term' => '<script>x</script>', 'description' => '<b>bold</b>'],
    ], '', '');

    $this->assertStringNotContainsString('<script>', $html);
    $this->assertStringNotContainsString('<b>bold', $html);
    $this->assertStringContainsString('&lt;b&gt;bold', $html);
  }

  /**
   * Renders a saved spec paragraph as the anonymous user.
   *
   * @param list<array{term: string, description: string}> $rows
   *   The rows.
   * @param string $title
   *   The title.
   * @param string $note
   *   The note.
   *
   * @return string
   *   The HTML.
   */
  private function renderSpec(array $rows, string $title, string $note): string {
    $paragraph = Paragraph::create([
      'type' => 'wg_spec_bundle',
      'wg_content_spec_title' => $title,
      'wg_content_spec_items' => $rows,
      'wg_content_spec_note' => $note,
    ]);
    $paragraph->save();

    $build = $this->container->get('entity_type.manager')
      ->getViewBuilder('paragraph')
      ->view($paragraph);
    return (string) $this->container->get('renderer')->renderInIsolation($build);
  }

}
