<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Functional;

use Drupal\editor\Entity\Editor;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Yaml\Yaml;

/**
 * The "Add / Remove APEX styles" action through the admin UI.
 *
 * Access is core's own `administer filters`, a GET only asks, and the round
 * trip from the format form's link to the confirm form and back leaves both
 * config objects exactly as they were.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_form')]
#[RunTestsInSeparateProcesses]
final class ApexStylesActionTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'apex_form',
    'file',
    'filter',
    'editor',
    'editor_test',
    'ckeditor5',
    'node',
    'text',
    'field',
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * The confirm form for adding, on Basic HTML.
   */
  private const ADD_PATH = 'admin/config/content/formats/manage/basic_html/apex-styles/add';

  /**
   * The confirm form for removing, on Basic HTML.
   */
  private const REMOVE_PATH = 'admin/config/content/formats/manage/basic_html/apex-styles/remove';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $dir = $this->root . '/core/profiles/standard/config/install/';
    foreach (['basic_html', 'full_html'] as $format) {
      FilterFormat::create(Yaml::parseFile($dir . 'filter.format.' . $format . '.yml'))->save();
      Editor::create(Yaml::parseFile($dir . 'editor.editor.' . $format . '.yml'))->save();
    }
    FilterFormat::create(Yaml::parseFile($dir . 'filter.format.restricted_html.yml'))->save();
  }

  /**
   * Without `administer filters` both confirm forms are refused.
   */
  public function testWithoutAdministerFiltersIsForbidden(): void {
    $this->drupalLogin($this->drupalCreateUser(['access administration pages']));
    $this->drupalGet(self::ADD_PATH);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet(self::REMOVE_PATH);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * A format whose editor is not CKEditor 5 is refused by the route.
   */
  public function testANonCkeditor5FormatIsForbidden(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer filters']));
    $this->drupalGet(self::ADD_PATH);
    $this->assertSession()->statusCodeEquals(200);

    Editor::load('basic_html')->delete();
    Editor::create(['format' => 'basic_html', 'editor' => 'unicorn'])->save();
    $this->drupalGet(self::ADD_PATH);
    $this->assertSession()->statusCodeEquals(403);
    $this->drupalGet(self::REMOVE_PATH);
    $this->assertSession()->statusCodeEquals(403);
  }

  /**
   * The Remove question warns about placed icons, with a count.
   *
   * Two nodes hold an icon in Basic HTML, one holds an icon in Full HTML and
   * one holds no icon: only the first two count for Basic HTML.
   */
  public function testRemoveWarnsAboutPlacedIconsWithACount(): void {
    NodeType::create(['type' => 'page', 'name' => 'Page'])->save();
    FieldStorageConfig::create(['field_name' => 'field_notes', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    FieldConfig::create(['field_name' => 'field_notes', 'entity_type' => 'node', 'bundle' => 'page', 'label' => 'Notes'])->save();
    $notes = [
      ['<p>Call <apex-icon name="call"></apex-icon></p>', 'basic_html'],
      ['<p><apex-icon name="home"></apex-icon> Home</p>', 'basic_html'],
      ['<p><apex-icon name="mail"></apex-icon></p>', 'full_html'],
      ['<p>No icon.</p>', 'basic_html'],
    ];
    foreach ($notes as $i => [$value, $format]) {
      Node::create(['type' => 'page', 'title' => "Note $i", 'field_notes' => ['value' => $value, 'format' => $format]])->save();
    }

    $this->drupalLogin($this->drupalCreateUser(['administer filters']));
    $this->drupalGet(self::REMOVE_PATH);
    $this->assertSession()->pageTextContains('Icons already placed in text using this format will stop showing, and may be removed the next time that text is edited: 2 content items using this format currently contain an icon.');

    // Control: the Add question carries no such warning.
    $this->drupalGet(self::ADD_PATH);
    $this->assertSession()->pageTextNotContains('Icons already placed');
  }

  /**
   * Confirming with nothing to do says so and changes nothing.
   */
  public function testNothingToRemoveIsNotReportedAsSuccess(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer filters']));
    $before = $this->snapshot();
    $this->drupalGet(self::REMOVE_PATH);
    $this->submitForm([], 'Remove APEX styles');
    $this->assertSession()->statusMessageContains('There are no APEX styles or icons to remove from Basic HTML; nothing was changed.', 'warning');
    $this->assertSession()->statusMessageNotContains('were removed');
    $this->assertSame($before, $this->snapshot());
  }

  /**
   * A GET on either confirm form changes nothing; other formats do not match.
   */
  public function testGetChangesNothing(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer filters']));
    $before = $this->snapshot();

    $this->drupalGet(self::ADD_PATH);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->buttonExists('Add APEX styles');
    $this->drupalGet(self::REMOVE_PATH);
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame($before, $this->snapshot());

    $this->drupalGet('admin/config/content/formats/manage/restricted_html/apex-styles/add');
    $this->assertSession()->statusCodeEquals(404);
  }

  /**
   * Add then Remove from the format form restores the config exactly.
   */
  public function testAddRemoveRoundTrip(): void {
    $this->drupalLogin($this->drupalCreateUser(['administer filters']));
    $before = $this->snapshot();

    $this->drupalGet('admin/config/content/formats/manage/basic_html');
    $this->assertSession()->linkNotExists('Remove APEX styles');
    $this->clickLink('Add APEX styles');
    $this->assertSession()->addressEquals(self::ADD_PATH);
    $this->submitForm([], 'Add APEX styles');
    $this->assertSession()->statusMessageContains('The APEX styles and icons were added to Basic HTML.', 'status');
    $this->assertSession()->addressEquals('admin/config/content/formats/manage/basic_html');

    $added = $this->snapshot();
    $this->assertNotSame($before, $added);
    $this->assertContains('style', $added['editor']['settings']['toolbar']['items']);
    $this->assertSession()->linkNotExists('Add APEX styles');

    // A second Add from the confirm page reports that nothing was missing.
    $this->drupalGet(self::ADD_PATH);
    $this->submitForm([], 'Add APEX styles');
    $this->assertSession()->statusMessageContains('Basic HTML already has every APEX style and the icons; nothing was changed.', 'warning');
    $this->assertSame($added, $this->snapshot());
    $this->drupalGet('admin/config/content/formats/manage/basic_html');

    $this->clickLink('Remove APEX styles');
    $this->assertSession()->addressEquals(self::REMOVE_PATH);
    $this->submitForm([], 'Remove APEX styles');
    $this->assertSession()->statusMessageContains('The APEX styles and icons were removed from Basic HTML.', 'status');
    $this->assertSame($before, $this->snapshot());
  }

  /**
   * Basic HTML's stored editor and format config, raw.
   *
   * @return array{editor: array<string, mixed>, format: array<string, mixed>}
   *   The raw config data.
   */
  private function snapshot(): array {
    $factory = $this->container->get('config.factory');
    $factory->reset();
    return [
      'editor' => $factory->get('editor.editor.basic_html')->getRawData(),
      'format' => $factory->get('filter.format.basic_html')->getRawData(),
    ];
  }

}
