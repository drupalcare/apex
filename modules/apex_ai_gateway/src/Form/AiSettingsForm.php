<?php

declare(strict_types=1);

namespace Drupal\apex_ai_gateway\Form;

use Drupal\apex_ai_gateway\AiDefaults;
use Drupal\apex_ai_gateway\Service\Catalog\ModelCatalogInterface;
use Drupal\apex_ai_gateway\Service\Key\ApiKeyManagerInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for configuring AI color generation settings.
 *
 * Allows administrators to configure API keys for Claude and OpenAI,
 * and select which provider APEX features use.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
  */
final class AiSettingsForm extends ConfigFormBase {

  /**
   * Constructs an AiSettingsForm object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $configFactory
   *   The config factory.
   * @param \Drupal\Core\Config\TypedConfigManagerInterface $typedConfigManager
   *   The typed config manager.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $moduleHandler
   *   The module handler.
   * @param \Drupal\apex_ai_gateway\Service\Catalog\ModelCatalogInterface $modelCatalog
   *   Supplies each provider's current model list.
   */
  public function __construct(
    ConfigFactoryInterface $configFactory,
    TypedConfigManagerInterface $typedConfigManager,
    private readonly ModuleHandlerInterface $moduleHandler,
    private readonly ModelCatalogInterface $modelCatalog,
  ) {
    parent::__construct($configFactory, $typedConfigManager);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('module_handler'),
      $container->get(ModelCatalogInterface::class),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return list<string>
   *   The config object this form edits.
   */
  protected function getEditableConfigNames(): array {
    return ['apex_ai_gateway.settings'];
  }

  /**
   * Keeps a stored model selectable even once the vendor stops listing it.
   *
   * A select whose '#default_value' is absent from '#options' fails
   * validation, so a saved model the vendor no longer lists is kept and
   * flagged.
   *
   * @param array<string, string> $options
   *   Options from the catalog.
   * @param string|null $stored
   *   The currently saved model id.
   *
   * @return array<string, string>
   *   Options guaranteed to contain the stored value.
   */
  private function withStoredModel(array $options, ?string $stored): array {
    if ($stored === NULL || $stored === '' || isset($options[$stored])) {
      return $options;
    }

    return $options + [
      $stored => (string) $this->t('@model (no longer offered — pick a replacement)', [
        '@model' => $stored,
      ]),
    ];
  }

  /**
   * Builds the description shown under an API-key select.
   *
   * Must return a string-compatible value, not a render array:
   * `KeySelect::processKeySelect()` concatenates `$key_description . ' ' .
   * $original_description`, so an array `#description` raises "Array to string
   * conversion". The model selects are core's `select` and can take an array.
   *
   * The link is a `@placeholder` carrying a GeneratedLink, so no markup sits in
   * the translatable string. No "Manage keys" link: `key_select` adds its own.
   *
   * @param string $consoleUrl
   *   Where the vendor issues keys.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $consoleText
   *   Translated link text naming that page.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup|null $note
   *   A vendor-specific caveat, or NULL.
   *
   * @return \Drupal\Core\StringTranslation\TranslatableMarkup
   *   The description.
   */
  private function apiKeyDescription(
    string $consoleUrl,
    TranslatableMarkup $consoleText,
    ?TranslatableMarkup $note = NULL,
  ): TranslatableMarkup {
    $link = Link::fromTextAndUrl(
      $consoleText,
      Url::fromUri($consoleUrl, [
        'attributes' => ['target' => '_blank', 'rel' => 'noopener'],
      ]),
    )->toString();

    if ($note === NULL) {
      return $this->t('Get one from @link.', ['@link' => $link]);
    }

    return $this->t('Get one from @link. @note', [
      '@link' => $link,
      '@note' => $note,
    ]);
  }

  /**
   * Builds the description shown under a model select.
   *
   * The link is a render-array element rather than markup inside t(): the
   * translatable sentences carry no HTML, so a translator sees prose and the
   * renderer still escapes them.
   *
   * @param string $pricingUrl
   *   The vendor's pricing page.
   * @param \Drupal\Core\StringTranslation\TranslatableMarkup $linkText
   *   Translated link text naming the vendor.
   *
   * @return array<string, mixed>
   *   A render array.
   */
  private function modelListDescription(
    string $pricingUrl,
    TranslatableMarkup $linkText,
  ): array {
    return [
      '#type' => 'inline_template',
      '#template' => '<p>{{ live }}</p><p>{{ tier }} <a href="{{ url }}" target="_blank" rel="noopener">{{ link_text }}</a></p>',
      '#context' => [
        'live' => $this->t('This list is read live from the vendor, so a new model appears here on release and a retired one disappears on its own.'),
        'tier' => $this->t('The band in brackets is a relative cost tier, not a price. For exact per-token figures see'),
        'url' => $pricingUrl,
        'link_text' => $linkText,
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'apex_ai_gateway_settings_form';
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   The form structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   *
   * @return array<string, mixed>
   *   The built form.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('apex_ai_gateway.settings');

    // Check if Key module is available - required for secure API key storage.
    $keyModuleAvailable = $this->moduleHandler->moduleExists('key');

    if (!$keyModuleAvailable) {
      $form['key_module_warning'] = [
        '#type' => 'inline_template',
        '#template' => '<div class="messages messages--error"><p>{{ why }}</p><p><a href="{{ url }}" target="_blank" rel="noopener">{{ link_text }}</a></p></div>',
        '#context' => [
          'why' => $this->t('An API key is never stored in configuration by this module, so the Key module is required before a provider can be configured. Install and enable it, then return here.'),
          'url' => 'https://www.drupal.org/project/key',
          'link_text' => $this->t('Get the Key module'),
        ],
      ];
      return $form;
    }

    $form['privacy'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->t("Prompts, images and site details that an APEX feature sends for AI generation go to the provider selected below, under that provider's own terms and data policy."),
    ];

    $form['provider'] = [
      '#type' => 'details',
      '#title' => $this->t('AI Provider'),
      '#open' => TRUE,
    ];

    $form['provider']['ai_provider'] = [
      '#type' => 'radios',
      '#title' => $this->t('Select AI Provider'),
      '#options' => [
        'claude' => $this->t('Claude (Anthropic)'),
        'openai' => $this->t('OpenAI'),
      ],
      '#default_value' => $config->get('ai_provider') ?? AiDefaults::PROVIDER,
      '#description' => $this->t('Select which AI provider to use for color scheme generation.'),
    ];

    // OpenAI settings.
    $form['openai'] = [
      '#type' => 'details',
      '#title' => $this->t('OpenAI'),
      '#open' => TRUE,
    ];

    $form['openai']['openai_api_key'] = [
      '#type' => 'key_select',
      '#title' => $this->t('API Key'),
      '#default_value' => $config->get('openai_api_key') ?? '',
      '#description' => $this->apiKeyDescription(
        'https://platform.openai.com/api-keys',
        $this->t('Create an OpenAI API key'),
        $this->t('Project keys (sk-proj-…) are very long, so paste rather than retype them.'),
      ),
    ];

    $form['openai']['openai_model'] = [
      '#type' => 'select',
      '#title' => $this->t('Model'),
      '#options' => $this->withStoredModel(
        $this->modelCatalog->getModelOptions(
          ApiKeyManagerInterface::PROVIDER_OPENAI,
        ),
        $config->get('openai_model') ?? AiDefaults::OPENAI_MODEL,
      ),
      '#default_value' => $config->get('openai_model') ?? AiDefaults::OPENAI_MODEL,
      '#description' => $this->modelListDescription(
        'https://platform.openai.com/pricing',
        $this->t('OpenAI pricing'),
      ),
    ];

    // Claude settings.
    $form['claude'] = [
      '#type' => 'details',
      '#title' => $this->t('Claude (Anthropic)'),
      '#open' => TRUE,
    ];

    $form['claude']['claude_api_key'] = [
      '#type' => 'key_select',
      '#title' => $this->t('API Key'),
      '#default_value' => $config->get('claude_api_key') ?? '',
      '#description' => $this->apiKeyDescription(
        'https://console.anthropic.com/',
        $this->t('Create a Claude API key'),
      ),
    ];

    $form['claude']['claude_model'] = [
      '#type' => 'select',
      '#title' => $this->t('Model'),
      '#options' => $this->withStoredModel(
        $this->modelCatalog->getModelOptions(
          ApiKeyManagerInterface::PROVIDER_CLAUDE,
        ),
        $config->get('claude_model') ?? AiDefaults::CLAUDE_MODEL,
      ),
      '#default_value' => $config->get('claude_model') ?? AiDefaults::CLAUDE_MODEL,
      '#description' => $this->modelListDescription(
        'https://platform.claude.com/docs/en/pricing',
        $this->t('Anthropic pricing'),
      ),
    ];

    $form['info'] = [
      '#type' => 'details',
      '#title' => $this->t('Information'),
      '#open' => FALSE,
    ];

    // Each sentence is its own t(), and the links are context, so translators
    // see prose without markup.
    $form['info']['help'] = [
      '#type' => 'inline_template',
      '#template' => <<<'TWIG'
        <h4>{{ keys_heading }}</h4>
        <ul>
          <li><a href="{{ claude_url }}" target="_blank" rel="noopener">{{ claude_text }}</a></li>
          <li><a href="{{ openai_url }}" target="_blank" rel="noopener">{{ openai_text }}</a></li>
        </ul>
        <h4>{{ cost_heading }}</h4>
        <p>{{ cost_billing }}</p>
        <p>{{ cost_defaults }}</p>
        <p>{{ cost_prompt }}</p>
        TWIG,
      '#context' => [
        'keys_heading' => $this->t('Getting an API key'),
        'claude_url' => 'https://console.anthropic.com/',
        'claude_text' => $this->t('Claude — console.anthropic.com'),
        'openai_url' => 'https://platform.openai.com/api-keys',
        'openai_text' => $this->t('OpenAI — platform.openai.com'),
        'cost_heading' => $this->t('What this costs, and who decides'),
        'cost_billing' => $this->t('The key is yours, so every request made through it is billed to you by the vendor, not by this module. There is no metering here and no hosted service in between.'),
        'cost_defaults' => $this->t('Both defaults are the cheapest model each vendor serves, and there is a ceiling of 60 requests an hour per user account as a guard against a runaway loop.'),
        'cost_prompt' => $this->t('Your prompt is sent exactly as you wrote it. This module does not shorten it to save money on your behalf.'),
      ],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   An associative array containing the structure of the form.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The current state of the form.
   *
   * @param-out array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('apex_ai_gateway.settings')
      ->set('ai_provider', $form_state->getValue('ai_provider'))
      ->set('claude_api_key', $form_state->getValue('claude_api_key'))
      ->set('claude_model', $form_state->getValue('claude_model'))
      ->set('openai_api_key', $form_state->getValue('openai_api_key'))
      ->set('openai_model', $form_state->getValue('openai_model'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
