<?php

declare(strict_types=1);

namespace Drupal\apex_form_pb_test\Controller;

use Drupal\Core\Controller\ControllerBase;

/**
 * Renders the elements PbLayerRevertTest measures, inside a PB wrapper.
 */
final class PbRevertController extends ControllerBase {

  /**
   * Builds the page.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function page(): array {
    return [
      'pb' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['paragraphs-bundles']],
        '#attached' => [
          'library' => ['paragraphs_bundles/paragraphs-bundles'],
          // An editor's ID-scoped colour for one paragraph's button.
          'html_head' => [
            [
              ['#tag' => 'style', '#value' => '#probe-id-button { color: rgb(12, 34, 56); }'],
              'apex_form_pb_test_id_colour',
            ],
          ],
        ],
        'link' => [
          '#type' => 'html_tag',
          '#tag' => 'a',
          '#value' => 'Go',
          '#attributes' => ['id' => 'probe-link-button', 'class' => ['button'], 'href' => '#'],
        ],
        'idlink' => [
          '#type' => 'html_tag',
          '#tag' => 'a',
          '#value' => 'Editor colour',
          '#attributes' => ['id' => 'probe-id-button', 'class' => ['button'], 'href' => '#'],
        ],
        'form' => [
          '#type' => 'container',
          '#attributes' => ['class' => ['webform-submission-form']],
          'submit' => [
            '#type' => 'html_tag',
            '#tag' => 'input',
            '#attributes' => [
              'id' => 'probe-submit',
              'class' => ['button', 'button--primary', 'form-submit'],
              'type' => 'submit',
              'value' => 'Send',
            ],
          ],
        ],
        'area' => [
          '#type' => 'textarea',
          '#title' => 'Probe',
          '#resizable' => 'vertical',
          '#attributes' => ['id' => 'probe-area'],
        ],
      ],
    ];
  }

}
