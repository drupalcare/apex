<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Tree;

use Drupal\Core\Field\FieldDefinitionInterface;

/**
 * Fills a pattern tree's content fields.
 *
 * The tree builder owns the walk (bundles, settings, slots, classes); a
 * source owns only the words and pictures. Library samples, an editor's
 * insert and authored pages differ here and nowhere else.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface PatternContentSourceInterface {

  /**
   * The value for one content field.
   *
   * @param \Drupal\Core\Field\FieldDefinitionInterface $definition
   *   The paragraph field the registry names under `content`.
   * @param string $hint
   *   The registry's content hint, for example "Under 60 words".
   *
   * @return mixed
   *   A value Drupal's FieldItemList::setValue() accepts, or NULL to leave
   *   the field empty.
   */
  public function value(FieldDefinitionInterface $definition, string $hint): mixed;

  /**
   * The language new paragraphs are created in.
   *
   * @return string|null
   *   A langcode, or NULL for the field default.
   */
  public function langcode(): ?string;

  /**
   * Forgets the messages of an earlier build; the builder calls it first.
   */
  public function reset(): void;

  /**
   * What the source could not fill, for the caller to show the editor.
   *
   * @return list<\Drupal\Core\StringTranslation\TranslatableMarkup>
   *   Messages of the last build, in order, without repeats.
   */
  public function messages(): array;

}
