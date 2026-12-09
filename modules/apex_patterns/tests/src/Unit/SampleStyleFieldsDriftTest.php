<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_patterns\Unit;

use Drupal\apex_patterns\Service\Sample\SampleTreeBuilderInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The builder's style-field filter and the registry check name the same 16.
 *
 * SampleTreeBuilderInterface::STYLE_FIELDS is what the builder refuses to
 * write; NoGlobalStyleFieldTest::FIELDS is what the registry may not set. Two
 * lists of one fact, so this keeps them equal.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_patterns')]
final class SampleStyleFieldsDriftTest extends TestCase {

  /**
   * Both lists hold the same 16 fields.
   */
  public function testTheBuilderFilterMatchesTheRegistryCheck(): void {
    $check = (new \ReflectionClassConstant(NoGlobalStyleFieldTest::class, 'FIELDS'))->getValue();
    $builder = SampleTreeBuilderInterface::STYLE_FIELDS;
    self::assertCount(16, $builder);
    sort($check);
    sort($builder);
    self::assertSame($check, $builder);
  }

}
