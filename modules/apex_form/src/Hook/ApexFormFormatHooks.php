<?php

declare(strict_types=1);

namespace Drupal\apex_form\Hook;

use Drupal\apex_form\Service\Editor\ApexStyleInstallerInterface;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\EntityFormInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\Core\Url;
use Drupal\filter\FilterFormatInterface;

/**
 * Offers the "Add / Remove APEX styles" action on the text format form.
 *
 * Only links: the write happens on the confirm form behind its own routes
 * (apex_form.routing.yml), so saving the format form never changes the
 * styles. A link shows only when the installer supports the stored format
 * (Basic HTML or Full HTML, edited with CKEditor 5) and its route grants
 * access; "Add" while a style is missing, "Remove" while one is present.
 *
 * @see \Drupal\apex_form\Form\ApexStylesConfirmForm
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexFormFormatHooks {

  use StringTranslationTrait;

  /**
   * Constructs ApexFormFormatHooks.
   *
   * @param \Drupal\apex_form\Service\Editor\ApexStyleInstallerInterface $styleInstaller
   *   The style installer.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Drupal\Core\StringTranslation\TranslationInterface $stringTranslation
   *   The string translation service.
   */
  public function __construct(
    private readonly ApexStyleInstallerInterface $styleInstaller,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    TranslationInterface $stringTranslation,
  ) {
    $this->stringTranslation = $stringTranslation;
  }

  /**
   * Implements hook_form_BASE_FORM_ID_alter() for filter_format_form.
   *
   * @param array<string, mixed> $form
   *   The form, passed by reference.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  #[Hook('form_filter_format_form_alter')]
  public function formFilterFormatFormAlter(array &$form, FormStateInterface $form_state): void {
    $formObject = $form_state->getFormObject();
    if (!$formObject instanceof EntityFormInterface) {
      return;
    }
    $format = $formObject->getEntity();
    if (!$format instanceof FilterFormatInterface || $format->isNew()) {
      return;
    }
    $formatId = (string) $format->id();
    if (!$this->styleInstaller->isSupported($formatId)) {
      return;
    }

    $cacheability = CacheableMetadata::createFromObject($format);
    $editor = $this->entityTypeManager->getStorage('editor')->load($formatId);
    if ($editor !== NULL) {
      $cacheability->addCacheableDependency($editor);
    }

    $links = [];
    $actions = [
      'apex_form.styles_add' => [!$this->styleInstaller->isInstalled($formatId), $this->t('Add APEX styles')],
      'apex_form.styles_remove' => [$this->styleInstaller->hasAny($formatId), $this->t('Remove APEX styles')],
    ];
    foreach ($actions as $route => [$offered, $label]) {
      $url = Url::fromRoute($route, ['filter_format' => $formatId]);
      $access = $url->access(NULL, TRUE);
      $cacheability->addCacheableDependency($access);
      if ($offered && $access->isAllowed()) {
        $links[] = Link::fromTextAndUrl($label, $url)->toRenderable();
      }
    }
    $element = [];
    if ($links !== []) {
      $element = [
        '#type' => 'details',
        '#title' => $this->t('APEX styles and icons'),
        '#open' => TRUE,
        '#weight' => 90,
        'description' => [
          '#type' => 'html_tag',
          '#tag' => 'p',
          '#value' => $this->t('Adds the APEX content styles (lead paragraph, callouts, button links, text styles) to the Style list of this format, with the Icon button and the APEX icons filter, or removes them. Each action asks for confirmation and saves nothing that CKEditor 5 does not validate. Following a link leaves this page, so save any changes made on this form first.'),
        ],
        'links' => [
          '#theme' => 'item_list',
          '#items' => $links,
        ],
      ];
    }
    // Carried even with no links: they appear when the format, its editor or
    // the route access changes.
    $cacheability->applyTo($element);
    $form['apex_form_styles'] = $element;
  }

}
