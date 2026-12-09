<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_blueprint\Functional;

use Drupal\Tests\apex\Functional\ApexThemeBrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * The roster half: what this screen teaches has to be true of a real page.
 *
 * This screen teaches a site builder what the regions are and what to write
 * CSS against, so every assertion compares the rendered blueprint against a
 * rendered site page, never against the source that produced either.
 *
 * The roster is derived from `RegionsProviderInterface`, and the screen
 * teaches `buildRegionSelectors()` (the selector set the scheme engine writes)
 * instead of a DOM id, which nothing in `modules/apex/**` owns: the theme
 * hyphenates ids, and the content region's id depends on the placed sidebars
 * (`main-middle` with both). `#main-content` is core's skip-link anchor, not a
 * region.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_blueprint')]
#[RunTestsInSeparateProcesses]
final class BlueprintRegionRosterTest extends ApexThemeBrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex_blueprint'];

  /**
   * The theme settings form the visualization renders on.
   */
  private const FORM_PATH = 'admin/appearance/settings/apex_theme';

  /**
   * The one canonical region the blueprint does not draw as a region.
   *
   * `apex_page` is the cascade root, a CSS wrapper rather than a placeable
   * region; the template draws it as the frame around everything else.
   */
  private const DRAWN_AS_THE_PAGE_FRAME = 'apex_page';

  /**
   * Every region it documents is a canonical region, and only the frame is missing.
   *
   * Both directions fail silently: a blueprint naming a region the theme
   * lacks, or a canonical region missing from the screen that lists them.
   */
  public function testItDocumentsEveryCanonicalRegionAndInventsNone(): void {
    $canonical = $this->canonicalIds();
    $this->assertNotEmpty($canonical);
    $documented = array_keys($this->documented());

    foreach ($documented as $id) {
      $this->assertContains(
        $id,
        $canonical,
        sprintf('The blueprint documents "%s", which is not a region.', $id),
      );
    }

    $this->assertSame(
      [self::DRAWN_AS_THE_PAGE_FRAME],
      array_values(array_diff($canonical, $documented)),
      'A canonical region is missing from the blueprint, or the page frame '
      . 'stopped being the sole exception.',
    );
  }

  /**
   * Its labels ARE the canonical labels, with no decoration in between.
   *
   * Equality is assertable because the renderer asks the provider rather than
   * restating.
   */
  public function testItsLabelsAreTheCanonicalLabels(): void {
    $provider = $this->container->get('apex.regions_provider');

    foreach ($this->documented() as $id => $label) {
      $this->assertSame(
        $provider->getRegionLabel($id),
        $label,
        sprintf('The blueprint renamed region "%s".', $id),
      );
    }
  }

  /**
   * Every selector it teaches is printed on the settings form.
   *
   * The template draws each group by hand; a group key with no branch renders
   * nothing and fails nowhere.
   */
  public function testEverySelectorItTeachesReachesTheRenderedForm(): void {
    $text = $this->renderTheBlueprint();
    $taught = $this->taughtSelectors();
    $this->assertGreaterThan(30, count($taught));

    foreach ($taught as $selector) {
      $this->assertStringContainsString(
        $selector,
        $text,
        sprintf('Selector "%s" is in the roster but not on the page.', $selector),
      );
    }
  }

  /**
   * The selectors it teaches match elements the theme really renders.
   *
   * Compares the blueprint against a rendered front page, since the claim is
   * about what a person styling the site would hit. A region with no block
   * renders no element, so only filled regions match; the negative control
   * asserts the retired class is absent so an empty result is not a pass.
   */
  public function testTheSelectorsItTeachesMatchTheRenderedTheme(): void {
    $taught = $this->taughtSelectors();

    $this->drupalGet('<front>');
    $this->assertSession()->statusCodeEquals(200);
    $page = $this->getSession()->getPage();

    $matched = 0;
    foreach ($taught as $selector) {
      if ($page->find('css', $selector) !== NULL) {
        $matched++;
      }
    }

    $this->assertGreaterThan(
      0,
      $matched,
      'Not one selector the blueprint teaches matches anything the theme '
      . 'renders. That was literally true before 2026-08-13.',
    );

    // Negative control: the retired class is on no element.
    $this->assertNull(
      $page->find('css', '.apex-region__inner'),
      'apex-region__inner exists after all; re-check what this screen should '
      . 'teach before trusting the rest of this class.',
    );
    // Positive control for the same search: a class that does exist.
    $this->assertNotNull($page->find('css', '.apex-region'));
  }

  /**
   * It teaches no DOM id, because nothing in modules/apex owns one.
   *
   * Deliberate: the theme hyphenates region ids, the id is not on the element
   * carrying the region class, and the content id depends on the placed
   * sidebars, so a printed id would be an unowned statement.
   */
  public function testItTeachesNoDomId(): void {
    $text = $this->renderTheBlueprint();

    foreach (array_keys($this->documented()) as $id) {
      $this->assertStringNotContainsString(
        '#' . $id,
        $text,
        sprintf('The blueprint is teaching a DOM id for "%s" again.', $id),
      );
    }
  }

  /**
   * It documents no hidden region.
   *
   * `hidden_region` is a removed concept; reviving it fails here.
   */
  public function testItDocumentsNoHiddenRegion(): void {
    $this->assertArrayNotHasKey('hidden', $this->renderer()->getRegions());
    $this->assertArrayNotHasKey('hidden', $this->documented());
  }

  /**
   * Renders the settings form and returns the blueprint's visible text.
   *
   * @return string
   *   The text content of the visualization.
   */
  private function renderTheBlueprint(): string {
    $this->drupalLogin($this->drupalCreateUser([
      'administer themes',
      'access administration pages',
    ]));
    $this->drupalGet(self::FORM_PATH);
    $this->assertSession()->statusCodeEquals(200);

    $root = $this->getSession()->getPage()->find('css', '.apex-blueprint');
    $this->assertNotNull($root, 'The visualization did not render.');

    return $root->getText();
  }

  /**
   * The blueprint renderer.
   *
   * @return \Drupal\apex_blueprint\Service\Blueprint\BlueprintRendererInterface
   *   The service under test.
   */
  private function renderer(): object {
    return $this->container->get('apex_blueprint.renderer');
  }

  /**
   * Flattens the roster to id => label.
   *
   * @return array<string, string>
   *   Region machine name => the label the blueprint shows for it.
   */
  private function documented(): array {
    $flat = [];

    foreach ($this->renderer()->getRegions() as $group) {
      if (isset($group['regions'], $group['id'], $group['label'])) {
        $flat[(string) $group['id']] = (string) $group['label'];
        $children = $group['regions'];
      }
      else {
        $children = $group;
      }

      foreach ($children as $region) {
        if (isset($region['id'], $region['label'])) {
          $flat[(string) $region['id']] = (string) $region['label'];
        }
      }
    }

    return $flat;
  }

  /**
   * Every selector the blueprint puts on the screen.
   *
   * @return list<string>
   *   CSS selectors, deduplicated.
   */
  private function taughtSelectors(): array {
    $selectors = [];

    foreach ($this->renderer()->getRegions() as $group) {
      $entries = isset($group['regions'])
        ? [...$group['regions'], $group]
        : $group;
      foreach ($entries as $entry) {
        foreach ($entry['selectors'] ?? [] as $selector) {
          $selectors[] = (string) $selector;
        }
      }
    }

    return array_values(array_unique($selectors));
  }

  /**
   * Every canonical region machine name.
   *
   * @return list<string>
   *   Region machine names, from the source of truth.
   */
  private function canonicalIds(): array {
    return array_map(
      strval(...),
      array_keys($this->container->get('apex.regions_provider')->getRegions()),
    );
  }

}
