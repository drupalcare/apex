# APEX AI

A bring-your-own-key gateway to Anthropic Claude and OpenAI for the
[APEX design system](https://www.drupal.org/project/apex).


## Table of contents

- Overview
- Requirements
- Installation
- Configuration
- Usage
- The contract
- Failure text
- Troubleshooting
- Changelog
- Maintainers
- License


## Overview

This module provides **no user-facing feature on its own**. It holds the API
key, the model list and the transport, and exposes one service. Other APEX
modules ask it whether a provider is configured and light up their AI options
when one is.

That is deliberate, and it is the answer to a bug: this module used to own the
color-scheme prompt, the color-scheme parser and the color-scheme form, and
therefore depended on `apex_schemes`. A module that depends on the thing it
augments cannot be uninstalled independently of it, and the consequence was
that no color scheme could be created at all without the AI module, on a page
whose own help text says no API keys are required.


## Requirements

<!-- APEX-DERIVED: requirements -->
- Drupal core `^11.3 || ^12`
- PHP 8.3+
- `apex:apex`
<!-- /APEX-DERIVED -->


## Installation

```bash
composer require drupal/apex
drush en apex_ai_gateway
```


## Configuration

`/admin/config/apex/ai-settings`: provider, model and API keys. Requires the
`administer apex ai` permission.

The [Key](https://www.drupal.org/project/key) module is **required** before a
provider can be configured. An API key is never stored in configuration by this
module, and there is no plain-text fallback: with Key absent the settings form
shows an error and stops. Install and enable it first.

**Data sent to the provider.** Prompts, images and site details that an APEX
feature sends for AI generation go to the provider you select, under that
provider's own terms and data policy. The settings form says so too.

<!-- APEX-DERIVED: settings -->
This module declares **5 settings** under `apex_ai_gateway.settings`. The full list with types, labels and defaults is `config/schema/apex_ai_gateway.schema.yml` — that file ships with the module and is the one source of truth for them.
<!-- /APEX-DERIVED -->


## Usage

There is nothing to place and nothing to theme. Key a provider on the
configuration page and the AI options in other APEX modules become available;
leave it unkeyed and those modules hide them rather than failing. `apex_schemes`
is the worked example. Its scheme-creation form offers an AI method only when
this gateway reports a keyed provider.

Developers integrating a new consumer want **The contract** below.


## The contract

One service, `apex_ai_gateway.gateway`, implementing
`\Drupal\apex_ai_gateway\Service\Gateway\AiGatewayInterface`:

```php
public function getAvailableProviders(): array;
public function isAvailable(?string $provider = NULL): bool;
public function getUnavailabilityReason(?string $provider = NULL): ?string;
public function getDefaultProvider(): string;
public function generate(
  string $systemPrompt,
  string $userPrompt,
  ?string $imagePath = NULL,
  ?string $provider = NULL,
): AiGatewayResult;
```

It is domain-free: it knows about keys, providers, models and cost, and
nothing about what you are generating.


### Consuming it

Inject it optionally, and hide your AI affordances when it does not resolve:

```yaml
my_module.my_service:
  class: Drupal\my_module\MyService
  arguments:
    - '@?apex_ai_gateway.gateway'
```

```php
public function __construct(
  private readonly ?AiGatewayInterface $gateway = NULL,
) {}
```

Do **not** add `apex:apex_ai_gateway` to your `dependencies:`. There is no
optional-dependency key in Drupal, and a hard dependency makes your module
uninstallable without this one. `@?` is the mechanism.

`apex_schemes` is the worked example: see its `AiColorService`, which builds
the color prompt, calls this gateway, and reads the reply back as regions.


### Cost control

The key is the site owner's and so is the bill, which decides both halves of
this:

- **Nothing shortens a prompt.** Sending a silently truncated prompt and then
  charging for the altered call is worse than the large call the owner chose.
  There is no prompt ceiling, and there is not going to be one.
- **At most 60 calls per hour per account**, on core's flood service. Enforced
  inside `ClaudeProvider` / `OpenAiProvider`, not in the gateway. The providers
  are what every consumer reaches, including one that injects them directly, so
  this is the only place the cap actually applies to everybody.
- **The default model is the cheapest band each vendor serves**
  (`claude-haiku-4-5`, `gpt-5.6-luna`). Choosing a cheap model is how cost is
  managed; editing the request is not.

A refused call throws `\RuntimeException` from the provider, which is what a
failed call already threw, so no caller needs new handling.


## Failure text

`AiGatewayResult::$error` is **log-only, never rendered**. A provider's own
message can carry a partially masked echo of the submitted key. OpenAI does
this on a 401, and a local failure can carry an absolute server path.


## Troubleshooting

**The AI option is missing from a form that should offer it.** Ask the gateway
why rather than guessing: `getUnavailabilityReason()` returns the specific
cause as a translated sentence. There are exactly two
(`ApiKeyManager::getUnavailabilityReason()`): the **Key module is not
installed**, or **no API key is configured for that provider**. It is the same
value the forms branch on, so it will not disagree with what you see.

**A call fails and the message is unhelpful.** That is deliberate.
`AiGatewayResult::$error` is log-only for the reason given above; check the
Drupal log for the provider's own message.

**Calls start being refused after heavy use.** The cap is **60 calls per hour
per account**, on core's flood service (`AiCallLimiter::MAX_CALLS` and
`::WINDOW`). It is enforced in `ClaudeProvider` and `OpenAiProvider`, **not in
the gateway**, deliberately, because the gateway is not what every consumer
reaches. `apex_builder_ai` injects the provider services directly, so a cap
living in the gateway would not have applied to it.


## Changelog

See [CHANGELOG.md](./CHANGELOG.md).


## Maintainers

- Alaa Haddad - [flashwebcenter](https://www.drupal.org/u/flashwebcenter)


## License

GPL-2.0-or-later. Part of the
[APEX design system](https://www.drupal.org/project/apex).
