<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Unit;

use PHPUnit\Framework\Attributes\Group;
use Drupal\apex\Service\RegionBlockStatusServiceInterface;
use Drupal\apex\Service\RegionsProviderInterface;
use Drupal\apex_blueprint\Service\Blueprint\BlueprintRenderer;
use Drupal\apex_blueprint\Service\Blueprint\RegionDescriptions;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Keeps the blueprint's GROUPING in step with the canonical region roster.
 *
 * Labels and selectors are read from `RegionsProviderInterface`; the
 * hand-maintained literal is which container each region is drawn in and the
 * page order. A region added to `apex.regions.yml` would otherwise appear in
 * no group and simply not be drawn. The stub provider is fed from the shipped
 * YAML, not a running site.
 *
 * @group apex_blueprint
 */
#[CoversClass(BlueprintRenderer::class)]
#[Group('apex_blueprint')]
final class BlueprintRosterDriftTest extends UnitTestCase {

  /**
   * Regions that are deliberately absent from the blueprint's groups.
   *
   * `apex_page` is the outermost page wrapper, which nothing is placed in; the
   * template draws it as the frame around everything else.
   *
   * @var list<string>
   */
  private const NOT_PLACEABLE = ['apex_page'];

  /**
   * The canonical roster, parsed from the file that owns it.
   *
   * @return array<string, array{label: string, group: string|null, selector: string}>
   *   Region id => the canonical facts this test needs.
   */
  private function canonicalRegions(): array {
    $path = dirname(__DIR__, 5) . '/config/install/apex.regions.yml';
    $this->assertFileExists($path, 'The parent module ships the region roster.');

    $regions = [];
    $currentId = NULL;
    foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
      if (preg_match('/^  ([a-z0-9_]+):\s*$/', $line, $matches) === 1) {
        $currentId = $matches[1];
        $regions[$currentId] = [
          'label' => '',
          'group' => NULL,
          'selector' => '',
        ];
        continue;
      }
      if ($currentId === NULL
        || preg_match('/^    (\w+):\s*(.*)$/', $line, $matches) !== 1) {
        continue;
      }
      $value = trim($matches[2], " '\"");
      match ($matches[1]) {
        'label' => $regions[$currentId]['label'] = $value,
        'css_selector' => $regions[$currentId]['selector'] = $value,
        'group' => $regions[$currentId]['group'] = $value === 'null'
          ? NULL
          : $value,
        default => NULL,
      };
    }

