<?php

declare(strict_types=1);

namespace Drupal\apex_search\Form;

use Drupal\apex_search\Service\Search\SearchEngineDetectorInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * The search box that sends a visitor to the search results page.
 *
 * Core's `search_form_block` is unavailable (core is moving Search out, policy
 * #3476883, and this suite has decoupled from it). Search API ships no
 * site-search box, Facets' searchbox filters a facet list, and Views'
 * `exposed_block` moves the form off the results page
 * (DisplayPluginBase::viewExposedFormBlocks()), so it cannot both live in the
 * header and stay on /search.
 *
 * The form is a plain redirect, as core's was: one text field, and a submit
 * that sends the visitor to the view's path with the keys in the query string.
 * The view owns filtering and results.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexSearchBlockForm extends FormBase {

  /**
   * Constructs the form.
   *
   * @param \Drupal\apex_search\Service\Search\SearchEngineDetectorInterface $engine
   *   Answers whether a usable Search API setup is present, and where the
   *   results page lives.
   */
  public function __construct(
    private readonly SearchEngineDetectorInterface $engine,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('apex_search.engine_detector'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'apex_search_block_form';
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
   *   The built form.
   */
  public function buildForm(
    array $form,
    FormStateInterface $form_state,
  ): array {
    $form['#attributes']['role'] = 'search';

    $form['keys'] = [
      '#type' => 'search',
      '#title' => $this->t('Search'),
      '#title_display' => 'invisible',
      '#size' => 30,
      '#maxlength' => 128,
      '#placeholder' => $this->t('Search this site'),
      '#attributes' => [
        'class' => ['apex-search-box__input'],
        // The results page reads this same name from the query string.
        'title' => $this->t('Enter the terms you wish to search for.'),
      ],
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Search'),
      '#attributes' => ['class' => ['apex-search-box__submit']],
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
  public function submitForm(
    array &$form,
    FormStateInterface $form_state,
  ): void {
    $path = $this->engine->resultsPath();
    if ($path === NULL) {
      // The results page is gone. Say so rather than redirecting nowhere.
      $this->messenger()->addWarning(
        $this->t('Search is not available on this site right now.'),
      );

      return;
    }

    $keys = trim((string) $form_state->getValue('keys'));

    $form_state->setRedirectUrl(
      Url::fromUserInput('/' . ltrim($path, '/'), [
        'query' => ['keys' => $keys],
      ]),
    );
  }

}
