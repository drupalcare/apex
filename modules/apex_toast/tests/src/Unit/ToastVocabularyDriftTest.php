<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_toast\Unit;

use Drupal\apex_toast\ApexToastDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins the toast position/animation vocabularies: schema Choice <-> allowlist.
 *
 * The vocabulary is stated twice, and has to be: the schema's `Choice`
 * constraint is the contract a site's config is written against, and
 * `ApexToastDefaults::POSITIONS` / `::ANIMATIONS` are the runtime allowlist the
 * render path checks a stored value against. A YAML constraint cannot read a
 * PHP constant, so the two are pinned rather than merged.
 *
 * If they drift, neither direction is loud:
 * - a schema value the allowlist rejects saves as valid and renders as the
 *   default, a control that does nothing;
 * - an allowlist value the schema forbids renders from config the contract
 *   calls invalid.
 *
 * The `Choice` constraint is documentation only here (nothing is
 * `FullyValidatable`), so the runtime allowlist is the only real gate.
 *
 * @see \Drupal\Tests\apex_toast\Unit\ToastColorFallbackDriftTest
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_toast')]
final class ToastVocabularyDriftTest extends UnitTestCase {

  /**
   * The schema's top-level config name.
   */
  private const SCHEMA_ID = 'apex_apex_toast.theme_settings';

  /**
   * Decoded schema mapping.
   *
   * @var array<string, array<string, mixed>>
   */
  private array $mapping;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $path = __DIR__ . '/../../../config/schema/apex_toast.schema.yml';
    /** @var array<string, array<string, mixed>> $decoded */
    $decoded = Yaml::decode((string) file_get_contents($path));
    /** @var array<string, array<string, mixed>> $mapping */
    $mapping = $decoded[self::SCHEMA_ID]['mapping'] ?? [];
    $this->mapping = $mapping;
  }

  /**
   * The schema was read and does declare the constraints under test.
   *
   * A schema that parsed to nothing would make the set comparisons below
   * compare two empty lists and pass.
   */
  public function testTheSchemaWasReadAndDeclaresChoices(): void {
    self::assertNotEmpty($this->mapping, 'The schema mapping parsed empty.');
    foreach (['toast__position_value', 'toast__animation_value'] as $key) {
      self::assertNotEmpty(
        $this->choicesFor($key),
        sprintf('%s declares no Choice constraint to compare against.', $key),
      );
    }
  }

  /**
   * The schema's choices and the runtime allowlist are the same set.
   *
   * @param string $settingKey
   *   The theme-settings key carrying the Choice constraint.
   * @param string $constantName
   *   The private allowlist constant on the builder.
   */
  #[DataProvider('vocabularyProvider')]
  public function testTheSchemaChoicesEqualTheRuntimeAllowlist(
    string $settingKey,
    string $constantName,
  ): void {
    $choices = $this->choicesFor($settingKey);
    $allowed = $this->allowlist($constantName);

    self::assertSame(
      $choices,
      $allowed,
      sprintf(
        "The Choice constraint on %s and ApexToastDefaults::%s disagree.\n"
        . "  schema only:   %s\n"
        . "  allowlist only: %s\n"
        . 'A value in the schema but not the allowlist saves and then renders '
        . 'as the default; a value in the allowlist but not the schema renders '
        . 'from config the contract calls invalid.',
        $settingKey,
        $constantName,
        implode(', ', array_diff($choices, $allowed)) ?: '(none)',
        implode(', ', array_diff($allowed, $choices)) ?: '(none)',
      ),
    );
  }

  /**
   * The declared default is itself a member of the vocabulary.
   *
   * Checked against the runtime allowlist, not the schema list: a default the
   * render path would reject falls back silently on every fresh install.
   *
   * @param string $settingKey
   *   The theme-settings key.
   * @param string $constantName
   *   The private allowlist constant on the builder.
   */
  #[DataProvider('vocabularyProvider')]
  public function testTheDeclaredDefaultIsAcceptedByTheRuntimeAllowlist(
    string $settingKey,
    string $constantName,
  ): void {
    $default = $this->mapping[$settingKey]['default_value'] ?? NULL;
    self::assertIsString($default, sprintf('%s declares no default.', $settingKey));

    self::assertContains(
      $default,
      $this->allowlist($constantName),
      sprintf(
        'The shipped default for %s is "%s", which ApexToastDefaults::%s '
        . 'does not accept. Every fresh install would fall back silently.',
        $settingKey,
        $default,
        $constantName,
      ),
    );
  }

  /**
   * The two vocabularies under test.
   *
   * @return list<array{string, string}>
   *   Setting key and the constant that must match it.
   */
  public static function vocabularyProvider(): array {
    return [
      ['toast__position_value', 'POSITIONS'],
      ['toast__animation_value', 'ANIMATIONS'],
    ];
  }

  /**
   * Returns a key's Choice values, sorted.
   *
   * @param string $key
   *   The theme-settings key.
   *
   * @return list<string>
   *   Sorted choices.
   */
  private function choicesFor(string $key): array {
    /** @var list<string> $choices */
    $choices = $this->mapping[$key]['constraints']['Choice']['choices'] ?? [];
    $choices = array_values($choices);
    sort($choices);
    return $choices;
  }

  /**
   * Returns a private allowlist constant from the builder, sorted.
   *
   * Reflection, so this test reads the constants rather than becoming a third
   * copy of them.
   *
   * @param string $name
   *   The constant name.
   *
   * @return list<string>
   *   Sorted allowed values.
   */
  private function allowlist(string $name): array {
    $constant = new \ReflectionClassConstant(ApexToastDefaults::class, $name);
    /** @var list<string> $value */
    $value = $constant->getValue();
    $value = array_values($value);
    sort($value);
    return $value;
  }

}
