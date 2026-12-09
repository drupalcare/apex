<?php

declare(strict_types=1);

namespace Drupal\apex_form\Plugin\CKEditor5;

use Drupal\apex_form\Service\Editor\WysiwygIconDiscoveryInterface;
use Drupal\ckeditor5\Plugin\CKEditor5PluginDefault;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\editor\EditorInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Hands the theme folders' icons to the `apexFormIcons.ApexIcon` plugin.
 *
 * The picker and the editing preview need each icon's label and SVG; the
 * `wysiwyg-icons/` folders of the editor theme are their one source
 * (WysiwygIconDiscoveryInterface::getEditorTheme()), so they travel as
 * dynamic plugin config rather than a list in JavaScript. With no icons the
 * Icon button is taken out of the toolbar (ApexFormIconHooks).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
final class ApexIcon extends CKEditor5PluginDefault implements ContainerFactoryPluginInterface {

  /**
   * The Icon button's picture, relative to the module.
   *
   * A cleaned copy of themes/apex_theme/logo.svg (a module cannot rely on a
   * theme's file); ApexLogoDriftTest pins the path data to the theme's. The
   * text format form shows the same file (apex-form-ckeditor5-icons.admin.css).
   */
  public const BUTTON_ICON = 'images/apex-logo.svg';

  /**
   * The icons the theme folders hold.
   */
  protected WysiwygIconDiscoveryInterface $iconDiscovery;

  /**
   * The logo's root-relative URL.
   */
  protected string $buttonIconUrl;

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $path = $container->get('extension.list.module')->getPath('apex_form');
    $instance->iconDiscovery = $container->get(WysiwygIconDiscoveryInterface::class);
    $instance->buttonIconUrl = $container->get('file_url_generator')->generateString($path . '/' . self::BUTTON_ICON);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $static_plugin_config
   *   The static config from apex_form.ckeditor5.yml.
   * @param \Drupal\editor\EditorInterface $editor
   *   The editor.
   *
   * @return array<string, mixed>
   *   The config, with `apexIcon.icons` as a list of name, label, SVG and
   *   whether it mirrors in RTL, `apexIcon.filterAbove`, the count above
   *   which the picker shows a text filter, and `apexIcon.buttonIconUrl`,
   *   the URL of the
   *   APEX logo for the toolbar button. A URL, not the 80 KB markup: the
   *   browser fetches it once and caches it (performance rule).
   */
  public function getDynamicPluginConfig(array $static_plugin_config, EditorInterface $editor): array {
    $icons = [];
    foreach ($this->iconDiscovery->getIcons($this->iconDiscovery->getEditorTheme()) as $name => $icon) {
      $icons[] = [
        'name' => $name,
        'label' => $icon['label'],
        'svg' => $icon['svg'],
        'flipRtl' => in_array($name, WysiwygIconDiscoveryInterface::FLIP_IN_RTL, TRUE),
      ];
    }

    return [
      'apexIcon' => [
        'icons' => $icons,
        'filterAbove' => WysiwygIconDiscoveryInterface::FILTER_THRESHOLD,
        'buttonIconUrl' => $this->buttonIconUrl,
      ],
    ];
  }

}
