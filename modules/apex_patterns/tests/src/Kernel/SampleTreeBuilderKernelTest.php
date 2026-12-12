<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Kernel;

use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Sample\SampleContentInterface;
use Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface;
use Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\File\FileExists;
use Drupal\Core\File\FileSystemInterface;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Every available registry pattern renders as an UNSAVED sample tree.
 *
 * The pattern library (plan PLAN-apex-patterns-library-technical-2026-10-19,
 * section 4 option b, section 16 design A) renders real Paragraphs Bundles
 * markup from SampleTreeBuilder without writing a row. For EVERY pattern this
 * site can show, it goes RED when: building or rendering throws or raises a
 * PHP warning; a sample string at any depth is missing from the markup
 * (minus the `unprinted_fields` of data/samples.json); a sample image is not
 * rendered; a DOM id repeats, still derives from 0, or an id reference
 * (aria-controls, aria-labelledby, aria-describedby, for, href="#") points at
 * nothing; a paragraph, media or file row is written; a global style field is
 * set (other than the registry classes on the root); or a node of the tree is
 * not new.
 *
 * The sample images stand in for the module's installed files: the module
 * ships none yet (needs the lead), so setUp() places a core test image under
 * each declared name, as permanent files, the way hook_install() will.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
#[RunTestsInSeparateProcesses]
final class SampleTreeBuilderKernelTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'file',
    'image',
    'breakpoint',
    'responsive_image',
    'link',
    'link_attributes',
    'options',
    'datetime',
    'datetime_range',
    'path',
    'path_alias',
    'menu_ui',
    'views',
    'viewsreference',
    'media',
    'media_library',
    'block',
    'node',
    'entity_reference_revisions',
    'paragraphs',
    'field_group',
    'paragraphs_bundles',
    'paragraph_bundle_3d_carousel',
    'paragraph_bundle_3d_flip_box',
    'paragraph_bundle_accordion',
    'paragraph_bundle_alert',
    'paragraph_bundle_block',
    'paragraph_bundle_card',
    'paragraph_bundle_carousel',
    'paragraph_bundle_grid',
    'paragraph_bundle_hero',
    'paragraph_bundle_icon',
    'paragraph_bundle_image',
    'paragraph_bundle_image_background',
    'paragraph_bundle_image_grid',
    'paragraph_bundle_image_overlay',
    'paragraph_bundle_layout',
    'paragraph_bundle_link',
    'paragraph_bundle_modal',
    'paragraph_bundle_node_reference',
    'paragraph_bundle_parallax',
    'paragraph_bundle_slideshow',
    'paragraph_bundle_tabs',
    'paragraph_bundle_views',
    'apex',
    'apex_widgets',
    'apex_patterns',
  ];

  /**
   * PHP warnings and notices raised while building or rendering.
   *
   * @var list<string>
   */
  private array $warnings = [];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('file');
    $this->installEntitySchema('media');
    $this->installEntitySchema('paragraph');
    $this->installEntitySchema('path_alias');
    $this->installSchema('file', ['file_usage']);
    $this->installConfig(['system', 'user', 'filter', 'image', 'media']);
    $this->container->get('config.installer')->installOptionalConfig();

    // Uid 1 is the super user; the test user is a second, ordinary account
    // that holds what the library routes require of a viewer.
    $this->createUser();
    $this->setCurrentUser($this->createUser(['view media']));

    $fileSystem = $this->container->get('file_system');
    $directory = SampleContentInterface::SAMPLE_DIRECTORY;
    $fileSystem->prepareDirectory($directory, FileSystemInterface::CREATE_DIRECTORY);
    foreach ($this->container->get(SampleContentInterface::class)->declaredImages() as $image) {
      $uri = $fileSystem->copy($this->root . '/core/tests/fixtures/files/image-test.jpg', $directory . '/' . $image['file'], FileExists::Replace);
      File::create(['uri' => $uri, 'status' => 1])->save();
    }
  }

  /**
   * Identity guard: the code under test is the module beside this test file.
   *
   * The worktree's core/ and vendor/ are symlinks into another checkout, so
   * module discovery could resolve to that checkout's copy instead.
   */
  public function testModuleUnderTestIsBesideThisFile(): void {
    $path = $this->container->get('extension.list.module')->getPath('apex_patterns');
    self::assertSame(
      realpath(dirname(__DIR__, 3)),
      realpath($this->root . '/' . $path),
      'apex_patterns was discovered from the same tree as this test.',
    );
  }

  /**
   * Every available pattern builds and renders unsaved, complete and clean.
   */
  public function testEveryAvailablePatternRendersUnsaved(): void {
    $registry = $this->container->get(PatternRegistryInterface::class);
    $availability = $this->container->get(PatternAvailabilityInterface::class);
    $unprinted = $this->container->get(SampleContentInterface::class)->unprintedFields();

    $before = $this->rowCounts();
    $problems = [];
    $skipped = [];
    $rendered = 0;
    $pageIds = [];
    foreach ($registry->patterns() as $pattern) {
      $id = $pattern['id'];
      if (!$availability->check($pattern)['available']) {
        $skipped[] = $id;
        continue;
      }
      try {
        $root = $this->build($pattern);
        $html = $this->renderSamples([$root]);
      }
      catch (\Throwable $e) {
        $problems[] = $id . ': ' . get_class($e) . ': ' . $e->getMessage();
        continue;
      }
      $rendered++;
      foreach ($this->treeProblems($root, $pattern) as $problem) {
        $problems[] = $id . ': ' . $problem;
      }
      foreach ($this->missingStrings($root, $html, $unprinted) as $missing) {
        $problems[] = $id . ': sample text not printed: ' . $missing;
      }
      foreach ($this->missingImages($root, $html) as $missing) {
        $problems[] = $id . ': sample image not rendered: ' . $missing;
      }
      foreach ($this->idProblems($html) as $problem) {
        $problems[] = $id . ': ' . $problem;
      }
      foreach ($this->domIds($html) as $domId) {
        $pageIds[] = $domId;
      }
    }

    self::assertSame($before, $this->rowCounts(), 'Rendering every pattern wrote no paragraph, media or file row.');
    self::assertSame([], $problems, "Patterns that do not render cleanly unsaved:\n" . implode("\n", $problems));
    self::assertSame([], $this->warnings, 'No PHP warning while building or rendering.');
    // Control: the walk reached the registry and this site can show most of
    // it. The only patterns skipped are those whose tree uses a webform
    // paragraph (webform is not enabled in this test), worked out from the
    // registry so a renamed pattern cannot leave a stale id here.
    $needsWebform = [];
    foreach ($registry->patterns() as $pattern) {
      if (str_contains((string) json_encode($pattern['tree'] ?? []), '"webform_bundle"')) {
        $needsWebform[] = $pattern['id'];
      }
    }
    self::assertNotSame([], $needsWebform, 'The registry has a webform pattern to skip (control).');
    self::assertSame($needsWebform, $skipped, 'Patterns skipped as unavailable.');
    self::assertGreaterThanOrEqual(50, $rendered, 'Control: dozens of patterns rendered.');
    // One counter per response: ids are unique across every pattern rendered.
    self::assertSame([], $this->duplicates($pageIds), 'DOM ids are unique across the whole page.');
  }

  /**
   * The same pattern twice on one page still has unique ids (SHOULD-3).
   */
  public function testSamePatternTwiceOnOnePageHasUniqueIds(): void {
    $pattern = $this->container->get(PatternRegistryInterface::class)->pattern('pbp.tabs.text-top');
    self::assertIsArray($pattern);
    $html = $this->renderSamples([$this->build($pattern), $this->build($pattern)]);
    $ids = $this->domIds($html);
    self::assertNotEmpty($ids, 'Control: the page carries ids.');
    self::assertSame([], $this->idProblems($html), 'Two copies of one pattern: ids unique and every reference resolves.');
    self::assertSame([], $this->warnings);
  }

  /**
   * Control: without temporary ids the id check goes red (the E0 defect).
   */
  public function testControlWithoutTemporaryIdsTheIdsCollide(): void {
    $pattern = $this->container->get(PatternRegistryInterface::class)->pattern('pbp.card.trio');
    self::assertIsArray($pattern);
    $root = $this->build($pattern);
    foreach ($this->paragraphs($root) as $paragraph) {
      $paragraph->set('id', NULL);
    }
    $html = $this->renderSamples([$root]);
    self::assertNotSame([], $this->idProblems($html), 'Unsaved siblings with no id collide, so the check can fail.');
  }

  /**
   * A sample is never saved: the presave guard refuses it (SHOULD-2).
   *
   * Without SampleSaveGuardHooks the save succeeds and inserts rows with
   * negative ids, and this test goes red.
   */
  public function testSavingSampleIsRefused(): void {
    $pattern = $this->container->get(PatternRegistryInterface::class)->pattern('pbp.hero.centered');
    self::assertIsArray($pattern);
    $root = $this->build($pattern);
    $before = $this->rowCounts();
    $refused = NULL;
    try {
      $root->save();
    }
    catch (EntityStorageException $e) {
      // Core wraps a presave exception; the guard's own is the previous one.
      $refused = $e->getPrevious() instanceof \LogicException ? $e->getPrevious()->getMessage() : NULL;
    }
    self::assertNotNull($refused, 'Saving a sample paragraph throws.');
    self::assertStringContainsString('pattern-library sample', (string) $refused);
    self::assertSame($before, $this->rowCounts(), 'No row was written.');
  }

  /**
   * Each unprinted field is still unprinted, and only that field.
   *
   * RED when Paragraphs Bundles starts printing one: then it must leave
   * `unprinted_fields` in data/samples.json. Control: a printed field of the
   * same paragraph shows its marker, so an empty render cannot pass.
   */
  public function testUnprintedFieldsAreStillUnprinted(): void {
    $unprinted = $this->container->get(SampleContentInterface::class)->unprintedFields();
    self::assertNotEmpty($unprinted, 'Control: the list has entries.');
    $registry = $this->container->get(PatternRegistryInterface::class);
    $availability = $this->container->get(PatternAvailabilityInterface::class);
    $checked = [];
    $marker = 0;
    foreach (array_keys($unprinted) as $key) {
      [$bundle, $field] = explode('.', $key, 2);
      foreach ($registry->patterns() as $pattern) {
        if (!$availability->check($pattern)['available']) {
          continue;
        }
        $root = $this->build($pattern);
        $targets = array_filter($this->paragraphs($root), static fn (ParagraphInterface $p): bool => $p->bundle() === $bundle && !$p->get($field)->isEmpty());
        if ($targets === []) {
          continue;
        }
        $hidden = [];
        $shown = [];
        $printedInButtonMode = [];
        foreach ($targets as $paragraph) {
          // A card in button mode prints its link label as the button (PB
          // 728fb7c), so the label is printed there: assert that instead.
          if ($paragraph->hasField('pb_display_card_link_mode') && (string) ($paragraph->get('pb_display_card_link_mode')->value ?? '') === 'button') {
            $item = $paragraph->get($field)->first()->getValue();
            $item['title'] = $printedInButtonMode[] = 'ButtonLabel' . ++$marker;
            $paragraph->set($field, [$item]);
            continue;
          }
          $item = $paragraph->get($field)->first()->getValue();
          $item['title'] = $hidden[] = 'UnprintedMarker' . ++$marker;
          $paragraph->set($field, [$item]);
          if ($paragraph->hasField('pb_content_title')) {
            $paragraph->set('pb_content_title', $shown[] = 'PrintedMarker' . ++$marker);
          }
        }
        $html = $this->renderSamples([$root]);
        foreach ($hidden as $text) {
          self::assertStringNotContainsString($text, $html, $key . ' is printed now in ' . $pattern['id'] . ': remove it from unprinted_fields.');
        }
        self::assertNotEmpty(array_merge($shown, $printedInButtonMode));
        foreach ($shown as $text) {
          self::assertStringContainsString($text, $html, 'Control: a printed field of the same paragraph is in the markup.');
        }
        foreach ($printedInButtonMode as $text) {
          self::assertStringContainsString($text, $html, $key . ' is printed as the button in button mode in ' . $pattern['id'] . '.');
        }
        $checked[] = $pattern['id'];
      }
    }
    self::assertNotEmpty($checked, 'Control: some pattern uses each unprinted field.');
  }

  /**
   * Builds one pattern, recording PHP warnings.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return \Drupal\paragraphs\ParagraphInterface
   *   The unsaved root.
   */
  private function build(array $pattern): ParagraphInterface {
    return $this->capturingWarnings(fn () => $this->container->get(SampleTreeBuilderInterface::class)->build($pattern));
  }

  /**
   * Renders roots together, as one page would, recording PHP warnings.
   *
   * @param list<\Drupal\paragraphs\ParagraphInterface> $roots
   *   The unsaved roots.
   *
   * @return string
   *   Markup.
   */
  private function renderSamples(array $roots): string {
    $viewBuilder = $this->container->get('entity_type.manager')->getViewBuilder('paragraph');
    $build = [];
    foreach ($roots as $i => $root) {
      $build['sample_' . $i] = $viewBuilder->view($root, 'default');
    }
    // By reference: the renderer writes the bubbled #attached back into it.
    $markup = (string) $this->capturingWarnings(function () use (&$build) {
      return $this->container->get('renderer')->renderInIsolation($build);
    });
    // Some bundles paint their picture from CSS that Paragraphs Bundles adds
    // to the page head while the paragraph has no generated stylesheet file
    // (the parallax background: PbPreprocessHook::attachDynamicCss()). That
    // CSS is part of what the visitor gets, so it counts as rendered here.
    foreach ($build['#attached']['html_head'] ?? [] as $head) {
      $markup .= "\n" . (string) ($head[0]['#value'] ?? '');
    }
    return $markup;
  }

  /**
   * Runs a callable and records any PHP warning or notice it raises.
   *
   * @param callable $callback
   *   The work.
   *
   * @return mixed
   *   The callable's result.
   */
  private function capturingWarnings(callable $callback): mixed {
    set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
      // An @-suppressed error (Twig's compiled-template probe) is not one.
      if ((error_reporting() & $severity) === 0) {
        return FALSE;
      }
      $this->warnings[] = sprintf('%s at %s:%d', $message, $file, $line);
      return TRUE;
    }, E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE);
    try {
      return $callback();
    }
    finally {
      restore_error_handler();
    }
  }

  /**
   * Every paragraph of a tree, root first.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   The root.
   *
   * @return list<\Drupal\paragraphs\ParagraphInterface>
   *   The paragraphs.
   */
  private function paragraphs(ParagraphInterface $paragraph): array {
    $all = [$paragraph];
    foreach ($paragraph->getFields() as $items) {
      if ($items->getFieldDefinition()->getType() !== 'entity_reference_revisions') {
        continue;
      }
      foreach ($items as $item) {
        if ($item->entity instanceof ParagraphInterface) {
          array_push($all, ...$this->paragraphs($item->entity));
        }
      }
    }
    return $all;
  }

  /**
   * Problems with the tree itself: newness, ids and style fields.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $root
   *   The root.
   * @param array<string, mixed> $pattern
   *   The registry pattern.
   *
   * @return list<string>
   *   Problems.
   */
  private function treeProblems(ParagraphInterface $root, array $pattern): array {
    $problems = [];
    // The registry classes, then the stage's (rule 9: the width and ground the
    // pattern is shown on), the same order PatternTreeBuilder gives the root.
    $stage = $pattern['stage'] ?? [];
    $stage_classes = PatternTreeBuilderInterface::STAGE_CLASSES[(string) ($stage['width'] ?? '')][(string) ($stage['ground'] ?? '')] ?? '';
    $classes = trim(implode(' ', array_merge([$pattern['classes']['global']], $pattern['classes']['variant'] ?? [], $stage_classes === '' ? [] : [$stage_classes])));
    foreach ($this->paragraphs($root) as $paragraph) {
      $where = $paragraph->bundle();
      if (!$paragraph->isNew()) {
        $problems[] = $where . ' is not new';
      }
      if (!((int) $paragraph->id() < 0)) {
        $problems[] = $where . ' has no temporary negative id';
      }
      foreach (SampleTreeBuilderInterface::STYLE_FIELDS as $field) {
        if (!$paragraph->hasField($field)) {
          continue;
        }
        $value = $paragraph->get($field)->getValue();
        if ($paragraph === $root && $field === SampleTreeBuilderInterface::CLASS_FIELD) {
          if (($value[0]['value'] ?? '') !== $classes) {
            $problems[] = 'the root does not carry the registry classes "' . $classes . '"';
          }
          continue;
        }
        // The one per-item class PB allows: a link row's icon token
        // (pb-i-<name>, PB 728fb7c), set by the builder on a non-root node.
        if ($field === SampleTreeBuilderInterface::CLASS_FIELD && preg_match('/^pb-i-[a-z0-9-]+$/', (string) ($value[0]['value'] ?? '')) === 1) {
          continue;
        }
        // The builder empties a banned field (core had filled its default on
        // create), so an unset look is empty or the field's own default.
        if ($value !== [] && $value !== $paragraph->getFieldDefinition($field)->getDefaultValue($paragraph)) {
          $problems[] = $where . ' sets the global style field ' . $field;
        }
      }
    }
    return $problems;
  }

  /**
   * Sample strings placed in content fields that the markup lacks.
   *
   * Words repeat across a page, so each string must appear at least as often
   * as it was placed.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $root
   *   The root.
   * @param string $html
   *   The markup.
   * @param array<string, string> $unprinted
   *   The "bundle.field" keys the template never prints.
   *
   * @return list<string>
   *   "bundle.field: text" for each missing string.
   */
  private function missingStrings(ParagraphInterface $root, string $html, array $unprinted): array {
    $placed = [];
    foreach ($this->paragraphs($root) as $paragraph) {
      foreach ($paragraph->getFields() as $name => $items) {
        if (!str_starts_with((string) $name, 'pb_content_') || $items->isEmpty() || isset($unprinted[$paragraph->bundle() . '.' . $name])) {
          continue;
        }
        $text = match ($items->getFieldDefinition()->getType()) {
          'string', 'text', 'text_long', 'text_with_summary', 'string_long' => (string) $items->value,
          'link' => (string) $items->title,
          default => '',
        };
        // With the icon switch on, the tab template prints the glyph name
        // after the colon ("material-symbols-outlined:palette"), never the
        // raw value (paragraph--tabs-bundle.html.twig:107-121).
        if ($name === 'pb_content_tab_name' && $paragraph->hasField('pb_content_tab_name_icon') && (bool) $paragraph->get('pb_content_tab_name_icon')->value && str_contains($text, ':')) {
          [$class, $glyph] = explode(':', trim($text), 2);
          if (str_starts_with(trim($class), 'material-icons') || str_starts_with(trim($class), 'material-symbols')) {
            $text = trim($glyph);
          }
        }
        if ($text !== '') {
          $placed[] = $paragraph->bundle() . '.' . $name . ': ' . $text;
        }
      }
    }
    $missing = [];
    $counts = array_count_values(array_map(static fn (string $p): string => substr($p, strpos($p, ': ') + 2), $placed));
    foreach ($placed as $entry) {
      $text = substr($entry, strpos($entry, ': ') + 2);
      if (substr_count($html, Html::escape($text)) < $counts[$text]) {
        $missing[] = $entry;
      }
    }
    return array_values(array_unique($missing));
  }

  /**
   * Sample images placed in the tree that the markup lacks.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $root
   *   The root.
   * @param string $html
   *   The markup.
   *
   * @return list<string>
   *   "bundle.field" for each image not rendered.
   */
  private function missingImages(ParagraphInterface $root, string $html): array {
    $missing = [];
    foreach ($this->paragraphs($root) as $paragraph) {
      foreach ($paragraph->getFields() as $name => $items) {
        $definition = $items->getFieldDefinition();
        if ($items->isEmpty()) {
          continue;
        }
        $file = NULL;
        if ($definition->getType() === 'image') {
          $file = $items->entity;
        }
        elseif ($definition->getType() === 'entity_reference' && $definition->getSetting('target_type') === 'media') {
          $media = $items->entity;
          $file = $media?->get($media->getSource()->getSourceFieldDefinition($media->bundle->entity)->getName())->entity;
        }
        if ($file !== NULL && !str_contains($html, pathinfo($file->getFileUri(), PATHINFO_FILENAME))) {
          $missing[] = $paragraph->bundle() . '.' . $name;
        }
      }
    }
    return $missing;
  }

  /**
   * Every DOM id in the markup.
   *
   * @param string $html
   *   The markup.
   *
   * @return list<string>
   *   The ids, in order, repeats kept.
   */
  private function domIds(string $html): array {
    preg_match_all('/\sid="([^"]+)"/', $html, $matches);
    return $matches[1];
  }

  /**
   * Values that occur more than once.
   *
   * @param list<string> $values
   *   The values.
   *
   * @return list<string>
   *   The repeated ones.
   */
  private function duplicates(array $values): array {
    return array_keys(array_filter(array_count_values($values), static fn (int $count): bool => $count > 1));
  }

  /**
   * Repeated ids, ids still built from 0, and id references to nothing.
   *
   * @param string $html
   *   The markup.
   *
   * @return list<string>
   *   Problems.
   */
  private function idProblems(string $html): array {
    $ids = $this->domIds($html);
    $problems = [];
    foreach ($this->duplicates($ids) as $id) {
      $problems[] = 'DOM id repeats: ' . $id;
    }
    foreach (preg_grep('/(-0|Array)$/', $ids) as $id) {
      $problems[] = 'DOM id not built from a temporary id: ' . $id;
    }
    preg_match_all('/\s(?:aria-controls|aria-labelledby|aria-describedby|for)="([^"]+)"|\shref="#([^"]+)"/', $html, $refs);
    $wanted = [];
    foreach (array_merge($refs[1], $refs[2]) as $value) {
      foreach (preg_split('/\s+/', trim($value)) ?: [] as $one) {
        if ($one !== '') {
          $wanted[] = $one;
        }
      }
    }
    foreach (array_diff(array_unique($wanted), $ids) as $dangling) {
      $problems[] = 'id reference resolves to nothing: ' . $dangling;
    }
    return $problems;
  }

  /**
   * Row counts of the tables a render must never write.
   *
   * @return array<string, int>
   *   Entity type id => row count.
   */
  private function rowCounts(): array {
    $counts = [];
    foreach (['paragraph', 'media', 'file'] as $entityType) {
      $counts[$entityType] = (int) $this->container->get('entity_type.manager')
        ->getStorage($entityType)
        ->getQuery()
        ->accessCheck(FALSE)
        ->count()
        ->execute();
    }
    return $counts;
  }

}
