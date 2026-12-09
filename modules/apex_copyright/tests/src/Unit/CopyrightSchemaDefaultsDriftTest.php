<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_copyright\Unit;

use Drupal\apex_copyright\Plugin\Block\CopyrightBlock;
use Drupal\apex_copyright\Service\Copyright\LinkTypeRegistryInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the copyright block's config KEY SET: schema mapping <-> defaults.
 *
 * THE OWNER of this module's defaults is `CopyrightBlock::defaultConfiguration()`,
 * and that is correct rather than an omission. This module is a **block
 * plugin**, not a theme-settings module, so core applies
 * `defaultConfiguration()` itself — which is why the schema declares **no**
 * `default_value` anywhere and should not start. That makes it a different
 * contract from the one `SOURCE-OF-TRUTH.md` describes for theme settings,
 * where core never applies a schema default and the read path has to name its
 * own fallback.
 *
 * WHAT CAN THEREFORE DRIFT is not the values but the **key set**. Two lists of
 * twenty keys sit in two files, and nothing compares them:
 * - a schema key with no default means a block renders with the key simply
 *   absent, so every read has to survive a missing index;
 * - a default with no schema key means a value core will happily store and
 *   never validate, invisible to `ApexCopyrightConfigSchemaTest` because that
 *   test checks the keys it is given rather than the ones it is not.
 *
 * Neither shows up at runtime as an error. Both show up as a control that
 * quietly does nothing, which is this project's signature defect.
 *
 * WHY NO GATE CATCHES IT: PHPCS and PHPStan never open a YAML file, and the
 * Kernel schema test validates the config it is handed — it cannot notice a
 * key that was never declared on either side.
 *
 * The test reads BOTH sides from source: the schema from its own YAML, and the
 * defaults by calling the real method on the real class. It restates neither
 * list, so it cannot become a third copy of the fact it guards.
 *
 * @see \Drupal\Tests\apex_copyright\Kernel\ApexCopyrightConfigSchemaTest
 * @see \Drupal\Tests\apex_table\Unit\ApexTableDefaultsDriftTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_copyright')]
final class CopyrightSchemaDefaultsDriftTest extends UnitTestCase {

  /**
   * The schema's top-level config name for this block's settings.
   */
  private const SCHEMA_ID = 'block.settings.apex_copyright_block';

  /**
   * A key both sides are known to declare — the scanner's control.
   *
   * Every assertion below is a negative ("no key is missing"), and a scan that
   * read nothing produces exactly that result. CLAUDE.md rule 33 clause 3.
   */
  private const KNOWN_KEY = 'copyright__collapse_breakpoint';

  /**
   * Schema mapping keys.
   *
   * @var list<string>
   */
  private array $schemaKeys;

  /**
   * Keys returned by CopyrightBlock::defaultConfiguration().
   *
   * @var list<string>
   */
  private array $defaultKeys;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $path = __DIR__ . '/../../../config/schema/apex_copyright.schema.yml';
    /** @var array<string, array<string, mixed>> $decoded */
    $decoded = Yaml::decode((string) file_get_contents($path));
    /** @var array<string, mixed> $mapping */
    $mapping = $decoded[self::SCHEMA_ID]['mapping'] ?? [];
    $this->schemaKeys = $this->ownKeys(array_keys($mapping));

    // defaultConfiguration() reads only the link-type registry, so the other
    // six constructor dependencies are irrelevant here and are stubbed. The
    // registry is given its REAL roster rather than a fixture, because the
    // legal-links default derives from it and a fixture would quietly change
    // the very key set under test.
    $registry = $this->createMock(LinkTypeRegistryInterface::class);
    $registry->method('getLinkTypes')
      ->willReturn(LinkTypeRegistryInterface::DEFAULT_TYPES);

