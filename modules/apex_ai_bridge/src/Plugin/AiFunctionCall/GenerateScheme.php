<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\Service\Ai\AiColorServiceInterface;
use Drupal\apex_schemes\Service\ColorScheme\CustomSchemeCssGeneratorInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Turns a description into a saved, usable color scheme.
 *
 * `AiColorService` produces the scheme; this saves it as a `color_scheme`
 * entity and generates its CSS, as `ColorSchemeEditForm::save()` does
 * (ColorSchemeEditForm.php:1300-1304). Without the CSS step a saved scheme is
 * selectable but invisible.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:generate_scheme',
  function_name: 'apex_generate_scheme',
  name: 'Generate an APEX color scheme from a description',
  description: 'Creates a complete color scheme from a plain-language description, for example "calm navy and warm sand, light mode". Saves it and generates its CSS so it is immediately selectable. Does NOT make it the active scheme — say so, and tell the user where to select it.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes'],
  context_definitions: [
    'description' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Description'),
      description: new TranslatableMarkup('What the scheme should look like, in plain language.'),
      required: TRUE,
    ),
    'label' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Name'),
      description: new TranslatableMarkup('A short human name for the scheme, e.g. "Harbor Blue".'),
      required: TRUE,
    ),
    'mode' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Page mode'),
      description: new TranslatableMarkup('light, dark or mixed. Defaults to mixed.'),
      required: FALSE,
    ),
    'ground_set' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Ground set'),
      description: new TranslatableMarkup('neutral, tinted, saturated or random. Defaults to neutral.'),
      required: FALSE,
    ),
  ],
)]
final class GenerateScheme extends SchemeToolBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * Builds the prompt, calls the provider, parses the palette back.
   */
  protected AiColorServiceInterface $aiColor;

  /**
   * Writes the scheme's style sheet after it is saved.
   */
  protected CustomSchemeCssGeneratorInterface $cssGenerator;

  /**
   * {@inheritdoc}
   */
  protected function injectSchemeServices(ContainerInterface $container): void {
    $this->aiColor = $container->get(AiColorServiceInterface::class);
    $this->cssGenerator = $container->get(CustomSchemeCssGeneratorInterface::class);
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    // Two gates, both before any AI call: the scheme handler decides whether
    // this account may create one (hooks included), and the AI permission
    // decides whether it may spend the AI budget.
    if ($this->refusedCreateAccess($this->entityTypeManager, 'color_scheme') || $this->refusedFor('use ai color generation')) {
      return;
    }

    if (!$this->aiColor->isAvailable()) {
      // The service's own sentence; it never leaks provider text.
      $this->setOutput(
        'AI scheme generation is not available: '
        . ($this->aiColor->getUnavailabilityReason() ?? 'no reason given.'),
      );

      return;
    }

    $description = $this->stringContext('description');
    $label = $this->stringContext('label');

    if ($description === '' || $label === '') {
      $this->setOutput('Both a description and a name are required.');

      return;
    }

    $mode = $this->modeContext();
    $result = $this->aiColor->generateFromPrompt(
      $description,
      $mode,
      NULL,
      $this->groundSetContext(),
    );

    if (!$result->success) {
      // $error is log-only: a provider failure body can echo a masked key and
      // a local failure an absolute path. The providers already log it
      // (OpenAiProvider.php:155, ClaudeProvider.php:153), so only the generic
      // half is returned, as SchemeAiController::respond() does.
      $this->setOutput(
        'The scheme could not be generated. The details are in the log.'
      );

      return;
    }

    $id = $this->uniqueId($label);
    $storage = $this->entityTypeManager->getStorage('color_scheme');
    $scheme = $storage->create([
      'id' => $id,
      'label' => $label,
      'description' => $description,
      'status' => TRUE,
      'regions' => $result->regions,
      'generation_method' => 'ai',
      'scheme_mode' => $mode,
      'ground_set' => $this->groundSetContext()->value,
    ]);
    $scheme->save();

    // A scheme that is not a ColorSchemeInterface would produce no
    // style sheet, an invisible theme rather than an error.
    if (!$scheme instanceof ColorSchemeInterface) {
      $this->setOutput(sprintf(
        'The scheme "%s" was saved but its stylesheet could not be generated. '
        . 'Regenerate it from the scheme edit form before using it.',
        $id,
      ));

      return;
    }

    $this->cssGenerator->generate($scheme);

    $lines = [sprintf('Created the color scheme "%s" (id: %s) and generated its CSS.', $label, $id)];

    if ($result->warnings !== []) {
      $lines[] = 'Warnings from the generator:';
      foreach ($result->warnings as $warning) {
        $lines[] = '  ' . $warning;
      }
    }

    $lines[] = 'It is NOT active yet. Select it under Color schemes in the '
      . 'theme settings, or ask me to add a rule that applies it.';
    $lines[] = 'Run apex_validate_scheme on it before using it on a live site.';

    $this->setOutput(implode("\n", $lines));
  }

  /**
   * A context value as a trimmed string.
   *
   * @param string $name
   *   The context name.
   *
   * @return string
   *   The value, or '' when absent or not a string.
   */
  private function stringContext(string $name): string {
    $value = $this->contextValue($name);

    return is_string($value) ? trim($value) : '';
  }

  /**
   * The requested page mode, defaulted rather than trusted.
   *
   * @return string
   *   light, dark or mixed.
   */
  private function modeContext(): string {
    $mode = strtolower($this->stringContext('mode'));

    return in_array($mode, ['light', 'dark', 'mixed'], TRUE) ? $mode : 'mixed';
  }

  /**
   * The requested ground set.
   *
   * The enum owns the vocabulary; an unrecognized name falls back.
   *
   * @return \Drupal\apex_schemes\GroundSet
   *   The ground set to build with.
   */
  private function groundSetContext(): GroundSet {
    return GroundSet::tryFrom(strtolower($this->stringContext('ground_set')))
      ?? GroundSet::DEFAULT;
  }

  /**
   * A machine name that is not already taken.
   *
   * @param string $label
   *   The human name to derive from.
   *
   * @return string
   *   An unused config entity id.
   */
  private function uniqueId(string $label): string {
    $base = trim((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower($label)), '_');
    $base = $base === '' ? 'scheme' : substr($base, 0, 48);
    $storage = $this->entityTypeManager->getStorage('color_scheme');
    $id = $base;
    $n = 1;

    while ($storage->load($id) !== NULL) {
      $id = $base . '_' . ++$n;
    }

    return $id;
  }

}
