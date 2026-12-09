<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_preloader\Kernel;

use Drupal\apex_preloader\PreloaderDefaults;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins each enum setting's default to the schema Choice list that owns it.
 *
 * THE DEFECT THIS EXISTS FOR — TWO COPIES OF ONE FACT AND NOTHING KEEPING THEM
 * EQUAL. `PreloaderDecisionService` clamps eight settings through private
 * `sanitize*()` methods, each carrying a hardcoded `$allowed` list;
 * `config/schema/apex_preloader.schema.yml` declares a `Choice` constraint for
 * the same keys; and `PreloaderDefaults` holds the fallback each clamp returns.
 * Decision Principle 1: the duplication IS the bug, and it needs a red test
 * rather than a latent one.
 *
 * WHY IT WAS WRITTEN 2026-08-22. An S2-C probe replaced
 * `sanitizeVisibility()`'s `in_array(...) ? $s : PreloaderDefaults::VISIBILITY`
 * with a bare pass-through. **The whole Unit tier stayed green, and so did all
 * 50 Functional tests** — every existing case stores a value that is already
 * legal, so no test in this module had ever taken the fallback branch.
 *
 * WHAT THIS PINS, AND WHAT IT DELIBERATELY DOES NOT. It pins the half that can
 * be checked without a themed site: **every clamp's fallback is itself a value
 * its own schema permits.** A default outside its own Choice list fails config
 * validation the moment anything writes it back, and it is the shape that
 * survives longest unnoticed, because the settings form still renders happily.
 *
 * The behavioral half — that the PHP allowlist accepts exactly what the schema
 * offers — needs `PreloaderDecisionService`, which stands down unless an APEX
 * theme is active, and installing `apex_theme` in a Kernel test pulls in twenty
 * modules. That half is recorded as a DEFER in
 * `docs/planning/stage2/apex_preloader.md` with the measurement above, rather
 * than approximated here by something cheaper that would not actually cover it.
 */
#[Group('apex_preloader')]
#[RunTestsInSeparateProcesses]
final class EnumOwnershipDriftTest extends KernelTestBase {

  /**
   * The schema type that owns these settings.
   */
  private const TYPE = 'apex_apex_preloader.theme_settings';

  /**
   * Setting key => the constant that is its documented fallback.
   */
  private const ENUMS = [
    'preloader__visibility' => PreloaderDefaults::VISIBILITY,
    'preloader__animation' => PreloaderDefaults::ANIMATION,
    'preloader__transition' => PreloaderDefaults::TRANSITION,
    'preloader__hide_on' => PreloaderDefaults::HIDE_ON,
  ];

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'block',
    'apex',
    'apex_theme_settings',
    'apex_preloader',
  ];

  /**
   * Every clamp's fallback is a value its own schema Choice list permits.
   */
  public function testEveryDefaultIsOnItsOwnChoiceList(): void {
    $checked = 0;

    foreach (self::ENUMS as $key => $default) {
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($key)) {
        continue;
      }
      $choices = $this->schemaChoices($key);

      // Without this an absent Choice list would make the assertion below
      // vacuous — the empty-result trap this walk kept running into.
      $this->assertNotEmpty($choices, "{$key} must declare a Choice list.");
      $this->assertContains(
        $default,
        $choices,
        "{$key}: the clamp falls back to '{$default}', which its own schema "
        . 'does not permit, so every write of that fallback is a config '
        . 'validation failure.',
      );
      $checked++;
    }

    $this->assertSame(4, $checked, 'All four enums were checked.');
  }

  /**
   * A key with no Choice reports an empty list, with a real one as control.
   *
   * Without the control this passes on a reader that has stopped finding
   * constraints at all and returns empty for everything.
   */
  public function testAKeyWithNoChoiceReportsEmpty(): void {
    $this->assertSame(
      [],
      $this->schemaChoices('preloader__text_text'),
      'A free-text key declares no Choice.',
    );

    $this->assertNotEmpty(
      $this->schemaChoices('preloader__visibility'),
      'Control: the reader is still finding Choice constraints.',
    );
  }

  /**
   * The Choice list the schema declares for one key.
   *
   * @param string $key
   *   The setting key.
   *
   * @return list<string>
   *   The allowed values, or an empty list when none are declared.
   */
  private function schemaChoices(string $key): array {
    $definition = \Drupal::service('config.typed')->getDefinition(self::TYPE);
    $choice = $definition['mapping'][$key]['constraints']['Choice'] ?? [];
    $values = is_array($choice) ? ($choice['choices'] ?? $choice) : [];

    return is_array($values) ? array_values(array_filter(
      $values,
      static fn(mixed $v): bool => is_string($v),
    )) : [];
  }

}