    $block = new CopyrightBlock(
      [],
      'apex_copyright_block',
      // `provider` is not decoration: BlockPluginTrait::__construct() reads it
      // (core:98) and an empty definition raises an undefined-index warning.
      ['provider' => 'apex_copyright'],
      $registry,
      $this->createMock('Drupal\Core\Config\ConfigFactoryInterface'),
      $this->createMock('Symfony\Component\HttpFoundation\RequestStack'),
      $this->createMock('Drupal\Core\Theme\ThemeManagerInterface'),
      $this->createMock('Drupal\Core\Extension\ThemeSettingsProvider'),
      $this->createMock('Drupal\apex\Service\Security\CssClassValidatorInterface'),
      $this->createMock('Drupal\Core\Render\RendererInterface'),
      $this->createMock('Drupal\Component\Datetime\TimeInterface'),
    );

    $this->defaultKeys = $this->ownKeys(array_keys($block->defaultConfiguration()));
  }

  /**
   * Both readers must find a key we already know is declared on both sides.
   */
  public function testBothSidesCanBeReadAtAll(): void {
    self::assertContains(
      self::KNOWN_KEY,
      $this->schemaKeys,
      'The schema YAML was not read — every other assertion here is a '
      . 'negative and would pass against an empty list.',
    );
    self::assertContains(
      self::KNOWN_KEY,
      $this->defaultKeys,
      'defaultConfiguration() was not read.',
    );
  }

  /**
   * Every schema key has a default, so no block renders with the key absent.
   */
  public function testEverySchemaKeyHasADefault(): void {
    $missing = array_values(array_diff($this->schemaKeys, $this->defaultKeys));

    self::assertSame([], $missing, sprintf(
      'These keys are declared in %s but CopyrightBlock::defaultConfiguration() '
      . 'does not supply them: %s. A block will render with the key absent and '
      . 'every read must then survive a missing index.',
      self::SCHEMA_ID,
      implode(', ', $missing),
    ));
  }

  /**
   * Every default has a schema key, so nothing is stored unvalidated.
   */
  public function testEveryDefaultHasASchemaKey(): void {
    $undeclared = array_values(array_diff($this->defaultKeys, $this->schemaKeys));

    self::assertSame([], $undeclared, sprintf(
      'CopyrightBlock::defaultConfiguration() supplies these keys, which %s '
      . 'does not declare: %s. Core will store them and never validate them, '
      . 'and the Kernel schema test cannot see a key nobody declared.',
      self::SCHEMA_ID,
      implode(', ', $undeclared),
    ));
  }

  /**
   * The schema declares no default_value, because the block plugin owns that.
   *
   * The control that keeps this from being a tautology: the same YAML is
   * searched for a marker it definitely contains (`type:`), so an empty result
   * here means the file really has no `default_value` rather than that the
   * file was never read.
   */
  public function testTheSchemaDeclaresNoDefaultValue(): void {
    $path = __DIR__ . '/../../../config/schema/apex_copyright.schema.yml';
    $raw = (string) file_get_contents($path);

    self::assertStringContainsString(
      'type:',
      $raw,
      'The schema file was not read, so the assertion below proves nothing.',
    );
    self::assertStringNotContainsString(
      'default_value',
      $raw,
      'A schema default_value appeared in a BLOCK schema. Core applies '
      . 'BlockPluginInterface::defaultConfiguration() for block settings, so a '
      . 'schema default here is a second owner for a fact that already has '
      . 'one — and the two can disagree with nothing reporting it.',
    );
  }

  /**
   * Filters a key list down to this module's own namespaced keys.
   *
   * `block_settings` contributes core's own keys (id, label, provider, …) to
   * the mapping, and those are core's to own, not ours.
   *
   * @param list<string> $keys
   *   Raw key list.
   *
   * @return list<string>
   *   Sorted `copyright__`-prefixed keys.
   */
  private function ownKeys(array $keys): array {
    $own = array_values(array_filter(
      $keys,
      static fn (string $k): bool => str_starts_with($k, 'copyright__'),
    ));
    sort($own);
    return $own;
  }

}
