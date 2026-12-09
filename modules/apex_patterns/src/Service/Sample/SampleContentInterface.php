<?php

declare(strict_types=1);

namespace Drupal\apex_patterns\Service\Sample;

use Drupal\file\FileInterface;

/**
 * Neutral sample words and images for the pattern library.
 *
 * Words come from data/samples.json and reach the visitor's language through
 * the generated SampleStrings class. Images are the permanent files the
 * module installs into SAMPLE_DIRECTORY; this service never writes a file.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface SampleContentInterface {

  /**
   * Where the installed sample images live.
   */
  public const SAMPLE_DIRECTORY = 'public://apex-patterns/samples';

  /**
   * Where the installed sample icons live: the module's Material SVGs.
   *
   * The install copies every images/icons/material/*.svg here, unchanged.
   */
  public const ICON_DIRECTORY = 'public://apex-patterns/samples/icons';

  /**
   * The next sample word of one kind, translated.
   *
   * Words of a kind are handed out in turn, so siblings differ. The turn is
   * kept for the life of the service (one response), so the order is the
   * same on every request.
   *
   * @param string $kind
   *   A key of `words` in data/samples.json, for example "title".
   * @param string|null $langcode
   *   The language to translate into, for example the language of the entity
   *   a pattern is inserted into. NULL for the visitor's language.
   *
   * @return string
   *   The word in that language.
   *
   * @throws \InvalidArgumentException
   *   When the kind is not in the samples.
   */
  public function word(string $kind, ?string $langcode = NULL): string;

  /**
   * One pattern's own sample passage, in a language.
   *
   * @param string $key
   *   The passage key in data/samples.json "rich", for example "brief-body".
   * @param string|null $langcode
   *   The langcode, or NULL for the visitor's language.
   *
   * @return string|null
   *   The passage (simple markup, no attributes), or NULL for an unknown key.
   */
  public function rich(string $key, ?string $langcode = NULL): ?string;

  /**
   * The word kind that suits one field.
   *
   * @param string $fieldName
   *   The paragraph field name.
   * @param string $fieldType
   *   The field type id.
   * @param string $hint
   *   The registry's content hint for the slot, for example "Under 60 words".
   *
   * @return string|null
   *   A word kind, or NULL when no sample word fits (an icon name, say).
   */
  public function wordKindFor(string $fieldName, string $fieldType, string $hint): ?string;

  /**
   * An installed sample image that suits a content hint.
   *
   * @param string $hint
   *   The registry's content hint, for example "4:3 photo" or "Portrait".
   *
   * @return array{file: \Drupal\file\FileInterface, alt: string}|null
   *   The permanent file entity and its translated alt text, or NULL when the
   *   module's sample files are not installed on this site.
   */
  public function image(string $hint): ?array;

  /**
   * An installed Google Material icon, by its Material name.
   *
   * @param string $name
   *   A Material Symbols name the module ships in images/icons/material,
   *   for example "bolt"; lowercase letters, digits and underscores.
   *
   * @return \Drupal\file\FileInterface|null
   *   The permanent SVG file in ICON_DIRECTORY, or NULL when the name is not
   *   one the module ships or the icons are not installed on this site.
   */
  public function icon(string $name): ?FileInterface;

  /**
   * Fields whose value the Paragraphs Bundles template never prints.
   *
   * Keyed "bundle.field", from `unprinted_fields` in data/samples.json. The
   * builder still fills them (a link drives an href); a check that every
   * sample string is printed skips them.
   *
   * @return array<string, string>
   *   "bundle.field" => why the template does not print it.
   */
  public function unprintedFields(): array;

  /**
   * The sample images the module ships, as declared in data/samples.json.
   *
   * @return list<array{file: string, alt: string, aspect: string}>
   *   One entry per image file.
   */
  public function declaredImages(): array;

}
