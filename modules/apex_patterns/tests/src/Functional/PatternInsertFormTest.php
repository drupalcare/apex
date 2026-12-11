<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Functional;

use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The node form's "APEX Patterns" control, without JavaScript.
 *
 * Goes RED when: the control shows without the permission; the non-JS
 * submit stops appending the tree to the Paragraphs widget state (its keys
 * `entity`, `display`, `mode`, `items_count` are Paragraphs internals, so a
 * Paragraphs update that changes them fails here); the insert is saved
 * before the node is; or the saved section loses its registry classes.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class PatternInsertFormTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'node',
    'field',
    'text',
    'link',
    'media',
    'entity_reference_revisions',
    'paragraphs',
    'field_group',
    'paragraphs_bundles',
    'apex_patterns',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The paragraphs field on the test content type.
   */
  private const FIELD = 'field_sections';

  /**
   * A ready pattern whose root type the field allows (no pictures).
   */
  private const PATTERN = 'pbp.simple.intro';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalCreateContentType(['type' => 'page']);
    FieldStorageConfig::create([
      'field_name' => self::FIELD,
      'entity_type' => 'node',
      'type' => 'entity_reference_revisions',
      'cardinality' => -1,
      'settings' => ['target_type' => 'paragraph'],
    ])->save();
    FieldConfig::create([
      'field_name' => self::FIELD,
      'entity_type' => 'node',
      'bundle' => 'page',
      'settings' => [
        'handler' => 'default:paragraph',
        'handler_settings' => [
          'target_bundles' => ['simple_bundle' => 'simple_bundle'],
          'negate' => 0,
        ],
      ],
    ])->save();
    $repository = $this->container->get('entity_display.repository');
    $repository->getFormDisplay('node', 'page')
      ->setComponent(self::FIELD, ['type' => 'paragraphs'])
      ->save();
    $repository->getViewDisplay('node', 'page')
      ->setComponent(self::FIELD, ['type' => 'entity_reference_revisions_entity_view'])
      ->save();
  }

  /**
   * Without the permission there is no control.
   */
  public function testNoControlWithoutPermission(): void {
    $node = $this->drupalCreateNode(['type' => 'page']);
    $this->drupalLogin($this->drupalCreateUser(['edit any page content']));
    $this->drupalGet($node->toUrl('edit-form'));
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->buttonNotExists('Insert pattern');
    $this->assertSession()->pageTextNotContains('APEX Patterns');
  }

  /**
   * Insert, then save: the section exists only after the node is saved.
   */
  public function testInsertWithoutJavascriptThenSave(): void {
    $node = $this->drupalCreateNode(['type' => 'page', 'title' => 'Host']);
    $this->drupalLogin($this->drupalCreateUser([
      'edit any page content',
      'insert apex patterns',
    ]));
    $this->drupalGet($node->toUrl('edit-form'));
    // The closed picker's summary carries the module's own name.
    $this->assertSession()->pageTextContains('APEX Patterns');
    $this->assertSession()->buttonExists('Insert pattern');
    $choice = 'apex_patterns_insert[' . self::FIELD . '][pattern]';

    // Nothing chosen: a form error, nothing added.
    $this->submitForm([], 'Insert pattern');
    $this->assertSession()->pageTextContains('Choose a pattern to insert.');

    $this->submitForm([$choice => self::PATTERN], 'Insert pattern');
    $this->assertSession()->pageTextContains('Pattern inserted.');
    // The rebuilt widget holds the new paragraph in edit mode.
    $this->assertSession()->fieldExists(self::FIELD . '[0][subform][pb_content_title][0][value]');
    $storage = $this->container->get('entity_type.manager')->getStorage('paragraph');
    $this->assertCount(0, $storage->loadMultiple(), 'Nothing is saved before the node.');

    $this->submitForm([], 'Save');
    $storage->resetCache();
    $paragraphs = $storage->loadMultiple();
    $this->assertCount(1, $paragraphs);
    $paragraph = reset($paragraphs);
    $this->assertSame('simple_bundle', $paragraph->bundle());
    $this->assertStringContainsString('pb-sl-text', (string) $paragraph->get('pb_display_css_classes')->value);
    $this->assertSame((string) $node->id(), (string) $paragraph->get('parent_id')->value);
  }

}
