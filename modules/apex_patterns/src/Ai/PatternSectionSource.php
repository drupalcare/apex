<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Ai;

use Drupal\apex_patterns\Service\Insert\PatternInserterInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface;
use Drupal\apex_patterns\Service\Tree\InsertContentSource;
use Drupal\apex_patterns\Service\Tree\PatternBuildMode;
use Drupal\apex_patterns\Service\Tree\PatternTreeBuilder;
use Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface;
use Drupal\Core\Entity\EntityFieldManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\node\NodeInterface;
use Drupal\paragraphs_bundles_ai\Model\CreationResult;
use Drupal\paragraphs_bundles_ai\SectionSource\SectionSourceInterface;
use Drupal\paragraphs_bundles_ai\Service\SectionDrafterInterface;
use Drupal\paragraphs_bundles_ai\Service\SectionWriterInterface;

/**
 * Offers the patterns in the Paragraphs Bundles AI bar.
 *
 * The pattern builds the structure, the behavior settings and the sample
 * pictures, exactly as "Add pattern" on the edit form does; the model writes
 * only the words, all of them in one request. Registered only when
 * paragraphs_bundles_ai is installed (ApexPatternsServiceProvider).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternSectionSource implements SectionSourceInterface {

  use StringTranslationTrait;

  /**
   * Field types whose words the model writes.
   */
  private const TEXT_TYPES = ['string', 'string_long', 'text', 'text_long', 'text_with_summary'];

  /**
   * Field types that keep a text format.
   */
  private const FORMATTED_TYPES = ['text', 'text_long', 'text_with_summary'];

  /**
   * Constructs the source.
   *
   * @param \Drupal\apex_patterns\Service\Insert\PatternInserterInterface $inserter
   *   The patterns a field may take.
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The shipped patterns.
   * @param \Drupal\apex_patterns\Service\Translation\PatternTranslatorInterface $translator
   *   Translates the registry's words.
   * @param \Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface $treeBuilder
   *   The one walk from pattern to paragraph tree.
   * @param \Drupal\apex_patterns\Service\Tree\InsertContentSource $insertSource
   *   Sample pictures and links, and the words where the model gave none.
   * @param \Drupal\Core\Entity\EntityFieldManagerInterface $entityFieldManager
   *   Each paragraph type's fields.
   * @param \Drupal\paragraphs_bundles_ai\Service\SectionDrafterInterface $drafter
   *   Asks the site's AI provider for the words.
   * @param \Drupal\paragraphs_bundles_ai\Service\SectionWriterInterface $writer
   *   Saves onto the page with the AI bar's rules: new revision, appended.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   Translates the notes.
   */
  public function __construct(
    private readonly PatternInserterInterface $inserter,
    private readonly PatternRegistryInterface $registry,
    private readonly PatternTranslatorInterface $translator,
    private readonly PatternTreeBuilderInterface $treeBuilder,
    private readonly InsertContentSource $insertSource,
    private readonly EntityFieldManagerInterface $entityFieldManager,
    private readonly SectionDrafterInterface $drafter,
    private readonly SectionWriterInterface $writer,
    TranslationInterface $stringTranslation,
  ) {
    $this->setStringTranslation($stringTranslation);
  }

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return 'apex_patterns';
  }

  /**
   * {@inheritdoc}
   */
  public function label(): \Stringable|string {
    return $this->t('Patterns');
  }

  /**
   * {@inheritdoc}
   */
  public function description(): \Stringable|string {
    return $this->t('Patterns are ready-made sections; the AI writes only the words.');
  }

  /**
   * {@inheritdoc}
   */
  public function options(NodeInterface $node, string $field, AccountInterface $account): array {
    $definition = $node->getFieldDefinition($field);
    if ($definition === NULL) {
      return [];
    }
    $families = $this->registry->families();
    $options = [];
    foreach ($this->inserter->offered($definition, $account) as $id => $pattern) {
      $family = $families[(string) ($pattern['family'] ?? '')]['name'] ?? '';
      $name = $this->translator->translate((string) $pattern['name']);
      $options[(string) $id] = [
        'label' => is_string($family) && $family !== '' ? $this->translator->translate($family) . ': ' . $name : $name,
        'hint' => isset($pattern['summary']) ? $this->translator->translate((string) $pattern['summary']) : '',
      ];
    }
    return $options;
  }

  /**
   * {@inheritdoc}
   */
  public function create(NodeInterface $node, string $field, string $key, string $words): CreationResult {
    $pattern = $this->registry->pattern($key);
    $definition = $node->getFieldDefinition($field);
    if ($pattern === NULL || $definition === NULL) {
      return CreationResult::refused([$this->t('That pattern is not available here.')]);
    }

    $places = [];
    $this->plan((array) ($pattern['tree'] ?? []), $places);
    $name = $this->translator->translate((string) $pattern['name']);
    $about = (string) $this->t('the "@name" section (@summary)', [
      '@name' => $name,
      '@summary' => (string) ($pattern['summary'] ?? ''),
    ]);
    $texts = $this->drafter->draftTexts($about, array_map(
      static fn (array $place): array => ['label' => $place['label'], 'hint' => $place['hint'], 'max' => $place['max']],
      $places,
    ), $words);
    if (!is_array($texts)) {
      return CreationResult::refused([$texts]);
    }

    $source = new AiTextContentSource($this->insertSource->forEntity($node), $texts);
    $root = (string) ($pattern['tree']['bundle'] ?? '');
    $result = $this->writer->attach(
      NULL,
      $field,
      $root,
      1,
      function () use ($pattern, $source, $node, $field): array {
        $paragraph = $this->treeBuilder->build($pattern, $source, PatternBuildMode::Persist);
        $paragraph->setParentEntity($node, $field);
        $paragraph->save();
        return [[
          'target_id' => $paragraph->id(),
          'target_revision_id' => $paragraph->getRevisionId(),
        ],
        ];
      },
      '',
      (int) $node->id(),
      FALSE,
      FALSE,
    );
    if (!$result->created) {
      return $result;
    }
    $filled = count(array_filter($texts, static fn (string $text): bool => $text !== ''));
    $notes = $result->notes;
    $notes[] = $this->t('Added the "@name" pattern. The AI wrote @filled of its @count text places; the pictures are samples to replace.', [
      '@name' => $name,
      '@filled' => $filled,
      '@count' => count($places),
    ]);
    return CreationResult::written(
      (int) $result->nodeId,
      $result->revisionId,
      $result->isNewNode,
      $result->sections,
      $notes,
      array_merge($result->warnings, $source->messages()),
    );
  }

  /**
   * Lists the text places of a pattern tree in the order the builder fills.
   *
   * Mirrors PatternTreeBuilder::buildNode(): content fields in registry
   * order, skipping a field the bundle lacks or a banned display field, then
   * each slot's children (a sequence, or `min` copies of an item).
   *
   * @param array<string, mixed> $node
   *   A registry tree node.
   * @param list<array{label: string, hint: string, max: int}> $places
   *   Collects the places.
   */
  private function plan(array $node, array &$places): void {
    $bundle = (string) ($node['bundle'] ?? '');
    $fields = $bundle === '' ? [] : $this->entityFieldManager->getFieldDefinitions('paragraph', $bundle);
    foreach ($node['content'] ?? [] as $field => $hint) {
      if (!is_string($field) || !isset($fields[$field]) || $this->treeBuilder->isBanned($bundle, $field)) {
        continue;
      }
      if (self::isText($fields[$field])) {
        $places[] = [
          'label' => (string) $fields[$field]->getLabel(),
          'hint' => PatternTreeBuilder::hintAt($hint),
          'max' => (int) ($fields[$field]->getSetting('max_length') ?? 0),
        ];
      }
    }
    foreach ($node['slots'] ?? [] as $field => $slot) {
      if (!is_string($field) || !isset($fields[$field]) || !is_array($slot)) {
        continue;
      }
      if (isset($slot['sequence']) && is_array($slot['sequence'])) {
        foreach ($slot['sequence'] as $item) {
          $this->plan((array) $item, $places);
        }
      }
      elseif (isset($slot['item']) && is_array($slot['item'])) {
        $count = max(1, (int) ($slot['min'] ?? 1));
        for ($i = 0; $i < $count; $i++) {
          $this->plan($slot['item'], $places);
        }
      }
    }
  }

  /**
   * Whether the model writes this field's words.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   A paragraph field.
   *
   * @return bool
   *   TRUE for plain and formatted text.
   */
  public static function isText(FieldDefinitionInterface $definition): bool {
    return in_array($definition->getType(), self::TEXT_TYPES, TRUE);
  }

  /**
   * Whether the field keeps a text format.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   A paragraph field.
   *
   * @return bool
   *   TRUE for formatted text.
   */
  public static function isFormatted(FieldDefinitionInterface $definition): bool {
    return in_array($definition->getType(), self::FORMATTED_TYPES, TRUE);
  }

}
