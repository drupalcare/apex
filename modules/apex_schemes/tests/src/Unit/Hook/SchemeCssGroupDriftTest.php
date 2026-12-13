<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Hook;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Every kind of scheme stylesheet is promoted to the theme aggregate group.
 *
 * Core places a module's CSS in CSS_AGGREGATE_DEFAULT and a theme's in
 * CSS_AGGREGATE_THEME by extension type, not library declaration:
 * `LibraryDiscoveryParser::parseLibraryInfo()` sets `$options['group']`
 * unconditionally. `apex_schemes` is a module, so its schemes load before the
 * theme unless ::cssAlter() promotes them, and a scheme must be the last word
 * on color.
 *
 * Generated schemes live in `public://apex/schemes/` and custom ones in
 * `public://apex/custom-*`; a signature scheme ships in this module at
 * `…/apex_schemes/signature_schemes/<category>/<id>.css`, which contains
 * neither marker (`apex_schemes` has an underscore where `apex/schemes/` has a
 * slash).
 *
 * The hook reads asset arrays that exist only mid-render, so this pins the
 * source: all three markers present and sharing one promotion branch. A
 * behavioral check would need a functional test with a real page.
 */
#[Group('apex_schemes')]
final class SchemeCssGroupDriftTest extends TestCase {

  /**
   * The hook class source.
   *
   * @return string
   *   File contents.
   */
  private function source(): string {
    $file = dirname(__DIR__, 4) . '/src/Hook/ApexSchemesHooks.php';
    self::assertFileExists($file, 'The hook class must exist.');

    return (string) file_get_contents($file);
  }

  /**
   * The ::cssAlter() body as CODE, with its comments stripped.
   *
   * Isolating the method stops a marker in a neighboring hook satisfying a
   * whole-file match; stripping comments stops the method's own prose, which
   * documents the `signature_schemes/` marker, satisfying it when the code no
   * longer uses it.
   *
   * @return string
   *   The method body, comments removed.
   */
  private function cssAlterBody(): string {
    $source = $this->source();
    $start = strpos($source, 'public function cssAlter(');
    self::assertIsInt($start, '::cssAlter() must exist.');

    $next = strpos($source, "\n  public function ", $start + 10);
    $body = $next === FALSE
      ? substr($source, $start)
      : substr($source, $start, $next - $start);

    // No URL appears in this method, so stripping `//` cannot eat half of one.
    $body = (string) preg_replace('#/\*.*?\*/#s', '', $body);
    $body = (string) preg_replace('#//[^\n]*#', '', $body);

    self::assertNotEmpty($body);

    return $body;
  }

  /**
   * All three kinds of scheme stylesheet are recognized.
   *
   * @param string $marker
   *   The path fragment that identifies one kind.
   * @param string $kind
   *   Human name, for the failure message.
   */
  #[DataProvider('schemeKinds')]
  public function testEveryKindOfSchemeIsRecognized(
    string $marker,
    string $kind,
  ): void {
    self::assertStringContainsString(
      $marker,
      $this->cssAlterBody(),
      sprintf(
        '%s schemes are matched on "%s". Without it they stay in '
        . 'CSS_AGGREGATE_DEFAULT and load before the theme, which is how '
        . 'signature schemes were missed until 2026-09-19.',
        $kind,
        $marker,
      ),
    );
  }

  /**
   * The three path markers, one per kind of scheme.
   *
   * @return array<string, array{string, string}>
   *   Marker and human name, keyed by kind.
   */
  public static function schemeKinds(): array {
    return [
      'generated' => ['apex/schemes/', 'Generated predefined'],
      'custom' => ['apex/custom-', 'Custom'],
      'signature' => ['signature_schemes/', 'Signature'],
    ];
  }

  /**
   * They share one promotion branch, and it sets the theme group.
   */
  public function testTheySharePromotionToTheThemeGroup(): void {
    $body = $this->cssAlterBody();

    self::assertMatchesRegularExpression(
      '/if \(\$isPredefined \|\| \$isCustom \|\| \$isSignature\) \{/',
      $body,
      'All three kinds must promote through one branch. Three separate '
      . 'branches would be three places to forget the next kind.',
    );
    self::assertStringContainsString(
      'CSS_AGGREGATE_THEME',
      $body,
      'The whole point of the hook is to leave CSS_AGGREGATE_DEFAULT, which '
      . 'is where core puts a module\'s CSS regardless of what the library '
      . 'declares.',
    );
  }

  /**
   * The control: the match excludes this module's own CSS.
   *
   * Matching the bare module name would satisfy the assertions above and also
   * promote the admin stylesheets, which are not schemes.
   */
  public function testTheMatchDoesNotSwallowTheModulesOwnCss(): void {
    $body = $this->cssAlterBody();

    self::assertDoesNotMatchRegularExpression(
      "/strpos\(\\\$item\['data'\], 'apex_schemes'\)/",
      $body,
      'Matching the bare module name would also move css/admin/*.css, which '
      . 'are not schemes and must stay where core put them.',
    );
    self::assertStringNotContainsString(
      "'apex_schemes/'",
      $body,
      'Same trap by another spelling: the directory name matches every file '
      . 'this module ships, not just its schemes.',
    );
  }

}
