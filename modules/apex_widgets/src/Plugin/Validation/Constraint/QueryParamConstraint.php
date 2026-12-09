<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * A query parameter name is a letter, then letters, numbers, - or _.
 *
 * Added to the wg_search_bundle parameter fields by
 * ApexWidgetsHooks::entityBundleFieldInfoAlter(). The name becomes an HTML
 * `name` attribute and a query key, so its shape is fixed here (pattern in
 * ApexWidgetsDefaults::SEARCH_PARAM_PATTERN) and re-checked at render.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Constraint(
  id: 'wg_query_param',
  label: new TranslatableMarkup('Query parameter name', [], ['context' => 'Validation']),
)]
final class QueryParamConstraint extends SymfonyConstraint {

  /**
   * Constructs the constraint.
   *
   * @param mixed $options
   *   Symfony constraint options.
   * @param string $message
   *   Message for a name of the wrong shape.
   * @param list<string>|null $groups
   *   Validation groups.
   * @param mixed $payload
   *   Domain payload.
   */
  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $message = 'Use a letter first, then only letters, numbers, dashes or underscores, 32 characters at most.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
