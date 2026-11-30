<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\BaseController;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Extension\EscaperExtension;

final class BaseControllerTwigSecurityTest extends TestCase
{
    public function testBaseControllerEnvironmentUsesHtmlAutoescapeForTemplatesAndIncludedPartials(): void
    {
        $controller = new BaseController();
        $property = new \ReflectionProperty(BaseController::class, 'twig');
        $twig = $property->getValue($controller);

        self::assertInstanceOf(Environment::class, $twig);
        self::assertSame('html', $twig->getExtension(EscaperExtension::class)->getDefaultStrategy('DashboardController/dashboard.twig'));
        self::assertSame('html', $twig->getExtension(EscaperExtension::class)->getDefaultStrategy('Clients/form.twig'));

        $hostileHtml = '<img src=x onerror=alert(1)>';
        $hostileAction = 'list" onclick="alert(2)';
        $hostileCsrf = '";</script><img src=x onerror=alert(3)>';
        $html = $twig->render('DashboardController/dashboard.twig', [
            'csrf' => $hostileCsrf,
            'menuItems' => [[
                'icon' => 'bi-house',
                'label' => '<svg onload=alert(4)>',
                'items' => [['action' => $hostileAction, 'icon' => 'bi-list', 'label' => 'Client & Associé']],
            ]],
            'user' => [
                'tenant_name' => 'Tenant '.$hostileHtml,
                'initials' => 'TD',
                'firstname' => 'Jean',
                'lastname' => 'Test',
                'role' => 'Admin',
            ],
        ]);

        self::assertStringContainsString('Tenant &lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertStringContainsString('&lt;svg onload=alert(4)&gt;', $html);
        self::assertStringContainsString('data-action="list&quot; onclick=&quot;alert(2)"', $html);
        self::assertStringNotContainsString($hostileHtml, $html);
        self::assertStringNotContainsString('</script><img src=x onerror=alert(3)>', $html);
        self::assertStringContainsString('window.CSRF_TOKEN', $html);
    }
}
