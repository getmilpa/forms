<?php

/**
 * This file is part of milpa/forms — opt-in web form binding, CSRF, and localized validation over Operation schemas.
 *
 * (c) Rodrigo Vicente - TeamX Agency — https://teamx.agency <hola@teamx.agency>
 *
 * @license Apache-2.0
 *
 * @link    https://github.com/getmilpa/forms
 */

declare(strict_types=1);

namespace Milpa\Forms\Tests;

use Milpa\Command\Effect\EffectProfile;
use Milpa\Command\Operation;
use Milpa\Forms\FieldOption;
use Milpa\Forms\FormHtmlRenderer;
use Milpa\Forms\OperationFormBinder;
use Milpa\Forms\OperationFormHandler;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Mutable recorder for governed executor invocations during handler tests.
 */
final class DynamicFieldOptionsRecorder
{
    /** @var array<string, mixed>|null */
    public ?array $last = null;
}

/**
 * Dynamic `(value, label, disabled)` field options: rendering, allowlist validation, and PSR-15 handling.
 */
final class DynamicFieldOptionsTest extends TestCase
{
    public function testRendersDynamicValueLabelOptionsWithSelectedAndDisabledState(): void
    {
        $operation = $this->academyOperation();
        $options = $this->academyOptions();
        $bound = (new OperationFormBinder())->initialView(
            $operation,
            ['academy_id' => 12, 'coach_id' => ''],
            fieldOptions: $options,
        );
        $html = (new FormHtmlRenderer())->render($bound, '/enroll');

        self::assertSame($options, $bound->fieldOptions);
        self::assertStringContainsString('<select id="field_academy_id" name="academy_id" required>', $html);
        self::assertStringContainsString('<option value="12" selected>North Academy</option>', $html);
        self::assertStringContainsString('<option value="34">South Academy</option>', $html);
        self::assertStringContainsString('<option value="56" disabled>Closed Academy</option>', $html);
        self::assertStringContainsString('<select id="field_coach_id" name="coach_id">', $html);
        self::assertStringContainsString('<option value="c-1">Coach Ada</option>', $html);
        self::assertStringNotContainsString('>12</option>', $html);
    }

