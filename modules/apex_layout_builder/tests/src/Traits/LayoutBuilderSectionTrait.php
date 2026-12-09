<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_layout_builder\Traits;

use Drupal\layout_builder\Section;
use Drupal\layout_builder\SectionComponent;
use Drupal\node\NodeInterface;

/**
 * Builds the Layout Builder fixture both Functional classes need.
 *
 * A rendered section needs a content type, a view display switched to Layout
 * Builder, components in every region the layout declares (an empty region is
 * omitted and its `{% if content.x %}` branch never runs), and a node.
 *
 * The form class configures a new section through the off-canvas form and the
 * render class renders saved ones, so the fixture lives here.
 *
 * Sections go on the default display, not a per-node override: an override
 * stores its own `layout_settings`, where the theme setting is not consulted.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait LayoutBuilderSectionTrait {

  /**
   * The content type these tests lay out.
   */
  private const LAYOUT_TYPE = 'apex_lb_fixture';

  /**
   * The regions each APEX layout declares, keyed by plugin ID.
   *
   * Typed here, not read from the definition (which would be circular): a
   * renamed region in `apex_layout_builder.layouts.yml` should break this
   * fixture loudly.
   *
   * @var array<string, list<string>>
   */
  private const LAYOUT_REGIONS = [
    'apex_1col' => ['content'],
    'apex_2col' => ['first', 'second'],
    'apex_3col' => ['first', 'second', 'third'],
    'apex_4col' => ['first', 'second', 'third', 'fourth'],
    'apex_card' => ['header', 'content', 'footer'],
    'apex_card_horizontal' => ['media', 'content'],
  ];

  /**
   * The permissions needed to drive the Layout Builder UI.
   *
   * @var list<string>
   */
  private const LAYOUT_PERMISSIONS = [
    'configure any layout',
    'access content',
    'access administration pages',
    // Without this, AdminNegotiator does not apply `system.theme:admin` and
    // the separate-admin-theme assertion in LayoutBuilderSettingsFormTest
    // becomes a tautology.
    'view the administration theme',
  ];

  /**
   * Creates the fixture content type and switches its display to Layout Builder.
   */
  protected function enableLayoutOverrides(): void {
    $this->drupalCreateContentType([
      'type' => self::LAYOUT_TYPE,
      'name' => 'APEX layout fixture',
    ]);

    $display = $this->layoutDisplay();
    $display->enableLayoutBuilder()->setOverridable(TRUE)->save();
  }

  /**
   * Replaces the default display's sections with the given APEX sections.
   *
   * @param list<array{plugin: string, settings?: array<string, mixed>}> $sections
   *   One entry per section, in render order.
   */
  protected function setLayoutSections(array $sections): void {
    $display = $this->layoutDisplay();
    $display->removeAllSections();

    foreach ($sections as $spec) {
      $display->appendSection(
        $this->buildSection($spec['plugin'], $spec['settings'] ?? []),
      );
    }

    $display->save();
    $this->resetAll();
  }

  /**
   * Creates a node of the fixture type.
   *
   * @return \Drupal\node\NodeInterface
   *   The saved node.
   */
  protected function createLayoutNode(): NodeInterface {
    $node = $this->drupalCreateNode([
      'type' => self::LAYOUT_TYPE,
      'title' => 'APEX layout fixture page',
    ]);
    $this->assertInstanceOf(NodeInterface::class, $node);

    return $node;
  }

  /**
   * Logs in a user who may configure layouts.
   */
  protected function loginAsLayoutAdmin(): void {
    $this->drupalLogin($this->drupalCreateUser(self::LAYOUT_PERMISSIONS));
  }

  /**
   * The path of the off-canvas form that configures a brand-new section.
   *
   * @param string|int|null $nid
   *   The node whose overrides are configured.
   * @param string $pluginId
   *   The APEX layout plugin ID.
   * @param int $delta
   *   The position the new section would take.
   *
   * @return string
   *   The route path.
   */
  protected function configureSectionPath(string|int|null $nid, string $pluginId, int $delta = 0): string {
    return sprintf(
      'layout_builder/configure/section/overrides/node.%s/%d/%s',
      (string) $nid,
      $delta,
      $pluginId,
    );
  }

  /**
   * Builds one section with a component in every region the layout declares.
   *
   * @param string $pluginId
   *   The APEX layout plugin ID.
   * @param array<string, mixed> $settings
   *   The section's layout settings.
   *
   * @return \Drupal\layout_builder\Section
   *   The section.
   */
  private function buildSection(string $pluginId, array $settings): Section {
    $section = new Section($pluginId, $settings);
    $uuid = $this->container->get('uuid');

    foreach (self::LAYOUT_REGIONS[$pluginId] as $region) {
      $section->appendComponent(new SectionComponent($uuid->generate(), $region, [
        'id' => 'system_powered_by_block',
        'label' => 'Powered by',
        'label_display' => '0',
      ]));
    }

    return $section;
  }

  /**
   * The fixture type's default view display.
   *
   * @return \Drupal\layout_builder\Entity\LayoutBuilderEntityViewDisplay
   *   The display, as Layout Builder's subclass.
   */
  private function layoutDisplay(): object {
    return $this->container->get('entity_display.repository')
      ->getViewDisplay('node', self::LAYOUT_TYPE, 'default');
  }

}
