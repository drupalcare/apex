<?php

declare(strict_types=1);

namespace Drupal\apex_ai_bridge\Plugin\AiFunctionCall;

use Drupal\ai\Attribute\FunctionCall;
use Drupal\ai\Service\FunctionCalling\ExecutableFunctionCallInterface;
use Drupal\apex_ai_bridge\Tool\SafeContextTrait;
use Drupal\apex_schemes\ColorSchemeRuleInterface;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\Executable\ExecutableManagerInterface;
use Drupal\Core\Plugin\Context\ContextDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Creates a rule that applies a scheme under stated conditions.
 *
 * `color_scheme_rule` is a config entity, so this needs no new write path. A
 * rule's `conditions` are core condition plugin configurations keyed by plugin
 * id, passed through uninterpreted; a model unsure of them should create the
 * rule without conditions and finish it at the rule form.
 *
 * @package Drupal\apex_ai_bridge\Plugin\AiFunctionCall
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[FunctionCall(
  id: 'apex_design:create_scheme_rule',
  function_name: 'apex_create_scheme_rule',
  name: 'Create an APEX color scheme rule',
  description: 'Creates a rule that applies a color scheme under conditions. Conditions are core Drupal condition plugin configurations as a JSON object keyed by plugin id, for example {"request_path":{"pages":"/blog\\n/blog/*"}}. If you are not certain of the exact plugin configuration, create the rule with no conditions and tell the user to add them at /admin/config/apex/color-scheme-rules — do not guess a configuration.',
  group: 'apex_design',
  module_dependencies: ['apex_schemes'],
  context_definitions: [
    'label' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Rule name'),
      description: new TranslatableMarkup('A short human name, e.g. "Dark scheme on the blog".'),
      required: TRUE,
    ),
    'scheme_id' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Scheme to apply'),
      description: new TranslatableMarkup('A built-in scheme id, or the form custom:ID for one created here.'),
      required: TRUE,
    ),
    'conditions' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Conditions'),
      description: new TranslatableMarkup('JSON object of condition plugin id => configuration. Omit for a rule with no conditions.'),
      required: FALSE,
    ),
    'conjunction' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Conjunction'),
      description: new TranslatableMarkup('"and" (all conditions must pass) or "or". Defaults to and.'),
      required: FALSE,
    ),
    'weight' => new ContextDefinition(
      data_type: 'string',
      label: new TranslatableMarkup('Weight'),
      description: new TranslatableMarkup('Evaluation order; lighter runs first. Defaults to 0.'),
      required: FALSE,
    ),
  ],
)]
final class CreateSchemeRule extends SchemeToolBase implements ExecutableFunctionCallInterface {

  use SafeContextTrait;

  /**
   * Knows the built-in schemes, which are not entities.
   */
  protected ColorSchemeRegistryInterface $registry;

  /**
   * Knows which condition plugin ids exist on this site.
   */
  protected ExecutableManagerInterface $conditionManager;

  /**
   * Reads the default theme's page mode and backgrounds.
   */
  protected ThemeSettingsProvider $themeSettings;

  /**
   * Names the default theme.
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * Says whether a rule's named theme is installed.
   */
  protected ThemeHandlerInterface $themeHandler;

  /**
   * Receives the detail a failed save must not send to the model.
   */
  protected LoggerInterface $logger;

  /**
   * {@inheritdoc}
   */
  protected function injectSchemeServices(ContainerInterface $container): void {
    $this->registry = $container->get(ColorSchemeRegistryInterface::class);
    $this->conditionManager = $container->get('plugin.manager.condition');
    $this->themeSettings = $container->get(ThemeSettingsProvider::class);
    $this->configFactory = $container->get('config.factory');
    $this->themeHandler = $container->get('theme_handler');
    $this->logger = $container->get('logger.factory')->get('apex_ai_bridge');
  }

