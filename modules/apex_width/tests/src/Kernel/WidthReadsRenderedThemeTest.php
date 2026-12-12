<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_width\Kernel;

use Drupal\apex\Hook\ApexTokenHooks;
use Drupal\apex\Service\FluidScale\FluidScaleCalculatorInterface;
use Drupal\apex\Service\Width\ResolvedWidthProviderInterface;
use Drupal\apex_width\Hook\ApexWidthHooks;
use Drupal\apex_width\Service\Width\WidthFormBuilderInterface;
use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;
use Drupal\Tests\apex\Traits\ApexThemeInstallTrait;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;

/**
 * Pins that the site width is read from the theme being rendered.
 *
 * The parent's ResolvedWidthProvider and apex_width's WidthCalculator used to
 * read `system.theme:default`, so a page rendered in another theme (a
 * sub-theme chosen per section by a theme negotiator) got the default
 * theme's width in the page cap, the fluid tokens, the layout collapse and
 * the image `sizes`, while every one of those hooks read its other settings
 * from the rendered theme. Here the default theme (apex_theme) and the
 * rendered theme (apex_corporate) store different widths and per-type gates;
 * the page cap and the tokens must both answer with the rendered theme, and
 * the controls render the default theme to prove the fixtures differ.
 *
 * The node edit form is the one reader that must keep the DEFAULT theme: it
 * renders in the admin theme, and the width it shows is the front-end one.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_width')]
#[RunTestsInSeparateProcesses]
final class WidthReadsRenderedThemeTest extends KernelTestBase {

  use ApexThemeInstallTrait;

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'node',
    'apex',
    'apex_theme_settings',
    'apex_width',
  ];

  /**
   * The site's default theme.
   */
  private const DEFAULT_THEME = 'apex_theme';

  /**
   * The theme actually rendered (a sub-theme of the default).
   */
  private const RENDERED_THEME = 'apex_corporate';

  /**
   * The default theme's global width, in px.
   */
  private const DEFAULT_WIDTH = 1800.0;

  /**
   * The rendered theme's global width, in px.
   */
  private const RENDERED_WIDTH = 1000.0;

  /**
   * The article type width, live only where the theme enables per-type.
   */
  private const TYPE_WIDTH = 900.0;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->skipUnlessApexThemeAvailable();
    // The rendered theme is an APEX sub-theme, a separate project the
    // pipeline does not install; without its schema the test cannot run.
    if (!$this->container->get('extension.list.theme')->exists(self::RENDERED_THEME)) {
      $this->markTestSkipped(self::RENDERED_THEME . ' is not available on this site.');
    }
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('apex_node_width');
    $this->installConfig(['system']);
    $this->config('core.extension')
      ->set('theme.' . self::DEFAULT_THEME, 0)
      ->set('theme.' . self::RENDERED_THEME, 0)
      ->save();
    $this->container->get('theme_handler')->reset();
    $this->container->get('config.typed')->clearCachedDefinitions();
    $this->config('system.theme')->set('default', self::DEFAULT_THEME)->save();

    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    $this->container->get('entity_type.manager')
      ->getStorage('apex_type_width')
      ->create(['id' => 'article', 'value' => self::TYPE_WIDTH, 'unit' => 'px'])
      ->save();

    $this->store(self::DEFAULT_THEME, [
      'width__global_value' => self::DEFAULT_WIDTH,
      'width__global_unit' => 'px',
      'width__per_type_on' => FALSE,
      'width__per_node_on' => TRUE,
    ]);
    $this->store(self::RENDERED_THEME, [
      'width__global_value' => self::RENDERED_WIDTH,
      'width__global_unit' => 'px',
      'width__per_type_on' => TRUE,
      'width__per_node_on' => FALSE,
    ]);
  }

  /**
   * The resolved width answers for the theme it is given, and tags it.
   */
  public function testProviderReadsTheGivenTheme(): void {
    $provider = $this->container->get(ResolvedWidthProviderInterface::class);

    $width = $provider->getResolvedWidth(self::RENDERED_THEME);
    $this->assertSame(self::RENDERED_WIDTH, $width->toPx());
    $this->assertContains('config:' . self::RENDERED_THEME . '.settings', $width->getCacheTags());
    $this->assertNotContains('config:' . self::DEFAULT_THEME . '.settings', $width->getCacheTags());
    $this->assertContains('theme', $width->getCacheContexts());

    // Control: the default theme's own width is different.
    $this->assertSame(self::DEFAULT_WIDTH, $provider->getResolvedWidth(self::DEFAULT_THEME)->toPx());
  }

  /**
   * The page cap and the fluid tokens agree on the rendered theme's width.
   */
  public function testCapAndTokensFollowTheRenderedTheme(): void {
    $this->activate(self::RENDERED_THEME);

    $cap = $this->widthAttachments();
    $this->assertStringContainsString('--apex-site-width:1000px', $cap['css']);
    $this->assertStringNotContainsString('--apex-site-width:1800px', $cap['css']);

    $tokens = $this->tokenAttachments();
    $this->assertStringContainsString($this->textLgToken(self::RENDERED_WIDTH), $tokens['css']);
    $this->assertStringNotContainsString($this->textLgToken(self::DEFAULT_WIDTH), $tokens['css']);
    $this->assertContains('config:' . self::RENDERED_THEME . '.settings', $tokens['tags']);
    $this->assertNotContains('config:' . self::DEFAULT_THEME . '.settings', $tokens['tags']);
    $this->assertContains('theme', $tokens['contexts']);

    // Control: rendering the default theme gives its own width to both.
    $this->activate(self::DEFAULT_THEME);
    $this->assertStringContainsString('--apex-site-width:1800px', $this->widthAttachments()['css']);
    $this->assertStringContainsString($this->textLgToken(self::DEFAULT_WIDTH), $this->tokenAttachments()['css']);
  }

  /**
   * The per-type gate is read from the rendered theme as well.
   *
   * The rendered theme enables per-type widths and the default theme does
   * not, so on an article the rendered theme's page uses the type width in
   * both the cap and the resolved width, and the default theme's does not.
   */
  public function testPerTypeGateFollowsTheRenderedTheme(): void {
    $node = Node::create(['type' => 'article', 'title' => 'Article']);
    $node->save();
    $this->pushNodeRoute($node);

    $this->activate(self::RENDERED_THEME);
    $provider = $this->container->get(ResolvedWidthProviderInterface::class);
    $this->assertSame(self::TYPE_WIDTH, $provider->getResolvedWidth(self::RENDERED_THEME)->toPx());
    $this->assertStringContainsString('--apex-site-width:900px', $this->widthAttachments()['css']);

    // Control: the default theme has per-type off, so its global applies.
    $this->activate(self::DEFAULT_THEME);
    $this->assertSame(self::DEFAULT_WIDTH, $provider->getResolvedWidth(self::DEFAULT_THEME)->toPx());
    $this->assertStringContainsString('--apex-site-width:1800px', $this->widthAttachments()['css']);
  }

  /**
   * A raw (not upcast) node parameter resolves the same for cap and width.
   *
   * A route whose `node` parameter is not upcast carries the plain ID. The
   * cap used to load it while the resolved width ignored it, so on such a
   * route the cap took the type width and the tokens, layout and image
   * sizes the global one. Both now resolve the node through one helper.
   */
  public function testRawNodeParameterResolvesTheSameForCapAndWidth(): void {
    $node = Node::create(['type' => 'article', 'title' => 'Article']);
    $node->save();
    $this->pushNodeRoute($node, TRUE);

    $this->activate(self::RENDERED_THEME);
    $width = $this->container->get(ResolvedWidthProviderInterface::class)
      ->getResolvedWidth(self::RENDERED_THEME);
    $this->assertSame(self::TYPE_WIDTH, $width->toPx());
    $this->assertStringContainsString('--apex-site-width:900px', $this->widthAttachments()['css']);
  }

  /**
   * The node form shows the front-end (default) theme's width.
   *
   * The node form renders in the admin theme; with another theme active the
   * "Default" it names is still the default theme's width.
   */
  public function testNodeFormShowsTheDefaultThemesWidth(): void {
    $this->activate(self::RENDERED_THEME);
    $node = Node::create(['type' => 'page', 'title' => 'Page']);
    $formObject = $this->container->get('entity_type.manager')
      ->getFormObject('node', 'default')
      ->setEntity($node);
    $formState = (new FormState())->setFormObject($formObject);
    $form = ['advanced' => []];

    $this->container->get(WidthFormBuilderInterface::class)
      ->buildWidthFields($form, $formState);

    $description = (string) ($form['apex_node_width']['apex_node_width_enabled']['#description'] ?? '');
    $this->assertStringContainsString('Default: 1800px', $description);
    $this->assertStringNotContainsString('Default: 1000px', $description);
  }

  /**
   * Runs apex_width's page_attachments hook.
   *
   * @return array{css: string, tags: list<string>, contexts: list<string>}
   *   The serialized attachments and their cacheability.
   */
  private function widthAttachments(): array {
    $attachments = [];
    $this->container->get(ApexWidthHooks::class)->pageAttachments($attachments);

    return $this->flatten($attachments);
  }

  /**
   * Runs the parent's token page_attachments hook.
   *
   * @return array{css: string, tags: list<string>, contexts: list<string>}
   *   The serialized attachments and their cacheability.
   */
  private function tokenAttachments(): array {
    $attachments = [];
    $this->container->get(ApexTokenHooks::class)->pageAttachments($attachments);

    return $this->flatten($attachments);
  }

  /**
   * Flattens attachments for string assertions.
   *
   * @param array<mixed> $attachments
   *   The page attachments.
   *
   * @return array{css: string, tags: list<string>, contexts: list<string>}
   *   The serialized attachments and their cacheability.
   */
  private function flatten(array $attachments): array {
    return [
      // The NUL bytes of protected properties would make a failure unreadable.
      'css' => str_replace("\0", '', serialize($attachments['#attached'] ?? [])),
      'tags' => array_values($attachments['#cache']['tags'] ?? []),
      'contexts' => array_values($attachments['#cache']['contexts'] ?? []),
    ];
  }

  /**
   * The text-lg declaration the token hook writes for a site width.
   *
   * @param float $width
   *   The site width in px.
   *
   * @return string
   *   The declaration, e.g. "--apex-text-lg:clamp(...);".
   */
  private function textLgToken(float $width): string {
    $scale = $this->container->get(FluidScaleCalculatorInterface::class)
      ->buildTypeScale(16.0, maxViewport: $width);

    return '--apex-text-lg:' . $scale['--apex-text-lg'] . ';';
  }

  /**
   * Makes a node's canonical route the current route.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node being viewed.
   * @param bool $raw
   *   TRUE to leave the parameter as the plain ID, as a route without an
   *   entity param converter does.
   */
  private function pushNodeRoute(NodeInterface $node, bool $raw = FALSE): void {
    $request = Request::create('/node/' . $node->id());
    $request->attributes->set(RouteObjectInterface::ROUTE_NAME, 'entity.node.canonical');
    $request->attributes->set(RouteObjectInterface::ROUTE_OBJECT, new Route('/node/{node}'));
    $request->attributes->set('node', $raw ? (string) $node->id() : $node);
    $request->attributes->set('_raw_variables', new InputBag(['node' => (string) $node->id()]));
    $stack = $this->container->get('request_stack');
    // KernelTestBase::tearDown() reads the session from the current request.
    $request->setSession($stack->getCurrentRequest()->getSession());
    $stack->push($request);
  }

  /**
   * Makes a theme the active (rendered) theme for this request.
   *
   * @param string $theme
   *   The theme machine name.
   */
  private function activate(string $theme): void {
    $this->container->get('theme.manager')->setActiveTheme(
      $this->container->get('theme.initialization')->initTheme($theme)
    );
    $this->assertSame($theme, $this->container->get('theme.manager')->getActiveTheme()->getName());
  }

  /**
   * Stores theme settings and drops the provider's memory cache.
   *
   * @param string $theme
   *   The theme machine name.
   * @param array<string, mixed> $settings
   *   Setting name => value.
   */
  private function store(string $theme, array $settings): void {
    $config = $this->config($theme . '.settings');
    foreach ($settings as $key => $value) {
      $config->set($key, $value);
    }
    $config->save();
    $this->container->get('cache.memory')->deleteAll();
  }

}
