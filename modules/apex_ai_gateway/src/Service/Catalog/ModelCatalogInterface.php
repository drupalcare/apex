<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Catalog;

/**
 * Supplies the selectable model list for an AI provider.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
interface ModelCatalogInterface {

  /**
   * Returns the models a provider currently serves, as form '#options'.
   *
   * @param string $provider
   *   A provider id from ApiKeyManagerInterface::PROVIDER_*.
   *
   * @return array<string, string>
   *   Model id => human-readable label, ordered most capable first. Never
   *   empty: falls back to the shipped list when the vendor cannot be
   *   reached, so the settings form always renders.
   */
  public function getModelOptions(string $provider): array;

}