  /**
   * {@inheritdoc}
   */
  public function execute(?object $object = NULL): void {
    if ($this->refusedCreateAccess($this->entityTypeManager, 'color_scheme_rule')) {
      return;
    }

    $label = $this->stringContext('label');
    $schemeId = $this->stringContext('scheme_id');

    if ($label === '' || $schemeId === '') {
      $this->setOutput('Both a rule name and a scheme id are required.');

      return;
    }

    if (!$this->schemeExists($schemeId)) {
      // A rule pointing at a missing scheme would save cleanly and apply
      // nothing.
      $this->setOutput(sprintf(
        'There is no scheme "%s". Call apex_list_schemes for the built-in '
        . 'ids, and use the form custom:ID for a scheme created with '
        . 'apex_generate_scheme.',
        $schemeId,
      ));

      return;
    }

    $conditions = $this->conditionsContext();

    if ($conditions === NULL) {
      $this->setOutput('The conditions must be a JSON object keyed by condition plugin id.');

      return;
    }

    // An unknown condition id makes ConditionPluginCollection throw
    // PluginNotFoundException from save(); the ids come from a language model.
    $unknown = $this->unknownConditions($conditions);

    if ($unknown !== []) {
      $this->setOutput(sprintf(
        "These condition plugins do not exist on this site: %s.\n"
        . 'Available: %s.',
        implode(', ', $unknown),
        implode(', ', $this->availableConditions()),
      ));

      return;
    }

    $id = $this->uniqueId($label);
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');

    // The definition check is a first gate only: save() instantiates the
    // condition plugins, and a defined plugin with an unmet context still
    // throws (`current_theme` raised PluginNotFoundException from
    // ConditionPluginCollection). The entity is never persisted in that case.
    $rule = NULL;

    try {
      $rule = $storage->create([
        'id' => $id,
        'label' => $label,
        'status' => TRUE,
        'weight' => $this->weightContext(),
        'conditions' => $conditions,
        'conjunction' => $this->conjunctionContext(),
      ]);
      // After create(): the theme whose answers it takes is named by its own
      // `current_theme` condition (ColorSchemeRuleInterface::resolveTheme()).
      if ($rule instanceof ColorSchemeRuleInterface) {
        $default = $this->configFactory->get('system.theme')->get('default');
        $values = $this->ruleValues(
          $schemeId,
          $rule->resolveTheme(
            $this->themeHandler,
            is_string($default) ? $default : NULL,
          ),
        );
        $rule->set('scheme_id', $values['scheme_id']);
        $rule->set('scheme_category', $values['scheme_category']);
        $rule->set('scheme_mode', $values['scheme_mode']);
        $rule->set('ground_set', $values['ground_set']);
      }
      $rule->save();
    }
    catch (PluginException $e) {
      // The exception text can carry class names and paths: it goes to the
      // log, and the model gets a fixed sentence.
      $this->logger->error('A color scheme rule could not be saved by the AI tool: @message', [
        '@message' => $e->getMessage(),
      ]);
      $this->setOutput((string) $this->t(
        'The rule could not be saved because a condition plugin could not be used here. Create the rule without conditions and add them at /admin/config/apex/color-scheme-rules, where the form supplies the context each condition needs. The details are in the log.',
      ));

      return;
    }

    $lines = [sprintf('Created rule "%s" (id: %s), enabled, applying %s.', $label, $id, $schemeId)];

    // Read back: ConditionPluginCollection::getConfiguration() removes any
    // condition matching the plugin's defaults, so a condition sent as `{}` is
    // silently absent and the rule would match everywhere.
    $stored = $rule instanceof ColorSchemeRuleInterface ? $rule->getConditions() : [];
    $dropped = array_values(array_diff(array_keys($conditions), array_keys($stored)));

    if ($dropped !== []) {
      $lines[] = sprintf(
        'NOT stored, because they carried no configuration of their own: %s. '
        . 'Drupal keeps a condition only when it differs from the plugin '
        . 'defaults, so the rule is currently unconditional. Give each '
        . 'condition its settings, or finish it at '
        . '/admin/config/apex/color-scheme-rules.',
        implode(', ', $dropped),
      );
    }

    if ($stored === [] && $conditions === []) {
      $lines[] = 'It has NO conditions, so it applies everywhere it is '
        . 'evaluated. Add conditions at '
        . '/admin/config/apex/color-scheme-rules, or ask me to disable it '
        . 'until you have.';
    }
    elseif ($stored !== []) {
      $lines[] = sprintf(
        'Conditions stored (%s): %s.',
        strtoupper($this->conjunctionContext()),
        implode(', ', array_keys($stored)),
      );
    }

    $lines[] = 'Call apex_explain_active_scheme to see what the site now resolves to.';

    $this->setOutput(implode("\n", $lines));
  }

  /**
   * The condition plugin ids that this site does not have.
   *
   * @param array<string, array<string, mixed>> $conditions
   *   Requested conditions keyed by plugin id.
   *
   * @return list<string>
   *   Ids with no plugin behind them.
   */
  private function unknownConditions(array $conditions): array {
    $available = $this->availableConditions();

    return array_values(array_filter(
      array_keys($conditions),
      static fn (string $id): bool => !in_array($id, $available, TRUE),
    ));
  }

