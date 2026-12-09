<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;

/**
 * Lists the conditional rules that decide which scheme a page gets.
 *
 * The scheme is negotiated per request, so advice needs the rules read first.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:list_scheme_rules',
  function_name: 'apex_list_scheme_rules',
  name: 'List APEX color scheme rules',
  description: 'Lists the color scheme rules on this site: which scheme each applies, the conditions it applies under, whether it is enabled, and the order they are evaluated in. Call this before changing any scheme setting — a rule can override the site default, so a change may have no visible effect until the rules are understood.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes'],
)]
final class ListSchemeRules extends SchemeToolBase implements ExecutableFunctionCallInterface {

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // The permissions ColorSchemeRuleAccessControlHandler grants `view` to;
    // ReadGateHandlerDriftTest fails when they stop agreeing.
    if ($this->refusedUnlessAnyOf(['view color scheme rules', 'administer color scheme rules'])) {
      return;
    }

    $all = $this->loadRules();

    if ($all === []) {
      // "No rules" is itself the answer to "why does every page look the same".
      $this->setOutput(
        'There are no color scheme rules on this site, so every page uses '
        . 'the scheme set in the theme settings.',
      );

      return;
    }

    // Only rules the account may view are described; the rest are counted.
    ['visible' => $rules, 'hidden' => $hidden] = $this->viewableRules($all);

    if ($rules === []) {
      $this->setOutput($this->hiddenRulesNote($hidden));

      return;
    }

    $lines = [sprintf('%d color scheme rule(s), evaluated lightest weight first:', count($rules))];

    foreach ($rules as $id => $rule) {
      $conditions = $rule->getConditions();
      $lines[] = sprintf(
        '- %s (%s) weight %d, %s',
        $rule->label() ?? $id,
        $id,
        $rule->getWeight(),
        $rule->getStatus() ? 'ENABLED' : 'disabled',
      );
      $lines[] = sprintf(
        '    applies scheme: %s',
        (string) ($rule->getSchemeId() ?? $rule->getSchemeCategory() ?? 'none set'),
      );
      // NULL: the scheme owns the answer (custom, signature) or, for a
      // predefined scheme, the theme the rule resolves to supplies it.
      $lines[] = sprintf(
        '    page mode: %s, region backgrounds: %s',
        $rule->getSchemeMode()->value ?? 'not set on the rule',
        $rule->getGroundSet()->value ?? 'not set on the rule',
      );
      $lines[] = $conditions === []
        ? '    conditions: none — applies everywhere it is evaluated'
        : sprintf(
          '    conditions (%s): %s',
          strtoupper($rule->getConjunction()),
          implode(', ', array_keys($conditions)),
        );
    }

    if ($hidden > 0) {
      $lines[] = $this->hiddenRulesNote($hidden);
    }

    $this->setOutput(implode("\n", $lines));
  }

}
