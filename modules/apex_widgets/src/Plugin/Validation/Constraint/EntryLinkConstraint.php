<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Attribute\HasNamedArguments;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * An entry has a label, a safe link and a known tone.
 *
 * Applied to every wg_entry item. Validation is the trust boundary: the
 * widget is only one writer, and REST, JSON:API, migrations and config
 * default values reach storage without it.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Constraint(
  id: 'wg_entry_link',
  label: new TranslatableMarkup('List entry', [], ['context' => 'Validation']),
)]
final class EntryLinkConstraint extends SymfonyConstraint {

  /**
   * Constructs the constraint.
   *
   * @param mixed $options
   *   Symfony constraint options.
   * @param string $labelMessage
   *   Message for an entry that has a link or note but no label.
   * @param string $labelLengthMessage
   *   Message for a label that is too long.
   * @param string $uriMessage
   *   Message for a link that is not a content item, a site path or http(s).
   * @param string $toneMessage
   *   Message for an unknown tone.
   * @param list<string>|null $groups
   *   Validation groups.
   * @param mixed $payload
   *   Domain payload.
   */
  #[HasNamedArguments]
  public function __construct(
    mixed $options = NULL,
    public string $labelMessage = 'Enter a label.',
    public string $labelLengthMessage = 'The label is too long.',
    public string $uriMessage = 'The link must be a content item, a path starting with / or a web address starting with http:// or https://.',
    public string $toneMessage = 'The tone is not one of the available tones.',
    ?array $groups = NULL,
    mixed $payload = NULL,
  ) {
    parent::__construct($options, $groups, $payload);
  }

}
