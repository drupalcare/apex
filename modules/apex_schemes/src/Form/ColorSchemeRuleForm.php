<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Form;

use Drupal\Component\Plugin\Exception\PluginException;
use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Executable\ExecutableManagerInterface;
use Drupal\Core\Plugin\FilteredPluginManagerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Form\SubformState;
use Drupal\Core\Logger\LoggerChannelInterface;
use Drupal\Core\Plugin\Context\ContextRepositoryInterface;
use Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_schemes\ApexSchemesDefaults;
use Drupal\apex_schemes\Entity\ColorSchemeRule;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeFormBuilderInterface;
use Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface;
use Drupal\apex_schemes\Service\ColorScheme\GroundSetOptionsInterface;
use Drupal\apex_schemes\Service\ColorScheme\SchemeModeOptionsInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form controller for Color Scheme Rule add/edit forms.
 *
 * Properties are not readonly: DependencySerializationTrait reinitializes
 * them after form cache unserialization, and readonly causes "Cannot
 * initialize readonly property from scope FormBase".
 */
final class ColorSchemeRuleForm extends EntityForm {

  /**
   * Constructs a ColorSchemeRuleForm object.
   *
   * @param \Drupal\Core\Executable\ExecutableManagerInterface&\Drupal\Core\Plugin\FilteredPluginManagerInterface $conditionPluginManager
   *   The condition plugin manager.
   * @param \Drupal\Core\Plugin\Context\ContextRepositoryInterface $contextRepository
   *   The context repository service.
   * @param \Drupal\apex\Service\ThemeDetectionServiceInterface $themeDetection
   *   The theme detection service.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeRegistryInterface $schemeRegistry
   *   The color scheme registry service.
   * @param \Drupal\Core\Extension\ThemeHandlerInterface $themeHandler
   *   The theme handler.
   * @param \Drupal\Core\Logger\LoggerChannelInterface $logger
   *   The logger channel.
   * @param \Drupal\apex\Service\Form\Schema\SchemaBoundResolverInterface $schemaBounds
   *   Derives the label field's `#maxlength` from the config schema.
   * @param \Drupal\apex_schemes\Service\ColorScheme\ColorSchemeFormBuilderInterface $schemeFormBuilder
   *   Supplies the picker's rows, the same ones theme settings shows.
   * @param \Drupal\apex_schemes\Service\ColorScheme\SchemeModeOptionsInterface $modeOptions
   *   The shared Page mode select.
   * @param \Drupal\apex_schemes\Service\ColorScheme\GroundSetOptionsInterface $groundSetOptions
   *   The shared Region backgrounds select.
   */
  public function __construct(
    protected ExecutableManagerInterface&FilteredPluginManagerInterface $conditionPluginManager,
    protected ContextRepositoryInterface $contextRepository,
    protected ThemeDetectionServiceInterface $themeDetection,
    protected ColorSchemeRegistryInterface $schemeRegistry,
    protected ThemeHandlerInterface $themeHandler,
    protected LoggerChannelInterface $logger,
    protected SchemaBoundResolverInterface $schemaBounds,
    protected ColorSchemeFormBuilderInterface $schemeFormBuilder,
    protected SchemeModeOptionsInterface $modeOptions,
    protected GroundSetOptionsInterface $groundSetOptions,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = new static(
      $container->get('plugin.manager.condition'),
      $container->get('context.repository'),
      $container->get('apex.theme_detection'),
      $container->get('apex_schemes.registry'),
      $container->get('theme_handler'),
      $container->get('logger.factory')->get('apex_schemes'),
      $container->get('apex.form.schema_bound_resolver'),
      $container->get(ColorSchemeFormBuilderInterface::class),
      $container->get(SchemeModeOptionsInterface::class),
      $container->get(GroundSetOptionsInterface::class),
    );
    $instance->setStringTranslation($container->get('string_translation'));
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The form array with the rule controls added.
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    // Defensive check for theme detection.
    if (!$this->themeDetection->isApexBasedTheme($this->config('system.theme')->get('default') ?? '')) {
      // Markup from a render array, not concatenated around t() (rule 21a).
      $form['error'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['messages', 'messages--error']],
        '#weight' => -1000,
        'text' => [
          '#markup' => $this->t('APEX theme or a sub-theme must be the default theme to use color scheme rules.'),
        ],
      ];
      return $form;
    }

    $availableContexts = $this->contextRepository->getAvailableContexts();
    $form_state->setTemporaryValue('gathered_contexts', $availableContexts);

    /** @var \Drupal\apex_schemes\Entity\ColorSchemeRule $entity */
    $entity = $this->entity;
    $form['#tree'] = TRUE;

    // Label field. `#maxlength` comes from the schema, never from a number
    // typed here — see RegionColorFormBuilder for why the two must agree.
    $form['label'] = $this->schemaBounds->applyStringBound(
      [
        '#type' => 'textfield',
        '#title' => $this->t('Label'),
        '#default_value' => $entity->label() ?? '',
        '#description' => $this->t('A descriptive label for this color scheme rule.'),
        '#required' => TRUE,
      ],
      'apex_schemes.rule.*',
      'label',
    );

