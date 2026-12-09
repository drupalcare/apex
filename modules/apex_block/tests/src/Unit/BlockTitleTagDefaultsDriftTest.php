<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_block\Unit;

use Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigratorInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Yaml\Yaml;

/**
 * Drift guard: the config schema derives from the canonical tag constants.
 *
 * The block-title tag allowlist and its default live on
 * BlockTitleVisibilityMigratorInterface. The config schema restates the same
 * facts (the block__default_tag default_value and its Choice constraint), and
 * YAML cannot reference a PHP constant, so this test fails when the two drift
 * apart.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_block')]
final class BlockTitleTagDefaultsDriftTest extends UnitTestCase {

  /**
   * Returns the parsed apex_block config schema.
   *
   * @return array<string, mixed>
   *   The decoded schema tree.
   */
  private function schema(): array {
    $path = __DIR__ . '/../../../config/schema/apex_block.schema.yml';
    $data = Yaml::parseFile($path);

    return is_array($data) ? $data : [];
  }

  /**
   * The schema default tag matches the canonical DEFAULT_TAG constant.
   */
  public function testSchemaDefaultTagMatchesConstant(): void {
    $schema = $this->schema();
    $default = $schema['apex_apex_block.theme_settings']['mapping']['block__default_tag']['default_value'] ?? NULL;

    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::DEFAULT_TAG,
      $default,
    );
  }

  /**
   * The schema's gate default matches the constant that owns it.
   *
   * Added 2026-08-21 with the constant itself. Until then the value deciding
   * whether this whole feature is reachable on a fresh site was stated three
   * times and owned nowhere — schema, `apex_theme` install config, and the
   * settings form's own `?? 0`. The form now reads the constant; the schema
   * cannot, so it is pinned here.
   *
   * **`apex_theme`'s copy is deliberately NOT asserted equal.** Per decision
   * D2 the theme's install config is a *preset layer* that may differ on
   * purpose, so asserting equality there would pin the wrong thing.
   */
  public function testSchemaGateDefaultMatchesConstant(): void {
    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::TITLE_VISIBILITY_ON,
      $this->schema()['apex_apex_block.theme_settings']['mapping']['block__title_visibility_on']['default_value'] ?? NULL,
      'block__title_visibility_on: the schema default disagrees with '
      . 'BlockTitleVisibilityMigratorInterface::TITLE_VISIBILITY_ON.',
    );
  }

  /**
   * The schema Choice list matches the canonical ALLOWED_TAGS constant.
   */
  public function testSchemaChoicesMatchAllowedTags(): void {
    $schema = $this->schema();
    $choices = $schema['apex_apex_block.theme_settings']['mapping']['block__default_tag']['constraints']['Choice']['choices'] ?? [];

    // Compare as sets: the schema list and the constant may order differently.
    $expected = BlockTitleVisibilityMigratorInterface::ALLOWED_TAGS;
    sort($expected);
    sort($choices);

    $this->assertSame($expected, $choices);
  }

  /**
   * The schema default visibility matches DEFAULT_VISIBILITY.
   */
  public function testSchemaDefaultVisibilityMatchesConstant(): void {
    $schema = $this->schema();
    $default = $schema['apex_apex_block.theme_settings']['mapping']['block__default_visibility']['default_value'] ?? NULL;

    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::DEFAULT_VISIBILITY,
      $default,
    );
  }

  /**
   * The schema visibility choices are exactly the modes the module maps.
   *
   * LABEL_DISPLAY_BY_VISIBILITY is keyed by every visibility mode the module
   * supports, so a mode added to the schema and not to the map (or the other
   * way round) would leave one of them without a `label_display` answer.
   */
  public function testSchemaVisibilityChoicesMatchTheLabelDisplayMap(): void {
    $schema = $this->schema();
    $choices = $schema['apex_apex_block.theme_settings']['mapping']['block__default_visibility']['constraints']['Choice']['choices'] ?? [];

    $expected = array_keys(BlockTitleVisibilityMigratorInterface::LABEL_DISPLAY_BY_VISIBILITY);
    sort($expected);
    sort($choices);

    $this->assertSame($expected, $choices);
  }

  /**
   * The per-block tag Choice list matches ALLOWED_TAGS.
   *
   * The per-block values are third-party settings on each block, with their
   * own Choice constraints. Those lists restate the same constants as the
   * theme-settings ones above, so they are pinned the same way.
   */
  public function testPerBlockTagChoicesMatchAllowedTags(): void {
    $choices = $this->schema()['block.block.*.third_party.apex_block']['mapping']['block__title_tag']['constraints']['Choice']['choices'] ?? [];

    $expected = BlockTitleVisibilityMigratorInterface::ALLOWED_TAGS;
    sort($expected);
    sort($choices);

    $this->assertSame($expected, $choices);
  }

  /**
   * The per-block visibility Choice list is exactly the mapped modes.
   */
  public function testPerBlockVisibilityChoicesMatchTheLabelDisplayMap(): void {
    $choices = $this->schema()['block.block.*.third_party.apex_block']['mapping']['block__title_visibility']['constraints']['Choice']['choices'] ?? [];

    $expected = array_keys(BlockTitleVisibilityMigratorInterface::LABEL_DISPLAY_BY_VISIBILITY);
    sort($expected);
    sort($choices);

    $this->assertSame($expected, $choices);
  }

  /**
   * The module does not declare a schema key core owns.
   *
   * Schema discovery overwrites a duplicate top-level key instead of merging
   * it, so declaring `block.settings.*` here replaced core's `block_settings`
   * mapping for every settings-less block plugin.
   */
  public function testTheSchemaDoesNotRedefineCoresBlockSettings(): void {
    $this->assertArrayNotHasKey('block.settings.*', $this->schema());
    $this->assertArrayHasKey('block.block.*.third_party.apex_block', $this->schema());
  }

  /**
   * Every mapped `label_display` value is one core's own schema allows.
   *
   * The module writes this key into core's block config, and core constrains
   * it to exactly `'0'` or `'visible'` with NotBlank. Reading core's schema
   * rather than restating the pair is the point: if core ever widens or
   * renames the allowed values, this fails instead of silently writing config
   * core rejects. The bug this pins wrote NULL — blank, and in neither list.
   */
  public function testMappedLabelDisplayValuesAreAllowedByCore(): void {
    // FIND CORE, DO NOT COUNT DIRECTORIES UP TO IT. This used to be
    // `__DIR__ . '/../../../../../../../core/...'` -- seven hops, correct only
    // when the module sits inside a Drupal install root. It does in this
    // harness and it does NOT on drupal.org, where a contrib module is at
    // `web/modules/custom/apex` with core at `web/core`: seven hops land on
    // `web/modules/core`, which does not exist, and the test errors out on a
    // ParseException that says nothing about the real cause. Measured
    // 2026-08-26 against a drupal.org-shaped tree, where the old path errored
    // and this one resolves. Same shape as
    // OptionalConfigClosureDriftTest::locateCoreModules().
    $schema = $this->locateCoreDataTypesSchema();
    if ($schema === NULL) {
      $this->markTestSkipped(
        'Cannot locate core/config/schema/core.data_types.schema.yml from '
        . __DIR__ . ' or DRUPAL_ROOT. This test reads core\'s own allowlist '
        . 'for `label_display` rather than restating it, so without core there '
        . 'is nothing to compare against. Skipped rather than failed, because '
        . 'an absent core is a property of the CHECKOUT, not of the code under '
        . 'test.',
      );
    }

    $core = Yaml::parseFile($schema);
    $allowed = $core['block_settings']['mapping']['label_display']['constraints']['Choice']['choices'] ?? [];

    // Positive control: an empty allowlist would pass every assertion below
    // for the wrong reason, so prove the lookup found core's real list first.
    $this->assertContains('visible', $allowed, 'core label_display schema not found');

    foreach (BlockTitleVisibilityMigratorInterface::LABEL_DISPLAY_BY_VISIBILITY as $mode => $labelDisplay) {
      $this->assertContains($labelDisplay, $allowed, "mode '{$mode}' maps outside core's allowlist");
      $this->assertNotSame('', $labelDisplay, "mode '{$mode}' maps to a blank value");
    }
  }

  /**
   * Path to core's data-types schema file, or NULL if there is no core here.
   *
   * Tries, in order: the `DRUPAL_ROOT` constant the test runner defines when it
   * bootstraps from a real site; then every ancestor of this file, which covers
   * the monorepo layout, drupal.org's `web/modules/custom/<name>`, and a
   * source-only checkout where core lives somewhere else entirely.
   *
   * @return string|null
   *   An existing file path, or NULL.
   */
  private function locateCoreDataTypesSchema(): ?string {
    $relative = '/core/config/schema/core.data_types.schema.yml';

    if (defined('DRUPAL_ROOT') && is_file(DRUPAL_ROOT . $relative)) {
      return DRUPAL_ROOT . $relative;
    }

    $dir = __DIR__;
    while ($dir !== '/' && $dir !== '') {
      if (is_file($dir . $relative)) {
        return $dir . $relative;
      }
      $dir = dirname($dir);
    }

    return NULL;
  }

}
