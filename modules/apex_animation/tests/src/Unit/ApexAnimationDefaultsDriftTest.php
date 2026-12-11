<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_animation\Unit;

use Drupal\apex_animation\ApexAnimationDefaults;
use Drupal\apex_animation\Service\Animation\AnimationOptionsProviderInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for apex_animation theme settings.
 *
 * The single source of truth for every toggle-gated animation setting — and,
 * since FINDING (f) was settled on 2026-08-11, for the two text-animation
 * speeds as well — is a constant on ApexAnimationDefaults; the theme settings
 * subscriber reads those constants as its `??` fallbacks and the reset submit
 * handler restores them. This test asserts the config schema default_value
 * literals stay in lockstep.
 *
 * The speeds are the reason the coverage matters rather than being a formality.
 * They sat outside this class by an explicit scope note, and while they did,
 * the schema, the form builder and the render hook each said `5s` while
 * `apex_theme` shipped `10s` — so every install painted at 10s and no test
 * could see the disagreement, because this one only iterated what the class
 * owned.
 *
 * @group apex_animation
 */
#[Group('apex_animation')]
final class ApexAnimationDefaultsDriftTest extends UnitTestCase {

  /**
   * Decoded config schema mapping keyed by setting name.
   *
   * @var array<string, array<string, mixed>>
   */
  private array $schema;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $path = __DIR__ . '/../../../config/schema/apex_animation.schema.yml';
    $decoded = Yaml::decode((string) file_get_contents($path));
    $this->schema = $decoded['apex_apex_animation.theme_settings']['mapping'];
  }

  /**
   * Every schema default_value must equal its owner constant.
   *
   * @param string $settingName
   *   The theme-settings key.
   * @param mixed $ownerConstant
   *   The canonical value from ApexAnimationDefaults.
   */
  #[DataProvider('defaultsProvider')]
  public function testSchemaDefaultMatchesOwnerConstant(
    string $settingName,
    mixed $ownerConstant,
  ): void {
    self::assertArrayHasKey($settingName, $this->schema);
    self::assertArrayHasKey('default_value', $this->schema[$settingName]);
    self::assertSame(
      $ownerConstant,
      $this->schema[$settingName]['default_value'],
      sprintf(
        'Schema default for %s drifted from its owner constant.',
        $settingName,
      ),
    );
  }

  /**
   * Data provider mapping each setting to its owner constant.
   *
   * @return array<string, array{string, mixed}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    $cases = [];
    foreach (ApexAnimationDefaults::schemaDefaults() as $key => $value) {
      $cases[$key] = [$key, $value];
    }
    return $cases;
  }

  /**
   * Every gating toggle must also declare its own default state.
   *
   * GatedSettings() and toggleDefaults() are two views of the same feature
   * list; a toggle added to one and not the other would be reset without ever
   * being defaulted, or vice versa.
   */
  public function testEveryGatingToggleHasADeclaredDefault(): void {
    $toggles = ApexAnimationDefaults::toggleDefaults();

    foreach (array_keys(ApexAnimationDefaults::gatedSettings()) as $toggle) {
      self::assertArrayHasKey($toggle, $toggles);
      self::assertFalse(
        $toggles[$toggle],
        sprintf('Feature toggle %s must ship off.', $toggle),
      );
    }
  }

  /**
   * The animated-region roster and the config schema name the same regions.
   *
   * WHY THIS IS A ROSTER PIN AND NOT A FORMALITY. `ANIMATED_REGIONS` is the
   * single source of truth for which containers get an animated border and a
   * hover scale: `ApexAnimationHooks::pageAttachments()` loops it to emit the
   * CSS, `::preprocessPage()` loops it to add the container classes,
   * `ThemeSettingsSubscriber` loops it to build the fieldsets, and both
   * `gatedSettings()` and `toggleDefaults()` derive from it.
   *
   * That ubiquity is exactly what makes a dropped member invisible. Every
   * existing assertion in this class derives BOTH of its sides from the same
   * constant, so removing `footer` shrinks the expectation at the moment it
   * shrinks the behavior — the seven footer settings would keep their schema
   * entries, keep their stored values, vanish from the form and stop painting,
   * and this file would stay green. Measured while writing this test:
   * `testEveryGatingToggleHasADeclaredDefault()` compares `gatedSettings()`
   * with `toggleDefaults()`, and both are loops over the same constant.
   *
   * The schema is the independent second source: its 21 per-region keys are
   * hand-written literals that no code derives from the constant, so comparing
   * the two catches a drop in either direction.
   */
  public function testTheAnimatedRegionRosterMatchesTheSchema(): void {
    $inSchema = [];
    foreach (array_keys($this->schema) as $key) {
      if (preg_match('/^animation__region_([a-z]+)_/', (string) $key, $m)) {
        $inSchema[$m[1]] = TRUE;
      }
    }
    $found = array_keys($inSchema);
    sort($found);

    // The control: a schema that matched nothing would make the comparison
    // below succeed against an empty set on both sides if the constant were
    // also emptied. Assert the scan found something first.
    self::assertNotEmpty(
      $found,
      'No animation__region_* keys were found in the schema, so the '
      . 'comparison below proves nothing.',
    );

    $declared = AnimationOptionsProviderInterface::ANIMATED_REGIONS;
    sort($declared);

    self::assertSame(
      $declared,
      $found,
      'ANIMATED_REGIONS and the config schema disagree about which regions '
      . 'can be animated. A region in the schema but not the constant keeps '
      . 'its stored settings and its form fieldset disappears; a region in '
      . 'the constant but not the schema fails config validation on save.',
    );
  }

  /**
   * The default text-animation speed is a member of the allowlist it feeds.
   *
   * Two constants, deliberately in two classes: the *set* belongs to the
   * options provider, which offers it and allowlists against it; the *default*
   * belongs here, with every other module default. That split is only safe
   * while the default is in the set — a default outside it would be rejected by
   * the render hook it is the fallback for, which is a fallback that falls
   * through.
   */
  public function testTheDefaultSpeedIsOneOfTheOfferedSpeeds(): void {
    self::assertContains(
      ApexAnimationDefaults::TEXT_ANIMATION_SPEED,
      AnimationOptionsProviderInterface::ANIMATION_SPEEDS,
    );
  }

  /**
   * Every keyword allowlist must equal the schema Choice list it guards.
   *
   * The allowlist is what the render hook enforces and what the settings form
   * builds its options from; the schema Choice list is documentation only,
   * because no mapping here is FullyValidatable and Drupal therefore never
   * checks it on save. Two statements of one fact, so they are compared: a
   * keyword added to the schema but not the const would be offered nowhere
   * and rejected at render, and one added the other way round would render a
   * value the schema calls invalid.
   *
   * @param string $settingName
   *   The theme-settings key carrying the Choice constraint.
   * @param list<string> $allowlist
   *   The canonical set the render path enforces.
   */
  #[DataProvider('keywordAllowlistProvider')]
  public function testSchemaChoicesMatchTheRenderAllowlist(
    string $settingName,
    array $allowlist,
  ): void {
    self::assertArrayHasKey($settingName, $this->schema);
    $choices = $this->schema[$settingName]['constraints']['Choice']['choices'];

    sort($choices);
    sort($allowlist);
    self::assertSame(
      $allowlist,
      $choices,
      sprintf(
        'Schema Choice list for %s drifted from the render allowlist.',
        $settingName,
      ),
    );
  }

  /**
   * Data provider mapping each keyword setting to its render allowlist.
   *
   * @return array<string, array{string, list<string>}>
   *   Test cases.
   */
  public static function keywordAllowlistProvider(): array {
    $cases = [
      'animation__site_name_speed' => [
        'animation__site_name_speed',
        AnimationOptionsProviderInterface::ANIMATION_SPEEDS,
      ],
      'animation__title_speed' => [
        'animation__title_speed',
        AnimationOptionsProviderInterface::ANIMATION_SPEEDS,
      ],
    ];

    foreach (AnimationOptionsProviderInterface::ANIMATED_REGIONS as $region) {
      $key = "animation__region_{$region}_border_style";
      $cases[$key] = [
        $key,
        AnimationOptionsProviderInterface::REGION_BORDER_STYLES,
      ];
    }

    return $cases;
  }

  /**
   * Every var() fallback in the module's CSS restates its owner constant.
   *
   * CLAUDE.md rule 34 clause 3 says an inline `var(--x, 800ms)` fallback is
   * another copy of a default, unpinned and free to drift. Four of them sit in
   * this module's stylesheets, and they cannot simply be deleted: `apex_theme`
   * declares none of these four properties, so the fallback is the only
   * statement of the value that survives if the hook ever stops emitting. That
   * makes this the rule's own remedy — "the one copy you cannot delete gets a
   * drift test".
   *
   * The drift is genuinely silent today.
   * `ApexAnimationHooks::pageAttachments()` emits the speed block on every
   * apex-themed page, so the fallbacks never apply; a value that drifted from
   * the constant would paint nothing wrong until the day the emission is gated,
   * and then it would paint the wrong number with every gate green.
   *
   * `--apex-animation-speed` is included even though nothing emits it. It is
   * the `[class*="animate-apex-"]` extension point (see
   * AnimationCssVariableContractDriftTest), so its fallback IS load-bearing —
   * which is a stronger reason to pin it to the same owner, not a reason to
   * exempt it.
   *
   * @param string $stylesheet
   *   Repo-relative path to the stylesheet carrying the fallback.
   * @param string $property
   *   The custom property being read.
   * @param string $expected
   *   The fallback text the owner constant resolves to.
   */
  #[DataProvider('cssFallbackProvider')]
  public function testTheStylesheetFallbackMatchesItsOwnerConstant(
    string $stylesheet,
    string $property,
    string $expected,
  ): void {
    $path = __DIR__ . '/../../../' . $stylesheet;
    self::assertFileExists(
      $path,
      'The stylesheet moved, so this assertion would pass by reading nothing.',
    );
    $css = (string) file_get_contents($path);

    // The control: find the read before reasoning about its fallback. A
    // renamed property and a drifted fallback are different findings, and
    // without this the second silently reports as the first.
    self::assertMatchesRegularExpression(
      '/var\(\s*' . preg_quote($property, '/') . '\s*,/',
      $css,
      sprintf('%s is not read with a fallback in %s.', $property, $stylesheet),
    );

    preg_match(
      '/var\(\s*' . preg_quote($property, '/') . '\s*,\s*([^)]+)\)/',
      $css,
      $match,
    );
    self::assertSame(
      $expected,
      trim($match[1]),
      sprintf(
        'The %s fallback in %s drifted from its owner constant. The settings '
        . 'form would show one default and an ungated page would paint the '
        . 'other.',
        $property,
        $stylesheet,
      ),
    );
  }

  /**
   * Data provider mapping each CSS fallback to the constant that owns it.
   *
   * @return array<string, array{string, string, string}>
   *   Test cases: stylesheet, property, expected fallback text.
   */
  public static function cssFallbackProvider(): array {
    $speed = ApexAnimationDefaults::TEXT_ANIMATION_SPEED;

    return [
      'site name speed' => [
        'assets/css/text-animation-base.css',
        '--apex-animation-site-name-speed',
        $speed,
      ],
      'page title speed' => [
        'assets/css/text-animation-base.css',
        '--apex-animation-title-speed',
        $speed,
      ],
      'custom-usage speed' => [
        'assets/css/text-animation-base.css',
        '--apex-animation-speed',
        $speed,
      ],
      'page load duration' => [
        'assets/css/page-load.css',
        '--apex-animation-page-load-duration',
        ApexAnimationDefaults::PAGE_LOAD_DURATION . 'ms',
      ],
      'view transition duration' => [
        'assets/css/view-transitions.css',
        '--apex-animation-view-transition-duration',
        ApexAnimationDefaults::VIEW_TRANSITIONS_DURATION . 'ms',
      ],
    ];
  }

}
