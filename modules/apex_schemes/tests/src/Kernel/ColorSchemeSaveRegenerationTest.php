<?php

declare(strict_types=1);

namespace Drupal\Tests\apex_schemes\Kernel;

use Drupal\apex_schemes\ColorSchemeInterface;
use Drupal\apex_schemes\Entity\ColorScheme;
use Drupal\apex_schemes\Form\ColorSchemeEditForm;
use Drupal\apex_schemes\GroundSet;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeColorGeneratorInterface;
use Drupal\apex_schemes\Service\SchemeEngine\SchemeGenerationResult;
use Drupal\Component\Utility\NestedArray;
use Drupal\Core\Ajax\AjaxResponse;
use Drupal\Core\Form\FormState;
use Drupal\Core\Form\FormStateInterface;
use Drupal\KernelTests\KernelTestBase;
use Drupal\Tests\apex_schemes\Kernel\Stub\FixedReplyAiGateway;
use Drupal\Tests\user\Traits\UserCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Pins when saving a custom scheme re-generates its region colors.
 *
 * The 32 region colors are an output of five inputs: the five palette
 * colors, harmony type, generation method, region background and page mode.
 * A save that changes any of them re-generates through the engine; a save
 * that changes none keeps every region color, hand edits included. An AI
 * scheme keeps the AI's five colors so it can be re-generated without a
 * second AI call; one saved before that has none, keeps its regions and says
 * so (owner rulings, docs/planning/briefs/SCHEME-RULES-BRIEF.md, Amendment 2).
 *
 * The form is submitted programmatically, through the real engine; the AI
 * transport is {@see FixedReplyAiGateway}, so no network is involved.
 *
 * @license SPDX-License-Identifier: GPL-2.0-or-later
 */
#[Group('apex_schemes')]
#[RunTestsInSeparateProcesses]
final class ColorSchemeSaveRegenerationTest extends KernelTestBase {