    $this->assertNotEmpty($regions, 'The roster parsed to something.');
    return $regions;
  }

  /**
   * A provider answering from the shipped YAML.
   *
   * @return \Drupal\apex\Service\RegionsProviderInterface
   *   The stub.
   */
  private function provider(): RegionsProviderInterface {
    $canonical = $this->canonicalRegions();
    $provider = $this->createMock(RegionsProviderInterface::class);

    $provider->method('getRegionLabel')
      ->willReturnCallback(
        static fn(string $id): string => $canonical[$id]['label'] ?? $id,
      );
    $provider->method('buildRegionSelectors')
      ->willReturnCallback(
        static fn(string $id): array => [$canonical[$id]['selector'] ?? ''],
      );
    $provider->method('getRegionsByGroup')
      ->willReturnCallback(
        static fn(string $group): array => array_keys(array_filter(
          $canonical,
          static fn(array $r): bool => $r['group'] === $group,
        )),
      );
    $provider->method('getIndividualRegions')
      ->willReturn(array_keys(array_filter(
        $canonical,
        static fn(array $r, string $id): bool => !in_array(
          $id,
          self::NOT_PLACEABLE,
          TRUE,
        ),
        ARRAY_FILTER_USE_BOTH,
      )));

    return $provider;
  }

  /**
   * Every id the blueprint draws, at any depth.
   *
   * @return list<string>
   *   Region machine names, in the order they are drawn.
   */
  private function drawn(): array {
    $found = [];
    $walk = static function (array $node) use (&$walk, &$found): void {
      if (isset($node['id']) && is_string($node['id'])) {
        $found[] = $node['id'];
      }
      foreach ($node as $value) {
        if (is_array($value)) {
          $walk($value);
        }
      }
    };
    $walk($this->renderer($this->provider())->getRegions());

    return $found;
  }

  /**
   * Every placeable canonical region is drawn somewhere on the blueprint.
   */
  public function testEveryPlaceableRegionIsDrawn(): void {
    $drawn = $this->drawn();

    foreach ($this->canonicalRegions() as $id => $region) {
      if (in_array($id, self::NOT_PLACEABLE, TRUE)) {
        continue;
      }
      $this->assertContains(
        $id,
        $drawn,
        sprintf(
          'Region "%s" (%s) is in apex.regions.yml but appears in no '
          . 'blueprint group. Add it to BlueprintRenderer::SINGLES, or to a '
          . 'container, or to NOT_PLACEABLE with a reason.',
          $id,
          $region['label'],
        ),
      );
    }
  }

  /**
   * The blueprint invents no region and repeats none.
   *
   * An entry with no canonical counterpart teaches a region that does not
   * exist; a region drawn twice puts one fact in two places.
   */
  public function testItInventsNoRegionAndRepeatsNone(): void {
    $drawn = $this->drawn();
    $canonical = $this->canonicalRegions();

    foreach ($drawn as $id) {
      $this->assertArrayHasKey(
        $id,
        $canonical,
        sprintf('The blueprint draws "%s", which is not a region.', $id),
      );
    }

    $this->assertSame(
      count($drawn),
      count(array_unique($drawn)),
      'A region is drawn in more than one blueprint group.',
    );
  }

  /**
   * The label and the selectors come from the provider, not from this module.
   *
   * Fails if a label or selector literal is put back into the renderer, since
   * it would not follow the provider.
   */
  public function testLabelsAndSelectorsComeFromTheProvider(): void {
    $provider = $this->createMock(RegionsProviderInterface::class);
    $provider->method('getRegionLabel')->willReturn('SENTINEL LABEL');
    $provider->method('buildRegionSelectors')->willReturn(['.sentinel']);
    $provider->method('getRegionsByGroup')->willReturn([]);
    $provider->method('getIndividualRegions')->willReturn([]);

    $roster = $this->renderer($provider)->getRegions();

    $this->assertSame('SENTINEL LABEL', $roster['singles'][0]['label']);
    $this->assertSame(['.sentinel'], $roster['singles'][0]['selectors']);
    $this->assertSame(
      'SENTINEL LABEL',
      $roster['top_container']['label'],
      'A container label is a literal again.',
    );
  }

  /**
   * No group key is emitted that the template has no branch for.
   *
   * A group with no template branch renders nothing and fails nowhere; the
   * retired `hidden` key must not return.
   */
  public function testItEmitsOnlyGroupsTheTemplateDraws(): void {
    $template = dirname(__DIR__, 3) . '/templates/apex-blueprint.html.twig';
    $this->assertFileExists($template);
    $twig = (string) file_get_contents($template);

    foreach (array_keys($this->drawnGroups()) as $group) {
      $this->assertStringContainsString(
        'regions.' . $group,
        $twig,
        sprintf(
          'The renderer emits group "%s" and the template never reads it, so '
          . 'those regions are drawn nowhere.',
          $group,
        ),
      );
    }

    $this->assertStringNotContainsString(
      'regions.hidden',
      $twig,
      'The retired hidden-region concept is back in the template.',
    );
  }

  /**
   * The renderer's top-level group keys.
   *
   * @return array<string, mixed>
   *   The roster, keyed by group.
   */
  private function drawnGroups(): array {
    return $this->renderer($this->provider())->getRegions();
  }

  /**
   * A renderer wired to a provider, with translation stubbed.
   *
   * @param \Drupal\apex\Service\RegionsProviderInterface $provider
   *   The region source to build from.
   *
   * @return \Drupal\apex_blueprint\Service\Blueprint\BlueprintRenderer
   *   The service under test.
   */
  private function renderer(RegionsProviderInterface $provider): BlueprintRenderer {
    $descriptions = new RegionDescriptions();
    $descriptions->setStringTranslation($this->getStringTranslationStub());
    $renderer = new BlueprintRenderer(
      $provider,
      $descriptions,
      $this->createMock(RegionBlockStatusServiceInterface::class),
    );
    $renderer->setStringTranslation($this->getStringTranslationStub());

    return $renderer;
  }

}
