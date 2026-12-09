<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu_badge\Unit;

use Drupal\apex_menu_badge\MenuBadgeDefaults;
use Drupal\Component\Serialization\Yaml;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for the auto-badge settings.
 *
 * The single source of truth for the auto-badge toggle and everything it
 * gates is a constant on MenuBadgeDefaults: the settings form reads them as
 * its `??` fallbacks, AutoBadgeService reads them when config is missing, and
 * the reset performed when the toggle is unchecked restores them. The shipped
 * install config cannot reference PHP, so this test asserts the two agree.
 */
#[Group('apex_menu_badge')]
final class MenuBadgeDefaultsDriftTest extends UnitTestCase {

  /**
   * Decoded config/install/apex_menu_badge.settings.yml.
   *
   * @var array<string, mixed>
   */
  private array $installed;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $path = __DIR__
      . '/../../../config/install/apex_menu_badge.settings.yml';
    $this->installed = (array) Yaml::decode((string) file_get_contents($path));
  }

  /**
   * Every owned default must equal the value a fresh install ships.
   *
   * @param string $settingName
   *   The config key.
   * @param mixed $ownerConstant
   *   The canonical value from MenuBadgeDefaults.
   */
  #[DataProvider('defaultsProvider')]
  public function testInstallValueMatchesOwnerConstant(
    string $settingName,
    mixed $ownerConstant,
  ): void {
    self::assertArrayHasKey($settingName, $this->installed);
    self::assertSame(
      $ownerConstant,
      $this->installed[$settingName],
      sprintf(
        'Installed value for %s drifted from its owner constant.',
        $settingName,
      ),
    );
  }

  /**
   * Data provider mapping each owned setting to its constant.
   *
   * @return array<string, array{string, mixed}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    $cases = [];
    foreach (MenuBadgeDefaults::autoBadgeDefaults() as $key => $value) {
      $cases[$key] = [$key, $value];
    }
    return $cases;
  }

  /**
   * The gate map covers exactly the fields the toggle's #states hides.
   *
   * Pins the map's shape so a field added to the gated fieldset without a
   * matching reset entry, or an ungated display setting wrongly added here,
   * fails loudly instead of silently surviving the toggle.
   */
  public function testGateMapCoversExactlyTheGatedFields(): void {
    self::assertSame(
      ['enable_auto_badges'],
      array_keys(MenuBadgeDefaults::gatedSettings()),
    );
    self::assertSame(
      [
        'new_content_days',
        'updated_content_days',
        'auto_badge_priority',
      ],
      array_keys(MenuBadgeDefaults::gatedSettings()['enable_auto_badges']),
    );
  }

  /**
   * The shipped `default_style` equals its owner constant.
   *
   * Not part of ::autoBadgeDefaults() since it takes no part in the reset,
   * but it is declared in two places that cannot see each other, and three
   * read paths resolve an unset per-item style through it.
   */
  public function testInstalledDefaultStyleMatchesItsConstant(): void {
    self::assertSame(
      MenuBadgeDefaults::DEFAULT_STYLE,
      $this->installed['default_style'] ?? NULL,
    );
  }

  /**
   * The style allowlist matches the styles both forms actually offer.
   *
   * ::resolveStyle() clamps `default_style` to ::STYLES before it reaches the
   * class `apex-menu__badge--style-{style}`. A style added to the selects but
   * not here silently falls back to 'default'; one removed from the CSS but
   * left here emits a class no stylesheet defines.
   */
  public function testStyleAllowlistMatchesTheOfferedStyles(): void {
    // The badge SDC's own enum, which is what the CSS is written against.
    $schema = (array) Yaml::decode((string) file_get_contents(
      __DIR__ . '/../../../components/badge/badge.component.yml',
    ));
    $enum = $schema['props']['properties']['style']['enum'] ?? NULL;

    self::assertSame(MenuBadgeDefaults::STYLES, $enum);
    self::assertContains(MenuBadgeDefaults::DEFAULT_STYLE, MenuBadgeDefaults::STYLES);
  }

  /**
   * An unrecognized or absent stored style resolves to the shipped default.
   *
   * The clamp guards config before a CSS class name, so hostile cases are
   * named.
   */
  public function testResolveStyleClampsAnythingUnrecognized(): void {
    self::assertSame('pill', MenuBadgeDefaults::resolveStyle('pill'));
    self::assertSame(
      MenuBadgeDefaults::DEFAULT_STYLE,
      MenuBadgeDefaults::resolveStyle(NULL),
    );
    self::assertSame(
      MenuBadgeDefaults::DEFAULT_STYLE,
      MenuBadgeDefaults::resolveStyle(''),
    );
    self::assertSame(
      MenuBadgeDefaults::DEFAULT_STYLE,
      MenuBadgeDefaults::resolveStyle('pill" onload="alert(1)'),
    );
    self::assertSame(
      MenuBadgeDefaults::DEFAULT_STYLE,
      MenuBadgeDefaults::resolveStyle(['pill']),
    );
  }

  /**
   * The ungated settings stay out of the reset.
   *
   * `default_style` gates nothing; `enabled_menus` is a per-menu opt-in whose
   * badges are unrecoverable editor content. Both are absent from the gate
   * map.
   */
  public function testUngatedSettingsAreNotReset(): void {
    $gated = MenuBadgeDefaults::gatedSettings()['enable_auto_badges'];
    foreach (['default_style', 'enabled_menus'] as $key) {
      self::assertArrayNotHasKey($key, $gated);
      self::assertArrayHasKey($key, $this->installed);
    }
  }

}