  use UserCreationTrait;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system',
    'file',
    'user',
    'apex',
    'apex_color',
    'apex_schemes',
    // Only so its gateway service exists to be replaced by the stub.
    'apex_ai_gateway',
  ];

  /**
   * The scheme every test starts from.
   */
  private const ID = 'harbor_blue';

  /**
   * The five colors the scheme starts with.
   *
   * @var array<string, string>
   */
  private const PALETTE = [
    'primary' => '#1d4ed8',
    'secondary' => '#0ea5e9',
    'accent' => '#f97316',
    'ink_light' => '#f8fafc',
    'ink_dark' => '#0f172a',
  ];

  /**
   * The hand-edited region color; no engine output is this exact value.
   */
  private const HAND_EDIT = '#123456';

  /**
   * The message a first save shows.
   */
  private const GENERATED = 'The region colors were generated from the scheme settings. Any hand-edited region colors were replaced.';

  /**
   * The five colors the stub AI replies with, as the model wrote them.
   *
   * @var array<string, string>
   */
  private const AI_REPLY = [
    'primary' => '#FF6F30',
    'secondary' => '#FF9A45',
    'accent' => '#FF3D00',
    'ink_light' => '#FFF4E1',
    'ink_dark' => '#2A2A2A',
  ];

  /**
   * The AI transport standing in for a provider.
   */
  private FixedReplyAiGateway $gateway;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installConfig(['apex']);
    $this->installEntitySchema('user');

    // Before anything asks for the AI color service, which takes the
    // gateway once, at construction.
    $this->gateway = new FixedReplyAiGateway();
    $this->container->set('apex_ai_gateway.gateway', $this->gateway);
  }

  /**
   * A save that changes no input keeps a hand-edited region color.
   */
  public function testUnchangedInputsKeepAHandEditedColor(): void {
    $this->createScheme();

    $this->submit($this->load(), $this->inputs() + [
      'region' => self::HAND_EDIT,
    ]);

    $scheme = $this->load();
    self::assertSame(self::HAND_EDIT, $this->regionBackground($scheme));
    self::assertNotContains(
      'The region colors were re-generated from the new settings. Any hand-edited region colors were replaced.',
      $this->statusMessages(),
    );
  }

  /**
   * One changed input per case.
   *
   * @return array<string, array{string, string}>
   *   The input key and its new value.
   */
  public static function changedInputs(): array {
    return [
      'five colors' => ['primary', '#aa3300'],
      'harmony type' => ['harmony_type', 'triadic'],
      'generation method' => ['generation_method', 'ai'],
      'region background' => ['ground_set', GroundSet::Tinted->value],
      'page mode' => ['scheme_mode', 'dark'],
    ];
  }

  /**
   * A save that changes any input re-generates through the engine.
   */
  #[DataProvider('changedInputs')]
  public function testAChangedInputRegenerates(string $key, string $value): void {
    $this->createScheme();
    $before = $this->load();

    // Control: the starting value really differs from the changed one, so
    // the case changes what it says it changes.
    self::assertNotSame($value, $this->inputs()[$key] ?? NULL);

    $inputs = [$key => $value] + $this->inputs();
    $this->submit($before, $inputs + ['region' => self::HAND_EDIT]);

    $scheme = $this->load();
    self::assertNotSame(
      self::HAND_EDIT,
      $this->regionBackground($scheme),
      sprintf('Changing %s kept the hand-edited region color.', $key),
    );

    $palette = array_intersect_key($inputs, self::PALETTE);
    self::assertSame(
      $this->engineBackground($palette, $inputs['scheme_mode'], $inputs['ground_set']),
      $this->regionBackground($scheme),
      sprintf('Changing %s did not store the engine output.', $key),
    );
    self::assertContains(
      'The region colors were re-generated from the new settings. Any hand-edited region colors were replaced.',
      $this->statusMessages(),
    );
  }

  /**
   * An AI result carries the five colors and an AI save stores them.
   */
  public function testAnAiSaveStoresTheFiveColors(): void {
    $reply = self::AI_REPLY;
    $this->gateway->setReply((string) json_encode([
      'palette' => $reply,
      'mode' => 'mixed',
    ]));

    $result = $this->container->get('apex_schemes.ai_color_service')
      ->generateFromPrompt('A warm sunset', 'mixed', 'stub', GroundSet::Neutral);

    self::assertTrue($result->success);
    self::assertSame(array_map('strtolower', $reply), $result->palette);

    // The form writes those five into the five fields; the save keeps them.
    $this->submit(ColorScheme::create(), [
      'generation_method' => 'ai',
    ] + $result->palette + $this->inputs());

    self::assertSame($result->palette, $this->load()->getEnginePalette());
  }

  /**
   * An AI scheme saved with no five colors keeps its regions and says so.
   */
  public function testAnOldAiSchemeWithoutColorsKeepsItsRegions(): void {
    $this->createScheme(['generation_method' => 'ai']);
    $old = $this->load();
    // As every AI scheme was saved before its five colors were kept.
    $old->setEnginePalette([])->save();
    $regionsBefore = $this->load()->getRegions();

    // The five fields render the form's defaults when nothing is stored.
    $defaults = (new \ReflectionClassConstant(
      ColorSchemeEditForm::class,
      'PALETTE_DEFAULTS',
    ))->getValue();
    self::assertIsArray($defaults);

    $this->submit($this->load(), [
      'generation_method' => 'ai',
      'scheme_mode' => 'dark',
    ] + $defaults + $this->inputs());

    $scheme = $this->load();
    self::assertSame('dark', $scheme->getSchemeMode());
    self::assertSame([], $scheme->getEnginePalette());
    self::assertSame($regionsBefore, $scheme->getRegions());
    self::assertContains(
      'This AI scheme was saved before its five colors were kept, so its region colors cannot follow a change of page mode or region background. Run AI generation again to keep its five colors.',
      $this->messages('warning'),
    );
  }

  /**
   * The AI button writes the AI's five colors into the five fields.
   *
   * That is how they reach the save. The messages are sent with the
   * response, as an Ajax callback returning a response gets none from core.
   */
  public function testTheAiButtonWritesTheFiveColorsIntoTheFields(): void {
    $this->setUpCurrentUser([], ['use ai color generation']);
    $this->gateway->setReply((string) json_encode([
      'palette' => self::AI_REPLY,
      'mode' => 'mixed',
    ]));

    $formObject = $this->container->get('entity_type.manager')
      ->getFormObject('color_scheme', 'add')
      ->setEntity(ColorScheme::create());
    $formState = new FormState();
    $form = $this->container->get('form_builder')
      ->buildForm($formObject, $formState);
    $formState->setValues([
      'basic' => [
        'scheme_mode' => 'mixed',
        'ground_set' => GroundSet::Neutral->value,
      ],
      'generation_section' => [
        'ai_wrapper' => [
          'ai_provider' => 'stub',
          'prompt_tab' => ['ai_prompt' => 'A warm sunset'],
        ],
      ],
    ]);

    $response = $formObject->ajaxGenerateFromPrompt($form, $formState);
    self::assertInstanceOf(AjaxResponse::class, $response);

    $grid = $form['generation_section']['palette_wrapper']['engine_palette']['grid'];
    foreach (self::AI_REPLY as $role => $hex) {
      self::assertSame(
        strtolower($hex),
        $grid[$role]['#value'] ?? NULL,
        sprintf('The AI color for %s did not reach its field.', $role),
      );
    }

    $messages = '';
    foreach ($response->getCommands() as $command) {
      if (
        ($command['command'] ?? '') === 'insert'
        && ($command['method'] ?? '') === 'prepend'
        && ($command['selector'] ?? '') === '#regions-wrapper'
      ) {
        $messages .= (string) $command['data'];
      }
    }
    self::assertStringContainsString('Colors generated by AI.', $messages);
  }

  /**
   * A machine name may start with a digit; the engine template must not care.
   */
  public function testADigitFirstMachineNameSaves(): void {
    $this->submit(ColorScheme::create(), $this->inputs(), '2026_spring');

    // The id is only on the entity from the second save on, so it is an edit
    // that changes an input which reaches the engine with it.
    $this->submit(
      $this->load('2026_spring'),
      ['scheme_mode' => 'dark'] + $this->inputs(),
      '2026_spring',
    );

    self::assertSame(
      $this->engineBackground(self::PALETTE, 'dark', GroundSet::Neutral->value),
      $this->regionBackground($this->load('2026_spring')),
    );
  }

  /**
   * An engine failure refuses the save and changes nothing.
   */
  public function testAnEngineFailureRefusesTheSaveAndKeepsEverything(): void {
    $this->createScheme();
    $before = $this->load();

    $this->container->set(
      'apex_schemes.scheme_generator',
      new class implements SchemeColorGeneratorInterface {

        /**
         * {@inheritdoc}
         */
        public function generate(
          array $template,
          string $mode = 'mixed',
          GroundSet $groundSet = GroundSet::DEFAULT,
        ): SchemeGenerationResult {
          return SchemeGenerationResult::failure(['engine refused']);
        }

        /**
         * {@inheritdoc}
         */
        public function contrastPairs(): array {
          return [];
        }

      },
    );

    $formState = $this->submit(
      $this->load(),
      ['scheme_mode' => 'dark', 'region' => self::HAND_EDIT] + $this->inputs(),
      expectValid: FALSE,
    );

    self::assertContains(
      'Scheme generation failed, so nothing was saved: engine refused',
      array_map('strval', $formState->getErrors()),
    );
    $after = $this->load();
    self::assertSame('mixed', $after->getSchemeMode());
    self::assertSame($before->getRegions(), $after->getRegions());
  }

  /**
   * The inputs the scheme starts from.
   *
   * @return array<string, string>
   *   Input key => value.
   */
  private function inputs(): array {
    return self::PALETTE + [
      'harmony_type' => 'complementary',
      'generation_method' => 'scheme_engine',
      'ground_set' => GroundSet::Neutral->value,
      'scheme_mode' => 'mixed',
    ];
  }

  /**
   * Creates the starting scheme through the form's first save.
   *
   * @param array<string, string> $overrides
   *   Inputs to change from ::inputs().
   */
  private function createScheme(array $overrides = []): void {
    $inputs = $overrides + $this->inputs();
    $this->submit(ColorScheme::create(), $inputs + ['region' => self::HAND_EDIT]);

    // A first save always generates, so the stored color is the engine's,
    // and says so.
    self::assertSame(
      $this->engineBackground(
        array_intersect_key($inputs, self::PALETTE),
        $inputs['scheme_mode'],
        $inputs['ground_set'],
      ),
      $this->regionBackground($this->load()),
    );
    self::assertContains(self::GENERATED, $this->statusMessages());
    $this->container->get('messenger')->deleteAll();
  }

  /**
   * Submits the scheme form with Save.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $entity
   *   The scheme, new or loaded.
   * @param array<string, string> $inputs
   *   Input key => value; `region` sets the apex_page background field.
   * @param string $id
   *   The machine name a new scheme is given.
   * @param bool $expectValid
   *   Whether the save must be accepted.
   *
   * @return \Drupal\Core\Form\FormStateInterface
   *   The submitted form state.
   */
  private function submit(
    ColorSchemeInterface $entity,
    array $inputs,
    string $id = self::ID,
    bool $expectValid = TRUE,
  ): FormStateInterface {
    $values = [
      'basic' => [
        'id' => $id,
        'label' => 'Harbor Blue',
        'generation_method' => $inputs['generation_method'],
        'scheme_mode' => $inputs['scheme_mode'],
        'ground_set' => $inputs['ground_set'],
      ],
      'generation_section' => [
        'palette_wrapper' => [
          'harmony_type' => $inputs['harmony_type'],
          'engine_palette' => array_intersect_key($inputs, self::PALETTE),
        ],
        'ai_wrapper' => ['ai_provider' => 'stub'],
      ],
      'op' => 'Save',
    ];
    if (isset($inputs['region'])) {
      NestedArray::setValue(
        $values,
        [...$this->regionPath(), 'background'],
        $inputs['region'],
      );
    }

    $formObject = $this->container->get('entity_type.manager')
      ->getFormObject('color_scheme', $entity->isNew() ? 'add' : 'edit')
      ->setEntity($entity);
    $formState = (new FormState())->setValues($values);
    $this->container->get('form_builder')->submitForm($formObject, $formState);

    if ($expectValid) {
      self::assertSame(
        [],
        array_map('strval', $formState->getErrors()),
        'The save was refused.',
      );
    }

    return $formState;
  }

  /**
   * The form path of the apex_page region's color fields.
   *
   * @return list<string>
   *   The parents, ending at `colors`.
   */
  private function regionPath(): array {
    $form = $this->container->get('entity_type.manager')
      ->getFormObject('color_scheme', 'add')
      ->setEntity(ColorScheme::create())
      ->buildForm([], new FormState());

    foreach ($form['regions_section']['regions'] as $group => $regions) {
      if (is_string($group) && isset($regions['apex_page']['colors'])) {
        return ['regions_section', 'regions', $group, 'apex_page', 'colors'];
      }
    }
    self::fail('The form has no apex_page region.');
  }

  /**
   * Loads the scheme fresh from storage.
   *
   * @param string $id
   *   The machine name.
   *
   * @return \Drupal\apex_schemes\ColorSchemeInterface
   *   The scheme.
   */
  private function load(string $id = self::ID): ColorSchemeInterface {
    $scheme = $this->container->get('entity_type.manager')
      ->getStorage('color_scheme')
      ->loadUnchanged($id);
    self::assertInstanceOf(ColorSchemeInterface::class, $scheme);

    return $scheme;
  }

  /**
   * The stored apex_page background.
   *
   * @param \Drupal\apex_schemes\ColorSchemeInterface $scheme
   *   The scheme.
   *
   * @return string|null
   *   The color, or NULL when none is stored.
   */
  private function regionBackground(ColorSchemeInterface $scheme): ?string {
    $value = $scheme->getRegions()['apex_page']['background'] ?? NULL;

    return is_string($value) ? strtolower($value) : NULL;
  }

  /**
   * The engine's apex_page background for a set of inputs.
   *
   * @param array<string, string> $palette
   *   Role => hex.
   * @param string $mode
   *   The page mode.
   * @param string $groundSet
   *   The ground set value.
   *
   * @return string
   *   The color.
   */
  private function engineBackground(
    array $palette,
    string $mode,
    string $groundSet,
  ): string {
    $result = $this->container->get('apex_schemes.scheme_generator')->generate(
      ColorSchemeEditForm::buildEngineTemplate(NULL, NULL, $palette),
      $mode,
      GroundSet::from($groundSet),
    );
    self::assertTrue($result->success);

    return strtolower((string) $result->scheme['apex_page']['background']);
  }

  /**
   * The status messages set so far.
   *
   * @return list<string>
   *   The messages.
   */
  private function statusMessages(): array {
    return $this->messages('status');
  }

  /**
   * The messages of one type set so far.
   *
   * @param string $type
   *   The message type.
   *
   * @return list<string>
   *   The messages.
   */
  private function messages(string $type): array {
    return array_values(array_map(
      'strval',
      $this->container->get('messenger')->messagesByType($type),
    ));
  }

}
