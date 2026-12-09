<?php

declare(strict_types=1);

namespace Drupal\apex_breadcrumb\EventSubscriber;

use Drupal\apex\Event\ApexThemeSettingsEvents;
use Drupal\apex\Event\ThemeSettingsFormEvent;
use Drupal\apex_breadcrumb\ApexBreadcrumbDefaults;
use Drupal\Core\Extension\ThemeSettingsProvider;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for apex_breadcrumb theme settings form integration.
 *
 * Adds breadcrumb feature settings (current page title, parent pages,
 * horizontal scroll)
 * to the breadcrumb region configuration tab. Priority 55 places it after
 * the theme settings builder creates the breadcrumb accordion.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ThemeSettingsSubscriber implements EventSubscriberInterface {

  use StringTranslationTrait;

  /**
   * Constructs a ThemeSettingsSubscriber.
   *
   * @param \Drupal\Core\Extension\ThemeSettingsProvider $themeSettingsProvider
   *   The theme settings provider.
   */
  public function __construct(
    private readonly ThemeSettingsProvider $themeSettingsProvider,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    return [
      ApexThemeSettingsEvents::FORM_ALTER => ['onThemeSettingsFormAlter', 55],
    ];
  }

  /**
   * Adds breadcrumb settings to the theme settings form.
   *
   * @param \Drupal\apex\Event\ThemeSettingsFormEvent $event
   *   The theme settings form event.
   */
  public function onThemeSettingsFormAlter(ThemeSettingsFormEvent $event): void {
    if (!$event->hasApexSettings()) {
      return;
    }

    $form = $event->getForm();
    $themeName = $event->getThemeName();

    $this->addBreadcrumbFeatures($form, $themeName);

    $event->setForm($form);
  }

  /**
   * Adds breadcrumb feature settings to the breadcrumb region tab.
   *
   * @param array<string, mixed> &$form
   *   The form array.
   * @param string $themeName
   *   The theme machine name.
   */
  private function addBreadcrumbFeatures(array &$form, string $themeName): void {
    // Path: apex_settings.breadcrumb.region_configuration.
    if (!isset($form['apex_settings']['breadcrumb']['region_configuration'])) {
      return;
    }

    $tab = &$form['apex_settings']['breadcrumb']['region_configuration'];

    $currentPageOn = $this->themeSettingsProvider
      ->getSetting('breadcrumb__current_page_on', $themeName)
      ?? ApexBreadcrumbDefaults::CURRENT_PAGE_ON;
    $parentsOn = $this->themeSettingsProvider
      ->getSetting('breadcrumb__parents_on', $themeName)
      ?? ApexBreadcrumbDefaults::PARENTS_ON;
    $scrollOn = $this->themeSettingsProvider
      ->getSetting('breadcrumb__scroll_on', $themeName)
      ?? ApexBreadcrumbDefaults::SCROLL_ON;

    $tab['breadcrumb__current_page_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Current Page Title in Breadcrumb'),
      '#description' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        // Core's TermBreadcrumbBuilder (priority 1002) wins on term pages, so
        // ApexBreadcrumbBuilder never runs there; the term name is appended
        // to core's trail by ApexBreadcrumbHooks::systemBreadcrumbAlter().
        '#value' => $this->t('When enabled, the current page title is appended to the breadcrumb trail as the last item (non-linked). Applies to nodes, taxonomy terms, users, webforms, and views pages.'),
      ],
      '#default_value' => $currentPageOn,
      '#weight' => 10,
      '#attributes' => ['data-module' => 'apex_breadcrumb'],
    ];

    $tab['breadcrumb__parents_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Show Parent Pages in Breadcrumb'),
      '#description' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('When enabled, the pages above the current one in its URL are shown between Home and the page title. For example, /services/design shows Home, Services, Design. Parents a visitor cannot open are left out. A site with flat URLs sees no change.'),
      ],
      '#default_value' => $parentsOn,
      '#weight' => 15,
      '#attributes' => ['data-module' => 'apex_breadcrumb'],
      // Without the title option, core's own breadcrumb runs and already
      // shows the parents.
      '#states' => [
        'visible' => [
          ':input[name="breadcrumb__current_page_on"]' => ['checked' => TRUE],
        ],
      ],
    ];

    $tab['breadcrumb__scroll_on'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Enable Breadcrumb Scrolling (Prevent Wrap)'),
      '#description' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('When enabled, long breadcrumb trails will scroll horizontally instead of wrapping to multiple lines.'),
      ],
      '#default_value' => $scrollOn,
      '#weight' => 20,
      '#attributes' => ['data-module' => 'apex_breadcrumb'],
    ];
  }

}
