<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Tree;

use Drupal\apex_patterns\Service\Sample\SampleIdSequenceInterface;
use Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\paragraphs\ParagraphInterface;
use Psr\Log\LoggerInterface;

/**
 * Builds paragraph trees from registry patterns: the one walk.
 *
 * Moved out of SampleTreeBuilder::buildNode() (plan PI1 section 3.1). In
 * Preview mode every paragraph gets a temporary negative id from the
 * page-wide SampleIdSequence plus enforceIsNew(TRUE), exactly as the library
 * did before; in Persist mode paragraphs stay plain new entities.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternTreeBuilder implements PatternTreeBuilderInterface {

  /**
   * The banned fields per bundle, read once from its form display.
   *
   * @var array<string, list<string>>
   */
  private array $bannedByBundle = [];

  /**
   * Constructs the builder.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Creates the paragraphs and checks their types exist.
   * @param \Drupal\apex_patterns\Service\Sample\SampleIdSequenceInterface $ids
   *   The page-wide temporary id counter (Preview mode).
   * @param \Psr\Log\LoggerInterface $logger
   *   The apex_patterns channel; a refused key is logged in Persist mode.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly SampleIdSequenceInterface $ids,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function build(array $pattern, PatternContentSourceInterface $source, PatternBuildMode $mode): ParagraphInterface {
    if (!isset($pattern['tree']) || !is_array($pattern['tree'])) {
      throw new \InvalidArgumentException(sprintf('Pattern %s has no tree.', (string) ($pattern['id'] ?? '?')));
    }
    $source->reset();
    $root = $this->buildNode($pattern['tree'], $source, $mode, (string) ($pattern['id'] ?? '?'));
    $classes = $this->registryClasses($pattern);
    if ($classes !== '' && $root->hasField(self::CLASS_FIELD)) {
      $root->set(self::CLASS_FIELD, $classes);
    }
    if ($mode === PatternBuildMode::Preview) {
      $this->assignTemporaryIds($root);
    }
    return $root;
  }

  /**
   * {@inheritdoc}
   */
  public function isBanned(string $bundle, string $field): bool {
    if ($field === self::CLASS_FIELD) {
      return FALSE;
    }
    if (in_array($field, self::DERIVED_FIELDS, TRUE)) {
      return TRUE;
    }
    if (!isset($this->bannedByBundle[$bundle])) {
      $banned = [];
      $display = $this->entityTypeManager->getStorage('entity_form_display')->load('paragraph.' . $bundle . '.default');
      $groups = $display === NULL ? [] : $display->getThirdPartySettings('field_group');
      foreach (self::GLOBAL_GROUPS as $group) {
        foreach ($groups[$group]['children'] ?? [] as $child) {
          $banned[] = (string) $child;
        }
      }
      // The 16 style fields are the look on every bundle, wherever PB files
      // them on its form (the 3D carousel files the width under Additional):
      // the fields in the form groups, plus the 16, so the builder and the
      // style-field tests are one rule (PB-NO-STYLE-FIELDS).
      $all = [...$banned, ...SampleTreeBuilderInterface::STYLE_FIELDS];
      $this->bannedByBundle[$bundle] = array_values(array_unique($all));
    }
    return in_array($field, $this->bannedByBundle[$bundle], TRUE);
  }

  /**
   * Builds one tree node and its slots.
   *
   * @param array<string, mixed> $node
   *   A registry tree node: bundle, set, content, slots.
   * @param \Drupal\apex_patterns\Service\Tree\PatternContentSourceInterface $source
   *   Fills the content fields.
   * @param \Drupal\apex_patterns\Service\Tree\PatternBuildMode $mode
   *   The build mode.
   * @param string $patternId
   *   The pattern id, for the log.
   * @param int $repeat
   *   Which repeat of a slot's item this node is (0 for the first, and for a
   *   node that is not repeated); picks the entry of a list hint.
   *
   * @return \Drupal\paragraphs\ParagraphInterface
   *   The unsaved paragraph.
   */
  private function buildNode(array $node, PatternContentSourceInterface $source, PatternBuildMode $mode, string $patternId, int $repeat = 0): ParagraphInterface {
    $bundle = (string) ($node['bundle'] ?? '');
    if ($bundle === '' || $this->entityTypeManager->getStorage('paragraphs_type')->load($bundle) === NULL) {
      throw new \InvalidArgumentException(sprintf('The paragraph type "%s" does not exist on this site.', $bundle));
    }
    $values = ['type' => $bundle];
    $langcode = $source->langcode();
    if ($langcode !== NULL) {
      $values['langcode'] = $langcode;
    }
    $paragraph = $this->entityTypeManager->getStorage('paragraph')->create($values);
    assert($paragraph instanceof ParagraphInterface);

    // Core filled every default_value on create: empty the banned fields, so
    // "the pattern set nothing" really is nothing. The class field is not
    // banned; only the root receives the registry classes. A field PB marks
    // REQUIRED keeps PB's own default: emptied, the tree fails validation
    // and the editor's form cannot save it (measured 2026-10-25 on apexpkg:
    // 13 such fields on 9 bundles, e.g. grid_bundle.pb_display_grid_gap).
    // A pattern still never writes one through `set`.
    foreach ($paragraph->getFields() as $field => $items) {
      if (($field === self::CLASS_FIELD || $this->isBanned($bundle, $field)) && !$items->getFieldDefinition()->isRequired()) {
        $paragraph->set($field, []);
      }
    }

    foreach ($node['set'] ?? [] as $field => $value) {
      if (!is_string($field) || !$paragraph->hasField($field)) {
        continue;
      }
      if ($field === self::CLASS_FIELD || $this->isBanned($bundle, $field)) {
        $this->refused($mode, $patternId, $bundle, $field);
        continue;
      }
      $paragraph->set($field, $value);
    }
    // A repeated item's own class (e.g. pb-i-docs, which picks one link row's
    // icon in CSS): `classes` is a list, repeat N takes entry N. Only an
    // item-icon token (pb-i-<name>) is accepted; the look stays in the CSS.
    $item_class = self::hintAt($node['classes'] ?? '', $repeat);
    if ($item_class !== '' && $paragraph->hasField(self::CLASS_FIELD)
      && preg_match('/^pb-i-[a-z0-9-]+$/', $item_class) === 1) {
      $paragraph->set(self::CLASS_FIELD, $item_class);
    }
    foreach ($node['content'] ?? [] as $field => $hint) {
      if (!is_string($field) || !$paragraph->hasField($field)) {
        continue;
      }
      if ($field === self::CLASS_FIELD || $this->isBanned($bundle, $field)) {
        $this->refused($mode, $patternId, $bundle, $field);
        continue;
      }
      $value = $source->value($paragraph->getFieldDefinition($field), self::hintAt($hint, $repeat));
      if ($value !== NULL) {
        $paragraph->set($field, $value);
      }
    }
    foreach ($node['slots'] ?? [] as $field => $slot) {
      if (!is_string($field) || !$paragraph->hasField($field) || !is_array($slot)) {
        continue;
      }
      $children = [];
      if (isset($slot['sequence']) && is_array($slot['sequence'])) {
        foreach ($slot['sequence'] as $item) {
          $children[] = ['entity' => $this->buildNode($item, $source, $mode, $patternId, $repeat)];
        }
      }
      elseif (isset($slot['item']) && is_array($slot['item'])) {
        $count = max(1, (int) ($slot['min'] ?? 1));
        for ($i = 0; $i < $count; $i++) {
          $children[] = ['entity' => $this->buildNode($slot['item'], $source, $mode, $patternId, $i)];
        }
      }
      $paragraph->set($field, $children);
    }
    return $paragraph;
  }

  /**
   * The content hint for one repeat of a node.
   *
   * A hint is a string, or a list of strings for a slot item that repeats:
   * repeat N takes entry N, wrapping round, so each card, quote or icon of a
   * repeated item can have its own passage, picture or icon.
   *
   * @param mixed $hint
   *   The registry's content hint: a string or a list of strings.
   * @param int $repeat
   *   Which repeat of the item (0 for the first).
   *
   * @return string
   *   The hint for that repeat; an empty string for anything else.
   */
  public static function hintAt(mixed $hint, int $repeat = 0): string {
    if (is_string($hint)) {
      return $hint;
    }
    if (!is_array($hint) || $hint === []) {
      return '';
    }
    $list = array_values($hint);
    $entry = $list[$repeat % count($list)];
    return is_string($entry) ? $entry : '';
  }

  /**
   * Logs a banned key found in a registry tree.
   *
   * Only in Persist mode: the library renders every pattern on each
   * anonymous view, and a log row per view would flood the log with the same
   * registry fact. The registry data test is where that fact belongs.
   *
   * @param \Drupal\apex_patterns\Service\Tree\PatternBuildMode $mode
   *   The build mode.
   * @param string $patternId
   *   The pattern id.
   * @param string $bundle
   *   The paragraph type.
   * @param string $field
   *   The refused field.
   */
  private function refused(PatternBuildMode $mode, string $patternId, string $bundle, string $field): void {
    if ($mode !== PatternBuildMode::Persist) {
      return;
    }
    $this->logger->warning('Pattern @pattern: refused display field @field on @bundle; a pattern sets no Paragraphs Bundles display field.', [
      '@pattern' => $patternId,
      '@field' => $field,
      '@bundle' => $bundle,
    ]);
  }

  /**
   * The pattern's registry classes as one attribute value.
   *
   * @param array<string, mixed> $pattern
   *   A registry pattern.
   *
   * @return string
   *   The global, variant and stage classes, space separated; a class that
   *   is not a clean CSS identifier is dropped.
   */
  private function registryClasses(array $pattern): string {
    $classes = array_merge(
      [(string) ($pattern['classes']['global'] ?? '')],
      array_map('strval', (array) ($pattern['classes']['variant'] ?? [])),
    );
    // The stage's classes (rule 9), after the pattern's own. An unknown
    // width or ground adds nothing: the map is never guessed at.
    $stage = is_array($pattern['stage'] ?? NULL) ? $pattern['stage'] : [];
    $stage_classes = self::STAGE_CLASSES[(string) ($stage['width'] ?? '')][(string) ($stage['ground'] ?? '')] ?? '';
    foreach (explode(' ', $stage_classes) as $class) {
      $classes[] = $class;
    }
    $clean = array_filter(
      $classes,
      static fn (string $class): bool => $class !== '' && Html::cleanCssIdentifier($class) === $class,
    );
    return implode(' ', array_values(array_unique($clean)));
  }

  /**
   * Gives the root and every paragraph below it a temporary negative id.
   *
   * @param \Drupal\paragraphs\ParagraphInterface $paragraph
   *   A tree node.
   */
  private function assignTemporaryIds(ParagraphInterface $paragraph): void {
    $paragraph->set('id', $this->ids->next());
    $paragraph->enforceIsNew(TRUE);
    foreach ($paragraph->getFields() as $items) {
      if ($items->getFieldDefinition()->getType() !== 'entity_reference_revisions') {
        continue;
      }
      foreach ($items as $item) {
        /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem<\Drupal\Core\Entity\EntityInterface> $item */
        if ($item->entity instanceof ParagraphInterface) {
          $this->assignTemporaryIds($item->entity);
        }
      }
    }
  }

}
