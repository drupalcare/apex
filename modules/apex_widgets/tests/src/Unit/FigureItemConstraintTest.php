<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_widgets\Unit;

use Drupal\apex_widgets\Plugin\Validation\Constraint\FigureSourceConstraint;
use Drupal\apex_widgets\Plugin\Validation\Constraint\FigureSourceConstraintValidator;
use Drupal\apex_widgets\Service\Date\WidgetDate;
use Drupal\apex_widgets\Service\Url\UrlPolicy;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\Core\TypedData\TypedDataInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Violation\ConstraintViolationBuilderInterface;

/**
 * The wg_figure_source constraint refuses unsafe sources and unreal dates.
 *
 * Unit tier (plan section 2.5): the validator is driven directly, with the
 * real UrlPolicy, so each refusal names the property it lands on. The
 * Kernel ApexFigureFieldTest covers the same rules through entity
 * validation.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(FigureSourceConstraintValidator::class)]
#[Group('apex_widgets')]
#[Group('apex')]
final class FigureItemConstraintTest extends TestCase {

  /**
   * Each case produces exactly the violations it should, at the right path.
   *
   * @param string|null $url
   *   The stored source URL.
   * @param string|null $date
   *   The stored source date.
   * @param list<string> $expected
   *   The property paths that must be flagged, in order.
   */
  #[DataProvider('cases')]
  public function testViolations(?string $url, ?string $date, array $expected): void {
    $paths = [];
    $builder = $this->createMock(ConstraintViolationBuilderInterface::class);
    $builder->method('atPath')->willReturnCallback(
      function (string $path) use (&$paths, $builder) {
        $paths[] = $path;
        return $builder;
      },
    );
    $context = $this->createMock(ExecutionContextInterface::class);
    $context->method('buildViolation')->willReturn($builder);

    $validator = new FigureSourceConstraintValidator(
      new UrlPolicy(),
      new WidgetDate($this->createMock(DateFormatterInterface::class)),
    );
    $validator->initialize($context);
    $validator->validate($this->item($url, $date), new FigureSourceConstraint());

    $this->assertSame($expected, $paths);
  }

  /**
   * Stored values and the paths they must flag.
   *
   * @return array<string, array{string|null, string|null, list<string>}>
   *   URL, date, expected paths.
   */
  public static function cases(): array {
    return [
      'all empty' => [NULL, NULL, []],
      'good url and date' => ['https://www.example.com/r', '2026-03-31', []],
      'javascript' => ['javascript:alert(1)', NULL, ['source_url']],
      'data' => ['data:text/html,<b>x</b>', NULL, ['source_url']],
      'relative' => ['/node/1', NULL, ['source_url']],
      'impossible date' => [NULL, '2026-02-30', ['source_date']],
      'not a date' => [NULL, 'yesterday', ['source_date']],
      'both wrong' => ['ftp://example.com', '2026-13-01', ['source_url', 'source_date']],
    ];
  }

  /**
   * A figure item holding the given source values.
   *
   * @param string|null $url
   *   The source URL.
   * @param string|null $date
   *   The source date.
   *
   * @return \Drupal\Core\Field\FieldItemInterface
   *   The item.
   */
  private function item(?string $url, ?string $date): FieldItemInterface {
    $values = ['source_url' => $url, 'source_date' => $date];
    $item = $this->createMock(FieldItemInterface::class);
    $item->method('get')->willReturnCallback(function (string $name) use ($values) {
      $property = $this->createMock(TypedDataInterface::class);
      $property->method('getValue')->willReturn($values[$name] ?? NULL);
      return $property;
    });
    return $item;
  }

}
