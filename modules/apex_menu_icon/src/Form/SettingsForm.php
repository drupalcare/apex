<?php

declare(strict_types=1);

namespace Drupal\apex_menu_icon\Form;

use Drupal\apex_menu_icon\MenuIconManagerInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure APEX Menu Icon settings.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class SettingsForm extends ConfigFormBase {

  /**
   * Constructs a SettingsForm object.
   *
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager service.
   * @param \Drupal\apex_menu_icon\MenuIconManagerInterface $iconManager
   *   The icon manager, which owns the position and size vocabularies.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly MenuIconManagerInterface $iconManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('apex_menu_icon.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'apex_menu_icon_settings';
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   The config object this form edits.
   */
  protected function getEditableConfigNames(): array {
    return ['apex_menu_icon.settings'];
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
    $config = $this->config('apex_menu_icon.settings');

    $form['defaults'] = [
      '#type' => 'details',
      '#title' => $this->t('Default Settings'),
      '#description' => $this->t('Configure default icon settings for menu items.'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];

    // Both vocabularies come from the manager, their one owner.
    $form['defaults']['default_position'] = [
      '#type' => 'select',
      '#title' => $this->t('Default icon position'),
      '#description' => $this->t('The position used for icons added to a menu link, unless that link overrides it.'),
      '#options' => $this->iconManager->getAvailablePositions(),
      '#default_value' => $config->get('default_position')
        ?? MenuIconManagerInterface::DEFAULT_ICON_POSITION,
    ];

    $form['defaults']['default_size'] = [
      '#type' => 'select',
      '#title' => $this->t('Default icon size'),
      '#description' => $this->t('The height and width used for icons added to a menu link, unless that link overrides them.'),
      '#options' => $this->iconManager->getAvailableSizes(),
      '#default_value' => $config->get('default_size')
        ?? MenuIconManagerInterface::DEFAULT_ICON_SIZE,
    ];

    $form['display'] = [
      '#type' => 'details',
      '#title' => $this->t('Display Settings'),
      '#open' => TRUE,
      '#tree' => TRUE,
    ];

    $form['display']['icon_gap'] = [
      '#type' => 'number',
      '#title' => $this->t('Gap between icon and text'),
      '#description' => $this->t('Space between the icon and menu text in pixels.'),
      '#default_value' => $config->get('icon_gap') ?? 6,
      '#min' => 0,
      '#max' => 20,
      '#field_suffix' => 'px',
    ];

    $form['display']['enable_transitions'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable icon transitions'),
      '#description' => $this->t('Add smooth transitions on hover. Respects user motion preferences.'),
      '#default_value' => $config->get('enable_transitions') ?? TRUE,
    ];

    $form['menus'] = [
      '#type' => 'details',
      '#title' => $this->t('Menu Selection'),
      '#description' => $this->t('Select which menus should have icon support.'),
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
      '#description' => $this->t('Icons are added and shown only on the menus selected here. This is the same opt-in as the toggle on each menu edit page.'),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @param-out array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('apex_menu_icon.settings')
      ->set('default_position', $form_state->getValue(['defaults', 'default_position']))
      ->set('default_size', $form_state->getValue(['defaults', 'default_size']))
      ->set('icon_gap', $form_state->getValue(['display', 'icon_gap']))
      ->set('enable_transitions', $form_state->getValue(['display', 'enable_transitions']))
      // `checkboxes` returns `['main' => 'main', 'footer' => 0]`; the schema
      // key is a `sequence`, so array_values() stores a list, as
      // apex_menu_icon_menu_form_submit() does.
      ->set('enabled_menus', array_values(array_filter($form_state->getValue(['menus', 'enabled_menus']) ?? [])))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
