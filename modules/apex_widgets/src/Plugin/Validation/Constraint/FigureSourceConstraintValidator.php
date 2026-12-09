<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Validation\Constraint;

use Drupal\apex_widgets\Service\Date\WidgetDateInterface;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Field\FieldItemInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the wg_figure_source constraint.
 *
 * @package Drupal\apex_widgets\Plugin\Validation\Constraint
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class FigureSourceConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  /**
   * Constructs the validator.
   *
   * @param \Drupal\apex_widgets\Service\Url\UrlPolicyInterface $urlPolicy
   *   Decides which URLs may be linked to.
   * @param \Drupal\apex_widgets\Service\Date\WidgetDateInterface $widgetDate
   *   Decides which dates are real calendar days.
   */
  public function __construct(
    private readonly UrlPolicyInterface $urlPolicy,
    private readonly WidgetDateInterface $widgetDate,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get(UrlPolicyInterface::class),
      $container->get(WidgetDateInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof FieldItemInterface
      || !$constraint instanceof FigureSourceConstraint) {
      return;
    }

    $url = $value->get('source_url')->getValue();
    if (is_string($url) && $url !== '' && !$this->urlPolicy->isAllowedExternal($url)) {
      $this->context->buildViolation($constraint->urlMessage)
        ->atPath('source_url')
        ->addViolation();
    }

    $date = $value->get('source_date')->getValue();
    if (is_string($date) && $date !== '' && !$this->widgetDate->isCalendarDate($date)) {
      $this->context->buildViolation($constraint->dateMessage)
        ->atPath('source_date')
        ->addViolation();
    }
  }

}
