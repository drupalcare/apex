<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\FunctionalJavascript;

use Drupal\Core\Entity\Entity\EntityViewDisplay;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\Tests\apex\FunctionalJavascript\ApexThemeWebDriverTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Scrolling moves aria-current="location" through the on-this-page links.
 *
 * Plan acceptance 5 (browser half), under apex_theme, where the scroll-spy
 * behavior is attached. The sections are real paragraphs_bundles sections,
 * so the ids the links point at are the ones PB writes, not test fixtures.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_widgets')]
#[RunTestsInSeparateProcesses]
final class OnThisPageScrollSpyTest extends ApexThemeWebDriverTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'node',
    'block',
    'paragraphs',
    'paragraphs_bundles',
    'apex_widgets',
  ];

  /**
   * The section titles, in page order.
   */
  private const TITLES = ['Overview', 'Approach', 'Results', 'Next steps'];

  /**
   * The current link follows the section in view; links work as anchors.
   */
  public function testCurrentLinkFollowsScroll(): void {
    $node = $this->createPage();
    $this->drupalPlaceBlock('wg_on_this_page', [
      'label' => 'Contents',
      'region' => 'content',
    ]);
    $this->getSession()->resizeWindow(1024, 700);
    $this->drupalGet('node/' . $node->id());

    $session = $this->assertSession();
    $session->elementExists('css', 'nav.apex-wg-on-this-page[aria-labelledby] .apex-wg-on-this-page__title');
    $links = $this->getSession()->getPage()->findAll('css', '.apex-wg-on-this-page__link');
    $this->assertCount(count(self::TITLES), $links);
    // Every link points at an element that exists on the page.
    foreach ($links as $link) {
      $id = substr((string) $link->getAttribute('href'), 1);
      $session->elementExists('css', '#' . $id);
    }

    // Under apex_theme the scroll-spy script is on the page.
    $session->elementExists('css', 'script[src*="apex_widgets/js/on-this-page.js"]');

    // Each section scrolled to the top becomes the one current link.
    foreach ([0 => 'Overview', 2 => 'Results', 1 => 'Approach'] as $index => $title) {
      $this->scrollToSection($links[$index]->getAttribute('href'));
      $this->assertTrue($this->getSession()->wait(
        5000,
        'document.querySelector(\'.apex-wg-on-this-page__link[aria-current="location"]\')?.textContent.trim() === ' . json_encode($title),
      ), sprintf('aria-current did not move to "%s"; it is on "%s".', $title, $this->currentLabel()));
      $this->assertCount(1, $this->getSession()->getPage()->findAll('css', '[aria-current="location"]'));
    }
  }

  /**
   * Scrolls the section a fragment link points at to the top of the view.
   *
   * @param string|null $href
   *   The link's href, "#<id>".
   */
  private function scrollToSection(?string $href): void {
    $id = substr((string) $href, 1);
    $this->getSession()->executeScript(
      'document.getElementById(' . json_encode($id) . ').scrollIntoView({block: "start"});'
    );
  }

  /**
   * The label of the link currently marked.
   *
   * @return string
   *   The link text, or '' when none is marked.
   */
  private function currentLabel(): string {
    $current = $this->getSession()->getPage()
      ->find('css', '.apex-wg-on-this-page__link[aria-current="location"]');
    return $current === NULL ? '' : trim($current->getText());
  }

  /**
   * Creates a page whose sections are tall PB simple_bundle paragraphs.
   *
   * @return \Drupal\node\Entity\Node
   *   The saved, published page.
   */
  private function createPage(): Node {
    $this->drupalCreateContentType(['type' => 'page', 'name' => 'Page']);
    FieldStorageConfig::create([
      'field_name' => 'field_sections',
      'entity_type' => 'node',
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ])->save();
    FieldConfig::create([
      'field_name' => 'field_sections',
      'entity_type' => 'node',
      'bundle' => 'page',
    ])->save();
    EntityViewDisplay::load('node.page.default')
      ->setComponent('field_sections', ['type' => 'entity_reference_revisions_entity_view'])
      ->save();

    $sections = [];
    // Tall sections, so only one can sit at the top of the viewport.
    $body = str_repeat("A paragraph of section text.\n\n", 40);
    foreach (self::TITLES as $title) {
      $paragraph = Paragraph::create([
        'type' => 'simple_bundle',
        'pb_content_title' => $title,
        'pb_content_body' => ['value' => $body, 'format' => 'plain_text'],
      ]);
      $paragraph->save();
      $sections[] = $paragraph;
    }

    $node = Node::create([
      'type' => 'page',
      'title' => 'A long page',
      'status' => TRUE,
      'field_sections' => $sections,
    ]);
    $node->save();
    return $node;
  }

}
