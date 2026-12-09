<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Unit\Service\ColorScheme;

use Drupal\Tests\UnitTestCase;
use Drupal\Tests\apex\Traits\RegionTextColorContractTrait;
use PHPUnit\Framework\Attributes\Group;

/**
 * Every signature region block that writes --r-text also paints it.
 *
 * Signature schemes are hand-authored, so RegionVariableCssRenderer does not
 * write them and its test cannot cover them. They load in the same layer as
 * generated schemes (`apex.schemes`) and must keep the same contract; the
 * reason and the skip-link exception are in RegionTextColorContractTrait.
 *
 * @group apex_schemes
 */
#[Group('apex_schemes')]
final class SignatureSchemeRegionTextColorTest extends UnitTestCase {

  use RegionTextColorContractTrait;

  /**
   * Every shipped signature stylesheet keeps the contract.
   */
  public function testEverySignatureRegionPaintsItsText(): void {
    $files = glob(dirname(__DIR__, 5) . '/signature_schemes/*/*.css') ?: [];
    $companions = $this->cascadeRootCompanions($this->canonicalRegionsProvider());

    $rules = 0;
    $violations = [];
    foreach ($files as $file) {
      $css = (string) file_get_contents($file);
      $rules += $this->regionTextRuleCount($css);
      foreach ($this->regionTextColorViolations($css, $companions) as $violation) {
        $violations[] = basename($file) . ': ' . $violation;
      }
    }

    // Control: 36 stylesheets of 19 --r-text blocks each were read.
    $this->assertGreaterThanOrEqual(36, count($files), 'The signature stylesheets were not found.');
    $this->assertGreaterThanOrEqual(36 * 19, $rules, 'The --r-text blocks were not read.');
    $this->assertSame([], $violations, implode("\n", $violations));
  }

}
