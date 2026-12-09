<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * A figure's source is a safe http(s) URL and a real calendar date.
 *
 * Applied to every wg_figure item. Validation is the trust boundary: the
 * widget is only one writer, and REST, JSON:API, migrations and config
 * default values reach storage without it.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Constraint(
  id: 'wg_figure_source',
  label: new TranslatableMarkup('Figure source', [], ['context' => 'Validation']),
)]
final class FigureSourceConstraint extends SymfonyConstraint {

  /**
   * Constructs the constraint.
   *
   * @param mixed $options
   *   Symfony constraint options.
   * @param string $urlMessage
   *   Message for a source URL that is not an absolute http(s) URL.
   * @param string $dateMessage
   *   Message for a source date that is not a real YYYY-MM-DD date.
   * @param list<string>|null $groups
   *   Validation groups.
   * @param mixed $payload
   *   Domain payload.
   */
  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $urlMessage = 'The source must be a web address starting with http:// or https://.',
    public string $dateMessage = 'The source date must be a real date.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
