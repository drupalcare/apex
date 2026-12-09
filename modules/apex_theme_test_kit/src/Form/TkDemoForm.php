<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Every form element a theme has to style, in one form.
 *
 * A form rather than a fixture node: form elements and their states (required
 * marker, description, disabled control, and above all inline validation
 * errors after a submit) only exist inside a form. Submitting with the
 * required fields empty renders an error summary and an `.error` class on
 * each element, which themes often leave unstyled.
 *
 * On a successful submit it only sets a status message: it is an instrument,
 * not a feature.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class TkDemoForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'apex_theme_test_kit_demo_form';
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
   *   The form array.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['intro'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t('Submit this form with the required fields empty to see the error summary and the per-element error state, which is the part themes most often leave unstyled.'),
    ];

    $form['text'] = [
      '#type' => 'details',
      '#title' => $this->t('Text elements'),
      '#open' => TRUE,
    ];
    $form['text']['textfield'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Textfield, required'),
      '#description' => $this->t('A description, which sits below the element and is easy to leave unstyled.'),
      '#required' => TRUE,
    ];
    $form['text']['textfield_prefixed'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Textfield with a prefix and suffix'),
      '#field_prefix' => 'https://',
      '#field_suffix' => '.example.com',
    ];
    $form['text']['textarea'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Textarea'),
      '#rows' => 3,
    ];
    $form['text']['disabled'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Disabled textfield'),
      '#default_value' => $this->t('Cannot be edited'),
      '#disabled' => TRUE,
    ];

    $form['choice'] = [
      '#type' => 'details',
      '#title' => $this->t('Choice elements'),
      '#open' => TRUE,
    ];
    $options = [
      'alpha' => $this->t('Alpha'),
      'beta' => $this->t('Beta'),
      'gamma' => $this->t('Gamma'),
    ];
    $form['choice']['select'] = [
      '#type' => 'select',
      '#title' => $this->t('Select, required'),
      '#options' => $options,
      '#empty_option' => $this->t('- Choose -'),
      '#required' => TRUE,
    ];
    $form['choice']['select_multiple'] = [
      '#type' => 'select',
      '#title' => $this->t('Select, multiple'),
      '#options' => $options,
      '#multiple' => TRUE,
    ];
    $form['choice']['radios'] = [
      '#type' => 'radios',
      '#title' => $this->t('Radios'),
      '#options' => $options,
    ];
    $form['choice']['checkboxes'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Checkboxes'),
      '#options' => $options,
    ];
    $form['choice']['checkbox'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('A single checkbox, which is laid out differently from a group'),
    ];

    $form['typed'] = [
      '#type' => 'details',
      '#title' => $this->t('Typed inputs'),
      '#open' => FALSE,
    ];
    $form['typed']['email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email'),
    ];
    $form['typed']['tel'] = [
      '#type' => 'tel',
      '#title' => $this->t('Telephone'),
    ];
    $form['typed']['url'] = [
      '#type' => 'url',
      '#title' => $this->t('URL'),
    ];
    $form['typed']['number'] = [
      '#type' => 'number',
      '#title' => $this->t('Number'),
      '#min' => 0,
      '#max' => 100,
    ];
    $form['typed']['range'] = [
      '#type' => 'range',
      '#title' => $this->t('Range'),
      '#min' => 0,
      '#max' => 100,
    ];
    $form['typed']['date'] = [
      '#type' => 'date',
      '#title' => $this->t('Date'),
    ];
    $form['typed']['password'] = [
      '#type' => 'password',
      '#title' => $this->t('Password'),
    ];
    $form['typed']['password_confirm'] = [
      '#type' => 'password_confirm',
      '#title' => $this->t('Password with confirmation'),
    ];
    $form['typed']['file'] = [
      '#type' => 'file',
      '#title' => $this->t('File upload'),
    ];

    $form['tabs'] = [
      '#type' => 'vertical_tabs',
      '#title' => $this->t('Vertical tabs'),
    ];
    $form['tab_one'] = [
      '#type' => 'details',
      '#title' => $this->t('First tab'),
      '#group' => 'tabs',
    ];
    $form['tab_one']['inside_one'] = [
      '#type' => 'textfield',
      '#title' => $this->t('A field inside the first tab'),
    ];
    $form['tab_two'] = [
      '#type' => 'details',
      '#title' => $this->t('Second tab'),
      '#group' => 'tabs',
    ];
    $form['tab_two']['inside_two'] = [
      '#type' => 'textfield',
      '#title' => $this->t('A field inside the second tab'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Submit and validate'),
      '#button_type' => 'primary',
    ];
    $form['actions']['secondary'] = [
      '#type' => 'submit',
      '#value' => $this->t('A secondary button'),
      '#submit' => ['::submitForm'],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // An extra, non-required error so the summary carries more than one entry
    // (a list renders differently from a single error).
    $number = $form_state->getValue('number');
    if ($number !== NULL && $number !== '' && (int) $number === 13) {
      $form_state->setErrorByName(
        'number',
        $this->t('Thirteen is rejected on purpose, to give the error summary a second entry.')
      );
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // Deliberately does nothing.
    $this->messenger()->addStatus(
      $this->t('The form validated. Nothing was saved -- this form exists only to be rendered.')
    );
  }

}
