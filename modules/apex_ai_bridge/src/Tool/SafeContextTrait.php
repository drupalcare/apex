<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Tool;

/**
 * Reads a tool context without throwing when the model left it out.
 *
 * `Context::getContextValue()` throws `ContextException` when a required
 * context carries no value. `FunctionCallBase::populateValues()` iterates only
 * over the arguments the model actually returned:
 *
 * @code
 * foreach ($output->getArguments() as $argument) {
 *   if (array_key_exists($property_name, $this->getContextDefinitions())) {
 *     $this->setContextValue($property_name, $argument->getValue());
 *   }
 * }
 * @endcode
 *
 * An omitted parameter is never set, and the first read throws from inside
 * `execute()`, bypassing the "X is required" sentence each tool already has.
 * Reading through this trait turns an omission into that sentence.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait SafeContextTrait {

  /**
   * A context's value, or NULL when the caller did not supply one.
   *
   * @param string $name
   *   The context name.
   *
   * @return mixed
   *   The value, or NULL when the context is absent or holds nothing.
   */
  protected function contextValue(string $name): mixed {
    $contexts = $this->getContexts();

    // Checked rather than caught: a catch would hide a broken context
    // definition behind the same NULL as an absent argument.
    if (!isset($contexts[$name]) || !$contexts[$name]->hasContextValue()) {
      return NULL;
    }

    return $contexts[$name]->getContextValue();
  }

}
