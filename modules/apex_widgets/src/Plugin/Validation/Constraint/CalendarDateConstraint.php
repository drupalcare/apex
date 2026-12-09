<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * A string property holds an existing calendar day (YYYY-MM-DD) or nothing.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Constraint(
  id: 'wg_calendar_date',
  label: new TranslatableMarkup('Calendar date', [], ['context' => 'Validation']),
)]
final class CalendarDateConstraint extends SymfonyConstraint {

  /**
   * Constructs the constraint.
   *
   * @param mixed $options
   *   Symfony constraint options.
   * @param string $message
   *   Message for a value that is not a real date.
   * @param list<string>|null $groups
   *   Validation groups.
   * @param mixed $payload
   *   Domain payload.
   */
  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $message = 'Enter a real date.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
