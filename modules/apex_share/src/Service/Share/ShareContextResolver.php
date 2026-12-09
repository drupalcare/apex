<?php

declare(strict_types=1);

namespace Drupal\apex_share\Service\Share;

use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Route;

/**
 * Resolves share context (url, title, cache tags) for the current route.
 *
 * @package Drupal\apex_share\Service\Share
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ShareContextResolver implements ShareContextResolverInterface {

  public function __construct(
    private readonly RouteMatchInterface $currentRouteMatch,
    private readonly RequestStack $requestStack,
    private readonly TitleResolverInterface $titleResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function resolveFromCurrentRoute(): ?array {
    $route = $this->currentRouteMatch->getRouteObject();
    if ($route === NULL) {
      return NULL;
    }

    // Skip routes where sharing the page makes no sense.
    if ($this->isAdminRoute($route)) {
      return NULL;
    }
    if ($this->isNonHtmlFormat($route)) {
      return NULL;
    }

    $entity = $this->findRouteEntity();
    if ($entity instanceof ContentEntityInterface) {
      try {
        $url = $entity->toUrl('canonical', ['absolute' => TRUE])->toString();
      }
      catch (\Exception) {
        return NULL;
      }
      $label = $entity->label();
      $title = is_string($label) ? $label : (string) ($label ?? '');
      return [
        'url' => $url,
        'title' => $title,
        'cacheTags' => $entity->getCacheTags(),
      ];
    }

    // Non-entity route: Views page, custom controller, homepage, etc.
    // Use URL::fromRouteMatch so aliases + language prefixes apply.
    try {
      $url = Url::fromRouteMatch($this->currentRouteMatch)
        ->setAbsolute(TRUE)
        ->toString();
    }
    catch (\Exception) {
      return NULL;
    }

    $request = $this->requestStack->getCurrentRequest();
    $titleValue = $request !== NULL
      ? $this->titleResolver->getTitle($request, $route)
      : NULL;
    $title = match (TRUE) {
      is_string($titleValue) => $titleValue,
      // Classes declaring __toString() implement \Stringable automatically.
      $titleValue instanceof \Stringable => (string) $titleValue,
      default => '',
    };

    return [
      'url' => $url,
      'title' => $title,
      'cacheTags' => [],
    ];
  }

  /**
   * Walks route parameters looking for the first entity parameter.
   *
   * Any content entity upcast from the route qualifies.
   */
  private function findRouteEntity(): ?ContentEntityInterface {
    foreach ($this->currentRouteMatch->getParameters()->all() as $param) {
      if ($param instanceof ContentEntityInterface) {
        return $param;
      }
    }
    return NULL;
  }

  /**
   * Admin routes carry `_admin_route: TRUE` in their route definition.
   */
  private function isAdminRoute(Route $route): bool {
    return (bool) $route->getOption('_admin_route');
  }

  /**
   * JSON/XML/CSV/etc. formats are not user-visible pages.
   */
  private function isNonHtmlFormat(Route $route): bool {
    $format = $route->getRequirement('_format');
    if (!is_string($format) || $format === '') {
      return FALSE;
    }
    return !in_array($format, ['html', 'htm'], TRUE);
  }

}
