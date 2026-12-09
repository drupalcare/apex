<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Insert;

use Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface;
use Drupal\apex_patterns\Service\Registry\PatternRegistryInterface;
use Drupal\apex_patterns\Service\Tree\InsertContentSource;
use Drupal\apex_patterns\Service\Tree\PatternBuildMode;
use Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityReferenceSelection\SelectionPluginManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\paragraphs\Plugin\EntityReferenceSelection\ParagraphSelection;

/**
 * Decides which patterns a paragraphs field may take, and builds one.
 *
 * Allowed paragraph types are read the way the Paragraphs widget reads them
 * (ParagraphsWidget::getAllowedTypes() asks the field's selection handler,
 * and ParagraphSelection applies its own include/exclude setting), so the
 * control never offers a root type the widget's own "Add" would refuse.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class PatternInserter implements PatternInserterInterface {

  /**
   * Constructs the inserter.
   *
   * @param \Drupal\apex_patterns\Service\Registry\PatternRegistryInterface $registry
   *   The shipped patterns.
   * @param \Drupal\apex_patterns\Service\Availability\PatternAvailabilityInterface $availability
   *   Whether this site has each pattern's paragraph types and modules.
   * @param \Drupal\apex_patterns\Service\Tree\PatternTreeBuilderInterface $treeBuilder
   *   The one walk from pattern to paragraph tree.
   * @param \Drupal\apex_patterns\Service\Tree\InsertContentSource $contentSource
   *   Sample words in the host's language, saved sample media.
   * @param \Drupal\Core\Entity\EntityReferenceSelection\SelectionPluginManagerInterface $selectionManager
   *   Resolves the field's selection handler.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   Paragraph create access.
   */
  public function __construct(
    private readonly PatternRegistryInterface $registry,
    private readonly PatternAvailabilityInterface $availability,
    private readonly PatternTreeBuilderInterface $treeBuilder,
    private readonly InsertContentSource $contentSource,
    private readonly SelectionPluginManagerInterface $selectionManager,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function offered(FieldDefinitionInterface $field, AccountInterface $account): array {
    $allowed = $this->allowedRootTypes($field);
    $access = $this->entityTypeManager->getAccessControlHandler('paragraph');
    $offered = [];
    foreach ($this->registry->patterns() as $id => $pattern) {
      $root = (string) ($pattern['tree']['bundle'] ?? '');
      if (($pattern['readiness'] ?? '') !== 'ready' || $root === '' || !in_array($root, $allowed, TRUE)) {
        continue;
      }
      if (!$this->availability->check($pattern)['available']) {
        continue;
      }
      if (!$access->createAccess($root, $account)) {
        continue;
      }
      $offered[(string) $id] = $pattern;
    }
    return $offered;
  }

  /**
   * {@inheritdoc}
   */
  public function missingModules(string $patternId): array {
    $pattern = $this->registry->pattern($patternId);
    if ($pattern === NULL) {
      return [];
    }
    return $this->availability->check($pattern)['missing_modules'];
  }

  /**
   * {@inheritdoc}
   */
  public function build(string $patternId, ContentEntityInterface $host, string $fieldName): array {
    $pattern = $this->registry->pattern($patternId);
    if ($pattern === NULL) {
      throw new \InvalidArgumentException(sprintf('Unknown pattern %s.', $patternId));
    }
    $source = $this->contentSource->forEntity($host);
    $paragraph = $this->treeBuilder->build($pattern, $source, PatternBuildMode::Persist);
    // As the widget does for a paragraph it creates (ParagraphsWidget::
    // formElement()): the parent is known before the host is saved.
    $paragraph->setParentEntity($host, $fieldName);
    return ['paragraph' => $paragraph, 'messages' => $source->messages()];
  }

  /**
   * The paragraph types the field allows at its top level.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $field
   *   A paragraphs field.
   *
   * @return list<string>
   *   Paragraph type ids.
   */
  private function allowedRootTypes(FieldDefinitionInterface $field): array {
    $handler = $this->selectionManager->getSelectionHandler($field);
    if ($handler instanceof ParagraphSelection) {
      return array_map('strval', array_keys($handler->getSortedAllowedTypes()));
    }
    $bundles = $field->getSetting('handler_settings')['target_bundles'] ?? [];
    if (is_array($bundles) && $bundles !== []) {
      return array_map('strval', array_values($bundles));
    }
    return array_map('strval', array_keys($this->entityTypeManager->getStorage('paragraphs_type')->loadMultiple()));
  }

}
