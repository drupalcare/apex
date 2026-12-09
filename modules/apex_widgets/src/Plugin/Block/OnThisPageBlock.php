<?php

declare(strict_types=1);

namespace Drupal\apex_widgets\Plugin\Block;

use Drupal\apex\Service\ThemeDetectionServiceInterface;
use Drupal\apex_widgets\ApexWidgetsDefaults;
use Drupal\apex_widgets\Service\Toc\TocSectionSourceInterface;
use Drupal\apex_widgets\Service\Url\UrlPolicyInterface;
use Drupal\Core\Block\Attribute\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Entity\FieldableEntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Lists the current page's titled sections ("On this page").
 *
 * The list is derived from the page's own sections (TocSectionSource), so
 * an editor never types a second copy of the headings. It renders on a
 * node's canonical page only, and only with at least
 * ApexWidgetsDefaults::TOC_MIN_LINKS sections. The block label is the
 * nav's own h2, which names it through aria-labelledby.
 *
 * Rule 12b: the markup renders under every theme (plan D5); the CSS and the
 * scroll-spy JavaScript are attached only when the active theme is an APEX
 * theme, and the build varies by the `theme` cache context.
 *
 * @package Drupal\apex_widgets\Plugin\Block
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Block(
  id: 'wg_on_this_page',
  admin_label: new TranslatableMarkup('On this page'),
  category: new TranslatableMarkup('APEX'),
)]
final class OnThisPageBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The route the block lists sections on.
   */
  private const ROUTE = 'entity.node.canonical';

  /**
   * The current route match.
   *
   * Plugin service properties are protected and writable, never readonly
   * (DependencySerializationTrait, docs/requirements/php.md).
   */
  protected RouteMatchInterface $routeMatch;

  /**
   * Lists the page's sections.
   */
  protected TocSectionSourceInterface $sectionSource;

  /**
   * Decides which call-to-action destinations are allowed.
   */
  protected UrlPolicyInterface $urlPolicy;

  /**
   * Answers whether the active theme is an APEX theme.
   */
  protected ThemeDetectionServiceInterface $themeDetection;

  /**
   * {@inheritdoc}
   *
   * @param \Symfony\Component\DependencyInjection\ContainerInterface $container
   *   The service container.
   * @param array<string, mixed> $configuration
   *   The plugin configuration.
   * @param string $plugin_id
   *   The plugin id.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    $instance = new static($configuration, $plugin_id, $plugin_definition);
    $instance->routeMatch = $container->get('current_route_match');
    $instance->sectionSource = $container->get(TocSectionSourceInterface::class);
    $instance->urlPolicy = $container->get(UrlPolicyInterface::class);
    $instance->themeDetection = $container->get(ThemeDetectionServiceInterface::class);
    return $instance;
  }

  /**
   * {@inheritdoc}
   *
   * @return array{label_display: string, wg_toc_cta_title: string, wg_toc_cta_uri: string, wg_toc_orientation: string, wg_toc_sticky: bool, wg_toc_heading_level: int}
   *   The defaults, owned by ApexWidgetsDefaults; keys and types are
   *   block.settings.wg_on_this_page in config/schema/apex_widgets.schema.yml.
   */
  public function defaultConfiguration(): array {
    return [
      // The nav prints the label itself as the heading that names it
      // (aria-labelledby), so the block's own title is hidden by default.
      'label_display' => ApexWidgetsDefaults::TOC_LABEL_DISPLAY,
      'wg_toc_cta_title' => ApexWidgetsDefaults::TOC_CTA_TITLE,
      'wg_toc_cta_uri' => ApexWidgetsDefaults::TOC_CTA_URI,
      'wg_toc_orientation' => ApexWidgetsDefaults::TOC_ORIENTATION,
      'wg_toc_sticky' => ApexWidgetsDefaults::TOC_STICKY,
      'wg_toc_heading_level' => ApexWidgetsDefaults::TOC_HEADING_LEVEL,
    ];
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
  public function blockForm($form, FormStateInterface $form_state): array {
    $form['wg_toc_orientation'] = [
      '#type' => 'radios',
      '#title' => $this->t('Layout'),
      '#options' => array_intersect_key([
        'vertical' => $this->t('A column of links'),
        'horizontal' => $this->t('A row of links that wraps (chapter bar)'),
      ], array_flip(ApexWidgetsDefaults::TOC_ORIENTATIONS)),
      '#default_value' => $this->orientation(),
    ];
    $form['wg_toc_sticky'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Keep it in view while the page scrolls'),
      '#default_value' => (bool) ($this->configuration['wg_toc_sticky'] ?? ApexWidgetsDefaults::TOC_STICKY),
    ];
    $form['wg_toc_heading_level'] = [
      '#type' => 'select',
      '#title' => $this->t('Heading level'),
      '#description' => $this->t('The level of the heading that names the list. Pick the one that fits the page outline.'),
      '#options' => array_combine(
        ApexWidgetsDefaults::HEADING_LEVELS,
        array_map(static fn (int $level): string => 'h' . $level, ApexWidgetsDefaults::HEADING_LEVELS),
      ),
      '#default_value' => $this->headingLevel(),
    ];
    $form['wg_toc_cta_title'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Call to action text'),
      '#description' => $this->t('Optional. A link shown after the list, for example "Talk to us".'),
      '#default_value' => $this->configuration['wg_toc_cta_title'],
      '#maxlength' => 255,
    ];
    $form['wg_toc_cta_uri'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Call to action link'),
      '#description' => $this->t('A path on this site starting with /, or a web address starting with http:// or https://.'),
      '#default_value' => $this->configuration['wg_toc_cta_uri'],
      '#maxlength' => ApexWidgetsDefaults::SOURCE_URL_MAX,
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockValidate($form, FormStateInterface $form_state): void {
    $title = trim((string) $form_state->getValue('wg_toc_cta_title'));
    $uri = trim((string) $form_state->getValue('wg_toc_cta_uri'));

    if ($uri !== '' && !$this->urlPolicy->isAllowedLink($uri)) {
      $form_state->setErrorByName('wg_toc_cta_uri', $this->t('Enter a path on this site starting with /, or a web address starting with http:// or https://.'));
    }
    if (($title === '') !== ($uri === '')) {
      $form_state->setErrorByName(
        $title === '' ? 'wg_toc_cta_title' : 'wg_toc_cta_uri',
        $this->t('Enter both the call to action text and its link, or neither.'),
      );
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function blockSubmit($form, FormStateInterface $form_state): void {
    $this->configuration['wg_toc_cta_title'] = trim((string) $form_state->getValue('wg_toc_cta_title'));
    $this->configuration['wg_toc_cta_uri'] = trim((string) $form_state->getValue('wg_toc_cta_uri'));
    $this->configuration['wg_toc_orientation'] = (string) $form_state->getValue('wg_toc_orientation');
    $this->configuration['wg_toc_sticky'] = (bool) $form_state->getValue('wg_toc_sticky');
    $this->configuration['wg_toc_heading_level'] = (int) $form_state->getValue('wg_toc_heading_level');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The component element, or cache metadata only when there is nothing
   *   to list.
   */
  public function build(): array {
    $cacheMetadata = (new CacheableMetadata())
      ->addCacheContexts(['route', 'theme']);
    $build = [];

    $host = $this->routeMatch->getRouteName() === self::ROUTE
      ? $this->routeMatch->getParameter('node')
      : NULL;
    $links = $host instanceof FieldableEntityInterface
      ? $this->sectionSource->sections($host, $cacheMetadata)
      : [];

    if (count($links) >= ApexWidgetsDefaults::TOC_MIN_LINKS) {
      $styled = $this->themeDetection->isApexTheme();
      $build = [
        '#type' => 'component',
        '#component' => 'apex_widgets:on-this-page',
        '#props' => [
          'title' => (string) $this->label(),
          'heading_level' => $this->headingLevel(),
          'orientation' => $this->orientation(),
          'sticky' => (bool) ($this->configuration['wg_toc_sticky'] ?? ApexWidgetsDefaults::TOC_STICKY),
          'links' => $links,
          'cta' => $this->callToAction($cacheMetadata),
          'styled' => $styled,
        ],
      ];
    }

    $cacheMetadata->applyTo($build);
    return $build;
  }

  /**
   * The configured orientation, or the default when it is not allowed.
   *
   * Configuration can arrive by import without the form; an unknown value
   * falls back instead of reaching a class name.
   *
   * @return string
   *   One of ApexWidgetsDefaults::TOC_ORIENTATIONS.
   */
  private function orientation(): string {
    $value = (string) ($this->configuration['wg_toc_orientation'] ?? '');
    return in_array($value, ApexWidgetsDefaults::TOC_ORIENTATIONS, TRUE)
      ? $value
      : ApexWidgetsDefaults::TOC_ORIENTATION;
  }

  /**
   * The configured heading level, or the default when it is not allowed.
   *
   * @return int
   *   One of ApexWidgetsDefaults::HEADING_LEVELS.
   */
  private function headingLevel(): int {
    $value = (int) ($this->configuration['wg_toc_heading_level'] ?? 0);
    return in_array($value, ApexWidgetsDefaults::HEADING_LEVELS, TRUE)
      ? $value
      : ApexWidgetsDefaults::TOC_HEADING_LEVEL;
  }

  /**
   * The configured call to action, re-checked before it reaches an href.
   *
   * Configuration can arrive by import without passing blockValidate(), so
   * the destination is checked again here; a refused one is dropped.
   *
   * @param \Drupal\Core\Cache\CacheableMetadata $cacheMetadata
   *   Collects the generated URL's cacheability.
   *
   * @return array{url: string, title: string}|array{}
   *   The link, or an empty array.
   */
  private function callToAction(CacheableMetadata $cacheMetadata): array {
    $title = trim((string) ($this->configuration['wg_toc_cta_title'] ?? ''));
    $uri = trim((string) ($this->configuration['wg_toc_cta_uri'] ?? ''));
    if ($title === '' || $uri === '' || !$this->urlPolicy->isAllowedLink($uri)) {
      return [];
    }

    $url = $this->urlPolicy->isAllowedExternal($uri)
      ? Url::fromUri($uri)
      : Url::fromUserInput($uri);
    $generated = $url->toString(TRUE);
    $cacheMetadata->addCacheableDependency($generated);
    return ['url' => $generated->getGeneratedUrl(), 'title' => $title];
  }

}
