<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_breadcrumb\Kernel;

use Drupal\Core\Breadcrumb\Breadcrumb;
use Drupal\Core\Routing\RouteMatch;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use Drupal\taxonomy\Entity\Term;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\taxonomy\TermInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Routing\Route;

/**
 * Term pages end with the term's name when the current-page setting is on.
 *
 * Core's TermBreadcrumbBuilder wins every term canonical route, so the name
 * comes from ApexBreadcrumbHooks::systemBreadcrumbAlter(). The two outcomes
 * (setting on, setting off) meet in one class, so a broken alter cannot pass
 * by doing nothing.
 *
 * The setting is written to apex_theme.settings, the one config object whose
 * schema carries the APEX theme-settings keys, so strict schema checking stays
 * on and validates the save. The theme is installed with its module
 * dependencies; the test skips where apex_theme is not discoverable.
 */
#[Group('apex_breadcrumb')]
#[RunTestsInSeparateProcesses]
final class TermBreadcrumbAlterTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'taxonomy',
    'apex',
    'apex_theme_settings',
    'apex_breadcrumb',
  ];

  /**
   * The parent term.
   */
  private TermInterface $parent;

  /**
   * The child term whose page is built.
   */
  private TermInterface $child;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    $this->installEntitySchema('user');
    $this->installEntitySchema('taxonomy_term');
    $this->installConfig(['filter', 'taxonomy']);
    $this->installApexTheme();

    Vocabulary::create(['vid' => 'topics', 'name' => 'Topics'])->save();
    $this->parent = Term::create(['vid' => 'topics', 'name' => 'Design']);
    $this->parent->save();
    $this->child = Term::create([
      'vid' => 'topics',
      'name' => 'Brand systems',
      'parent' => $this->parent->id(),
    ]);
    $this->child->save();
  }

  /**
   * The setting on appends the name; off leaves core's trail alone.
   */
  public function testTermNameFollowsTheSetting(): void {
    $this->setCurrentPageOn(TRUE);
    $on = $this->buildTermBreadcrumb();
    $this->assertSame(['Home', 'Design', 'Brand systems'], $this->linkTexts($on));
    $last = $on->getLinks()[2]->getUrl();
    $this->assertSame('<none>', $last->getRouteName(), 'The current term is not linked.');
    $this->assertContains('config:apex_theme.settings', $on->getCacheTags());
    $this->assertContains('taxonomy_term:' . $this->child->id(), $on->getCacheTags());
    $this->assertContains('theme', $on->getCacheContexts());
    $this->assertContains('route', $on->getCacheContexts());

    $this->setCurrentPageOn(FALSE);
    $off = $this->buildTermBreadcrumb();
    $this->assertSame(['Home', 'Design'], $this->linkTexts($off));
    // The setting's tag is present even when it is off, so turning it on
    // refreshes a cached trail.
    $this->assertContains('config:apex_theme.settings', $off->getCacheTags());
    $this->assertContains('theme', $off->getCacheContexts());
  }

  /**
   * Writes the current-page setting to the active theme's settings.
   */
  private function setCurrentPageOn(bool $on): void {
    $this->config('apex_theme.settings')
      ->set('breadcrumb__current_page_on', $on)
      ->save();
  }

  /**
   * Builds the breadcrumb for the child term's canonical route.
   */
  private function buildTermBreadcrumb(): Breadcrumb {
    $routeMatch = new RouteMatch(
      'entity.taxonomy_term.canonical',
      new Route('/taxonomy/term/{taxonomy_term}'),
      ['taxonomy_term' => $this->child],
      ['taxonomy_term' => (string) $this->child->id()],
    );
    return $this->container->get('breadcrumb')->build($routeMatch);
  }

  /**
   * Returns the plain text of each crumb.
   *
   * @return list<string>
   *   The crumb texts, in order.
   */
  private function linkTexts(Breadcrumb $breadcrumb): array {
    $texts = [];
    foreach ($breadcrumb->getLinks() as $link) {
      $texts[] = (string) $link->getText();
    }
    return $texts;
  }

}
