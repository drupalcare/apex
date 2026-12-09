<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_tabs\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The template consumes the Attribute contract, not the retired arrays.
 *
 * `ApexTabsAttributeContractTest` proves the PHP half (`primary_attributes` /
 * `secondary_attributes` are `\Drupal\Core\Template\Attribute` objects). A
 * hook can be correct while the template still expects the old shape, which a
 * Unit test on the hook cannot see. A Functional run in a worktree would
 * render the main checkout's template (`core`/`vendor` are symlinks), so this
 * is the static half: read the shipped source and assert what it says, as
 * `PickerLibraryAttachmentDriftTest` does.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_tabs')]
final class ApexTabsWiringDriftTest extends TestCase {

  use MonorepoRootTrait;

  /**
   * The template under test, relative to the repository root.
   */
  private const TEMPLATE = 'themes/apex_theme/templates/navigation/'
    . 'menu-local-tasks.html.twig';

  /**
   * The template calls .addClass() on each Attribute variable the hook gives it.
   *
   * That folds its structural classes (`apex-ul`, `tabs`, `primary`/
   * `secondary`) in with the module's modifiers. `.addClass(` alone would
   * match a stray `create_attribute()` call, so the variable name must appear
   * immediately before it.
   */
  public function testTemplateConsumesTheAttributeVariables(): void {
    $source = $this->templateSource();

    self::assertMatchesRegularExpression(
      '/primary_attributes(?:\|default\([^)]*\))?\.addClass\(/',
      $source,
      'The primary <ul> must render primary_attributes.addClass(...).',
    );
    self::assertMatchesRegularExpression(
      '/secondary_attributes(?:\|default\([^)]*\))?\.addClass\(/',
      $source,
      'The secondary <ul> must render secondary_attributes.addClass(...).',
    );
  }

  /**
   * The retired array-based variable names are gone from the template.
   *
   * A template referencing both the old arrays and the new Attribute
   * variables would pass the assertion above while keeping the duplication.
   */
  public function testTemplateNoLongerReferencesTheRetiredArrayNames(): void {
    $source = $this->templateSource();

    self::assertStringNotContainsString('apex_tabs_classes', $source);
    self::assertStringNotContainsString(
      'apex_tabs_secondary_classes',
      $source,
    );
  }

  /**
   * Positive control: the instrument can find a known match.
   *
   * A regex that never matches would pass
   * `testTemplateNoLongerReferencesTheRetiredArrayNames()` for the wrong
   * reason. This matches something the template still contains.
   */
  public function testInstrumentFindsAKnownAttachLibraryCall(): void {
    self::assertStringContainsString(
      "attach_library('apex_theme/system-tabs')",
      $this->templateSource(),
    );
  }

  /**
   * Reads the template's shipped source.
   */
  private function templateSource(): string {
    $path = self::requireMonorepoRoot() . '/' . self::TEMPLATE;
    self::assertFileExists($path, 'The template moved; update TEMPLATE.');

    return (string) file_get_contents($path);
  }

}
