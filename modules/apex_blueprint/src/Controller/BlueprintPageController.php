<?php

declare(strict_types=1);

namespace Drupal\apex_blueprint\Controller;

use Drupal\apex\Service\Document\StandaloneDocumentInterface;
use Drupal\apex\Service\Document\StandaloneStylesheetsInterface;
use Drupal\apex_blueprint\Service\Blueprint\BlueprintModelInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Cache\CacheableResponse;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The public blueprint page: a standalone HTML document.
 *
 * Owner, 2026-10-04: a page "completely out of Drupal" — a document of its
 * own, opened in a new tab, with none of the site's theme, regions, blocks,
 * menus, toolbar or scripts in it. So this returns a response instead of a
 * render array: the template is a complete HTML document rendered in
 * isolation, and Drupal's page and HTML wrappers never run. It still goes
 * through the kernel, so the route's permission, Drupal's security headers
 * and page caching apply as on any page.
 *
 * Only an APEX theme has the regions it describes (CLAUDE.md rule 12b); under
 * any other theme the page does not exist.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class BlueprintPageController implements ContainerInjectionInterface {

  use StringTranslationTrait;

  /**
   * Constructs a BlueprintPageController.
   *
   * @param \Drupal\apex_blueprint\Service\Blueprint\BlueprintModelInterface $blueprintModel
   *   The regions, in page order, with what each can do.
   * @param \Drupal\apex\Service\Document\StandaloneStylesheetsInterface $stylesheets
   *   The style sheets the document links (the APEX parent's shared service).
   * @param \Drupal\apex\Service\Document\StandaloneDocumentInterface $document
   *   The shared standalone-page plumbing: guard, head and rendering (the APEX
   *   parent's shared service).
   */
  public function __construct(
    private readonly BlueprintModelInterface $blueprintModel,
    private readonly StandaloneStylesheetsInterface $stylesheets,
    private readonly StandaloneDocumentInterface $document,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(BlueprintModelInterface::class),
      $container->get(StandaloneStylesheetsInterface::class),
      $container->get(StandaloneDocumentInterface::class),
    );
  }

  /**
   * Returns the blueprint page as a complete HTML document.
   *
   * @return \Drupal\Core\Cache\CacheableResponse
   *   The document, with the cacheability of everything it shows.
   */
  public function view(): CacheableResponse {
    $this->document->assertApexTheme();

    $cacheability = new CacheableMetadata();
    $model = $this->blueprintModel->build($cacheability);
    $context = $this->document->context($cacheability);

    [$shared, $sections] = $this->liftSharedFeatures($model['sections']);
    $regionCount = $this->countRegions($sections);
    $description = (string) $this->t('How every page of @site is built: @count regions, each with its own colors, layout and behavior, made with the APEX design system.', [
      '@site' => $context['site_name'],
      '@count' => $regionCount,
    ]);
    return $this->document->respond('apex_blueprint_page', $context + [
      'shared_features' => $shared,
      'region_count' => $regionCount,
      'head' => $this->document->head('apex_blueprint.page', (string) $this->t('Page blueprint'), $description, 'WebPage', [], $cacheability),
      'stylesheets' => $this->stylesheets->urls($cacheability),
      'page' => $model['page'],
      'sections' => $sections,
    ], $cacheability);
  }

  /**
   * How many regions the page shows (containers count their regions).
   *
   * @param list<array<string, mixed>> $sections
   *   The model's sections.
   *
   * @return int
   *   The region count, used in the visible lead and the meta description.
   */
  private function countRegions(array $sections): int {
    $count = 0;
    foreach ($sections as $section) {
      $count += ($section['kind'] ?? '') === 'container'
        ? count($section['regions'] ?? [])
        : 1;
    }
    return $count;
  }

  /**
   * Lists once the features every region has, and drops them from each box.
   *
   * A line such as "Padding on or off" applies to nearly every region; on
   * every box it buries what makes each one different. Containers keep their
   * own lines, which are never shared by plain regions.
   *
   * @param list<array<string, mixed>> $sections
   *   The model's sections.
   *
   * @return array{0: list<string>, 1: list<array<string, mixed>>}
   *   The shared lines, and the sections with those lines removed from regions.
   */
  private function liftSharedFeatures(array $sections): array {
    $regionLists = [];
    foreach ($sections as $section) {
      if (($section['kind'] ?? '') === 'container') {
        foreach ($section['regions'] ?? [] as $region) {
          $regionLists[] = $region['features'] ?? [];
        }
        continue;
      }
      if (!str_starts_with((string) ($section['id'] ?? ''), 'overlay_')) {
        $regionLists[] = $section['features'] ?? [];
      }
    }
    $shared = $regionLists === [] ? [] : array_values(array_intersect(...$regionLists));
    if ($shared === []) {
      return [[], $sections];
    }

    $strip = static fn (array $region): array => ['features' => array_values(array_diff($region['features'] ?? [], $shared))] + $region;
    foreach ($sections as $index => $section) {
      if (($section['kind'] ?? '') === 'container') {
        $sections[$index]['regions'] = array_map($strip, $section['regions'] ?? []);
        continue;
      }
      $sections[$index] = $strip($section);
    }
    return [$shared, $sections];
  }

}
