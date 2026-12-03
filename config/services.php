<?php

use App\Providers\DevsysApiProvider;
use App\Services\InvoiceTemplateResolver;
use Devsys\Shared\Api\Devsys\Clients\ClientsApi;
use Devsys\Shared\Api\Devsys\Http\DevsysApiClient;
use Devsys\Shared\Api\Devsys\Invoices\InvoicesApi;
use App\Providers\OfficeAccessTokenProvider;
use App\Services\Oidc\{CurlOidcHttpClient, LocalReturnToValidator, OidcClient, OidcConfig, OidcDiscoveryProvider, OidcHttpClientInterface, OidcIdTokenValidator, OidcSessionService, OidcTokenRefresher};

return static function (\App\Core\Container $container): void {
    $container->set(
        DevsysApiClient::class,
        static fn ($c): DevsysApiClient => DevsysApiProvider::create($c->get(OfficeAccessTokenProvider::class))
    );

    $container->set(OidcConfig::class, static fn (): OidcConfig => OidcConfig::fromEnvironment());
    $container->set(OidcHttpClientInterface::class, static fn ($c): OidcHttpClientInterface => new CurlOidcHttpClient($c->get(OidcConfig::class)->httpTimeout, $c->get(OidcConfig::class)->connectTimeout));
    $container->set(OidcDiscoveryProvider::class, static fn ($c): OidcDiscoveryProvider => new OidcDiscoveryProvider($c->get(OidcHttpClientInterface::class), $c->get(OidcConfig::class)->issuer));
    $container->set(OidcIdTokenValidator::class, static fn ($c): OidcIdTokenValidator => new OidcIdTokenValidator($c->get(OidcHttpClientInterface::class), $c->get(OidcDiscoveryProvider::class), $c->get(OidcConfig::class)->issuer, $c->get(OidcConfig::class)->clientId));
    $container->set(OidcClient::class, static fn ($c): OidcClient => new OidcClient($c->get(OidcHttpClientInterface::class), $c->get(OidcDiscoveryProvider::class), $c->get(OidcIdTokenValidator::class), new OidcSessionService(), new LocalReturnToValidator(), $c->get(OidcConfig::class)->clientId, $c->get(OidcConfig::class)->clientSecret, $c->get(OidcConfig::class)->redirectUri, $c->get(OidcConfig::class)->issuer, $c->get(OidcConfig::class)->resource, $c->get(OidcConfig::class)->scopes));
    $container->set(OidcTokenRefresher::class, static fn ($c): OidcTokenRefresher => new OidcTokenRefresher($c->get(OidcHttpClientInterface::class), $c->get(OidcDiscoveryProvider::class), new OidcSessionService(), $c->get(OidcConfig::class)->clientId, $c->get(OidcConfig::class)->clientSecret));
    $container->autowire(OfficeAccessTokenProvider::class);

    $container->autowire(ClientsApi::class);
    $container->autowire(InvoicesApi::class);
    $container->autowire(\App\Services\DevsysInvoiceReadService::class);
    $container->autowire(\App\Services\OfficeInvoiceRecipePreflightService::class);
    $container->autowire(\App\Services\InvoiceDraftWriteContextStore::class);
    $container->autowire(\App\Services\DevsysInvoiceDraftService::class);
    $container->set(\App\Services\InvoiceDraftApiInterface::class, static fn ($c): \App\Services\InvoiceDraftApiInterface => new \App\Services\SharedInvoiceDraftApi($c->get(InvoicesApi::class)));
    $container->autowire(InvoiceTemplateResolver::class);
    $container->autowire(\App\Services\SharedCompanyInvoiceIssuerGateway::class);
    $container->set(\App\Services\CompanyInvoiceIssuerGatewayInterface::class, static fn ($c): \App\Services\CompanyInvoiceIssuerGatewayInterface => $c->get(\App\Services\SharedCompanyInvoiceIssuerGateway::class));
    $container->autowire(\App\Services\CompanyInvoiceIssuerService::class);
    $container->autowire(\App\Services\CompanyInvoiceNotesService::class);
    $container->set(\App\Services\CompanyInvoiceNotesGatewayInterface::class, static fn ($c): \App\Services\CompanyInvoiceNotesGatewayInterface => $c->get(\App\Services\CompanyInvoiceNotesService::class));
};
