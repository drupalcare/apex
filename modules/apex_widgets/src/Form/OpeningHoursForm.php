<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Form;

use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\OpeningHours\WeeklySchedule;
use Drupal\Core\Datetime\DateHelper;
use Drupal\Core\Datetime\TimeZoneFormHelper;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * The settings form for the site's weekly opening hours.
 *
 * Saves apex_widgets.opening_hours, the one store both displays of the
 * Opening hours block read. Reached at /admin/config/content/opening-hours;
 * the route requires the restricted permission 'administer apex widgets
 * opening hours' and nothing else. Form API supplies the CSRF token.
 *
 * Every time is checked on save (HH:MM, closing later than opening on the
 * same day); a closed day stores no times.
 *
 * @package Drupal\apex_widgets\Form
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class OpeningHoursForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'apex_widgets_opening_hours';
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   The config object this form saves.
   */
  protected function getEditableConfigNames(): array {
    return [ApexWidgetsDefaults::OPENING_HOURS_CONFIG];
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The form.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config(ApexWidgetsDefaults::OPENING_HOURS_CONFIG);
    $siteZone = (string) ($this->config('system.date')->get('timezone.default') ?: date_default_timezone_get());

    $form['#tree'] = TRUE;
    $form['intro'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('The Opening hours block reads these hours. Until at least one day is open, the block shows nothing.'),
    ];

    $names = DateHelper::weekDays(TRUE);
    $first = (int) $this->config('system.date')->get('first_day');
    $form['days'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Weekly hours'),
      '#description' => $this->t('Times use the 24 hour clock. A day closes on the same day it opens; hours past midnight are not supported.'),
    ];
    for ($offset = 0; $offset < 7; $offset++) {
      $index = ($first + $offset) % 7;
      $key = WeeklySchedule::DAYS[$index];
      $stored = $config->get('days.' . $key);
      $stored = is_array($stored) ? $stored : [];
      $closedName = 'days[' . $key . '][closed]';

      $form['days'][$key] = [
        '#type' => 'fieldset',
        '#title' => $names[$index],
        '#attributes' => ['class' => ['container-inline']],
      ];
      $form['days'][$key]['closed'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Closed'),
        '#default_value' => (bool) ($stored['closed'] ?? TRUE),
      ];
      foreach (['open' => $this->t('Opens'), 'close' => $this->t('Closes')] as $field => $title) {
        // Core's date element with type="time" is how core's own datetime
        // element renders a time input; the value arrives as HH:MM.
        $form['days'][$key][$field] = [
          '#type' => 'date',
          '#title' => $title,
          '#attributes' => ['type' => 'time', 'step' => 60],
          '#default_value' => (string) ($stored[$field] ?? ''),
          '#states' => [
            'invisible' => [':input[name="' . $closedName . '"]' => ['checked' => TRUE]],
          ],
        ];
      }
    }

    $form['closes_soon'] = [
      '#type' => 'number',
      '#title' => $this->t('Closing soon'),
      '#description' => $this->t('Minutes before closing that the block says closing soon, 0 to @max. 0 turns it off.', ['@max' => ApexWidgetsDefaults::OPENING_HOURS_CLOSES_SOON_MAX]),
      '#field_suffix' => $this->t('minutes'),
      '#min' => 0,
      '#max' => ApexWidgetsDefaults::OPENING_HOURS_CLOSES_SOON_MAX,
      '#step' => 1,
      '#default_value' => (int) ($config->get('closes_soon') ?? ApexWidgetsDefaults::OPENING_HOURS_CLOSES_SOON),
      '#required' => TRUE,
    ];

    $form['timezone'] = [
      '#type' => 'select',
      '#title' => $this->t('Timezone'),
      '#description' => $this->t('The timezone the hours are given in. Leave it on the site timezone unless the place is somewhere else.'),
      '#options' => ['' => $this->t('Site timezone (@zone)', ['@zone' => $siteZone])] + TimeZoneFormHelper::getOptionsListByRegion(),
      '#default_value' => (string) ($config->get('timezone') ?? ''),
    ];

    $form['notes'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Notes'),
      '#description' => $this->t('Optional plain text shown with the hours, for example free entry times. Up to @max characters.', ['@max' => ApexWidgetsDefaults::OPENING_HOURS_NOTES_MAX]),
      '#rows' => 2,
      '#maxlength' => ApexWidgetsDefaults::OPENING_HOURS_NOTES_MAX,
      '#default_value' => (string) ($config->get('notes') ?? ''),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    foreach (WeeklySchedule::DAYS as $key) {
      if ($form_state->getValue(['days', $key, 'closed'])) {
        continue;
      }
      $open = $this->normalizeTime($form_state->getValue(['days', $key, 'open']));
      $close = $this->normalizeTime($form_state->getValue(['days', $key, 'close']));
      $openMinutes = WeeklySchedule::toMinutes($open);
      $closeMinutes = WeeklySchedule::toMinutes($close);
      if ($openMinutes === NULL) {
        $form_state->setErrorByName('days][' . $key . '][open', $this->t('Enter an opening time as HH:MM, or tick Closed.'));
      }
      if ($closeMinutes === NULL) {
        $form_state->setErrorByName('days][' . $key . '][close', $this->t('Enter a closing time as HH:MM, or tick Closed.'));
      }
      if ($openMinutes !== NULL && $closeMinutes !== NULL && $closeMinutes <= $openMinutes) {
        $form_state->setErrorByName('days][' . $key . '][close', $this->t('The closing time must be later than the opening time on the same day.'));
      }
    }

    if (!WeeklySchedule::isValidClosesSoon($form_state->getValue('closes_soon'))) {
      $form_state->setErrorByName('closes_soon', $this->t('Enter a whole number from 0 to @max.', ['@max' => ApexWidgetsDefaults::OPENING_HOURS_CLOSES_SOON_MAX]));
    }

    $zone = (string) $form_state->getValue('timezone');
    if ($zone !== '' && !in_array($zone, \DateTimeZone::listIdentifiers(), TRUE)) {
      $form_state->setErrorByName('timezone', $this->t('Choose a timezone from the list.'));
    }

    if (mb_strlen((string) $form_state->getValue('notes')) > ApexWidgetsDefaults::OPENING_HOURS_NOTES_MAX) {
      $form_state->setErrorByName('notes', $this->t('Use at most @max characters.', ['@max' => ApexWidgetsDefaults::OPENING_HOURS_NOTES_MAX]));
    }

    parent::validateForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $days = [];
    // Stored Monday first, the order of the config schema, whatever the
    // site's first day of the week.
    foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as $key) {
      $closed = (bool) $form_state->getValue(['days', $key, 'closed']);
      $days[$key] = [
        'closed' => $closed,
        'open' => $closed ? '' : $this->normalizeTime($form_state->getValue(['days', $key, 'open'])),
        'close' => $closed ? '' : $this->normalizeTime($form_state->getValue(['days', $key, 'close'])),
      ];
    }

    $this->config(ApexWidgetsDefaults::OPENING_HOURS_CONFIG)
      ->set('timezone', (string) $form_state->getValue('timezone'))
      ->set('closes_soon', (int) $form_state->getValue('closes_soon'))
      ->set('notes', trim((string) $form_state->getValue('notes')))
      ->set('days', $days)
      ->save();

    parent::submitForm($form, $form_state);
  }

  /**
   * A submitted time as HH:MM.
   *
   * A browser may send seconds ("10:00:00") from a time input; whole
   * minutes are kept and anything else is returned as given, so the
   * validation names it.
   *
   * @param mixed $value
   *   The submitted value.
   *
   * @return string
   *   The time as HH:MM, or the trimmed value when it is not a time.
   */
  private function normalizeTime(mixed $value): string {
    $value = trim((string) $value);
    if (preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]:00$/', $value) === 1) {
      return substr($value, 0, 5);
    }
    return $value;
  }

}
