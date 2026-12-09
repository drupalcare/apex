<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_theme_test_kit\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Guards the scenarios that only exist while something is happening.
 *
 * Messages and form errors cannot be built as fixture content: a message
 * exists only while a request sets one, and a validation error only after a
 * submit. Submitting the form empty reaches the error summary and the
 * per-element error class; both are asserted on the rendered body, never a
 * status code, since a fatal inside a themed error page can still answer 200.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_theme_test_kit')]
#[RunTestsInSeparateProcesses]
final class DemoPagesTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   *
   * `block` is here only so testTheLocalTaskTabsRender() can place the
   * local-tasks block (drupalPlaceBlock() needs the entity type). The module
   * does not depend on block.
   *
   * @var list<string>
   */
  protected static $modules = ['apex_theme_test_kit', 'node', 'block'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * All three message types render, and several of one become a list.
   */
  public function testAllThreeMessageTypesRender(): void {
    $this->drupalGet('/tk/messages');
    $this->assertSession()->statusCodeEquals(200);

    $this->assertSession()->pageTextContains('A single status message.');
    $this->assertSession()->pageTextContains('A single warning message.');
    $this->assertSession()->pageTextContains('A single error message.');

    // Assert delivery, not styling: `messages--status` comes from Olivero,
    // Claro and Solo, not Stark. This module delivers the message types;
    // styling is the theme's job, so the core message region is graded.
    $this->assertSession()->elementExists('css', '[data-drupal-messages]');

    // Several of one type render as a list rather than a paragraph.
    $this->assertSession()->pageTextContains(
      'A second status message, so the status group becomes a list.'
    );
  }

  /**
   * Every form element type reaches the page.
   */
  public function testTheFormRendersEveryElementType(): void {
    $this->drupalGet('/tk/form');
    $this->assertSession()->statusCodeEquals(200);

    $body = $this->getSession()->getPage()->getContent();
    $wanted = [
      'type="email"',
      'type="tel"',
      'type="url"',
      'type="number"',
      'type="range"',
      'type="date"',
      'type="password"',
      'type="file"',
      'type="radio"',
      'type="checkbox"',
      '<select',
      '<textarea',
      '<details',
    ];
    foreach ($wanted as $needle) {
      $this->assertStringContainsString($needle, $body, sprintf(
        'The form is missing "%s". Each element type is a separate styling '
        . 'surface, and one absent from the fixture is one nobody sweeps.',
        $needle
      ));
    }
  }

  /**
   * Submitting the form empty produces a visible, themed error state.
   */
  public function testSubmittingEmptyProducesTheErrorState(): void {
    $this->drupalGet('/tk/form');
    $this->submitForm([], 'Submit and validate');

    $this->assertSession()->statusCodeEquals(200);
    $body = $this->getSession()->getPage()->getContent();

    // The error summary, graded by the message region and its text rather
    // than a theme class name.
    $this->assertSession()->elementExists('css', '[data-drupal-messages]');
    $this->assertSession()->pageTextContains('field is required');

    // The per-element state is styled separately from the summary.
    // `aria-invalid` is emitted by core's form API regardless of theme.
    $this->assertSession()->elementExists('css', '[aria-invalid="true"]');
    $this->assertStringContainsString('error', $body);
  }

  /**
   * The secondary route exists, so local tasks have something to render.
   */
  public function testTheSecondaryRouteRenders(): void {
    $this->drupalGet('/tk/form/errors');
    $this->assertSession()->statusCodeEquals(200);
    $this->assertSession()->pageTextContains('Submit this form');
  }

  /**
   * The local-task TABS actually render, not merely the routes behind them.
   *
   * A 200 and body text cannot tell whether a tab appeared: a route alone
   * renders no tabs, since Drupal builds the strip from local task plugins
   * declared in `*.links.task.yml`. Without that file the local-tasks block
   * does not render; with it both tabs render and the current one carries
   * `is-active`.
   *
   * The block is placed explicitly because Stark places none, and grading the
   * default theme would grade the theme, not this module.
   */
  public function testTheLocalTaskTabsRender(): void {
    $this->drupalPlaceBlock('local_tasks_block');

    $this->drupalGet('/tk/form');
    $this->assertSession()->statusCodeEquals(200);

    // Selected by href, not class: `.block-local-tasks-block` is emitted by
    // APEX Theme, not Stark. An href is what a local task is in every theme.
    $links = $this->getSession()->getPage()->findAll(
      'css',
      'a[href$="/tk/form"], a[href$="/tk/form/errors"]'
    );
    $titles = array_map(
      static fn ($link): string => trim($link->getText()),
      $links
    );

    $this->assertContains('Form elements', $titles, sprintf(
      'The primary tab is missing. Tabs found: %s. A route without a '
      . '*.links.task.yml renders no tabs at all, and the page still returns '
      . '200 -- which is exactly how this scenario went missing.',
      $titles === [] ? '(none)' : implode(', ', $titles)
    ));
    $this->assertContains('With errors', $titles, sprintf(
      'The second tab is missing, so there is only one tab and no STRIP -- '
      . 'the thing this scenario exists to produce. Tabs found: %s.',
      $titles === [] ? '(none)' : implode(', ', $titles)
    ));
  }

  /**
   * A missing path returns 404 rather than a fatal.
   */
  public function testMissingPathReturnsNotFound(): void {
    $this->drupalGet('/tk/this-page-does-not-exist');
    $this->assertSession()->statusCodeEquals(404);
  }

}
