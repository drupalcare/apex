<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Insert;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Decides which patterns a paragraphs field may take, and builds one.
 *
 * The data half of the node form's "Add pattern" control (plan PI1, section
 * 3.4). The form half is PatternInsertForm; the control is drawn by
 * PatternInsertHooks. Both ask this service, so the list a user sees and the
 * list a submit accepts cannot differ.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternInserterInterface {

  /**
   * The permission that shows the control and accepts its submit.
   */
  public const PERMISSION = 'insert apex patterns';

  /**
   * The patterns this field may take now.
   *
   * Offered = registry readiness "ready", every paragraph type and module
   * present (PatternAvailability), and a root paragraph type the field allows
   * and the account may create. Cardinality is the caller's: it reads the
   * widget state.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $field
   *   A paragraphs (entity_reference_revisions to paragraph) field.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   The editor.
   *
   * @return array<string, array<string, mixed>>
   *   Registry patterns keyed by id, in registry order.
   */
  public function offered(FieldDefinitionInterface $field, AccountInterface $account): array;

  /**
   * The modules a pattern still needs on this site.
   *
   * @param string $patternId
   *   A registry pattern id.
   *
   * @return list<string>
   *   Missing module machine names; empty when the pattern can be built.
   */
  public function missingModules(string $patternId): array;

  /**
   * Builds one pattern for a host entity, unsaved.
   *
   * @param string $patternId
   *   A registry pattern id.
   * @param \Drupal\Core\Entity\ContentEntityInterface $host
   *   The entity being edited; the words follow its language.
   * @param string $fieldName
   *   The host's paragraphs field.
   *
   * @return array{paragraph: \Drupal\paragraphs\ParagraphInterface, messages: list<\Drupal\Core\StringTranslation\TranslatableMarkup>}
   *   The root paragraph (children in memory, saved with the host) and the
   *   content source's notices (a sample picture left out).
   *
   * @throws \InvalidArgumentException
   *   When the id is unknown or the tree names a paragraph type this site
   *   lacks.
   */
  public function build(string $patternId, ContentEntityInterface $host, string $fieldName): array;

}
