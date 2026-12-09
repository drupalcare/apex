<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_form\Unit;

use Drupal\apex\Service\Form\Color\ColorFieldBuilderInterface;
use Drupal\apex\Service\Form\Dimension\DimensionFieldBuilder;
use Drupal\apex\Service\Security\CssDimensionSanitizer;
use Drupal\apex\Service\Security\CssKeywordSanitizer;
use Drupal\apex_form\ApexFormDefaults;
use Drupal\apex_form\Service\Form\FormElementsFormBuilder;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\TranslationInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The float-label toggle exists, defaults to off, and decides the attachment.
 *
 * Pins two things: the default is FALSE (the behavior restyles every labeled
 * field, so it is opt-in), and the stored value decides the attachment.
 *
 * Unit rather than Kernel because `apex_theme` is not installed in the Kernel
 * environment, so `apex_theme.settings` has no schema there.
 *
 * @group apex_form
 */
#[Group('apex_form')]
#[CoversClass(FormElementsFormBuilder::class)]
final class FloatLabelToggleTest extends TestCase {

  /**
   * The setting key the whole feature hangs from.
   */
  private const KEY = 'form__float_label_on';

  /**
   * The constant and the schema agree, and both say off.
   */
  public function testTheDefaultIsOffInBothPlacesThatDeclareIt(): void {
    $this->assertFalse(
      ApexFormDefaults::FLOAT_LABEL_ON,
      'Float labels default to ON, which restyles every labeled field on '
      . 'every existing site the moment the module updates. The opt-in '
      . 'default is deliberate.',
    );

    $file = dirname(__DIR__, 3) . '/config/schema/apex_form.schema.yml';
    $this->assertFileExists($file);
    $schema = Yaml::decode((string) file_get_contents($file));
    $mapping = $schema['apex_apex_form.theme_settings']['mapping'] ?? NULL;

    // Control: a renamed top-level key would make NULL match NULL.
    $this->assertIsArray(
      $mapping,
      'The theme-settings schema mapping was not found at the path this test '
      . 'reads, so nothing below was actually examined.',
    );
    $this->assertArrayHasKey(
      self::KEY,
      $mapping,
      self::KEY . ' has no schema entry, so the value cannot round-trip a '
      . 'config export (hard rule 38).',
    );
    $this->assertSame('boolean', $mapping[self::KEY]['type'] ?? NULL);
    $this->assertSame(
      ApexFormDefaults::FLOAT_LABEL_ON,
      $mapping[self::KEY]['default_value'] ?? NULL,
      'The schema default and the constant disagree. This is the copy CSS and '
      . 'JS cannot read, so it is pinned rather than assumed (rule 34).',
    );
  }

  /**
   * Every value shape a site can store resolves the way it reads.
   *
   * The string `'1'` matters: `drush config:set` writes a string where the
   * schema declares a boolean.
   */
  public function testTheStoredValueDecidesWhetherTheFeatureIsOn(): void {
    // Unset must read as the default.
    $this->assertSame(
      ApexFormDefaults::FLOAT_LABEL_ON,
      $this->build([])->isFloatLabelOn('apex_theme'),
      'With nothing stored the toggle does not fall back to the declared '
      . 'default.',
    );

    foreach ([TRUE, 1, '1'] as $on) {
      $this->assertTrue(
        $this->build([self::KEY => $on])->isFloatLabelOn('apex_theme'),
        sprintf('A stored %s does not switch the feature on — the '
          . 'set-it-and-watch-nothing-happen defect this feature already had '
          . 'once.', var_export($on, TRUE)),
      );
    }

    foreach ([FALSE, 0, '0'] as $off) {
      $this->assertFalse(
        $this->build([self::KEY => $off])->isFloatLabelOn('apex_theme'),
        sprintf('A stored %s does not switch the feature off.',
          var_export($off, TRUE)),
      );
    }
  }

  /**
   * Builds the service with a stubbed settings provider.
   *
   * @param array<string, mixed> $settings
   *   Stored theme settings, keyed by setting name.
   *
   * @return \Drupal\apex_form\Service\Form\FormElementsFormBuilder
   *   The service under test.
   */
  private function build(array $settings): FormElementsFormBuilder {
    $provider = $this->createMock(ThemeSettingsProvider::class);
    $provider->method('getSetting')->willReturnCallback(
      static fn(string $key, ?string $theme = NULL): mixed
        => $settings[$key] ?? NULL,
    );

    $sanitizer = new CssDimensionSanitizer(new NullLogger());

    return new FormElementsFormBuilder(
      $provider,
      $sanitizer,
      new DimensionFieldBuilder(
        $this->createMock(TranslationInterface::class),
        $sanitizer,
      ),
      new CssKeywordSanitizer(),
      // Only the toggle is under test; no color field is built here.
      $this->createMock(ColorFieldBuilderInterface::class),
    );
  }

}
