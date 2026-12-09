<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeNegotiatorInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Answers "why does this page look like this?".
 *
 * Rules stack by weight with an AND/OR conjunction each, and a scheme picked
 * in settings can be silently outranked. `ColorSchemeNegotiator` already
 * computes the winner per request; this exposes it without recomputing.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:explain_active_scheme',
  function_name: 'apex_explain_active_scheme',
  name: 'Explain which APEX color scheme is active and why',
  description: 'Explains which color scheme is currently active and what decided it — the theme setting, or a rule that overrode it. Use this whenever the user says a color change did not appear, or asks why the site looks the way it does.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes'],
)]
final class ExplainActiveScheme extends SchemeToolBase implements ExecutableFunctionCallInterface {

  /**
   * Resolves the scheme the same way a page request does.
   */
  protected ColorSchemeNegotiatorInterface $negotiator;

  /**
   * {@inheritdoc}
   */
  protected function injectSchemeServices(ContainerInterface $container): void {
    $this->negotiator = $container->get(ColorSchemeNegotiatorInterface::class);
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // The permissions ColorSchemeAccessControlHandler grants `view` to;
    // ReadGateHandlerDriftTest fails when they stop agreeing.
    if ($this->refusedUnlessAnyOf(['view color schemes', 'administer color schemes'])) {
      return;
    }

    $result = $this->negotiator->negotiate();
    $overriding = $this->negotiator->getOverridingRules();

    $lines = [];
    $lines[] = $result->schemeId === NULL
      ? 'No color scheme is active — the theme is using its own default colors.'
      : sprintf('Active color scheme: %s', $result->schemeId);

    if ($overriding === []) {
      $lines[] = 'No enabled rule overrides the theme setting, so the scheme '
        . 'chosen in theme settings is what the site uses.';

      $this->setOutput(implode("\n", $lines));

      return;
    }

    // Only rules the account may view are described; the rest are counted.
    // The negotiator returns a list, so it is keyed by id for the filter.
    $byId = [];
    foreach ($overriding as $rule) {
      $byId[(string) $rule->id()] = $rule;
    }
    ['visible' => $visible, 'hidden' => $hidden] = $this->viewableRules($byId);

    if ($visible !== []) {
      // The warning the scheme picker itself shows.
      $lines[] = sprintf(
        'CAUTION: %d enabled rule(s) can override the theme setting. Changing '
        . 'the scheme in theme settings may have no visible effect:',
        count($visible),
      );

      foreach ($visible as $rule) {
        $lines[] = sprintf(
          '- %s (weight %d) applies %s (page mode %s, region backgrounds %s)',
          $rule->label() ?? $rule->id(),
          $rule->getWeight(),
          (string) ($rule->getSchemeId() ?? $rule->getSchemeCategory() ?? 'no scheme'),
          $rule->getSchemeMode()->value ?? 'not set on the rule',
          $rule->getGroundSet()->value ?? 'not set on the rule',
        );
      }

      $lines[] = 'Call apex_list_scheme_rules for the conditions on each.';
    }

    if ($hidden > 0) {
      $lines[] = (string) $this->formatPlural(
        $hidden,
        '1 color scheme rule you cannot view may affect this result.',
        '@count color scheme rules you cannot view may affect this result.',
      );
    }

    $this->setOutput(implode("\n", $lines));
  }

}
