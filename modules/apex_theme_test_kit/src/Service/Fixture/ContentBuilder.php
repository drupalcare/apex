<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Service\Fixture;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Generates the fixture content a theme sweep renders.
 *
 * The values are the point: the bugs live in a 60-character unbroken word, an
 * unsized title, a 4000px image, a reference whose target was deleted and an
 * empty field. Each node below carries one of those.
 *
 * @see docs/SCENARIO-MAP.md
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ContentBuilder implements ContentBuilderInterface {

  /**
   * A single unbroken token, long enough to overflow any sane container.
   *
   * The most common theme bug, invisible to fixtures of short words.
   */
  private const string LONG_WORD =
    'Pneumonoultramicroscopicsilicovolcanoconiosis0123456789';

  /**
   * Right-to-left text, present even on a monolingual site.
   *
   * A theme that never sets `unicode-bidi` or `direction` mangles this inside
   * an otherwise left-to-right page.
   */
  private const string RTL_TEXT = 'مرحبا بالعالم، هذا نص تجريبي للاتجاه';

  /**
   * Lines collected during a run.
   *
   * @var list<string>
   */
  private array $log = [];

  /**
   * Constructs the content builder.
   *
   * @param \Drupal\apex_theme_test_kit\Service\Fixture\FixtureBuilderInterface $fixture
   *   The fixture builder, for the bundle name and the text format.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\File\FileSystemInterface $fileSystem
   *   The file system.
   * @param \Drupal\Core\Session\AccountInterface $currentUser
   *   The current user, used as the node author.
   */
  public function __construct(
    private readonly FixtureBuilderInterface $fixture,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileSystemInterface $fileSystem,
    private readonly AccountInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function takeLog(): array {
    $log = $this->log;
    $this->log = [];
    return $log;
  }

  /**
   * Records a line for the caller to print.
   *
   * @param string $line
   *   The line.
   */
  private function say(string $line): void {
    $this->log[] = $line;
  }

  /**
   * {@inheritdoc}
   */
  public function buildNodes(): array {
    $created = [];
    $existing = [];
    $format = $this->fixture->defaultFormat();
    $terms = $this->termIds();
    $images = $this->ensureImages();

    foreach ($this->definitions($format, $terms, $images) as $title => $values) {
      if ($this->nodeByTitle($title) !== NULL) {
        $existing[] = $title;
        continue;
      }
      $node = $this->entityTypeManager->getStorage('node')->create([
        'type' => FixtureBuilderInterface::BUNDLE,
        'title' => $title,
        'uid' => $this->currentUser->id(),
        'status' => 1,
      ] + $this->onlyExistingFields($values));
      $node->save();
      $created[] = $title;
    }

    $this->breakTheBrokenReference();

    $this->say(sprintf(
      'content: %d created, %d already present',
      count($created),
      count($existing)
    ));

    return ['created' => $created, 'existing' => $existing];
  }

  /**
   * Returns the node definitions, keyed by title.
   *
   * @param string $format
   *   The text format id to use.
   * @param list<int> $terms
   *   Term ids available for reference.
   * @param array<string, int> $images
   *   File ids keyed by role: 'huge', 'tiny'.
   *
   * @return array<string, array<string, mixed>>
   *   Field values keyed by node title.
   */
  private function definitions(
    string $format,
    array $terms,
    array $images,
  ): array {
    $longTitle = 'A title of two hundred and fifty characters, which is the '
      . 'length nobody designs a heading for and precisely the length a real '
      . 'editor eventually pastes in, wrapping past every line the designer '
      . 'drew and into the element below it';

    return [
      'TK 01 - Every field populated' => [
        'tk_lbl_above' => 'Label shown above',
        'tk_lbl_inline' => 'Label shown inline',
        'tk_lbl_hidden' => 'Label hidden entirely',
        'tk_lbl_vishid' => 'Label visually hidden, still announced',
        'tk_string' => 'A single string value',
        'tk_string_multi' => ['First', 'Second', 'Third'],
        'tk_string_unlim' => ['One', 'Two', 'Three', 'Four', 'Five'],
        'tk_string_long' => "A plain long string.\nWith a second line.",
        'tk_text' => ['value' => '<em>Formatted</em> text.', 'format' => $format],
        'tk_text_long' => [
          'value' => $this->richBody(),
          'format' => $format,
        ],
        'tk_int' => 42,
        'tk_decimal' => '3.14',
        'tk_float' => 2.718,
        'tk_bool' => 1,
        'tk_email' => 'editor@example.com',
        'tk_link' => ['uri' => 'https://www.drupal.org', 'title' => 'Drupal'],
        'tk_link_multi' => [
          ['uri' => 'https://example.com/one', 'title' => 'Link one'],
          ['uri' => 'internal:/', 'title' => 'Internal link'],
          ['uri' => 'mailto:hello@example.com', 'title' => 'Mail link'],
        ],
        'tk_date' => '2026-09-13',
        'tk_timestamp' => 1789000000,
        'tk_list_string' => 'alpha',
        'tk_list_int' => 2,
        'tk_list_float' => '1.5',
        'tk_image' => $this->imageValue($images, 'tiny', 'A small image'),
        'tk_image_multi' => array_values(array_filter([
          $this->imageValue($images, 'tiny', 'Small'),
          $this->imageValue($images, 'huge', 'Very wide'),
        ])),
        'tk_ref_term' => array_slice($terms, 0, 3),
        'tk_ref_user' => 1,
      ],

      'TK 02 - Every field empty' => [],

      'TK 03 - ' . self::LONG_WORD => [
        'tk_string' => self::LONG_WORD,
        'tk_string_long' => self::LONG_WORD . ' ' . self::LONG_WORD,
        'tk_text_long' => [
          'value' => '<p>' . self::LONG_WORD . '</p>',
          'format' => $format,
        ],
        'tk_link' => [
          'uri' => 'https://example.com/' . self::LONG_WORD,
          'title' => self::LONG_WORD,
        ],
      ],

      'TK 04 - ' . $longTitle => [
        'tk_string' => 'The title is the scenario here.',
      ],

      'TK 05 - Right-to-left, emoji and entities' => [
        'tk_string' => self::RTL_TEXT,
        'tk_string_multi' => ['Emoji: rocket and flame', 'Entities: & < > "'],
        'tk_text_long' => [
          'value' => '<p dir="rtl" lang="ar">' . self::RTL_TEXT . '</p>'
            . '<p>Entities: &amp; &lt; &gt; &quot; &nbsp; &copy; &mdash;</p>',
          'format' => $format,
        ],
      ],

      'TK 06 - Escaping: the field contains markup' => [
        // If any of this renders as live markup rather than text, that is a
        // security finding, not a cosmetic one.
        'tk_string' => '<script>alert(1)</script>',
        'tk_string_long' => '<img src=x onerror=alert(1)>',
      ],

      'TK 07 - A very wide image' => [
        'tk_image' => $this->imageValue($images, 'huge', 'Four thousand wide'),
      ],

      'TK 08 - Broken entity reference' => [
        // Filled now, target deleted afterwards. See breakTheBrokenReference().
        'tk_string' => 'The reference below points at a deleted node.',
      ],

      'TK 09 - Long body for measure and rhythm' => [
        'tk_text_long' => [
          'value' => $this->longBody(),
          'format' => $format,
        ],
      ],
    ];
  }

  /**
   * Returns a body exercising the text-format output scenarios.
   *
   * @return string
   *   The markup.
   */
  private function richBody(): string {
    return <<<'HTML'
<h2>Heading level two</h2>
<p>A paragraph with <strong>bold</strong>, <em>italic</em>, <code>inline
code</code>, an <abbr title="Abbreviation">abbr</abbr> and a
<mark>highlight</mark>.</p>
<h3>Heading level three</h3>
<ul><li>Unordered one</li><li>Unordered two<ul><li>Nested</li></ul></li></ul>
<ol><li>Ordered one</li><li>Ordered two</li></ol>
<dl><dt>Term</dt><dd>Definition</dd></dl>
<blockquote><p>A block quotation, which themes style and then forget.</p>
</blockquote>
<pre><code>a preformatted block
  that preserves    spacing</code></pre>
<table>
  <caption>A table with a caption, a header and a spanning cell</caption>
  <thead><tr><th>Column A</th><th>Column B</th><th class="priority-low">Low
  priority</th></tr></thead>
  <tbody>
    <tr><td>One</td><td>Two</td><td class="priority-low">Three</td></tr>
    <tr><td colspan="3">A cell spanning all three columns</td></tr>
  </tbody>
</table>
<details><summary>A collapsed details element</summary>
<p>Content revealed on open.</p></details>
<figure><img src="/core/misc/druplicon.png" alt="Druplicon" width="88"
height="100"><figcaption>A figure with a caption.</figcaption></figure>
<hr>
<p>After a horizontal rule. Water is H<sub>2</sub>O and two squared is 2<sup>2</sup>.</p>
HTML;
  }

  /**
   * Returns a long body, for measure, rhythm and sticky-header interaction.
   *
   * @return string
   *   The markup.
   */
  private function longBody(): string {
    $sentence = 'This sentence exists to give the theme enough continuous '
      . 'prose to reveal its measure, its line height and its vertical '
      . 'rhythm over a realistic reading length. ';
    $paragraph = '<p>' . str_repeat($sentence, 6) . '</p>';

    return str_repeat($paragraph, 25);
  }

  /**
   * Creates the fixture images once and returns their file ids.
   *
   * Generated rather than shipped, so the module carries no binaries. A
   * 4000px and a 16px image break most `max-width` and intrinsic-size
   * assumptions.
   *
   * @return array<string, int>
   *   File ids keyed by role.
   */
  private function ensureImages(): array {
    if (!function_exists('imagecreatetruecolor')) {
      $this->say('images: SKIPPED, the GD extension is not available');
      return [];
    }

    $wanted = ['huge' => [4000, 1200], 'tiny' => [16, 16]];
    $ids = [];
    $directory = 'public://apex-theme-test-kit';
    $this->fileSystem->prepareDirectory(
      $directory,
      FileSystemInterface::CREATE_DIRECTORY | FileSystemInterface::MODIFY_PERMISSIONS
    );

    foreach ($wanted as $role => [$width, $height]) {
      $uri = $directory . '/tk-' . $role . '.png';
      $existing = $this->entityTypeManager->getStorage('file')
        ->loadByProperties(['uri' => $uri]);
      if ($existing !== []) {
        $ids[$role] = (int) reset($existing)->id();
        continue;
      }

      $image = imagecreatetruecolor($width, $height);
      if ($image === FALSE) {
        continue;
      }
      $background = imagecolorallocate($image, 32, 78, 96);
      $foreground = imagecolorallocate($image, 236, 244, 247);
      imagefilledrectangle($image, 0, 0, $width, $height, $background);
      imagerectangle($image, 0, 0, $width - 1, $height - 1, $foreground);
      $temporary = $this->fileSystem->tempnam('temporary://', 'tk_');
      imagepng($image, $temporary);
      // No imagedestroy(): deprecated on PHP 8, where GD returns a GdImage
      // object released when it falls out of scope.
      unset($image);

      $destination = $this->fileSystem->move(
        $temporary,
        $uri,
        FileExists::Replace
      );
      $file = $this->entityTypeManager->getStorage('file')->create([
        'uri' => $destination,
        'status' => 1,
      ]);
      $file->save();
      $ids[$role] = (int) $file->id();
    }

    $this->say(sprintf('images: %d available', count($ids)));

    return $ids;
  }

  /**
   * Returns an image field value, or NULL when the file is unavailable.
   *
   * @param array<string, int> $images
   *   File ids keyed by role.
   * @param string $role
   *   The role wanted.
   * @param string $alt
   *   The alt text.
   *
   * @return array<string, mixed>|null
   *   The field value, or NULL.
   */
  private function imageValue(
    array $images,
    string $role,
    string $alt,
  ): ?array {
    if (!isset($images[$role])) {
      return NULL;
    }

    return ['target_id' => $images[$role], 'alt' => $alt];
  }

  /**
   * Returns the fixture's term ids.
   *
   * @return list<int>
   *   Term ids.
   */
  private function termIds(): array {
    $terms = $this->entityTypeManager->getStorage('taxonomy_term')
      ->loadByProperties(['vid' => FixtureBuilderInterface::VOCABULARY]);

    return array_values(array_map(
      static fn($term): int => (int) $term->id(),
      $terms
    ));
  }

  /**
   * Loads a fixture node by its exact title.
   *
   * @param string $title
   *   The title.
   *
   * @return \Drupal\node\NodeInterface|null
   *   The node, or NULL.
   */
  private function nodeByTitle(string $title) {
    $matches = $this->entityTypeManager->getStorage('node')
      ->loadByProperties([
        'type' => FixtureBuilderInterface::BUNDLE,
        'title' => $title,
      ]);

    return $matches === [] ? NULL : reset($matches);
  }

  /**
   * Drops field values the site does not actually have.
   *
   * The field set adapts to the site, so the content must too: naming a field
   * that was skipped would throw rather than degrade.
   *
   * @param array<string, mixed> $values
   *   The proposed field values.
   *
   * @return array<string, mixed>
   *   The values whose fields exist on the bundle.
   */
  private function onlyExistingFields(array $values): array {
    $storage = $this->entityTypeManager->getStorage('field_config');
    $kept = [];
    foreach ($values as $name => $value) {
      if ($value === NULL || $value === []) {
        continue;
      }
      $id = 'node.' . FixtureBuilderInterface::BUNDLE . '.' . $name;
      if ($storage->load($id) !== NULL) {
        $kept[$name] = $value;
      }
    }

    return $kept;
  }

  /**
   * Points a reference at a node, then deletes the target.
   *
   * A dangling reference is a rich source of theme bugs: a theme must degrade
   * to nothing or a clear placeholder, never print a bare entity id or fatal.
   */
  private function breakTheBrokenReference(): void {
    $host = $this->nodeByTitle('TK 08 - Broken entity reference');
    if ($host === NULL || !$host->hasField('tk_ref_broken')) {
      return;
    }
    if (!$host->get('tk_ref_broken')->isEmpty()) {
      return;
    }

    $storage = $this->entityTypeManager->getStorage('node');
    $victim = $storage->create([
      'type' => FixtureBuilderInterface::BUNDLE,
      'title' => 'TK 08 target - deleted on purpose',
      'uid' => $this->currentUser->id(),
      'status' => 1,
    ]);
    $victim->save();
    $victimId = (int) $victim->id();

    $host->set('tk_ref_broken', ['target_id' => $victimId]);
    $host->save();

    $storage->delete([$victim]);
    $this->say(sprintf(
      'broken reference: node %d referenced, then deleted',
      $victimId
    ));
  }

}
