<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_block\Unit;

use Drupal\apex\Service\Security\CssClassValidator;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\NullLogger;
use Symfony\Component\Yaml\Yaml;

/**
 * Drift guard: the block__classes schema Regex agrees with CssClassValidator.
 *
 * The form saves only what CssClassValidator::sanitize() returns, and the
 * schema restates that rule as a Regex because YAML cannot call PHP. This
 * test runs both over the same samples and fails when they disagree.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_block')]
final class BlockCssClassesSchemaDriftTest extends UnitTestCase {

  /**
   * Returns the block__classes schema definition.
   *
   * @return array<string, mixed>
   *   The schema entry.
   */
  private function field(): array {
    $schema = Yaml::parseFile(__DIR__ . '/../../../config/schema/apex_block.schema.yml');
    $field = $schema['block.block.*.third_party.apex_block']['mapping']['block__classes'] ?? [];

    return is_array($field) ? $field : [];
  }

  /**
   * Samples: valid, invalid, and the near misses of each.
   *
   * @return array<string, array{string}>
   *   One class string per case.
   */
  public static function providerSamples(): array {
    return [
      'two valid' => ['blog-author card'],
      'underscore and hyphen starts' => ['_private -vendor x9'],
      'leading digit' => ['1bad'],
      'hyphen then digit' => ['-1bad'],
      'double hyphen start' => ['--x'],
      'quote' => ['card"x'],
      'markup' => ['ok <script>'],
      'dot' => ['.card'],
      'mixed' => ['good 2bad also-good'],
    ];
  }

  /**
   * The schema accepts a sample exactly when the validator keeps all of it.
   */
  #[DataProvider('providerSamples')]
  public function testSchemaRegexAgreesWithValidator(string $sample): void {
    $validator = new CssClassValidator(new NullLogger());
    $pattern = $this->field()['constraints']['Regex']['pattern'] ?? NULL;
    $this->assertIsString($pattern);

    $this->assertSame(
      $validator->getRejectedClasses($sample) === [],
      preg_match($pattern, $sample) === 1,
      'Schema Regex and CssClassValidator disagree on: ' . $sample,
    );
  }

  /**
   * The value is optional and has no default: an empty field stores nothing.
   */
  public function testNoDefault(): void {
    $field = $this->field();
    $this->assertFalse($field['requiredKey'] ?? TRUE);
    $this->assertArrayNotHasKey('default_value', $field);
  }

}
