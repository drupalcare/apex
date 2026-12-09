<?php

declare(strict_types=1);

namespace Drupal\apex_theme_test_kit\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;

/**
 * Renders the message and special-page scenarios.
 *
 * A controller rather than content: message types are not nodes, they only
 * exist while something sets them, so a theme can ship an unstyled error
 * message for years. The page sets all three types, and several of one type
 * (Drupal renders one message as a paragraph and several as a `<ul>`).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class TkDemoController extends ControllerBase {

  /*
   * No constructor and no injected messenger: ControllerBase already provides
   * $this->messenger() through MessengerTrait, and promoting a
   * `private readonly MessengerInterface $messenger` fatals at class load
   * ("Cannot redeclare non-readonly property ControllerBase::$messenger as
   * readonly"), which also stops the router rebuild registering this
   * module's routes.
   */

  /**
   * Sets one of every message type, and several of one.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  public function messages(): array {
    $this->messenger()->addStatus($this->t('A single status message.'));
    $this->messenger()->addWarning($this->t('A single warning message.'));
    $this->messenger()->addError($this->t('A single error message.'));

    // Several of one type, which Drupal renders as a list.
    $this->messenger()->addStatus($this->t('A second status message, so the status group becomes a list.'));
    // The link is built with core's Link service and passed as a placeholder,
    // not written as markup in the string (Apex.Semantics.NoMarkupInT).
    // `@` does not double-escape a MarkupInterface value, which
    // Link::toString() returns. A message containing a link is its own
    // scenario.
    $link = Link::fromTextAndUrl(
      $this->t('link inside it'),
      Url::fromRoute('apex_theme_test_kit.form')
    )->toString();
    $this->messenger()->addStatus($this->t(
      'A third status message, with a @link.',
      ['@link' => $link]
    ));

    return [
      '#type' => 'container',
      'intro' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Every message type is set on this page: one warning, one error, and three status messages so the status group renders as a list rather than a single paragraph.'),
      ],
      'links' => [
        '#theme' => 'item_list',
        '#title' => $this->t('The scenarios that are procedures, not pages'),
        '#items' => [
          $this->t('403: visit /admin/config while logged out.'),
          $this->t('404: visit /tk/this-page-does-not-exist.'),
          $this->t('Maintenance page: enable maintenance mode, then load any page as an anonymous visitor.'),
          $this->t('Empty search: search for a string that matches nothing.'),
          $this->t('Form validation errors: submit /tk/form with every field empty.'),
        ],
      ],
    ];
  }

}
