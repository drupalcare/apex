<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_off_canvas\Unit;

use Drupal\apex_off_canvas\Service\OffCanvas\OffCanvasConfigInterface;
use Drupal\Tests\UnitTestCase;
use Drupal\Tests\apex_off_canvas\Traits\OffCanvasSchemaTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards against default-value drift for apex_off_canvas settings.
 *
 * The single source of truth for each defaulted setting is the constant on
 * `OffCanvasConfigInterface`. The form builder and the config service already
 * read those constants; the two *other* statements of the same numbers do not,
 * and this class is where both are pinned:
 *
 *   - `config/schema/apex_off_canvas.schema.yml` restates every default as a
 *     `default_value` literal.
 *   - `css/components/apex-off-canvas.css` restates the four widths as px
 *     fallbacks, for the case where the module's inline style is absent.
 *
 * Neither is reachable from PHP at runtime: the schema's `default_value` is
 * never applied by Drupal, and a CSS fallback is used only when nothing else
 * set the property, so drift is invisible until the off-canvas is the wrong
 * width.
 */
#[Group('apex_off_canvas')]
final class OffCanvasDefaultsDriftTest extends UnitTestCase {

  use OffCanvasSchemaTrait;

  /**
   * Every schema default_value must equal its owner constant.
   *
   * @param string $settingName
   *   The theme-settings key.
   * @param mixed $ownerConstant
   *   The canonical value from OffCanvasConfigInterface.
   */
  #[DataProvider('defaultsProvider')]
  public function testSchemaDefaultMatchesOwnerConstant(string $settingName, mixed $ownerConstant): void {
    $schema = $this->offCanvasSchema();
    self::assertArrayHasKey($settingName, $schema);
    self::assertArrayHasKey('default_value', $schema[$settingName]);
    self::assertSame(
      $ownerConstant,
      $schema[$settingName]['default_value'],
      sprintf('Schema default for %s drifted from its owner constant.', $settingName),
    );
  }

  /**
   * Data provider mapping each setting to its owner constant.
   *
   * @return array<string, array{string, mixed}>
   *   Test cases.
   */
  public static function defaultsProvider(): array {
    return [
      'position' => [
        'off_canvas__position',
        OffCanvasConfigInterface::DEFAULT_POSITION,
      ],
      'animation_speed' => [
        'off_canvas__animation_speed',
        OffCanvasConfigInterface::DEFAULT_ANIMATION_SPEED,
      ],
      'zindex' => [
        'off_canvas__zindex',
        OffCanvasConfigInterface::DEFAULT_ZINDEX,
      ],
      'width_sm_min' => [
        'off_canvas__width_sm_min',
        OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MIN,
      ],
      'width_sm_max' => [
        'off_canvas__width_sm_max',
        OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MAX,
      ],
      'width_lg_min' => [
        'off_canvas__width_lg_min',
        OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MIN,
      ],
      'width_lg_max' => [
        'off_canvas__width_lg_max',
        OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MAX,
      ],
    ];
  }

  /**
   * Every schema Range must contain the default it is declared beside.
   *
   * The bounds become the form's `#min`/`#max` and the default becomes the
   * value the form arrives at, so a `Range` narrowed past its own default ships
   * a form that is invalid the moment it is opened.
   */
  public function testEveryRangeContainsItsOwnDefault(): void {
    $defaults = $this->offCanvasSchemaDefaults();
    foreach ($this->offCanvasSchemaRanges() as $key => $range) {
      self::assertGreaterThanOrEqual(
        $range['min'],
        $defaults[$key],
        sprintf('The default for %s is below its own minimum.', $key),
      );
      self::assertLessThanOrEqual(
        $range['max'],
        $defaults[$key],
        sprintf('The default for %s is above its own maximum.', $key),
      );
    }
  }

  /**
   * The component CSS restates the four width defaults, and they still agree.
   *
   * `css/components/apex-off-canvas.css` declares all four widths as px
   * literals on `#nav-offcanvas, .apex-offcanvas, .apex-offcanvas-overlay`.
   * They are fallbacks the injected style tag overrides today, but a fifth
   * copy of numbers the interface owns; they become the values users get once
   * the injection is conditional (see OffCanvasRenderTest's open defects).
   */
  public function testTheComponentCssRestatesTheSameWidthDefaults(): void {
    $css = $this->componentCss();

    $widths = [
      '--apex-offcanvas-width-sm-min'
        => OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MIN,
      '--apex-offcanvas-width-sm-max'
        => OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MAX,
      '--apex-offcanvas-width-lg-min'
        => OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MIN,
      '--apex-offcanvas-width-lg-max'
        => OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MAX,
    ];
    foreach ($widths as $property => $constant) {
      self::assertStringContainsString(
        sprintf('%s: %dpx;', $property, $constant),
        $css,
        sprintf('%s in the component CSS drifted from its constant.', $property),
      );
    }
  }

  /**
   * The CSS animation fallback is not the module's own default (open defect).
   *
   * `--apex-offcanvas-speed` falls back to `var(--apex-duration-slow)`, which
   * apex_theme's token ladder defines as 300ms, while
   * `DEFAULT_ANIMATION_SPEED` is 400. They never disagree in practice because
   * the module injects the property on every page.
   *
   * Reconciling them is a runtime change, half of it theme-side, so this
   * states the mismatch as it is today and turns red when either side moves.
   */
  public function testTheCssAnimationFallbackDisagreesWithTheOwnerConstant(): void {
    self::assertStringContainsString(
      '--apex-offcanvas-speed: var(--apex-duration-slow);',
      $this->componentCss(),
      'The CSS animation fallback changed — re-check it against the constant.',
    );
    self::assertStringNotContainsString(
      sprintf(
        '--apex-offcanvas-speed: %dms',
        OffCanvasConfigInterface::DEFAULT_ANIMATION_SPEED,
      ),
      $this->componentCss(),
      'The CSS now states the owner default — this finding is resolved and '
      . 'this test should be replaced by a plain drift assertion.',
    );
  }

  /**
   * Aligned width pairs must keep min <= max.
   */
  public function testWidthPairsAreOrdered(): void {
    self::assertLessThanOrEqual(
      OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MAX,
      OffCanvasConfigInterface::DEFAULT_WIDTH_SM_MIN,
    );
    self::assertLessThanOrEqual(
      OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MAX,
      OffCanvasConfigInterface::DEFAULT_WIDTH_LG_MIN,
    );
  }

  /**
   * The module's shipped component stylesheet.
   *
   * @return string
   *   The file contents.
   */
  private function componentCss(): string {
    $file = dirname(__DIR__, 3) . '/css/components/apex-off-canvas.css';
    self::assertFileExists($file);

    return (string) file_get_contents($file);
  }

}
