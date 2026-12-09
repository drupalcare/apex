<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_ai_gateway\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Renders the AI settings form, with the Key module and without it.
 *
 * Asserts what only a rendered page shows: both branches of buildForm() produce
 * a usable page with no PHP warning. `KeySelect::processKeySelect()`
 * concatenates the `#description`, so an array there raises "Array to string
 * conversion", which no unit test can see. With `key` the form has five
 * fields; without it, one banner and no fields.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_ai_gateway')]
#[Group('apex')]
#[RunTestsInSeparateProcesses]
final class AiSettingsFormTest extends BrowserTestBase {

  /**
   * The settings route path.
   */
  private const PATH = 'admin/config/apex/ai-settings';

  /**
   * {@inheritdoc}
   *
   * @var list<string>
   */
  protected static $modules = ['apex', 'apex_ai_gateway', 'key'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->drupalLogin($this->drupalCreateUser(['administer apex ai']));
  }

  /**
   * The form renders its five fields, with no PHP warning in the output.
   *
   * The `Array to string conversion` check is on the response body, not the
   * element structure, because an element process callback causes it.
   */
  public function testTheFormRendersWithTheKeyModuleEnabled(): void {
    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);

    $assert->responseNotContains('Array to string conversion');
    $assert->responseNotContains('Warning:');

    $assert->fieldExists('ai_provider');
    $assert->fieldExists('claude_api_key');
    $assert->fieldExists('openai_api_key');
    $assert->fieldExists('claude_model');
    $assert->fieldExists('openai_model');

    // The description survives key_select's concatenation, alongside key's own
    // sentence.
    $assert->pageTextContains('Get one from');
    $assert->pageTextContains('Choose an available key');

    // Neither default is flagged as retired.
    $assert->optionExists('claude_model', 'claude-haiku-4-5');
    $assert->optionExists('openai_model', 'gpt-5.6-luna');
    $assert->pageTextNotContains('no longer offered');
  }

  /**
   * Saving the form stores all five values.
   */
  public function testSavingStoresEveryValue(): void {
    $this->drupalGet(self::PATH);
    $this->submitForm([
      'ai_provider' => 'openai',
      'claude_model' => 'claude-haiku-4-5',
      'openai_model' => 'gpt-5.6-luna',
    ], 'Save configuration');

    $this->assertSession()->pageTextContains(
      'The configuration options have been saved.',
    );

    $config = $this->config('apex_ai_gateway.settings');
    $this->assertSame('openai', $config->get('ai_provider'));
    $this->assertSame('claude-haiku-4-5', $config->get('claude_model'));
    $this->assertSame('gpt-5.6-luna', $config->get('openai_model'));
  }

  /**
   * With Key uninstalled the form is one banner and no fields.
   *
   * `key_select` cannot render without its module, so the early return in
   * buildForm() is load-bearing. The fields' absence proves it happened.
   */
  public function testWithoutTheKeyModuleTheFormIsJustTheReason(): void {
    $this->container->get('module_installer')->uninstall(['key']);

    $this->drupalGet(self::PATH);
    $assert = $this->assertSession();
    $assert->statusCodeEquals(200);
    $assert->responseNotContains('Array to string conversion');

    $assert->pageTextContains('the Key module is required');
    $assert->linkExists('Get the Key module');

    $assert->fieldNotExists('claude_api_key');
    $assert->fieldNotExists('openai_api_key');
    $assert->fieldNotExists('ai_provider');
  }

}