  /**
   * Every condition plugin id available on this site.
   *
   * @return list<string>
   *   Plugin ids, sorted.
   */
  private function availableConditions(): array {
    $ids = array_keys($this->conditionManager->getDefinitions());
    $ids = array_values(array_filter($ids, 'is_string'));
    sort($ids);

    return $ids;
  }

  /**
   * Whether the referenced scheme exists, built-in or custom.
   *
   * Asks the registry, as the rule form does: it lists every built-in scheme
   * and the ENABLED custom ones, so a disabled custom scheme is refused here
   * instead of saving a rule with no category that applies nothing.
   *
   * @param string $schemeId
   *   The id, possibly `custom:`-prefixed.
   *
   * @return bool
   *   TRUE when something with that id can be applied.
   */
  private function schemeExists(string $schemeId): bool {
    return $this->registry->schemeExists($schemeId);
  }

  /**
   * What the rule stores for its scheme: id, category, mode and backgrounds.
   *
   * Asks ColorSchemeRule::schemeValues(), the owner of that answer, as the
   * rule form does. A predefined scheme takes the page mode and backgrounds
   * of the theme the rule names in its `current_theme` condition, else of the
   * default theme, as ColorSchemeRuleInterface::resolveTheme() decides (ruling
   * A1), coerced to real values; a custom or signature scheme stores NULL for
   * both, because it owns them.
   *
   * @param string $schemeId
   *   The scheme id, bare or `custom:`-prefixed.
   * @param string $theme
   *   The theme whose answers the rule takes
   *   (ColorSchemeRuleInterface::resolveTheme()), or ''.
   *
   * @return array{scheme_id: string, scheme_category: string, scheme_mode: string|null, ground_set: string|null}
   *   The four values, keyed by property.
   */
  private function ruleValues(string $schemeId, string $theme): array {

    return ColorSchemeRule::schemeValues(
      $schemeId,
      $this->registry->getScheme($schemeId) ?? [],
      $theme === '' ? NULL : $this->themeSettings->getSetting('schemes__mode', $theme),
      $theme === '' ? NULL : $this->themeSettings->getSetting('schemes__ground_set', $theme),
    );
  }

  /**
   * A context value as a trimmed string.
   *
   * @param string $name
   *   The context name.
   *
   * @return string
   *   The value, or '' when absent.
   */
  private function stringContext(string $name): string {
    $value = $this->contextValue($name);

    return is_string($value) ? trim($value) : '';
  }

  /**
   * The decoded conditions.
   *
   * @return array<string, array<string, mixed>>|null
   *   The conditions, [] when none were given, NULL when unusable.
   */
  private function conditionsContext(): ?array {
    $raw = $this->stringContext('conditions');

    if ($raw === '') {
      return [];
    }

    $decoded = json_decode($raw, TRUE);

    if (!is_array($decoded)) {
      return NULL;
    }

    $conditions = [];

    foreach ($decoded as $pluginId => $configuration) {
      // Untrusted shape: this came from a language model.
      if (!is_string($pluginId) || !is_array($configuration)) {
        continue;
      }

      // `id` is required: DefaultLazyPluginCollection::initializePlugin()
      // reads the plugin id from `$configuration['id']`, not the array key,
      // and a missing one raises a misleading PluginNotFoundException.
      $conditions[$pluginId] = $configuration + [
        'id' => $pluginId,
        'negate' => FALSE,
      ];
    }

    return $conditions;
  }

  /**
   * The conjunction, defaulted rather than trusted.
   *
   * @return string
   *   'and' or 'or'.
   */
  private function conjunctionContext(): string {
    return strtolower($this->stringContext('conjunction')) === 'or' ? 'or' : 'and';
  }

  /**
   * The requested weight.
   *
   * @return int
   *   The weight, 0 when absent or unparseable.
   */
  private function weightContext(): int {
    $raw = $this->stringContext('weight');

    return is_numeric($raw) ? (int) $raw : 0;
  }

  /**
   * A machine name that is not already taken.
   *
   * @param string $label
   *   The human name.
   *
   * @return string
   *   An unused config entity id.
   */
  private function uniqueId(string $label): string {
    $base = trim((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower($label)), '_');
    $base = $base === '' ? 'rule' : substr($base, 0, 48);
    $storage = $this->entityTypeManager->getStorage('color_scheme_rule');
    $id = $base;
    $n = 1;

    while ($storage->load($id) !== NULL) {
      $id = $base . '_' . ++$n;
    }

    return $id;
  }

}
