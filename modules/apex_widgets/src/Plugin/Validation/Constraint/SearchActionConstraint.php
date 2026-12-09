<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * A search form's action is a page on this site, without query or fragment.
 *
 * Added to the wg_search_bundle action field by
 * ApexWidgetsHooks::entityBundleFieldInfoAlter(). Validation is the trust
 * boundary: the widget is only one writer, and REST, JSON:API and
 * migrations reach storage without it. The builder checks again at render.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Constraint(
  id: 'wg_search_action',
  label: new TranslatableMarkup('Search form page', [], ['context' => 'Validation']),
)]
final class SearchActionConstraint extends SymfonyConstraint {

  /**
   * Constructs the constraint.
   *
   * @param mixed $options
   *   Symfony constraint options.
   * @param string $message
   *   Message for a destination that is not an internal page.
   * @param list<string>|null $groups
   *   Validation groups.
   * @param mixed $payload
   *   Domain payload.
   */
  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $message = 'The search page must be a path on this site starting with / or a content item, with no ? or #.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
