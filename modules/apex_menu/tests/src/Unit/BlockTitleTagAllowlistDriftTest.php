<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_menu\Unit;

use Drupal\apex_block\Service\BlockTitleVisibility\BlockTitleVisibilityMigratorInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The menu block template's title-tag allowlist equals apex_block's.
 *
 * WHY THIS EXISTS. apex_block owns the heading tag and validates it in
 * ApexBlockHooks::preprocessBlock(), but apex_menu does not depend on
 * apex_block, and without it a stored value reaches the template unchecked:
 * measured 2026-09-27, `block__title_tag: script` rendered a <script> element.
 * Twig cannot read a PHP constant, so the template carries a copy and this
 * test keeps the copy equal to its owner.
 */
#[Group('apex_menu')]
final class BlockTitleTagAllowlistDriftTest extends UnitTestCase {

  /**
   * The Twig list and ALLOWED_TAGS name the same tags in the same order.
   */
  public function testTheTemplateAllowlistMatchesTheOwner(): void {
    $source = (string) file_get_contents(
      dirname(__DIR__, 3) . '/templates/block--apex-menu-block.html.twig',
    );
    $found = preg_match(
      '/block__title_tag in \[([^\]]*)\]/',
      $source,
      $match,
    );
    $this->assertSame(1, $found, 'The template no longer checks the tag.');
    preg_match_all("/'([a-z0-9]+)'/", $match[1], $tags);

    $this->assertSame(
      BlockTitleVisibilityMigratorInterface::ALLOWED_TAGS,
      $tags[1],
    );
  }

}
