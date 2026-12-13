<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\Color\HexColor;
use Drupal\apex_schemes\Service\ColorScheme\SignatureSchemeProvider;
use Drupal\Core\Extension\ExtensionPathResolver;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Psr\Log\LoggerInterface;

/**
 * Signature schemes reach the registry like any other provider.
 *
 * A signature scheme is a hand-authored stylesheet shipped in the module, one
 * of the maintainer's fifty Solo designs translated to APEX's regions. It is
 * not generated, so no engine, page mode or ground set touches it.
 *
 * It is a provider and nothing else: `ColorSchemeRegistry` takes
 * `!tagged_iterator apex_schemes.scheme_provider` and buckets by `category`,
 * so tagging one more service is the whole integration and the picker,
 * negotiator, rules and `ApexSchemesHooks::libraryInfoBuild()` need no edit.
 *
 * The palette is required: `ColorSchemeFormBuilder::buildSchemePickerRows()`
 * falls back to `PaletteRole::NEUTRAL_FALLBACK`, which would render every
 * signature scheme as five identical grays in the picker.
 *
 * @group apex_schemes
 */
#[CoversClass(SignatureSchemeProvider::class)]
#[Group('apex_schemes')]
final class SignatureSchemeProviderTest extends UnitTestCase {

  /**
   * A shipped scheme is offered with everything the registry contract needs.
   */
  public function testAShippedSchemeCarriesTheFullContract(): void {
    $schemes = $this->provider()->getSchemes();

    self::assertArrayHasKey('fixture-scheme', $schemes);
    $scheme = $schemes['fixture-scheme'];

    self::assertSame('fixture-scheme', $scheme['id']);
    self::assertSame('Fixture Scheme', $scheme['label']);
    self::assertSame('signature', $scheme['type']);

    // The five roles the picker draws its swatches from.
    self::assertSame(
      ['primary', 'secondary', 'accent', 'ink_light', 'ink_dark'],
      array_keys($scheme['palette']),
    );
    self::assertSame('#eac6ff', $scheme['palette']['accent']);
  }

  /**
   * Every signature scheme joins ONE picker group, whatever Solo called it.
   *
   * The registry buckets by `category`, so each scheme's Solo category would
   * scatter them across twelve groups among the nine APEX categories, under
   * Page mode and Region backgrounds, which do not apply to a finished
   * stylesheet. The group is always `signature`; the Solo category rides
   * along as metadata.
   */
  public function testEverySchemeJoinsTheSingleSignatureGroup(): void {
    $scheme = $this->provider()->getSchemes()['fixture-scheme'];

    self::assertSame('signature', $scheme['category']);
    self::assertSame('test-category', $scheme['solo_category']);
  }

  /**
   * The scheme's own sentence travels with it.
   *
   * `buildSchemePickerRows()` reads descriptions from the `scheme_templates`
   * scan, where a signature scheme has no template, so it must carry its own.
   */
  public function testTheDescriptionTravelsWithTheScheme(): void {
    $scheme = $this->provider()->getSchemes()['fixture-scheme'];

    self::assertSame(
      'A fixture used only by SignatureSchemeProviderTest.',
      $scheme['description'],
    );
  }

  /**
   * The css_uri is relative to the MODULE, not to the docroot.
   *
   * Drupal prefixes a library's CSS path with the declaring extension's path,
   * so a path already carrying the module prefix comes back doubled, and
   * Drupal silently drops the missing asset. The exact relative path is
   * asserted; a suffix check would pass against a doubled path.
   */
  public function testTheCssUriIsRelativeToTheModule(): void {
    $scheme = $this->provider()->getSchemes()['fixture-scheme'];

    self::assertSame(
      'signature_schemes/test-category/fixture-scheme.css',
      $scheme['css_uri'],
    );
    self::assertStringNotContainsString('public://', $scheme['css_uri']);
  }

  /**
   * A scheme declared without a stylesheet is skipped, not half-offered.
   *
   * The negative control: a provider returning every YAML it found would pass
   * the assertions above. A scheme whose CSS does not exist would be chosen in
   * the picker and render no scheme, since Drupal drops an unknown library
   * silently.
   */
  public function testASchemeWithNoStylesheetIsSkipped(): void {
    $schemes = $this->provider()->getSchemes();

    self::assertArrayNotHasKey('no-stylesheet', $schemes);
  }

  /**
   * The provider under test, pointed at the fixture directory.
   *
   * @return \Drupal\apex_schemes\Service\ColorScheme\SignatureSchemeProvider
   *   The provider.
   */
  private function provider(): SignatureSchemeProvider {
    $resolver = $this->createMock(ExtensionPathResolver::class);
    $resolver->method('getPath')->willReturn(
      dirname(__DIR__, 4) . '/fixtures',
    );

    // A real HexColor: the provider rejects a palette whose roles are not
    // stored-form hex, and a stub could give a verdict production never does.
    return new SignatureSchemeProvider(
      $resolver,
      $this->createMock(LoggerInterface::class),
      new HexColor(),
    );
  }

}
