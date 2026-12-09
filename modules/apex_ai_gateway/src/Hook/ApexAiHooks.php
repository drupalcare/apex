<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Hook implementations for apex_ai_gateway module.
 *
 * Deliberately small: one help page.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexAiHooks {

  use StringTranslationTrait;

  /**
   * Implements hook_help().
   *
   * @param string $route_name
   *   The route name.
   * @param \Drupal\Core\Routing\RouteMatchInterface $route_match
   *   The current route match.
   *
   * @return array<string, mixed>|string
   *   The help render array, or an empty string for any other route.
   */
  #[Hook('help')]
  public function help(
    string $route_name,
    RouteMatchInterface $route_match,
  ): array|string {
    if ($route_name !== 'help.page.apex_ai_gateway') {
      return '';
    }

    $settingsLink = Link::fromTextAndUrl(
      $this->t('AI color generation settings'),
      Url::fromRoute('apex_ai_gateway.settings'),
    )->toString();

    // A render array, so translators get whole sentences, not fragments
    // concatenated with markup.
    return [
      'about_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('About'),
      ],
      'about' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('APEX AI is a bring-your-own-key gateway to Anthropic Claude and OpenAI. It has no user interface of its own beyond this settings page: other APEX modules ask it whether a provider is configured, and offer their AI features when one is.'),
      ],
      'provides_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('What it provides'),
      ],
      'provides' => [
        '#type' => 'html_tag',
        '#tag' => 'ul',
        'key_storage' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('One place to store an API key, optionally through the Key module rather than in configuration.'),
        ],
        'model_list' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('A model list read from each vendor at run time, so a retired model can never be offered.'),
        ],
        'cost_control' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('Cost control that never edits your request: a cap of 60 calls an hour per account, and the cheapest model of each vendor as the default. Your prompt is sent exactly as you wrote it.'),
        ],
      ],
      'usage_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Usage'),
      ],
      'usage' => [
        '#type' => 'html_tag',
        '#tag' => 'ol',
        'add_key' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('Add an API key: @link.', ['@link' => $settingsLink]),
        ],
        'use_options' => [
          '#type' => 'html_tag',
          '#tag' => 'li',
          '#value' => $this->t('Use the AI options that then appear in the modules that support them. APEX Schemes adds generation from a description or an image to its color scheme form.'),
        ],
      ],
      'uninstalling_heading' => [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $this->t('Uninstalling'),
      ],
      'uninstalling' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Nothing depends on this module, so it can be removed at any time. The features that used it stop offering their AI options and keep working.'),
      ],
    ];
  }

}
