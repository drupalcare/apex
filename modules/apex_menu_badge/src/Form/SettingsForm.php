<?php

declare(strict_types=1);

namespace Drupal\apex_menu_badge\Form;

use Drupal\apex_menu_badge\MenuBadgeDefaults;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure APEX Menu Badge settings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class SettingsForm extends ConfigFormBase {

  /**
   * The `#states` selector for the auto-badge toggle.
   *
   * Built from the element's `#parents`, not the form ID: `auto_badges` is a
   * top-level `#tree` container, so its child posts as
   * `auto_badges[enable_auto_badges]`. Pinned by
   * MenuBadgeSettingsFormTest::testEveryStatesSelectorNamesAFieldThisFormBuilds
   * via StatesSelectorAssertionTrait.
   */
  private const TOGGLE_SELECTOR = ':input[name="auto_badges[enable_auto_badges]"]';

  /**
   * Constructs a SettingsForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager service.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'apex_menu_badge_settings';
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   The config object this form edits.
   */
  protected function getEditableConfigNames(): array {
    return ['apex_menu_badge.settings'];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The built form.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('apex_menu_badge.settings');

    $form['auto_badges'] = [
      '#type' => 'details',
      '#title' => $this->t('Automatic Badges'),
      '#description' => $this->t('Configure automatic badge generation based on content age.'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];

    $form['auto_badges']['enable_auto_badges'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable automatic badges'),
      '#description' => $this->t('Automatically show "New" or "Updated" badges on menu items that link to recent content.'),
      '#default_value' => $config->get('enable_auto_badges')
        ?? MenuBadgeDefaults::ENABLE_AUTO_BADGES,
    ];

    $form['auto_badges']['new_content_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Days content is considered "New"'),
      '#description' => $this->t('Content created within this many days will show a "New" badge.'),
      '#default_value' => $config->get('new_content_days')
        ?? MenuBadgeDefaults::NEW_CONTENT_DAYS,
      '#min' => 1,
      '#max' => 90,
      '#states' => [
        'visible' => [
          self::TOGGLE_SELECTOR => ['checked' => TRUE],
        ],
      ],
    ];

    $form['auto_badges']['updated_content_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Days content is considered "Updated"'),
      '#description' => $this->t('Content updated within this many days will show an "Updated" badge (if not already showing "New").'),
      '#default_value' => $config->get('updated_content_days')
        ?? MenuBadgeDefaults::UPDATED_CONTENT_DAYS,
      '#min' => 1,
      '#max' => 30,
      '#states' => [
        'visible' => [
          self::TOGGLE_SELECTOR => ['checked' => TRUE],
        ],
      ],
    ];

    $form['auto_badges']['auto_badge_priority'] = [
      '#type' => 'select',
      '#title' => $this->t('Badge priority'),
      '#description' => $this->t('When both manual and automatic badges could apply, which takes priority?'),
      '#options' => [
        'manual' => $this->t('Manual badges override automatic'),
        'auto' => $this->t('Automatic badges override manual'),
      ],
      '#default_value' => $config->get('auto_badge_priority')
        ?? MenuBadgeDefaults::AUTO_BADGE_PRIORITY,
      '#states' => [
        'visible' => [
          self::TOGGLE_SELECTOR => ['checked' => TRUE],
        ],
      ],
    ];

    $form['display'] = [
      '#type' => 'details',
      '#title' => $this->t('Display Settings'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];

    $form['display']['default_style'] = [
      '#type' => 'select',
      '#title' => $this->t('Default badge style'),
      '#description' => $this->t('The default visual style for badges when not specified per-item.'),
      '#options' => [
        'default' => $this->t('Default (rounded corners)'),
        'pill' => $this->t('Pill (fully rounded)'),
        'square' => $this->t('Square (no rounding)'),
        'outline' => $this->t('Outline (transparent background)'),
        'dot' => $this->t('Dot (indicator only)'),
      ],
      '#default_value' => $config->get('default_style') ?? 'default',
    ];

    $form['menus'] = [
      '#type' => 'details',
      '#title' => $this->t('Menu Selection'),
      '#description' => $this->t('Select which menus should have badge support.'),
      '#open' => FALSE,
      '#tree' => TRUE,
    ];

    $menus = $this->entityTypeManager->getStorage('menu')->loadMultiple();
    $menuOptions = [];
    foreach ($menus as $menu) {
      $menuOptions[$menu->id()] = $menu->label();
    }

    $form['menus']['enabled_menus'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Enabled menus'),
      '#options' => $menuOptions,
      '#default_value' => $config->get('enabled_menus') ?? [],
      '#description' => $this->t('Badges are added and shown only on the menus selected here. This is the same opt-in as the toggle on each menu edit page.'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * Unchecking "Enable automatic badges" deletes the three settings it gates
   * and restores their defaults; `#states` is client-side only, so the hidden
   * inputs still POST.
   *
   * @param array<string, mixed> $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @param-out array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $autoBadgesOn = (bool) $form_state->getValue(
      ['auto_badges', 'enable_auto_badges'],
    );

    // `array_values()` because the schema declares a sequence and `checkboxes`
    // returns values keyed by option (`{main: main}` vs `[main]`).
    $enabledMenus = array_values(array_filter(
      $form_state->getValue(['menus', 'enabled_menus']) ?? [],
    ));

    $config = $this->config('apex_menu_badge.settings')
      ->set('enable_auto_badges', $autoBadgesOn)
      ->set('default_style', $form_state->getValue(['display', 'default_style']))
      ->set('enabled_menus', $enabledMenus);

    // Config::save() casts each value to its schema type, so the submitted
    // number strings land as integers without a cast here.
    $gated = MenuBadgeDefaults::gatedSettings()['enable_auto_badges'];
    foreach ($gated as $setting => $default) {
      // Scalar gate required by the domain-guard sniff; the keys come from a
      // PHP constant map, so it cannot fire.
      // @phpstan-ignore function.alreadyNarrowedType
      if (!is_string($setting)) {
        continue;
      }
      $config->set(
        $setting,
        $autoBadgesOn
          ? $form_state->getValue(['auto_badges', $setting])
          : $default,
      );
    }

    $config->save();

    parent::submitForm($form, $form_state);
  }

}
