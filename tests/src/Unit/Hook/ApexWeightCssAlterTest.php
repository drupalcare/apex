<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Hook;

use Drupal\apex\Hook\ApexHooks;
use Drupal\apex\Service\Feature\ApexFeatureRegistryInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * The `apex_weight` library option becomes the asset weight in css_alter.
 *
 * Drupal 11.5 deprecates `weight` on library files, so libraries APEX builds
 * in code carry `apex_weight`; without this step their load order is lost.
 */
#[CoversClass(ApexHooks::class)]
#[Group('apex')]
final class ApexWeightCssAlterTest extends UnitTestCase {

  /**
   * The weight is added on top of the category weight, on any theme.
   */
  public function testApexWeightIsAppliedAndRemoved(): void {
    $css = [
      'a.css' => ['data' => 'a.css', 'weight' => 100, 'apex_weight' => 950],
      'b.css' => ['data' => 'b.css', 'weight' => -200, 'apex_weight' => -200],
      'c.css' => ['data' => 'c.css', 'weight' => 0],
    ];

    $this->hooks(FALSE)->cssAlter($css);

    $this->assertSame(1050, $css['a.css']['weight']);
    $this->assertSame(-200, $css['b.css']['weight'], 'A negative apex_weight is ignored, as core 11.5 ignores negative weights.');
    $this->assertSame(0, $css['c.css']['weight']);
    $this->assertArrayNotHasKey('apex_weight', $css['a.css']);
    $this->assertArrayNotHasKey('apex_weight', $css['b.css']);
  }

  /**
   * Builds the hook class with a theme detector answering $apex.
   */
  private function hooks(bool $apex): ApexHooks {
    $detection = $this->createStub(ThemeDetectionServiceInterface::class);
    $detection->method('isApexTheme')->willReturn($apex);

    return new ApexHooks(
      $detection,
      $this->createStub(TranslationInterface::class),
      $this->createStub(ApexFeatureRegistryInterface::class),
    );
  }

}
