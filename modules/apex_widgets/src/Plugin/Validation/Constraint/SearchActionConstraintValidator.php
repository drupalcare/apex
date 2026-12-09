<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the wg_search_action constraint.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class SearchActionConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * Constructs the validator.
   *
   * @param \Drupal\apex_widgets\Service\Url\UrlPolicyInterface $urlPolicy
   *   Decides which destinations a search form may send the visitor to.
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
    if (!$value instanceof FieldItemListInterface || !$constraint instanceof SearchActionConstraint) {
      return;
    }
    foreach ($value as $item) {
      if ($item->isEmpty()) {
        continue;
      }
      $uri = $item->get('uri')->getValue();
      if (!is_string($uri) || !$this->urlPolicy->isAllowedFormAction($uri)) {
        $this->context->buildViolation($constraint->message)
          ->atPath($item->getName() . '.uri')
          ->addViolation();
      }
    }
  }

}
