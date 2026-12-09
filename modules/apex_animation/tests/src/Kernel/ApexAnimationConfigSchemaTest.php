<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Kernel;

use Drupal\apex_animation\Service\Animation\AnimationAttacherInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\SettingsSchemaRosterTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Verifies apex_animation's config keys all validate against config schema.
 *
 * KernelTestBase enables strict config-schema checking, and this saves every
 * setting the module advertises so a missing or wrong schema entry throws.
 *
 * The roster comes from the FEATURE PROVIDER, not from the schema file. An
 * earlier version of this test read the key list out of the very file it was
 * guarding, which made it blind to a deleted key: the expectation moved with
 * the code. Measured 2026-08-21 on this module — deleting the whole
 * `animation__title` mapping block left it `OK (1 test, 2 assertions)`,
 * byte-identical to its baseline. SettingsSchemaRosterTrait records the
 * measurement, the control that proves the mutation is detectable, and why
 * ApexAnimationFeatureProvider::getSettingsKeys() is the right second source.
 *
 * Scope note, so the green run is not read as more than it measured: the
 * trait's guard covers a MISSING key and a key with no `type:`. It does not
 * cover a key whose declared `type:` is wrong — core's strict schema checking
 * does not reject a string stored against an integer definition here.
 */
#[Group('apex_animation')]
#[RunTestsInSeparateProcesses]
final class ApexAnimationConfigSchemaTest extends KernelTestBase {

  use SettingsSchemaRosterTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_animation',
  ];

  /**
   * Every advertised setting has a schema entry and validates on save.
   */
  public function testConfigKeysHaveSchema(): void {
    [$configName, $mapping]
      = $this->assertSchemaRosterMatchesFeatureProvider('apex_animation');

    $config = $this->config($configName);
    foreach ($mapping as $key => $definition) {
      // Rule 23's scalar gate: this is a YAML-decoded array, so a numeric
      // key is what a malformed schema file would produce here. The gate was
      // in this test before the 2026-08-21 rewrite and the rewrite dropped it
      // by copying apex_toast's loop, which is missing it too.
      if (!is_string($key)) {
        continue;
      }
      if (is_array($definition)
        && array_key_exists('default_value', $definition)) {
        $config->set($key, $definition['default_value']);
      }
    }
    // Strict schema checking validates every set key on save; a missing
    // or wrong schema entry would throw a SchemaIncompleteException.
    $config->save();

    $this->assertNotEmpty($config->getName());
  }

  /**
   * Every setting key the attacher interface names has a schema entry.
   *
   * RELOCATED FROM Functional in the Stage 2 walk, 2026-08-21, unchanged
   * except for this note. It lived in `AnimationPageOutputTest`, where it
   * installed a whole site to read a resolved schema definition — and it
   * renders no page and asserts nothing a page could show, so it failed
   * STAGE-2-CHECKLIST.md § S2-D3. The container is genuinely needed
   * (`config.typed` RESOLVES the definition; the raw YAML is not the same
   * thing), which makes Kernel the right tier and Unit the wrong one.
   *
   * WHAT IT GUARDS. FINDING (e) of the Stage 1 walk was a constant that named
   * nothing: `SETTING_SCROLL_REVEAL` pointed at `animation__scroll_reveal_on`,
   * which was in no schema, no form and no default — so
   * `hasScrollRevealAnimation()` was a permanent FALSE sitting on a public
   * interface, where it reads as a supported capability rather than as dead
   * code. Constant and method are gone.
   *
   * Asserted as the general rule rather than as the absence of that one name,
   * because the absence of a deleted constant is not something a test can
   * usefully fail on: this fails on the *next* setting key that names a home
   * it does not have.
   *
   * It is a THIRD statement of the key roster, and deliberately so. The test
   * above compares the schema with the feature provider; this compares the
   * schema with the attacher interface's constants. Two different pairs, and
   * a key can go missing from either.
   */
  public function testEverySettingKeyTheInterfaceNamesHasASchemaEntry(): void {
    $mapping = $this->container->get('config.typed')
      ->getDefinition('apex_apex_animation.theme_settings')['mapping'];

    // A whole key starts with the setting prefix and does not end mid-word.
    // SETTING_REGION_PREFIX ('animation__region_') and the two suffixes
    // ('_border_on', '_hover_on') are halves that only become a key once a
    // region name is put between them, so both filters are needed.
    $whole = [];
    $constants = (new \ReflectionClass(AnimationAttacherInterface::class))
      ->getConstants();
    foreach ($constants as $name => $value) {
      if (is_string($value) && str_starts_with($value, 'animation__')
        && !str_ends_with($value, '_')) {
        $whole[$name] = $value;
      }
    }

    // Rule 33: prove the filter finds a positive before trusting the loop.
    $this->assertArrayHasKey('SETTING_PAGE_LOAD', $whole);
    foreach ($whole as $name => $key) {
      // Rule 23's scalar gate. The keys are PHP constant names, so this can
      // never fire, but the sniff requires the guard on every keyed traversal
      // and a uniform rule is worth more than the one exemption — the same
      // call the module's own ThemeSettingsSubscriber makes.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($name)) {
        continue;
      }
      $this->assertArrayHasKey(
        $key,
        $mapping,
        $name . ' names a setting the schema does not declare.',
      );
    }
  }

}
