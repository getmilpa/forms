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
use Milpa\Forms\FormHtmlRenderer;
use Milpa\Forms\OperationFormBinder;
use PHPUnit\Framework\TestCase;

final class FormHtmlRendererConstraintsTest extends TestCase
{
    public function testForwardsFieldConstraintsAndRendersTextareaForLongText(): void
    {
        $op = new Operation(
            name: 'articles.create',
            effects: EffectProfile::readOnly(),
            description: 'Create article',
            handler: static fn (array $input): array => $input,
            inputSchema: [
                'type' => 'object',
                'properties' => [
                    'slug' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 40, 'pattern' => '^[a-z0-9-]+$'],
                    'bio' => ['type' => 'string', 'minLength' => 10, 'maxLength' => 500],
                    'score' => ['type' => 'number', 'minimum' => 0, 'maximum' => 100],
                    'count' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10],
                ],
                'required' => ['slug', 'bio'],
            ],
        );

        $bound = (new OperationFormBinder())->initialView($op, [], 'csrf-tok-1');
        $html = (new FormHtmlRenderer())->render($bound, '/articles');

        self::assertStringContainsString('name="slug"', $html);
        self::assertStringContainsString('minlength="3" maxlength="40" pattern="^[a-z0-9-]+$"', $html);
        self::assertStringContainsString('<textarea id="field_bio" name="bio" required minlength="10" maxlength="500"></textarea>', $html);
        self::assertStringContainsString('type="number" id="field_score" name="score" value="" min="0" max="100" step="any"', $html);
        self::assertStringContainsString('type="number" id="field_count" name="count" value="" min="1" max="10"', $html);
        self::assertStringNotContainsString('id="field_count" name="count" value="" min="1" max="10" step="any"', $html);
    }
}
