<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Kernel;

use Drupal\apex\Traits\ThemeSettingsAccessTrait;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\KernelTests\KernelTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * A setting with nothing stored reads back its module's schema default.
 *
 * Core's read path (ThemeSettingsProvider::getSetting()) returns the stored
 * value or NULL and never consults a schema `default_value`, so an unseeded
 * key falls through to whatever $default the call site passes, and many read
 * sites pass none. ThemeSettingsAccessTrait consults the merged schema between
 * those two steps, and this is the proof that it does.
 *
 * The schema is the right owner: ApexConfigSchemaInfo merges a module's
 * `apex_<module>.theme_settings` fragment into apex_theme.settings only when
 * that module is installed, so a default is present exactly when its feature
 * is.
 *
 * @see \Drupal\apex\Service\Config\SchemaDefaultsResolver
 * @see \Drupal\Tests\apex\Kernel\DefaultlessSettingReadTest
 */
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class SchemaDefaultReadTest extends KernelTestBase {

  use ApexThemeInstallTrait;
  use ThemeSettingsAccessTrait;

  /**
   * A key apex_share declares a default for, and the value it declares.
   */
  private const SCHEMA_KEY = 'share__style';
  private const SCHEMA_VALUE = 'icon_only';

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'apex',
    'apex_theme_settings',
    'apex_social',
    'apex_share',
  ];

  /**
   * The instrument: the merged schema really does declare that default.
   *
   * Checked first: every assertion below is meaningless if the fragment never
   * merged.
   */
  public function testTheMergedSchemaDeclaresTheDefault(): void {
    $resolver = $this->container->get('apex.config.schema_defaults');

    $this->assertTrue(
      $resolver->hasDefault(self::SCHEMA_KEY),
      'apex_share\'s theme_settings fragment did not merge into '
      . 'apex_theme.settings, so this class cannot test the read path.',
    );
    $this->assertSame(self::SCHEMA_VALUE, $resolver->getDefault(self::SCHEMA_KEY));

    // The negative half. A resolver that answered for every name would make
    // hasDefault() useless as a gate.
    $this->assertFalse($resolver->hasDefault('share__not_a_real_key'));
  }

  /**
   * Nothing is stored for the key -- so a value read back came from schema.
   *
   * Without it, a read returning 'icon_only' would be equally consistent with
   * the value simply being in config.
   */
  public function testNothingIsStoredForTheKey(): void {
    $provider = $this->container->get(ThemeSettingsProvider::class);

    $this->assertNull(
      $provider->getSetting(self::SCHEMA_KEY, 'apex_theme'),
      'A value is stored for ' . self::SCHEMA_KEY . ', so this suite cannot '
      . 'tell a schema default from a stored one.',
    );
  }

  /**
   * The read returns the schema default, not the caller\'s.
   */
  public function testAnUnstoredKeyReadsItsSchemaDefault(): void {
    $this->assertSame(
      self::SCHEMA_VALUE,
      $this->getStringSetting(self::SCHEMA_KEY, 'apex_theme', 'CALLER'),
      'The read fell through to the value this call site passed. The schema '
      . 'step in ThemeSettingsAccessTrait is not running.',
    );

    // And with no $default at all -- the shape 43 real call sites use, which
    // is where the silent NULL would have appeared.
    $this->assertSame(
      self::SCHEMA_VALUE,
      $this->getStringSetting(self::SCHEMA_KEY, 'apex_theme'),
    );
  }

  /**
   * A key the schema says nothing about still yields the caller's default.
   *
   * The other direction. The schema step must supply a default, never invent
   * one, or it would silently swallow every call site's own value.
   */
  public function testAKeyWithNoSchemaDefaultKeepsTheCallerDefault(): void {
    $this->assertSame(
      'CALLER',
      $this->getStringSetting('share__not_a_real_key', 'apex_theme', 'CALLER'),
    );
    $this->assertNull(
      $this->getStringSetting('share__not_a_real_key', 'apex_theme'),
    );
  }

  /**
   * A stored value still beats the schema default.
   *
   * The ordering half: schema fills a gap, it never overrides a decision the
   * site owner actually made.
   *
   * The theme has to be installed for this one:
   * ThemeSettingsProvider::buildThemeSettings() merges `<theme>.settings` only
   * inside `if (isset($themes[$theme]))`, so for a theme the handler does not
   * list the stored object is never read
   * (core/lib/Drupal/Core/Extension/ThemeSettingsProvider.php:85-93).
   */
  public function testAStoredValueStillWins(): void {
    $this->skipUnlessApexThemeAvailable();
    $this->container->get('module_installer')
      ->install($this->apexThemeModuleDependencies());
    $this->container->get('theme_installer')->install(['apex_theme']);

    $this->config('apex_theme.settings')
      ->set(self::SCHEMA_KEY, 'label_only')
      ->save();

    // The control: the provider itself can now see the stored value, so a
    // failure below is the trait's ordering rather than core's merge.
    $this->assertSame(
      'label_only',
      $this->container->get(ThemeSettingsProvider::class)
        ->getSetting(self::SCHEMA_KEY, 'apex_theme'),
    );

    $this->assertSame(
      'label_only',
      $this->getStringSetting(self::SCHEMA_KEY, 'apex_theme', 'CALLER'),
    );
  }

}