    public function testOmittingFieldOptionsKeepsStaticEnumSelectRenderingUnchanged(): void
    {
        $operation = new Operation(
            name: 'tickets:create',
            description: 'Create a support ticket',
            handler: static fn (array $input): array => $input,
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'priority' => ['type' => 'string', 'description' => 'Priority', 'enum' => ['low', 'high']],
                ],
                'required' => ['priority'],
            ],
            effects: EffectProfile::readOnly(),
        );

        $bound = (new OperationFormBinder())->initialView($operation, ['priority' => 'high']);
        $html = (new FormHtmlRenderer())->render($bound, '/tickets');

        self::assertSame([], $bound->fieldOptions);
        self::assertStringContainsString('<select id="field_priority" name="priority" required>', $html);
        self::assertStringContainsString('<option value="low">low</option>', $html);
        self::assertStringContainsString('<option value="high" selected>high</option>', $html);
        self::assertStringNotContainsString('<option value="low" selected>', $html);
    }

    public function testValidPostMatchingEnabledDynamicOptionReachesExecutorWithCoercedValue(): void
    {
        $factory = new Psr17Factory();
        $recorder = new DynamicFieldOptionsRecorder();
        $handler = $this->handler($factory, $recorder);

        $response = $handler->handle(
            $factory->createServerRequest('POST', '/enroll')
                ->withHeader('Accept-Language', 'en')
                ->withParsedBody([
                    'academy_id' => '12',
                    'coach_id' => 'c-1',
                    'notes' => '',
                ]),
        );

        self::assertSame(201, $response->getStatusCode());
        self::assertSame([
            'academy_id' => 12,
            'coach_id' => 'c-1',
            'notes' => '',
        ], $recorder->last);

        $uuid = '550e8400-e29b-41d4-a716-446655440000';
        $uuidRecorder = new DynamicFieldOptionsRecorder();
        $uuidHandler = new OperationFormHandler(
            operation: $operation = new Operation(
                name: 'enroll:create',
                description: 'Enroll a student',
                handler: static fn (array $input): array => $input,
                inputSchema: [
                    'type' => 'object',
                    'properties' => [
                        'coach_id' => ['type' => 'string', 'format' => 'uuid', 'description' => 'Coach'],
                    ],
                    'required' => ['coach_id'],
                ],
                mutating: true,
                effects: EffectProfile::unclassified(),
            ),
            executor: static function (Operation $op, array $values) use ($uuidRecorder, $factory): ResponseInterface {
                $uuidRecorder->last = $values;

                return $factory->createResponse(201);
            },
            responseFactory: $factory,
            optionsResolver: static fn (): array => [
                'coach_id' => [new FieldOption($uuid, 'Coach Ada')],
            ],
        );
        $uuidResponse = $uuidHandler->handle(
            $factory->createServerRequest('POST', '/enroll')->withParsedBody(['coach_id' => $uuid]),
        );
        self::assertSame(201, $uuidResponse->getStatusCode());
        self::assertSame(['coach_id' => $uuid], $uuidRecorder->last);
        self::assertSame('enroll:create', $operation->name);
    }

    public function testAllowlistRejectsUnofferedEmptyListAndDisabledOptionsInEnglishAndSpanish(): void
    {
        $factory = new Psr17Factory();
        $recorder = new DynamicFieldOptionsRecorder();
        $handler = $this->handler($factory, $recorder);
        $binder = new OperationFormBinder();
        $operation = $this->academyOperation();

        $unoffered = $factory->createServerRequest('POST', '/enroll')
            ->withParsedBody(['academy_id' => '99', 'coach_id' => 'c-1']);
        $boundEn = $binder->bindRequest($operation, $unoffered, 'en', $this->academyOptions());
        self::assertFalse($boundEn->isValid());
        self::assertFalse($boundEn->view->validation->ok);
        self::assertSame('not_in_enum', $boundEn->view->validation->errors['academy_id'][0]->code);
        self::assertSame(['Academy must be one of the allowed options.'], $boundEn->localizedErrors['academy_id']);

        $boundEs = $binder->bindRequest($operation, $unoffered, 'es-MX', $this->academyOptions());
        self::assertFalse($boundEs->isValid());
        self::assertSame(['Academy debe ser una de las opciones permitidas.'], $boundEs->localizedErrors['academy_id']);

        $disabled = $factory->createServerRequest('POST', '/enroll')
            ->withParsedBody(['academy_id' => '56', 'coach_id' => 'c-1']);
        $boundDisabled = $binder->bindRequest($operation, $disabled, 'en', $this->academyOptions());
        self::assertFalse($boundDisabled->isValid());
        self::assertSame(['Academy must be one of the allowed options.'], $boundDisabled->localizedErrors['academy_id']);

        $emptyList = $factory->createServerRequest('POST', '/enroll')
            ->withParsedBody(['academy_id' => '12', 'coach_id' => 'c-1']);
        $boundEmpty = $binder->bindRequest($operation, $emptyList, 'en', [
            'academy_id' => [],
            'coach_id' => [new FieldOption('c-1', 'Coach Ada')],
        ]);
        self::assertFalse($boundEmpty->isValid());
        self::assertSame(['Academy must be one of the allowed options.'], $boundEmpty->localizedErrors['academy_id']);

        foreach (['en' => 'Academy must be one of the allowed options.', 'es' => 'Academy debe ser una de las opciones permitidas.'] as $locale => $message) {
            $invalid = $handler->handle(
                $factory->createServerRequest('POST', '/enroll')
                    ->withHeader('Accept-Language', $locale)
                    ->withParsedBody(['academy_id' => '99', 'coach_id' => 'c-1']),
            );
            self::assertSame(422, $invalid->getStatusCode());
            $html = (string) $invalid->getBody();
            self::assertStringContainsString($message, $html);
            self::assertStringContainsString('<option value="12">North Academy</option>', $html);
            self::assertStringContainsString('<option value="56" disabled>Closed Academy</option>', $html);
            self::assertNull($recorder->last, 'invalid dynamic option never reaches executor');
        }

        $disabledPost = $handler->handle(
            $factory->createServerRequest('POST', '/enroll')
                ->withHeader('Accept-Language', 'en')
                ->withParsedBody(['academy_id' => '56', 'coach_id' => 'c-1']),
        );
        self::assertSame(422, $disabledPost->getStatusCode());
        self::assertStringContainsString('Academy must be one of the allowed options.', (string) $disabledPost->getBody());
        self::assertNull($recorder->last);

        $emptyRecorder = new DynamicFieldOptionsRecorder();
        $emptyHandler = new OperationFormHandler(
            operation: $operation,
            executor: static function (Operation $op, array $values) use ($emptyRecorder, $factory): ResponseInterface {
                $emptyRecorder->last = $values;

                return $factory->createResponse(201);
            },
            responseFactory: $factory,
            optionsResolver: static fn (): array => [
                'academy_id' => [],
                'coach_id' => [new FieldOption('c-1', 'Coach Ada')],
            ],
        );
        $emptyPost = $emptyHandler->handle(
            $factory->createServerRequest('POST', '/enroll')
                ->withHeader('Accept-Language', 'es')
                ->withParsedBody(['academy_id' => '12', 'coach_id' => 'c-1']),
        );
        self::assertSame(422, $emptyPost->getStatusCode());
        self::assertStringContainsString('Academy debe ser una de las opciones permitidas.', (string) $emptyPost->getBody());
        self::assertNull($emptyRecorder->last, 'empty option list never reaches executor');
    }

    public function testEscapesHtmlInDynamicOptionValueAndLabel(): void
    {
        $operation = $this->academyOperation();
        $bound = (new OperationFormBinder())->initialView(
            $operation,
            fieldOptions: [
                'academy_id' => [
                    new FieldOption('<script>alert(1)</script>', '<img src=x onerror=alert(1)>'),
                ],
                'coach_id' => [
                    new FieldOption('c-1', 'Coach Ada'),
                ],
            ],
        );
        $html = (new FormHtmlRenderer())->render($bound, '/enroll');

        self::assertStringContainsString(
            '<option value="&lt;script&gt;alert(1)&lt;/script&gt;">&lt;img src=x onerror=alert(1)&gt;</option>',
            $html,
        );
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringNotContainsString('<img src=x onerror=alert(1)>', $html);
    }

    public function testOptionalFieldLeftBlankWithDynamicOptionsPassesValidation(): void
    {
        $factory = new Psr17Factory();
        $recorder = new DynamicFieldOptionsRecorder();
        $handler = $this->handler($factory, $recorder);
        $binder = new OperationFormBinder();
        $operation = $this->academyOperation();

        $blank = $factory->createServerRequest('POST', '/enroll')
            ->withParsedBody(['academy_id' => '12', 'coach_id' => '', 'notes' => '']);
        $bound = $binder->bindRequest($operation, $blank, 'en', $this->academyOptions());
        self::assertTrue($bound->isValid());
        self::assertTrue($bound->view->validation->ok);
        self::assertSame('', $bound->values['coach_id']);
        self::assertArrayNotHasKey('coach_id', $bound->localizedErrors);

        $omitted = $factory->createServerRequest('POST', '/enroll')
            ->withParsedBody(['academy_id' => '34']);
        $omittedBound = $binder->bindRequest($operation, $omitted, 'en', $this->academyOptions());
        self::assertTrue($omittedBound->isValid());
        self::assertNull($omittedBound->values['coach_id'] ?? null);

        $response = $handler->handle(
            $factory->createServerRequest('POST', '/enroll')
                ->withParsedBody(['academy_id' => '12', 'coach_id' => '']),
        );
        self::assertSame(201, $response->getStatusCode());
        self::assertSame(12, $recorder->last['academy_id'] ?? null);
        self::assertSame('', $recorder->last['coach_id'] ?? null);
    }

    public function testGetRendersResolvedDynamicOptionsAndSchemaErrorsSkipAllowlist(): void
    {
        $factory = new Psr17Factory();
        $recorder = new DynamicFieldOptionsRecorder();
        $handler = $this->handler($factory, $recorder);

        $get = $handler->handle($factory->createServerRequest('GET', '/enroll'));
        self::assertSame(200, $get->getStatusCode());
        $html = (string) $get->getBody();
        self::assertStringContainsString('<option value="12">North Academy</option>', $html);
        self::assertStringContainsString('<option value="c-1">Coach Ada</option>', $html);

        $invalidInteger = (new OperationFormBinder())->bindRequest(
            $this->academyOperation(),
            $factory->createServerRequest('POST', '/enroll')->withParsedBody([
                'academy_id' => 'not-a-number',
                'coach_id' => 'c-1',
            ]),
            'en',
            $this->academyOptions(),
        );
        self::assertFalse($invalidInteger->isValid());
        self::assertSame('invalid_integer', $invalidInteger->view->validation->errors['academy_id'][0]->code);
        self::assertSame(['Academy must be a whole number.'], $invalidInteger->localizedErrors['academy_id']);
        self::assertCount(1, $invalidInteger->view->validation->errors['academy_id']);
    }

    private function handler(Psr17Factory $factory, DynamicFieldOptionsRecorder $recorder): OperationFormHandler
    {
        $options = $this->academyOptions();

        return new OperationFormHandler(
            operation: $this->academyOperation(),
            executor: static function (Operation $operation, array $values) use ($recorder, $factory): ResponseInterface {
                $recorder->last = $values;

                return $factory->createResponse(201);
            },
            responseFactory: $factory,
            optionsResolver: static function (ServerRequestInterface $request, Operation $operation) use ($options): array {
                self::assertSame('enroll:create', $operation->name);
                self::assertNotSame('', $request->getUri()->getPath());

                return $options;
            },
        );
    }

    private function academyOperation(): Operation
    {
        return new Operation(
            name: 'enroll:create',
            description: 'Enroll a student',
            handler: static fn (array $input): array => $input,
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'academy_id' => ['type' => 'integer', 'description' => 'Academy'],
                    'coach_id' => ['type' => 'string', 'description' => 'Coach'],
                    'notes' => ['type' => 'string', 'description' => 'Notes'],
                ],
                'required' => ['academy_id'],
            ],
            mutating: true,
            effects: EffectProfile::unclassified(),
        );
    }

    /**
     * @return array<string, list<FieldOption>>
     */
    private function academyOptions(): array
    {
        return [
            'academy_id' => [
                new FieldOption('12', 'North Academy'),
                new FieldOption('34', 'South Academy'),
                new FieldOption('56', 'Closed Academy', true),
            ],
            'coach_id' => [
                new FieldOption('c-1', 'Coach Ada'),
                new FieldOption('c-2', 'Coach Lin'),
            ],
        ];
    }
}
