<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\Core\Field\FieldItemListInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the wg_query_param constraint.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class QueryParamConstraintValidator extends ConstraintValidator {

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof FieldItemListInterface || !$constraint instanceof QueryParamConstraint) {
      return;
    }
    foreach ($value as $item) {
      $name = $item->get('value')->getValue();
      if ($name === NULL || $name === '') {
        continue;
      }
      if (!is_string($name) || preg_match(ApexWidgetsDefaults::SEARCH_PARAM_PATTERN, $name) !== 1) {
        $this->context->buildViolation($constraint->message)
          ->atPath($item->getName() . '.value')
          ->addViolation();
      }
    }
  }

}
