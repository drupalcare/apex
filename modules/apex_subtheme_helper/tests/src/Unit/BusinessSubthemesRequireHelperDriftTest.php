<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_subtheme_helper\Unit;

use Drupal\Tests\apex\Traits\MonorepoRootTrait;
use Drupal\Tests\apex\Traits\SourceTreeWalkerTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Only the twelve APEX business sub-themes require apex_subtheme_helper.
 *
 * Owner, 2026-12-05: the module is "strictly for my 12 business sub theme";
 * any other sub-theme (the starter, a site theme, one a user builds) must not
 * require it. This test fails when one of the twelve omits the dependency
 * apex:apex_subtheme_helper, or when any other theme under themes/ lists it.
 * Test themes under tests/ folders are skipped.
 */
#[Group('apex_subtheme_helper')]
final class BusinessSubthemesRequireHelperDriftTest extends TestCase {

  use MonorepoRootTrait;
  use SourceTreeWalkerTrait;

  /**
   * The info.yml dependency that makes a theme require this module.
   */
  private const DEPENDENCY = 'apex:apex_subtheme_helper';

  /**
   * The twelve business sub-themes this module serves.
   */
  private const BUSINESS_SUBTHEMES = [
    'apex_associations',
    'apex_corporate',
    'apex_creative',
    'apex_cultural',
    'apex_events',
    'apex_government',
    'apex_healthcare',
    'apex_nonprofit',
    'apex_publication',
    'apex_saas',
    'apex_studio',
    'apex_university',
  ];

  /**
   * The twelve require the module and no other theme does.
   */
  public function testOnlyBusinessSubthemesRequireHelper(): void {
    $infos = $this->shippedThemeInfos(self::requireMonorepoRoot() . '/themes');
    $this->assertSame([], array_values(array_diff(self::BUSINESS_SUBTHEMES, array_keys($infos))), 'A business sub-theme folder is missing under themes/.');
    $this->assertSame([], $this->findings($infos));
  }

  /**
   * Control: a missing dependency and an extra one are both reported.
   */
  public function testControlReportsBothDirections(): void {
    $infos = [
      'apex_saas' => ['dependencies' => []],
      'apex_theme_subtheme' => ['dependencies' => [self::DEPENDENCY]],
      'apex_studio' => ['dependencies' => [self::DEPENDENCY]],
    ];
    $this->assertSame([
      'apex_saas: business sub-theme without ' . self::DEPENDENCY,
      'apex_theme_subtheme: not a business sub-theme but requires ' . self::DEPENDENCY,
    ], $this->findings($infos));
  }

  /**
   * Reads every theme info.yml under a folder, skipping tests/ folders.
   *
   * @return array<string, array<string, mixed>>
   *   Theme machine name => parsed info.
   */
  private function shippedThemeInfos(string $themes_dir): array {
    $infos = [];
    $files = self::sourceTreeWalker($themes_dir);
    foreach ($files as $file) {
      $path = $file->getPathname();
      if (!str_ends_with($path, '.info.yml') || str_contains($path, '/tests/') || str_contains($path, '/node_modules/')) {
        continue;
      }
      $info = Yaml::parseFile($path);
      if (is_array($info) && ($info['type'] ?? NULL) === 'theme') {
        $infos[basename($path, '.info.yml')] = $info;
      }
    }
    return $infos;
  }

  /**
   * Lists every theme whose dependency on the module is wrong.
   *
   * @param array<string, array<string, mixed>> $infos
   *   Theme machine name => parsed info.
   *
   * @return list<string>
   *   One line per wrong theme, sorted.
   */
  private function findings(array $infos): array {
    $findings = [];
    foreach ($infos as $theme => $info) {
      $dependencies = $info['dependencies'] ?? [];
      $requires = is_array($dependencies) && in_array(self::DEPENDENCY, $dependencies, TRUE);
      $business = in_array($theme, self::BUSINESS_SUBTHEMES, TRUE);
      if ($business && !$requires) {
        $findings[] = $theme . ': business sub-theme without ' . self::DEPENDENCY;
      }
      elseif (!$business && $requires) {
        $findings[] = $theme . ': not a business sub-theme but requires ' . self::DEPENDENCY;
      }
    }
    sort($findings);
    return $findings;
  }

}
