<?php

declare(strict_types=1);

namespace Drupal\apex_form\Plugin\Filter;

use Drupal\apex_form\Editor\ApexContentStyles;
use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_form\Service\Editor\WysiwygIconDiscoveryInterface;
use Drupal\Component\Utility\Html;
use Drupal\Component\Utility\Unicode;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\filter\Attribute\Filter;
use Drupal\filter\FilterProcessResult;
use Drupal\filter\Plugin\FilterBase;
use Drupal\filter\Plugin\FilterInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders `<apex-icon name="…">` as the active theme's icon SVG.
 *
 * The same storage pattern as core's `<drupal-media>`: the text keeps a
 * small custom element and this filter turns it into markup at render time,
 * so the icon set can be corrected without touching stored content.
 *
 * - The name is looked up, exactly as written, in the icons the active
 *   theme's `wysiwyg-icons/` folders hold (WysiwygIconDiscoveryInterface).
 *   Anything else (a path, a file name, markup, an unknown name) renders
 *   nothing and is logged. With no icons discovered, every icon renders
 *   nothing.
 * - The SVG is emitted as discovery returns it: sanitized by SvgSanitizer,
 *   with `class="apex-wysiwyg-icon"`, `aria-hidden="true"` and
 *   `focusable="false"`.
 *   The icon is decorative; the meaning stays in the text beside it.
 * - Every other attribute and any child of the element is dropped.
 * - Text holding an icon carries the discovery cache tag, so a theme
 *   install or uninstall re-renders it.
 * - A directional icon (WysiwygIconDiscoveryInterface::FLIP_IN_RTL) gets the
 *   `apex-wysiwyg-icon--flip-rtl` class, mirrored under `:dir(rtl)`.
 * - Text holding a rendered icon gets apex_form/content-styles attached
 *   here: it sizes `.apex-wysiwyg-icon` to 1em, so the icon takes the size
 *   of the text around it, whatever the typography mode.
 * - Under a non-APEX theme every icon renders nothing (rule 12b): the
 *   icon styles load only under an APEX theme, and a front-end feature
 *   of the suite never reaches another theme. Text holding an icon therefore
 *   varies by theme and carries the `theme` cache context; other text does
 *   not.
 *
 * Irreversible, and weighted after `filter_html`, so the SVG it emits is never
 * re-checked against a format's allowed tags.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Filter(
  id: self::ID,
  title: new TranslatableMarkup('Show APEX icons'),
  type: FilterInterface::TYPE_TRANSFORM_IRREVERSIBLE,
  description: new TranslatableMarkup('Shows each &lt;apex-icon name="…"&gt; as its Material Symbols icon on APEX pages. Place it after "Limit allowed HTML tags".'),
  weight: 100,
)]
final class ApexIconFilter extends FilterBase implements ContainerFactoryPluginInterface {

  /**
   * The filter plugin ID.
   */
  public const ID = 'apex_form_icon';

  /**
   * The element this filter replaces.
   */
  public const ELEMENT = 'apex-icon';

  /**
   * The longest unknown name written to the log, in characters.
   */
  private const LOGGED_NAME_LENGTH = 64;

  /**
   * Answers whether the active theme is APEX.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * Records names that are not offered.
   */
  protected LoggerInterface $logger;

  /**
   * The icons the theme folders hold.
   */
  protected WysiwygIconDiscoveryInterface $iconDiscovery;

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
    $instance->themeDetection = $container->get('apex.theme_detection');
    $instance->logger = $container->get('logger.channel.apex');
    $instance->iconDiscovery = $container->get(WysiwygIconDiscoveryInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function process($text, $langcode): FilterProcessResult {
    $result = new FilterProcessResult($text);
    if (stripos($text, '<' . self::ELEMENT) === FALSE) {
      return $result;
    }
    // Only text that holds an icon varies by theme, and by its icon set.
    $result->addCacheContexts(['theme']);
    $result->addCacheTags($this->iconDiscovery->getCacheTags());

    $render = $this->themeDetection->isApexTheme();
    $theme = $this->themeDetection->getActiveThemeName();
    $dom = Html::load($text);
    // A comment per icon, replaced by the SVG after serializing: the stored
    // markup reaches the page byte for byte, never re-serialized by the HTML5
    // writer. The nonce keeps an author's own comment from matching.
    $nonce = bin2hex(random_bytes(8));
    $icons = [];
    $unknown = [];
    $nodes = iterator_to_array($dom->getElementsByTagName(self::ELEMENT));
    foreach ($nodes as $index => $node) {
      if ($node->parentNode === NULL) {
        continue;
      }
      $svg = NULL;
      if ($render) {
        $name = $node->getAttribute('name');
        $svg = $this->iconDiscovery->render($theme, $name);
        if ($svg === NULL) {
          $unknown[] = $name;
        }
      }
      if ($svg === NULL) {
        $node->parentNode->removeChild($node);
        continue;
      }
      $token = 'apex-form-icon-' . $nonce . '-' . $index;
      $node->parentNode->replaceChild($dom->createComment($token), $node);
      $icons['<!--' . $token . '-->'] = $svg;
    }

    if ($unknown !== []) {
      // Once per text, and bounded: the name is author input.
      $this->logger->warning('@count APEX icon name(s) not in the wysiwyg-icons folders of the %theme theme were not rendered; the first was %name.', [
        '@count' => count($unknown),
        '%theme' => $theme,
        '%name' => Unicode::truncate($unknown[0], self::LOGGED_NAME_LENGTH, FALSE, TRUE),
      ]);
    }

    if ($icons !== []) {
      $result->addAttachments(['library' => [ApexContentStyles::LIBRARY]]);
    }
    $result->setProcessedText(strtr(Html::serialize($dom), $icons));
    return $result;
  }

}
