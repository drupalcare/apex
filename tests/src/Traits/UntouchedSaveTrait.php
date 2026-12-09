<?php

declare(strict_types=1);

namespace Drupal\Tests\apex\Traits;

/**
 * Proves, for one module, that an untouched theme-settings save stores nothing.
 *
 * Every APEX field renders `stored ?? default` and core's ThemeSettingsForm
 * saves every rendered value, so without SettingsDefaultDropper one save
 * copies a module's defaults into apex_theme.settings. Each module adopting
 * the dropper proves it with these helpers (Plan A, batch B4 onward).
 *
 * The module's keys are cleared first, so the form shows only defaults. A key
 * stored afterwards is then a form default that differs from the schema's
 * default, which makes the check a form == schema drift pin as well.
 *
 * For a BrowserTestBase test class: it uses config(), rebuildAll(),
 * submitForm(), assertSession() and the test container.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
trait UntouchedSaveTrait {

  /**
   * The keys under a prefix that apex_theme.settings holds right now.
   *
   * Re-read on every call: a submit happens in the child site's request.
   *
   * @param string $prefix
   *   The settings-key prefix, e.g. 'a11y__'.
   *
   * @return list<string>
   *   Stored key names, sorted.
   */
  protected function storedKeysWithPrefix(string $prefix): array {
    $factory = $this->container->get('config.factory');
    $factory->reset('apex_theme.settings');

    $keys = [];
    $data = $factory->get('apex_theme.settings')->getRawData();
    foreach (array_keys($data) as $key) {
      // Recursive domain guard: config data.
      if (is_string($key) && str_starts_with($key, $prefix)) {
        $keys[] = $key;
      }
    }
    sort($keys);

    return $keys;
  }

  /**
   * Deletes every key under a prefix, so only the defaults answer.
   *
   * @param string $prefix
   *   The settings-key prefix.
   */
  protected function clearKeysWithPrefix(string $prefix): void {
    $config = $this->config('apex_theme.settings');
    foreach ($this->storedKeysWithPrefix($prefix) as $key) {
      $config->clear($key);
    }
    $config->save();
    $this->rebuildAll();

    // Control: the slate is clean, so a key found later was written now.
    $this->assertSame([], $this->storedKeysWithPrefix($prefix));
  }

  /**
   * Saves the form, already open and untouched, and asserts it stored nothing.
   *
   * @param string $prefix
   *   The settings-key prefix the module owns.
   * @param list<string> $controlFields
   *   Field names that must be on the form, so a section that failed to
   *   build cannot pass by storing nothing.
   */
  protected function assertUntouchedSaveStoresNothing(string $prefix, array $controlFields): void {
    // Control: at least one field is named, and each is on the form.
    $this->assertNotSame([], $controlFields);
    foreach ($controlFields as $field) {
      $this->assertSession()->fieldExists($field);
    }

    $this->submitForm([], 'Save configuration');
    // Control: a save that failed validation stores nothing either.
    $this->assertSession()
      ->pageTextContains('The configuration options have been saved.');

    $this->assertSame([], $this->storedKeysWithPrefix($prefix));
  }

}
