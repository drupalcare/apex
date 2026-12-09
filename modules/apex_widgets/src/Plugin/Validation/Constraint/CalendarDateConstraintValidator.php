<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\apex_widgets\Service\Date\WidgetDateInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the wg_calendar_date constraint.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class CalendarDateConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * Constructs the validator.
   *
   * @param \Drupal\apex_widgets\Service\Date\WidgetDateInterface $widgetDate
   *   Decides which dates are real calendar days.
   */
  public function __construct(
    private readonly WidgetDateInterface $widgetDate,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get(WidgetDateInterface::class));
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if ($value instanceof TypedDataInterface) {
      $value = $value->getValue();
    }
    if (!$constraint instanceof CalendarDateConstraint
      || $value === NULL || $value === '') {
      return;
    }
    if (!is_string($value) || !$this->widgetDate->isCalendarDate($value)) {
      $this->context->addViolation($constraint->message);
    }
  }

}
