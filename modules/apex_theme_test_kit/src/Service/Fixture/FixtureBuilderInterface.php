<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Service\Fixture;

/**
 * Builds and tears down the theme test fixture.
 *
 * One concern: creating the structure a theme sweep needs, and removing the
 * content it generated. Reporting belongs to the Drush command that calls it.
 */
interface FixtureBuilderInterface {

  /**
   * The content type this kit owns.
   */
  public const string BUNDLE = 'tk_kitchen_sink';

  /**
   * The vocabulary this kit owns.
   */
  public const string VOCABULARY = 'tk_topics';

  /**
   * Creates the vocabulary and a three-level term hierarchy.
   *
   * Three levels, because a hierarchical taxonomy is what the Better Exposed
   * Filters nested widget renders. A flat vocabulary leaves that unexercised.
   *
   * @return array<string, int>
   *   Term name keyed to term id.
   */
  public function buildTaxonomy(): array;

  /**
   * Creates the content type if it is not already present.
   */
  public function buildContentType(): void;

  /**
   * Creates every field whose type this site actually provides.
   *
   * @return array{built: list<string>, skipped: array<string, string>}
   *   The field names built, and skipped field name keyed to the reason.
   */
  public function buildFields(): array;

  /**
   * Configures the form display and the view displays.
   *
   * @param list<string> $fields
   *   The field names that were actually built.
   */
  public function buildDisplays(array $fields): void;

  /**
   * Returns a text format id that exists on this site.
   *
   * @return string
   *   The format id.
   */
  public function defaultFormat(): string;

  /**
   * Deletes generated content, leaving the structure in place.
   *
   * @return int
   *   The number of nodes deleted.
   */
  public function deleteContent(): int;

  /**
   * Returns and clears the run log.
   *
   * @return list<string>
   *   One line per action taken or skipped.
   */
  public function takeLog(): array;

}
