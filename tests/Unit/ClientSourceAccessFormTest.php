<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

final class ClientSourceAccessFormTest extends TestCase
{
    public function testClientFormRendersCurrentAssociationsAndAdminAction(): void
    {
        $template = file_get_contents(dirname(__DIR__, 2).'/src/Views/Clients/form.twig');
        self::assertIsString($template);
        $twig = new Environment(new ArrayLoader(['client-form' => $template]), ['autoescape' => 'html']);
        $html = $twig->render('client-form', [
            'client' => ['id' => 'synthetic-client'],
            'etag' => '"client-v1"',
            'source_access' => ['sources' => ['spotcard'], 'etag' => '"access-v2"', 'can_manage' => true],
        ]);

        self::assertStringContainsString('Applications autorisées à facturer', $html);
        self::assertStringContainsString('value="spotcard" checked', $html);
        self::assertStringContainsString('value="stationid"', $html);
        self::assertStringContainsString('value="menuflow"', $html);
        self::assertStringContainsString('id="save-client-source-access"', $html);
        self::assertStringContainsString('id="client-source-access-etag" value="&quot;access-v2&quot;"', $html);
    }

    public function testClientFormIsReadOnlyForNonManagersAndOmitsControlsForCreation(): void
    {
        $template = file_get_contents(dirname(__DIR__, 2).'/src/Views/Clients/form.twig');
        self::assertIsString($template);
        $twig = new Environment(new ArrayLoader(['client-form' => $template]), ['autoescape' => 'html']);
        $readonly = $twig->render('client-form', [
            'client' => ['id' => 'synthetic-client'], 'source_access' => ['sources' => ['menuflow'], 'etag' => '"v1"', 'can_manage' => false],
        ]);
        self::assertStringContainsString('value="menuflow" checked disabled', $readonly);
        self::assertStringNotContainsString('id="save-client-source-access"', $readonly);
        $creation = $twig->render('client-form', ['client' => ['id' => null], 'source_access' => ['sources' => [], 'can_manage' => false]]);
        self::assertStringNotContainsString('Applications autorisées à facturer', $creation);
    }
}
