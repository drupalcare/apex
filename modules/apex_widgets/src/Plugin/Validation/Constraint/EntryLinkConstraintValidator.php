<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Field\FieldItemInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the wg_entry_link constraint.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class EntryLinkConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * Constructs the validator.
   *
   * @param \Drupal\apex_widgets\Service\Url\UrlPolicyInterface $urlPolicy
   *   Decides which destinations may be linked to.
   */
  public function __construct(
    private readonly UrlPolicyInterface $urlPolicy,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get(UrlPolicyInterface::class));
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof FieldItemInterface
      || !$constraint instanceof EntryLinkConstraint
      || $value->isEmpty()) {
      return;
    }

    $label = $value->get('label')->getValue();
    if (!is_string($label) || trim($label) === '') {
      $this->context->buildViolation($constraint->labelMessage)
        ->atPath('label')
        ->addViolation();
    }
    elseif (mb_strlen($label) > ApexWidgetsDefaults::ENTRY_LABEL_MAX) {
      $this->context->buildViolation($constraint->labelLengthMessage)
        ->atPath('label')
        ->addViolation();
    }

    $uri = $value->get('uri')->getValue();
    if (is_string($uri) && $uri !== '' && !$this->urlPolicy->isAllowedEntryUri($uri)) {
      $this->context->buildViolation($constraint->uriMessage)
        ->atPath('uri')
        ->addViolation();
    }

    $tone = $value->get('tone')->getValue();
    if (is_string($tone) && $tone !== '' && !in_array($tone, ApexWidgetsDefaults::ENTRY_TONES, TRUE)) {
      $this->context->buildViolation($constraint->toneMessage)
        ->atPath('tone')
        ->addViolation();
    }
  }

}
