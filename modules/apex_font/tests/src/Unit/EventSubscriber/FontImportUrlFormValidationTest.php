<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_font\Unit\EventSubscriber;

use Drupal\apex_font\EventSubscriber\ThemeSettingsSubscriber;
use Drupal\apex_font\Service\Font\FontAttacherInterface;
use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The settings form now says why a bad import URL was not saved.
 *
 * THE DEFECT this closes: `font__import_url_1/2/3` had no
 * `#element_validate` at all, so `FontAttacher::attachImportFont()` was the
 * only thing that ever looked at the value -- and it just `continue`d past
 * a rejected one (`FontAttacher.php:340-342`). A builder who pasted a
 * non-Google-Fonts URL, or an http:// one, saved successfully, saw the URL
 * still sitting in the field, and nothing ever rendered, with no error
 * anywhere.
 *
 * `ThemeSettingsSubscriber::validateFontImportUrl()` now calls
 * `FontAttacherInterface::isAllowedFontImportUrl()` -- the SAME rule
 * `attachImportFont()` uses, not a second copy of the regex (proven by
 * `FontImportUrlAcceptanceTest`, which pins the rule itself against
 * `FontAttacher` directly).
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[CoversClass(ThemeSettingsSubscriber::class)]
#[Group('apex_font')]
final class FontImportUrlFormValidationTest extends TestCase {

  /**
   * Registers a stub `FontAttacherInterface` under its container id.
   *
   * The validator is a static Form API callback and cannot be constructor-
   * injected into (Form API caches `#element_validate` as a plain
   * callable); it resolves the service from the container instead, exactly
   * as `FieldValueReporter::validateCssClasses()` does in modules/apex for
   * the same reason.
   *
   * @param bool $allowed
   *   What `isAllowedFontImportUrl()` should return for any URL.
   */
  private function registerAttacher(bool $allowed): void {
    $attacher = $this->createMock(FontAttacherInterface::class);
    $attacher->method('isAllowedFontImportUrl')->willReturn($allowed);

    $container = new ContainerBuilder();
    $container->set(FontAttacherInterface::class, $attacher);
    \Drupal::setContainer($container);
  }

  /**
   * An empty value is left alone -- clearing the field is not an error.
   */
  public function testAnEmptyValueIsNotAnError(): void {
    $this->registerAttacher(FALSE);
    $element = ['#value' => '', '#title' => 'Import URL 1'];
    $formState = $this->createMock(FormStateInterface::class);
    $formState->expects(self::never())->method('setError');

    ThemeSettingsSubscriber::validateFontImportUrl($element, $formState);
  }

  /**
   * An allowed URL is not an error.
   */
  public function testAnAllowedUrlIsNotAnError(): void {
    $this->registerAttacher(TRUE);
    $element = [
      '#value' => 'https://fonts.googleapis.com/css2?family=Roboto',
      '#title' => 'Import URL 1',
    ];
    $formState = $this->createMock(FormStateInterface::class);
    $formState->expects(self::never())->method('setError');

    ThemeSettingsSubscriber::validateFontImportUrl($element, $formState);
  }

  /**
   * THE RED-PROOF CASE: a rejected URL sets a translatable form error.
   *
   * Before `#element_validate` was wired to any callback, no code path
   * could ever call `FormStateInterface::setError()` for this field --
   * this is the assertion that did not exist to fail.
   */
  public function testARejectedUrlSetsATranslatableError(): void {
    $this->registerAttacher(FALSE);
    $element = [
      '#value' => 'https://evil.example.com/x',
      '#title' => 'Import URL 1',
    ];
    $formState = $this->createMock(FormStateInterface::class);
    // Read the placeholders directly rather than casting to string:
    // TranslatableMarkup::__toString() resolves the 'string_translation'
    // service, which a plain ContainerBuilder here does not register.
    $formState->expects(self::once())
      ->method('setError')
      ->with(
        self::anything(),
        self::callback(static function ($message): bool {
          self::assertInstanceOf(TranslatableMarkup::class, $message);
          $arguments = $message->getArguments();
          self::assertSame('Import URL 1', $arguments['%name'] ?? NULL);
          self::assertSame(
            'https://evil.example.com/x',
            $arguments['%value'] ?? NULL,
          );
          return TRUE;
        }),
      );

    ThemeSettingsSubscriber::validateFontImportUrl($element, $formState);
  }

  /**
   * The message is one whole `t()` string.
   *
   * No backslash-escaped quote, no concatenation onto the translatable
   * string, no leading/trailing whitespace inside it: all three corrupt the
   * string catalogue, which nothing else would catch.
   */
  public function testTheErrorMessageIsOneWholeTranslatableString(): void {
    $this->registerAttacher(FALSE);
    $element = ['#value' => 'not-a-url', '#title' => 'Import URL 2'];
    $formState = $this->createMock(FormStateInterface::class);
    $captured = NULL;
    $formState->method('setError')->willReturnCallback(
      function ($element, $message) use (&$captured): void {
        $captured = $message;
      },
    );

    ThemeSettingsSubscriber::validateFontImportUrl($element, $formState);

    self::assertInstanceOf(TranslatableMarkup::class, $captured);
    $template = $captured->getUntranslatedString();
    self::assertSame(trim($template), $template, 'Leading/trailing '
      . 'whitespace inside the t() call.');
    self::assertStringNotContainsString('\\\'', $template, 'A '
      . 'backslash-escaped quote inside the t() call.');
  }

}
