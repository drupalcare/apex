<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Service\Catalog;

/**
 * Relative cost band for a model, derived from its id.
 *
 * Neither vendor exposes pricing through an API, so a hand-typed price table
 * would go stale. Recency is not a cost signal either (newer models often
 * cost the same or less). The tier is in the id itself: a model named `opus`
 * is premium whether it is Opus 4.5 or Opus 9. Exact figures belong on the
 * vendor's pricing page, which the settings form links to.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
enum ModelTier: int {

  case Budget = 1;
  case Standard = 2;
  case Premium = 3;
  case Frontier = 4;

  /**
   * Marker substrings that identify each tier, cheapest checked first.
   *
   * Order matters: `gpt-5.6-luna` must match `luna` before anything else
   * claims it. Anything unmatched is Standard; guessing high would overstate
   * the cost of unknown models.
   *
   * @var array<string, list<string>>
   */
  private const MARKERS = [
    'Budget' => ['haiku', 'luna', 'mini', 'nano'],
    'Standard' => ['sonnet', 'terra'],
    'Premium' => ['opus', 'sol'],
    'Frontier' => ['fable', 'mythos'],
  ];

  /**
   * Derives the tier from a model id.
   *
   * @param string $modelId
   *   The vendor's model id, e.g. 'claude-opus-5' or 'gpt-5.6-luna'.
   *
   * @return self
   *   The matching tier, or Standard when no marker matches.
   */
  public static function fromModelId(string $modelId): self {
    $id = strtolower($modelId);

    foreach (self::MARKERS as $tier => $markers) {
      foreach ($markers as $marker) {
        if (str_contains($id, $marker)) {
          return constant(self::class . '::' . $tier);
        }
      }
    }

    return self::Standard;
  }

  /**
   * A short cost hint for the option label.
   *
   * @return string
   *   The band name, e.g. 'Premium'.
   */
  public function label(): string {
    return $this->name;
  }

}
