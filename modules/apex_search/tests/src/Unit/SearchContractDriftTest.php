<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_search\Unit;

use Drupal\apex_search\Feature\ApexSearchFeatureProvider;
use Drupal\Component\Serialization\Yaml;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The contracts this module keeps with things outside its own files.
 *
 * Each is a channel whose two ends are spelled separately, so a drift throws
 * nothing and logs nothing; the feature just stops working.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_search')]
final class SearchContractDriftTest extends TestCase {

  /**
   * Reads a file under the module root.
   *
   * @param string $relative
   *   Path relative to the module directory.
   *
   * @return string
   *   The file contents.
   */
  private static function read(string $relative): string {
    $path = dirname(__DIR__, 3) . '/' . $relative;
    self::assertFileExists($path, sprintf(
      'Control: %s must exist for this test to measure anything.',
      $relative,
    ));

    return (string) file_get_contents($path);
  }

  /**
   * The shipped search view, decoded.
   *
   * @return array<string, mixed>
   *   The view config.
   */
  private static function view(): array {
    $view = Yaml::decode(
      self::read('config/optional/views.view.apex_search.yml'),
    );
    self::assertIsArray($view);

    return $view;
  }

  /**
   * The provider's module name matches the directory it lives in.
   *
   * The settings-versus-schema roster check is not here:
   * `SettingsSchemaRosterTrait` does it (and saves each setting under strict
   * schema checking) in `Kernel/ApexSearchConfigSchemaTest`. This file covers
   * what the trait does not: the provider's other answers and the view
   * contracts.
   */
  public function testTheProviderNamesItsOwnModule(): void {
    $this->assertSame(
      'apex_search',
      (new ApexSearchFeatureProvider())->getModuleName(),
      'The provider reports a module name that is not this module, so the '
      . 'registry would attribute its settings to something else.',
    );
  }

  /**
   * Every library the provider announces actually exists.
   *
   * `#attached` fails silently on an unknown library: a renamed library would
   * give an unstyled search page and no visible error.
   */
  public function testEveryAnnouncedLibraryExists(): void {
    $libraries = Yaml::decode(self::read('apex_search.libraries.yml'));
    $this->assertIsArray($libraries);
    $this->assertNotEmpty($libraries, 'Control: libraries file is empty.');

    foreach ((new ApexSearchFeatureProvider())->getLibraries() as $announced) {
      [$module, $name] = explode('/', $announced, 2) + [1 => ''];

      $this->assertSame('apex_search', $module, sprintf(
        'The provider announces "%s", which belongs to another extension.',
        $announced,
      ));
      $this->assertArrayHasKey($name, $libraries, sprintf(
        'The provider announces library "%s" and %s defines no such library, '
        . 'so attaching it renders an unstyled page and logs nothing a '
        . 'visitor can see.',
        $announced,
        'apex_search.libraries.yml',
      ));
    }
  }

  /**
   * The search box posts the key the view actually filters on.
   *
   * The box redirects with a query key and the view reads its exposed filter
   * by `identifier`; if they drift, every search returns everything, which
   * looks like a broken index rather than a renamed key.
   */
  public function testTheSearchBoxPostsTheKeyTheViewFiltersOn(): void {
    $filters = self::view()['display']['default']['display_options']['filters']
      ?? [];
    $identifiers = [];
    foreach ($filters as $filter) {
      $id = $filter['expose']['identifier'] ?? '';
      if (is_string($id) && $id !== '') {
        $identifiers[] = $id;
      }
    }

    $this->assertContains('keys', $identifiers, sprintf(
      'The view exposes no filter with the identifier "keys" (found: %s). '
      . 'ApexSearchBlockForm redirects with ?keys=, so the view would receive '
      . 'no filter value and return every result for every search.',
      $identifiers === [] ? 'none' : implode(', ', $identifiers),
    ));

    $form = self::read('src/Form/ApexSearchBlockForm.php');
    $this->assertStringContainsString("'keys'", $form,
      'The form no longer names "keys", so it cannot be posting the key the '
      . 'view filters on.',
    );
  }

  /**
   * The row class the view emits is the one the stylesheet targets.
   *
   * Either half moving alone is silent.
   */
  public function testTheRowClassIsTheOneTheStylesheetTargets(): void {
    $style = self::view()['display']['default']['display_options']['style']
      ?? [];
    $rowClass = $style['options']['row_class'] ?? NULL;

    $this->assertSame('apex-search-result', $rowClass,
      'The view stopped emitting the row class the stylesheet is written '
      . 'against, so every --apex-search-* token on a result resolves to '
      . 'nothing and the rules fall back silently.',
    );

    $css = self::read('css/search-presentation.css');
    $this->assertStringContainsString('.apex-search-result', $css,
      'The stylesheet no longer targets the row class the view emits.',
    );
  }

  /**
   * The view still has a page display with a path.
   *
   * `searchPath()` derives the value (SearchPathDerivationTest); a view with
   * no page display gives the search box nowhere to go.
   */
  public function testTheViewStillHasAPageDisplayWithAPath(): void {
    $paths = [];
    foreach (self::view()['display'] ?? [] as $id => $display) {
      $path = $display['display_options']['path'] ?? NULL;
      if (is_string($path) && $path !== '') {
        $paths[(string) $id] = $path;
      }
    }

    $this->assertNotEmpty($paths,
      'No display in the shipped view has a path, so the search box has '
      . 'nowhere to send anyone and searchPath() returns NULL.',
    );
  }

}
