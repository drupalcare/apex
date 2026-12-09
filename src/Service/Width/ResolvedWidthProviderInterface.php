<?php

declare(strict_types=1);

namespace Drupal\apex\Service\Width;

/**
 * Resolves the site width in force for the current page.
 *
 * The contract lives in the parent so siblings never depend on the sub-module
 * that implements the cascade. The parent's own implementation answers with
 * the global theme setting; apex_width decorates it with the node > type >
 * global cascade. Consumers inject this interface only (no nullable
 * injection, no moduleExists('apex_width') branch); without apex_width they
 * keep working on the global width.
 *
 * The caller passes the theme being rendered; the provider resolves the rest
 * of the current request's context (the node, for the cascade) itself.
 *
 * @api This interface is part of the APEX public API. Consumers should
 *   type-hint this interface, never a concrete implementation.
 *
 * @see \Drupal\apex\Service\Width\ResolvedWidth
 * @see docs/architecture/SOURCE-OF-TRUTH.md
 * @see docs/planning/RESOLVED-SITE-WIDTH-CONTRACT.md
 *
 * @package Drupal\apex\Service\Width
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ResolvedWidthProviderInterface {

  /**
   * Gets the site width in force for the current page.
   *
   * @param string $themeName
   *   The theme whose settings decide the width: the theme being rendered
   *   (ThemeDetectionServiceInterface::getActiveThemeName()), so the width
   *   agrees with the rest of that theme's settings on the page. A reader
   *   that renders in the admin theme but shows the front-end width passes
   *   the default theme instead.
   *
   * @return \Drupal\apex\Service\Width\ResolvedWidth
   *   The resolved width, carrying its own cacheability (that theme's
   *   settings tag and the theme context). Never NULL: a site with nothing
   *   configured resolves to ResolvedWidth::DEFAULT_VALUE. The `theme`
   *   context is right only when $themeName IS the rendered theme; a caller
   *   that passes another theme (the default, from an admin page) and caches
   *   the result must add `config:system.theme` itself, since which theme is
   *   the default is then what the answer varies with.
   */
  public function getResolvedWidth(string $themeName): ResolvedWidth;

}
