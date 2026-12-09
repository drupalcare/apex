<?php

declare(strict_types=1);

namespace Drupal\apex_schemes\Entity;

use Drupal\apex_schemes\ApexSchemesDefaults;
use Drupal\apex_schemes\ColorSchemeRuleAccessControlHandler;
use Drupal\apex_schemes\ColorSchemeRuleInterface;
use Drupal\apex_schemes\ColorSchemeRuleListBuilder;
use Drupal\apex_schemes\Form\ColorSchemeRuleDeleteForm;
use Drupal\apex_schemes\Form\ColorSchemeRuleForm;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\SchemeMode;
use Drupal\Core\Condition\ConditionPluginCollection;
use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityWithPluginCollectionInterface;
use Drupal\Core\Executable\ExecutableManagerInterface;
use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;

/**
 * Defines the Color Scheme Rule entity.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[ConfigEntityType(
  id: 'color_scheme_rule',
  label: new TranslatableMarkup('Color Scheme Rule'),
  label_collection: new TranslatableMarkup('Color Scheme Rules'),
  label_singular: new TranslatableMarkup('color scheme rule'),
  label_plural: new TranslatableMarkup('color scheme rules'),
  config_prefix: 'rule',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'label',
    'status' => 'status',
    'weight' => 'weight',
  ],
  handlers: [
    'access' => ColorSchemeRuleAccessControlHandler::class,
    'list_builder' => ColorSchemeRuleListBuilder::class,
    'form' => [
      'add' => ColorSchemeRuleForm::class,
      'edit' => ColorSchemeRuleForm::class,
      'delete' => ColorSchemeRuleDeleteForm::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/apex/color-scheme-rules',
    'add-form' => '/admin/config/apex/color-scheme-rules/add',
    'edit-form' => '/admin/config/apex/color-scheme-rules/{color_scheme_rule}/edit',
    'delete-form' => '/admin/config/apex/color-scheme-rules/{color_scheme_rule}/delete',
  ],
  admin_permission: 'administer color scheme rules',
  label_count: [
    'singular' => '@count color scheme rule',
    'plural' => '@count color scheme rules',
  ],
  config_export: [
    'id',
    'uuid',
    'label',
    'weight',
    'status',
    'scheme_category',
    'scheme_id',
    'scheme_mode',
    'ground_set',
    'conditions',
    'conjunction',
  ],
)]
class ColorSchemeRule extends ConfigEntityBase implements ColorSchemeRuleInterface, EntityWithPluginCollectionInterface {

  /**
   * The prefix a custom scheme id carries on a rule (`custom:<id>`).
   */
  private const CUSTOM_PREFIX = 'custom:';

  /**
   * The rule ID.
   *
   * @var string
   */
  protected $id;

  /**
   * The rule UUID.
   *
   * @var string
   */
  protected $uuid;

  /**
   * The rule label.
   *
   * @var string
   */
  protected $label;

  /**
   * The rule status.
   *
   * @var bool
   */
  protected $status = TRUE;

  /**
   * The rule weight.
   *
   * @var int
   */
  protected $weight = 0;

  /**
   * The scheme category.
   *
   * @var string
   */
  protected $scheme_category;

  /**
   * The scheme ID.
   *
   * @var string
   */
  protected $scheme_id;

  /**
   * The page mode the rule renders its scheme in.
   *
   * NULL when the scheme owns the answer (a custom or signature scheme).
   *
   * @var string|null
   */
  protected $scheme_mode;

  /**
   * The region backgrounds the rule renders its scheme with.
   *
   * NULL when the scheme owns the answer (a custom or signature scheme).
   *
   * @var string|null
   */
  protected $ground_set;

  /**
   * The visibility conditions.
   *
   * @var array<int|string, mixed>
   */
  protected $conditions = [];

  /**
   * The conjunction operator for conditions.
   *
   * @var string
   */
  protected $conjunction = 'and';

  /**
   * The visibility condition collection.
   *
   * @var \Drupal\Core\Condition\ConditionPluginCollection|null
   */
  protected $visibilityCollection;

  /**
   * The condition plugin manager.
   *
   * @var \Drupal\Core\Executable\ExecutableManagerInterface|null
   */
  protected $conditionPluginManager;

  /**
   * {@inheritdoc}
   */
  public function getSchemeId(): ?string {
    // @phpstan-ignore nullCoalesce.property
    return $this->scheme_id ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getSchemeCategory(): ?string {
    // @phpstan-ignore nullCoalesce.property
    return $this->scheme_category ?? NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getSchemeMode(): ?SchemeMode {
    return is_string($this->scheme_mode)
      ? SchemeMode::tryFrom($this->scheme_mode)
      : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getGroundSet(): ?GroundSet {
    return is_string($this->ground_set)
      ? GroundSet::tryFrom($this->ground_set)
      : NULL;
  }

  /**
   * What a rule stores for the scheme it points at.
   *
   * The one owner of that answer: the rule form, apex_ai_bridge's rule tool
   * and the drush test commands all ask here, so a rule says the same thing
   * however it was made.
   *
   * - `scheme_category` is the registry row's own category, never a posted
   *   value, so it cannot drift from the scheme.
   * - A custom scheme is stored as `custom:<id>`, whichever shape it arrived
   *   in; the registry accepts both (ColorSchemeRegistry::getScheme()).
   * - Page mode and Region backgrounds are stored only for a predefined
   *   scheme. A custom scheme carries both on its own entity and a signature
   *   scheme is a finished style sheet, so the rule stores NULL for them even
   *   when values were posted: storing them would be a second copy of an
   *   answer the scheme owns (owner rulings, SCHEME-RULES-BRIEF.md step (b),
   *   Q2).
   *
   * @param string $schemeId
   *   The scheme id as chosen: bare, or `custom:`-prefixed.
   * @param array<string, mixed> $scheme
   *   The scheme's registry row (ColorSchemeRegistryInterface::getScheme()).
   * @param mixed $mode
   *   The submitted page mode; coerced, as a predefined rule always stores a
   *   real one.
   * @param mixed $groundSet
   *   The submitted ground set; coerced likewise.
   *
   * @return array{scheme_id: string, scheme_category: string, scheme_mode: string|null, ground_set: string|null}
   *   The four values, keyed by property.
   */
  public static function schemeValues(
    string $schemeId,
    array $scheme,
    mixed $mode,
    mixed $groundSet,
  ): array {
    $type = $scheme['type'] ?? NULL;
    $category = $scheme['category'] ?? NULL;
    $bareId = str_starts_with($schemeId, self::CUSTOM_PREFIX)
      ? substr($schemeId, strlen(self::CUSTOM_PREFIX))
      : $schemeId;
    $predefined = $type === 'predefined';

    return [
      'scheme_id' => $type === 'custom' ? 'custom:' . $bareId : $bareId,
      'scheme_category' => is_string($category) ? $category : '',
      'scheme_mode' => $predefined
        ? SchemeMode::coerce($mode, SchemeMode::from(ApexSchemesDefaults::MODE))->value
        : NULL,
      'ground_set' => $predefined ? GroundSet::coerce($groundSet)->value : NULL,
    ];
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int|string, mixed>
   *   The conditions configuration.
   */
  public function getConditions(): array {
    return $this->getVisibilityConditions()->getConfiguration();
  }

  /**
   * {@inheritdoc}
   */
  public function getStatus(): bool {
    // @phpstan-ignore nullCoalesce.property
    return (bool) ($this->status ?? FALSE);
  }

  /**
   * {@inheritdoc}
   */
  public function getWeight(): int {
    // @phpstan-ignore nullCoalesce.property
    return (int) ($this->weight ?? 0);
  }

  /**
   * {@inheritdoc}
   */
  public function getConjunction(): string {
    // @phpstan-ignore nullCoalesce.property
    return $this->conjunction ?? 'and';
  }

  /**
   * Sets the scheme ID.
   *
   * @param string $schemeId
   *   The scheme ID.
   *
   * @return $this
   */
  public function setSchemeId(string $schemeId): self {
    $this->scheme_id = $schemeId;
    return $this;
  }

  /**
   * Sets the scheme category.
   *
   * @param string $schemeCategory
   *   The scheme category.
   *
   * @return $this
   */
  public function setSchemeCategory(string $schemeCategory): self {
    $this->scheme_category = $schemeCategory;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getPluginCollections(): array {
    return ['conditions' => $this->getVisibilityConditions()];
  }

  /**
   * {@inheritdoc}
   *
   * A custom scheme is stored as `custom:<id>` and is a config entity, so the
   * rule depends on it and is removed with it. Predefined and signature
   * schemes are files, not config, and add nothing. The parent call covers
   * only the condition plugins.
   */
  public function calculateDependencies(): static {
    parent::calculateDependencies();
    $schemeId = $this->getSchemeId();
    if (is_string($schemeId) && str_starts_with($schemeId, self::CUSTOM_PREFIX)) {
      $scheme = $this->entityTypeManager()->getStorage('color_scheme')->load(substr($schemeId, strlen(self::CUSTOM_PREFIX)));
      if ($scheme !== NULL) {
        $this->addDependency($scheme->getConfigDependencyKey(), $scheme->getConfigDependencyName());
      }
    }
    return $this;
  }

  /**
   * Gets the visibility conditions.
   *
   * @return \Drupal\Core\Condition\ConditionPluginCollection
   *   The condition plugin collection.
   */
  public function getVisibilityConditions(): ConditionPluginCollection {
    if (!isset($this->visibilityCollection)) {
      $this->visibilityCollection = new ConditionPluginCollection(
        $this->conditionPluginManager(),
        $this->get('conditions') ?? []
      );
    }
    return $this->visibilityCollection;
  }

  /**
   * Gets the visibility configuration.
   *
   * @return array<int|string, mixed>
   *   The visibility configuration.
   */
  public function getVisibility(): array {
    return $this->getVisibilityConditions()->getConfiguration();
  }

  /**
   * Gets the selected theme from conditions.
   *
   * A negated condition ("every theme but this one") names no theme the rule
   * applies in, so it answers NULL, as having no condition does.
   *
   * @return string|null
   *   The selected theme machine name, or NULL if not set.
   */
  public function getSelectedTheme(): ?string {
    $conditions = $this->getVisibilityConditions();
    foreach ($conditions as $condition) {
      if ($condition->getPluginId() === 'current_theme') {
        $configuration = $condition->getConfiguration();
        if (!empty($configuration['negate'])) {
          return NULL;
        }
        return $configuration['theme'] ?? NULL;
      }
    }
    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function resolveTheme(
    ThemeHandlerInterface $themeHandler,
    ?string $defaultTheme,
  ): string {
    $theme = $this->getSelectedTheme();
    if (is_string($theme) && $theme !== '' && $themeHandler->themeExists($theme)) {
      return $theme;
    }

    return $defaultTheme ?? '';
  }

  /**
   * Gets the condition plugin manager.
   *
   * Uses \Drupal::service() because ConfigEntity classes are not instantiated
   * via the container and cannot use constructor injection. This is an
   * accepted pattern for entity classes in Drupal.
   *
   * @return \Drupal\Core\Executable\ExecutableManagerInterface
   *   The condition plugin manager.
   */
  protected function conditionPluginManager(): ExecutableManagerInterface {
    if (!isset($this->conditionPluginManager)) {
      // Reason in this method's docblock: a config entity has no container.
      // phpcs:ignore Apex.Objects.NoStaticServiceCall.StaticServiceCall
      $this->conditionPluginManager = \Drupal::service('plugin.manager.condition');
    }
    return $this->conditionPluginManager;
  }

}
