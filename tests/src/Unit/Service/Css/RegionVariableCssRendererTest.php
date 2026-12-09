<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Unit\Service\Css;

use Drupal\Tests\UnitTestCase;
use Drupal\Tests\apex\Traits\RegionTextColorContractTrait;
use Drupal\apex\Service\Css\RegionVariableCssRenderer;
use Drupal\apex\Service\RegionsProvider;
use Drupal\apex\Service\RegionsProviderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;

/**
 * Pins that every region rule writing --r-text also paints `color`.
 *
 * The renderer is the one writer behind generated scheme CSS
 * (YamlColorSchemeProvider, CustomSchemeCssGenerator) and region color
 * overrides (RegionColorCssService), so this covers all three. The region
 * roster is the real apex.regions.yml, read from disk.
 *
 * @group apex
 */
#[Group('apex')]
#[CoversClass(RegionVariableCssRenderer::class)]
final class RegionVariableCssRendererTest extends UnitTestCase {

  use RegionTextColorContractTrait;

  /**
   * The renderer under test.
   *
   * @var \Drupal\apex\Service\Css\RegionVariableCssRenderer
   */
  private RegionVariableCssRenderer $renderer;

  /**
   * The region provider backed by the canonical roster.
   *
   * @var \Drupal\apex\Service\RegionsProvider
   */
  private RegionsProvider $regions;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->regions = $this->canonicalRegionsProvider();
    $this->renderer = new RegionVariableCssRenderer($this->regions);
  }

  /**
   * Every region, each with its own text color, keeps the contract.
   */
  public function testEveryRegionThatWritesTextPaintsIt(): void {
    $vars = [];
    $i = 0;
    foreach ($this->regions->getAllRegions() as $region) {
      $vars[$region] = [
        'background' => sprintf('#%06x', 0x101010 + $i),
        'text' => sprintf('#%06x', 0xf0f0f0 - $i),
      ];
      $i++;
    }

    $css = $this->renderer->render($vars, 'apex.schemes');

    $this->assertSame(count($vars), $this->regionTextRuleCount($css), 'Each distinct region set is one --r-text rule.');
    $this->assertSame([], $this->regionTextColorViolations($css, $this->companions()));
  }

  /**
   * Regions sharing a palette with the page root still paint their color.
   */
  public function testGroupedWithTheCascadeRootKeepsTheContract(): void {
    $same = ['background' => '#ffffff', 'text' => '#111111'];
    $css = $this->renderer->render([
      'apex_page' => $same,
      'header' => $same,
      'footer_container' => $same,
    ]);

    $this->assertSame([], $this->regionTextColorViolations($css, $this->companions()));
    $this->assertStringContainsString('.apex-header', $css);
  }

  /**
   * A rule that does not write --r-text writes no color either.
   */
  public function testNoTextMeansNoColor(): void {
    $css = $this->renderer->render(['header' => ['background' => '#000000']]);

    $this->assertStringNotContainsString('color: var(', $css);
    $this->assertSame(0, $this->regionTextRuleCount($css));
  }

  /**
   * The checker itself goes red on both ways of breaking the contract.
   */
  public function testTheCheckerCatchesBothDefects(): void {
    $companions = $this->companions();
    $this->assertContains('.apex-skip-link', $companions, 'The companion roster read empty.');

    $noColor = ".apex-header,\n.apex-header > .apex-container__inner { --r-text: #000; }";
    $this->assertCount(1, $this->regionTextColorViolations($noColor, $companions));

    $skipLinkColored = ".apex-page,\n.apex-skip-link { --r-text: #000; color: var(--r-text); }";
    $this->assertNotSame([], $this->regionTextColorViolations($skipLinkColored, $companions));

    $rootUnpainted = ".apex-page,\n.apex-skip-link { --r-text: #000; }";
    $this->assertCount(1, $this->regionTextColorViolations($rootUnpainted, $companions));

    $good = ".apex-page,\n.apex-skip-link { --r-text: #000; }\n.apex-page { color: var(--r-text); }";
    $this->assertSame([], $this->regionTextColorViolations($good, $companions));
  }

  /**
   * The output fingerprint follows the output, and only the output.
   *
   * Consumers name generated files with it, so a renderer whose output
   * changed must answer a different hash, and an unchanged one the same.
   */
  public function testTheFingerprintFollowsTheOutput(): void {
    $fingerprint = $this->renderer->outputFingerprint();
    $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $fingerprint);

    // Control: a second renderer over the same roster agrees.
    $this->assertSame(
      $fingerprint,
      (new RegionVariableCssRenderer($this->canonicalRegionsProvider()))->outputFingerprint(),
    );

    // One region's selector changes the output, so the hash.
    $moved = $this->createMock(RegionsProviderInterface::class);
    $moved->method('getAllRegions')->willReturn($this->regions->getAllRegions());
    $moved->method('getColorAttributeKeys')->willReturn($this->regions->getColorAttributeKeys());
    $moved->method('getColorAttributeCssVar')->willReturnCallback(
      fn (string $key): string => $this->regions->getColorAttributeCssVar($key),
    );
    $moved->method('getRegionSelector')->willReturnCallback(
      fn (string $id): string => $id === 'header' ? '.moved' : $this->regions->getRegionSelector($id),
    );
    $moved->method('buildRegionSelectors')->willReturnCallback(
      fn (string $id): array => $id === 'header' ? ['.moved'] : $this->regions->buildRegionSelectors($id),
    );
    $this->assertNotSame(
      $fingerprint,
      (new RegionVariableCssRenderer($moved))->outputFingerprint(),
    );
  }

  /**
   * Returns the cascade-root companions of the real roster.
   *
   * @return list<string>
   *   Selectors the cascade root carries that are not its own.
   */
  private function companions(): array {
    return $this->cascadeRootCompanions($this->regions);
  }

}
