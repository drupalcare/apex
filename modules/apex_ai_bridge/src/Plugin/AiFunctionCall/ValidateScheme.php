<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeAccessibilityValidatorInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Contrast-checks a saved scheme across all 32 regions.
 *
 * `apex_check_contrast` answers one color pair; this answers a whole scheme.
 * The ratios come from apex_schemes' own validator, the one the scheme form
 * uses; nothing is recomputed here.
 *
 * Gated on `view` entity access after the scheme loads, so the scheme's own
 * access handler decides (`view color schemes` or `administer color
 * schemes`) and site access hooks apply. Checking after the load means a
 * caller without access learns whether a scheme id exists, never its label
 * or colors; that is new only for an account that cannot call
 * `apex_list_schemes`, which names the ids.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:validate_scheme',
  function_name: 'apex_validate_scheme',
  name: 'Contrast-check an APEX color scheme',
  description: 'Checks every region of a saved color scheme against WCAG contrast minimums and reports each failure with its measured ratio. Run this before recommending a scheme, and always after generating one.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes'],
  context_definitions: [
    'scheme_id' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Scheme id'),
      description: new TranslatableMarkup('The custom scheme id to check, as reported when it was created.'),
      required: TRUE,
    ),
  ],
)]
final class ValidateScheme extends SchemeToolBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * The same validator the scheme form uses.
   */
  protected ColorSchemeAccessibilityValidatorInterface $validator;

  /**
   * {@inheritdoc}
   */
  protected function injectSchemeServices(ContainerInterface $container): void {
    $this->validator = $container->get(ColorSchemeAccessibilityValidatorInterface::class);
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    $id = $this->contextValue('scheme_id');
    $id = is_string($id) ? trim($id) : '';

    // Rules refer to custom schemes as `custom:<id>`; accept either spelling
    // so a model can pass back what apex_list_scheme_rules told it.
    $id = str_starts_with($id, 'custom:') ? substr($id, 7) : $id;

    if ($id === '') {
      $this->setOutput('A scheme id is required.');

      return;
    }

    $scheme = $this->entityTypeManager->getStorage('color_scheme')->load($id);

    if (!$scheme instanceof ColorSchemeInterface) {
      $this->setOutput(sprintf('There is no custom color scheme with the id "%s".', $id));

      return;
    }

    if ($this->refusedEntityAccess($scheme, 'view')) {
      return;
    }

    $regions = $scheme->getRegions();

    if ($regions === []) {
      $this->setOutput(sprintf('Scheme "%s" has no region colors to check.', $id));

      return;
    }

    $issues = $this->validator->validateSchemeContrast($regions);

    if ($issues === []) {
      $this->setOutput(sprintf(
        'Scheme "%s" passes: no contrast failures across %d region(s).',
        $scheme->label() ?? $id,
        count($regions),
      ));

      return;
    }

    $heading = sprintf(
      '%d contrast failure(s) in scheme "%s":',
      count($issues),
      $scheme->label() ?? $id,
    );
    $lines = [$heading];

    foreach ($issues as $issue) {
      // Every number here is measured. The ratio and the requirement both come
      // from the validator, so the model can quote them as fact — which is the
      // only reason this tool is worth having over a guess.
      $lines[] = sprintf(
        '- %s / %s: %.2f:1 (needs %.1f:1) — %s on %s',
        $issue['region'],
        $issue['pair'],
        $issue['ratio'],
        $issue['required'],
        $issue['color1'],
        $issue['color2'],
      );
    }

    $this->setOutput(implode("\n", $lines));
  }

}
