<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_schemes\ColorSchemeRuleInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Turns one color scheme rule on or off.
 *
 * The reversible half of rule management: a wrong rule is disabled in one
 * call. Nothing here deletes config.
 *
 * Gated on `update` entity access after the rule loads, so the rule's own
 * access handler decides (`administer color scheme rules` or
 * `edit color scheme rules`) and site access hooks apply. The order means an
 * unauthorized caller learns whether a rule id exists, never its label; that
 * is new only for an account that cannot call `apex_list_scheme_rules`,
 * which names the ids.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:toggle_scheme_rule',
  function_name: 'apex_toggle_scheme_rule',
  name: 'Enable or disable an APEX color scheme rule',
  description: 'Enables or disables one color scheme rule by id. Use this to undo a rule you just created, or to stop a rule from overriding the theme setting. It never deletes anything.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes'],
  context_definitions: [
    'rule_id' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule id'),
      description: new TranslatableMarkup('The rule id, as reported by apex_list_scheme_rules.'),
      required: TRUE,
    ),
    'enabled' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Enabled'),
      description: new TranslatableMarkup('"true" to enable the rule, "false" to disable it.'),
      required: TRUE,
    ),
  ],
)]
final class ToggleSchemeRule extends SchemeToolBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $id = $this->contextValue('rule_id');
    $id = is_string($id) ? trim($id) : '';

    if ($id === '') {
      $this->setOutput('A rule id is required. Call apex_list_scheme_rules for the ids.');

      return;
    }

    $rule = $this->entityTypeManager->getStorage('color_scheme_rule')->load($id);

    if (!$rule instanceof ColorSchemeRuleInterface) {
      $this->setOutput(sprintf('There is no color scheme rule with the id "%s".', $id));

      return;
    }

    if ($this->refusedEntityAccess($rule, 'update')) {
      return;
    }

    $wanted = $this->wantedState();
    $current = $rule->getStatus();

    if ($current === $wanted) {
      // "Already off" and "just turned off" are different facts.
      $this->setOutput(sprintf(
        'Rule "%s" was already %s. Nothing changed.',
        $rule->label() ?? $id,
        $wanted ? 'enabled' : 'disabled',
      ));

      return;
    }

    $rule->set('status', $wanted);
    $rule->save();

    $this->setOutput(sprintf(
      '%s rule "%s". Call apex_explain_active_scheme to see what the site now resolves to.',
      $wanted ? 'Enabled' : 'Disabled',
      $rule->label() ?? $id,
    ));
  }

  /**
   * The requested state.
   *
   * Anything not recognizably true is FALSE: the safe reading is "turn it off".
   *
   * @return bool
   *   TRUE to enable.
   */
  private function wantedState(): bool {
    $raw = $this->contextValue('enabled');
    $raw = is_string($raw) ? strtolower(trim($raw)) : '';

    return in_array($raw, ['true', '1', 'yes', 'on', 'enabled'], TRUE);
  }

}
