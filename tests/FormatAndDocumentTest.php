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

use Milpa\Command\Operation;
use Milpa\Forms\FormDocument;
use Milpa\Forms\FormHtmlRenderer;
use Milpa\Forms\OperationFormBinder;
use Milpa\Forms\OperationFormHandler;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class FormatAndDocumentTest extends TestCase
{
    public function testFormatValidationRejectsInvalidValuesInEnglishAndSpanishAndRendersSemanticInputs(): void
    {
        $op = new Operation(
            name: 'intake:submit',
            description: 'Submit an intake form with semantic formats.',
            handler: static fn (): array => ['ok' => true],
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'email' => ['type' => 'string', 'format' => 'email', 'description' => 'Email'],
                    'visit_date' => ['type' => 'string', 'format' => 'date', 'description' => 'Visit Date'],
                    'start_at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'Start Time'],
                    'ref_id' => ['type' => 'string', 'format' => 'uuid', 'description' => 'Reference ID'],
                    'website' => ['type' => 'string', 'format' => 'uri', 'description' => 'Website'],
                ],
                'required' => ['email', 'visit_date', 'start_at', 'ref_id', 'website'],
            ],
            mutating: true,
        );

        $psr17 = new Psr17Factory();
        $binder = new OperationFormBinder();
        $renderer = new FormHtmlRenderer();

        $initial = $binder->initialView($op);
        $initialHtml = $renderer->render($initial, '/intake');
        self::assertStringContainsString('<input type="email" id="field_email"', $initialHtml);
        self::assertStringContainsString('<input type="date" id="field_visit_date"', $initialHtml);
        self::assertStringContainsString('<input type="url" id="field_website"', $initialHtml);

        $badReq = $psr17->createServerRequest('POST', '/intake')->withParsedBody([
            'email' => 'not-an-email',
            'visit_date' => '2031-02-31',
            'start_at' => '2031-02-31T10:00:00Z',
            'ref_id' => 'not-uuid',
            'website' => 'not-a-uri',
        ]);

        $boundEn = $binder->bindRequest($op, $badReq, 'en');
        self::assertFalse($boundEn->isValid());
        self::assertSame(['Email must be a valid email address.'], $boundEn->localizedErrors['email']);
        self::assertSame(['Visit Date must be a valid date (YYYY-MM-DD).'], $boundEn->localizedErrors['visit_date']);
        self::assertSame(['Start Time must be a valid date and time.'], $boundEn->localizedErrors['start_at']);
        self::assertSame(['Reference ID must be a valid UUID.'], $boundEn->localizedErrors['ref_id']);
        self::assertSame(['Website must be a valid URI.'], $boundEn->localizedErrors['website']);

        $boundEs = $binder->bindRequest($op, $badReq, 'es-MX');
        self::assertFalse($boundEs->isValid());
        self::assertSame(['Email debe ser un correo electrónico válido.'], $boundEs->localizedErrors['email']);
        self::assertSame(['Visit Date debe ser una fecha válida (AAAA-MM-DD).'], $boundEs->localizedErrors['visit_date']);
        self::assertSame(['Start Time debe ser una fecha y hora válida.'], $boundEs->localizedErrors['start_at']);
        self::assertSame(['Reference ID debe ser un UUID válido.'], $boundEs->localizedErrors['ref_id']);
        self::assertSame(['Website debe ser una URI válida.'], $boundEs->localizedErrors['website']);
    }

    public function testOperationFormHandlerOptionalDocumentShellProducesAccessibleHtml5(): void
    {
        $psr17 = new Psr17Factory();
        $op = new Operation(
            name: 'reservations:create',
            description: 'Book a table.',
            handler: static fn (): array => ['ok' => true],
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'email' => ['type' => 'string', 'format' => 'email', 'description' => 'Guest Email'],
                ],
                'required' => ['email'],
            ],
            mutating: true,
        );

        $executed = false;
        $handler = new OperationFormHandler(
            operation: $op,
            executor: static function () use (&$executed, $psr17): ResponseInterface {
                $executed = true;

                return $psr17->createResponse(201);
            },
            responseFactory: $psr17,
            submitLabel: 'Reserve',
            documentTitle: 'Table Reservation',
        );

        $get = $handler->handle($psr17->createServerRequest('GET', '/reserve')->withHeader('Accept-Language', 'es'));
        self::assertSame(200, $get->getStatusCode());
        $getHtml = (string) $get->getBody();
        self::assertStringContainsString('<!doctype html>', $getHtml);
        self::assertStringContainsString('<html lang="es">', $getHtml);
        self::assertStringContainsString('<title>Table Reservation</title>', $getHtml);
        self::assertStringContainsString('<main>', $getHtml);
        self::assertStringContainsString('<h1>Table Reservation</h1>', $getHtml);

        $invalidPost = $handler->handle(
            $psr17->createServerRequest('POST', '/reserve')
                ->withHeader('Accept-Language', 'es')
                ->withParsedBody(['email' => 'bad']),
        );
        self::assertSame(422, $invalidPost->getStatusCode());
        self::assertFalse($executed);
        $invalidHtml = (string) $invalidPost->getBody();
        self::assertStringContainsString('<!doctype html>', $invalidHtml);
        self::assertStringContainsString('<p role="alert">Guest Email debe ser un correo electrónico válido.</p>', $invalidHtml);

        $withNotice = FormDocument::wrap('Status', '<p>Done</p>', '   ', 'All slots open.');
        self::assertStringContainsString('<html lang="en">', $withNotice);
        self::assertStringContainsString('<p>All slots open.</p>', $withNotice);
    }
}