    // Machine name field.
    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $entity->id() ?? '',
      '#machine_name' => [
        'exists' => '\Drupal\apex_schemes\Entity\ColorSchemeRule::load',
      ],
      '#disabled' => !$entity->isNew(),
    ];

    // Status field.
    $form['status'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enabled'),
      // @phpstan-ignore nullCoalesce.expr
      '#default_value' => $entity->status() ?? TRUE,
    ];

    // The shared picker: the same rows, search and swatches as theme
    // settings. Page mode and Region backgrounds are its `#controls`, hidden
    // by picker.js for a custom or signature scheme, which owns both; the
    // server stores NULL for those whatever is posted (::submitForm()). A
    // rule stores a custom scheme as `custom:<id>`, the picker lists it bare.
    $schemeId = $entity->getSchemeId() ?? '';
    $form['scheme_id'] = [
      '#type' => 'apex_scheme_picker',
      '#title' => $this->t('Color scheme'),
      '#default_value' => str_starts_with($schemeId, 'custom:')
        ? substr($schemeId, 7)
        : $schemeId,
      '#parents' => ['scheme_id'],
      '#required' => TRUE,
      // A rule always applies a scheme, so no "Clear Scheme selection".
      '#allow_clear' => FALSE,
      '#grouped_schemes' => $this->schemeFormBuilder->schemePickerGroups(),
      '#controls' => [
        'scheme_mode' => $this->modeOptions->element(
          $entity->getSchemeMode()->value ?? ApexSchemesDefaults::MODE,
        ) + ['#parents' => ['scheme_mode']],
        'ground_set' => $this->groundSetOptions->element(
          $entity->getGroundSet()->value ?? ApexSchemesDefaults::GROUND_SET,
        ) + ['#parents' => ['ground_set']],
      ],
      '#kind_gated_controls' => ['scheme_mode', 'ground_set'],
      '#gated_kinds' => ['custom', 'signature'],
      '#gated_effect' => 'hide',
    ];

    // Conjunction radio buttons.
    $form['conjunction'] = [
      '#type' => 'radios',
      '#title' => $this->t('Condition logic'),
      '#options' => [
        'and' => $this->t('AND: All conditions must pass'),
        'or' => $this->t('OR: At least one condition must pass'),
      ],
      '#default_value' => $entity->getConjunction(),
    ];

    // Visibility conditions.
    $form['conditions'] = [
      'visibility_tabs' => [
        '#type' => 'vertical_tabs',
        '#title' => $this->t('Visibility Conditions'),
        '#parents' => ['visibility_tabs'],
      ],
    ];

    $conditions = $entity->getConditions();
    $definitions = $this->conditionPluginManager
      ->getFilteredDefinitions(
        'apex_schemes_ui',
        $form_state->getTemporaryValue(
          'gathered_contexts'
        ),
        ['color_scheme_rule' => $entity]
      );

    foreach ($definitions as $conditionId => $definition) {
      // Scalar gate: skip integer keys (indexed arrays from sequences).
      if (!is_string($conditionId)) {
        continue;
      }
      try {
        $conditionPlugin = $this->conditionPluginManager->createInstance(
          $conditionId,
          $conditions[$conditionId] ?? []
        );
        $form_state->set(['conditions', $conditionId], $conditionPlugin);
        $conditionForm = $conditionPlugin->buildConfigurationForm([], $form_state);

        // Special handling for current_theme condition.
        if ($conditionId === 'current_theme') {
          $form['conditions'][$conditionId] = [
            '#type' => 'details',
            '#title' => $conditionPlugin->getPluginDefinition()['label'] ?? $conditionId,
            '#group' => 'visibility_tabs',
          ];
          // The empty option makes "no theme restriction" expressible;
          // without it every rule would get a current_theme condition.
          $form['conditions'][$conditionId]['theme'] = [
            '#type' => 'select',
            '#title' => $this->t('Theme'),
            '#options' => ['' => $this->t('- Any APEX theme -')]
              + $this->getApexThemes(),
            '#default_value' => $conditionPlugin->getConfiguration()['theme'] ?? '',
            '#description' => $this->t('Restrict this rule to one theme from the APEX theme family, or leave it on "Any APEX theme" to apply it to all of them.'),
          ];
        }
        else {
          $form['conditions'][$conditionId] = [
            '#type' => 'details',
            '#title' => $conditionPlugin->getPluginDefinition()['label'] ?? $conditionId,
            '#group' => 'visibility_tabs',
          ] + $conditionForm;
        }
      }
      catch (PluginException $e) {
        // Log the error but continue with other conditions.
        $this->logger->warning(
          'Condition plugin @id could not be loaded: @message',
          ['@id' => $conditionId, '@message' => $e->getMessage()]
        );
      }
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @param-out array<mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);

    // The picker value is posted by the browser, so it is checked against
    // the registry: a radio list cannot offer an unknown id, a forged request
    // can. '#required' already refused an empty one.
    $schemeId = $form_state->getValue('scheme_id');
    if (
      is_string($schemeId)
      && $schemeId !== ''
      && !$this->schemeRegistry->schemeExists($schemeId)
    ) {
      $form_state->setErrorByName(
        'scheme_id',
        $this->t('The selected color scheme does not exist.'),
      );
    }

    // Validate visibility conditions.
    $conditions = $form_state->getValue('conditions') ?? [];
    foreach ($conditions as $conditionId => $values) {
      // Scalar gate: skip integer keys (indexed arrays from sequences).
      if (!is_string($conditionId)) {
        continue;
      }
      if (!is_array($values)) {
        continue;
      }
      if (array_key_exists('negate', $values)) {
        $form_state->setValue(['conditions', $conditionId, 'negate'], (bool) $values['negate']);
      }

      $condition = $form_state->get(['conditions', $conditionId]);
      if ($condition && isset($form['conditions'][$conditionId])) {
        $subform = SubformState::createForSubform(
          $form['conditions'][$conditionId],
          $form,
          $form_state
        );
        $condition->validateConfigurationForm($form['conditions'][$conditionId], $subform);
      }
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @param-out array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    parent::submitForm($form, $form_state);

    /** @var \Drupal\apex_schemes\Entity\ColorSchemeRule $entity */
    $entity = $this->entity;

    // Set ID for new entities.
    if ($entity->isNew()) {
      $entity->set('id', $form_state->getValue('id'));
    }

    // Set basic fields.
    $entity->set('label', $form_state->getValue('label'));
    $entity->set('status', $form_state->getValue('status'));

    // What is stored is decided from the scheme's registry row, never from
    // what was posted: the category is derived, and a custom or signature
    // scheme stores no page mode or backgrounds even though the hidden selects
    // still submit (ColorSchemeRule::schemeValues()).
    $schemeId = (string) $form_state->getValue('scheme_id');
    $values = ColorSchemeRule::schemeValues(
      $schemeId,
      $this->schemeRegistry->getScheme($schemeId) ?? [],
      $form_state->getValue('scheme_mode'),
      $form_state->getValue('ground_set'),
    );
    $entity->set('scheme_id', $values['scheme_id']);
    $entity->set('scheme_category', $values['scheme_category']);
    $entity->set('scheme_mode', $values['scheme_mode']);
    $entity->set('ground_set', $values['ground_set']);

    $entity->set('conjunction', $form_state->getValue('conjunction'));

    // Process and save conditions.
    $conditions = $form_state->getValue('conditions') ?? [];
    foreach ($conditions as $conditionId => $values) {
      // Scalar gate: skip integer keys (indexed arrays from sequences).
      if (!is_string($conditionId)) {
        continue;
      }
      if (!is_array($values)) {
        continue;
      }
      $condition = $form_state->get(['conditions', $conditionId]);
      if ($condition && isset($form['conditions'][$conditionId])) {
        $subform = SubformState::createForSubform(
          $form['conditions'][$conditionId],
          $form,
          $form_state
        );
        $condition->submitConfigurationForm($form['conditions'][$conditionId], $subform);

        // "- Any APEX theme -" must store no condition: an empty one
        // evaluates TRUE always, which makes an OR rule fire on every
        // request. Core's ConditionPluginCollection::getConfiguration() would
        // drop it only via a loose NULL == FALSE comparison (this subform has
        // no 'negate' element), so it is removed explicitly.
        if (
          $conditionId === 'current_theme'
          && empty($condition->getConfiguration()['theme'])
        ) {
          $entity->getVisibilityConditions()->removeInstanceId($conditionId);
          continue;
        }

        $entity->getVisibilityConditions()->addInstanceId($conditionId, $condition->getConfiguration());
      }
    }

    // Save the entity.
    $status = $entity->save();

    // Display status message.
    $message = $status === SAVED_NEW
      ? $this->t('Created the %label color scheme rule.', ['%label' => $entity->label()])
      : $this->t('Updated the %label color scheme rule.', ['%label' => $entity->label()]);
    $this->messenger()->addStatus($message);

    $form_state->setRedirect('entity.color_scheme_rule.collection');
  }

  /**
   * Gets APEX theme and its sub-themes.
   *
   * @return array<string, mixed>
   *   An associative array of theme machine names and labels.
   */
  private function getApexThemes(): array {
    $allThemes = $this->themeHandler->listInfo();
    $apexThemes = [];

    foreach ($allThemes as $themeKey => $themeInfo) {
      // Scalar gate: skip integer keys (indexed arrays from sequences).
      if (!is_string($themeKey)) {
        continue;
      }
      if ($this->themeDetection->isApexBasedTheme($themeKey)) {
        $apexThemes[$themeKey] = $themeInfo->info['name'] ?? $themeKey;
      }
    }

    return $apexThemes;
  }

}
