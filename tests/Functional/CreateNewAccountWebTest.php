<?php

declare(strict_types=1);

namespace Tests\Functional;

use App\Domain\Account\Event\AccountRegisteredEvent;
use App\Domain\Foundation\Enum\LocaleCode;
use Override;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\DatabaseEntityManagerTrait;
use Tests\Support\Fixture\AccountActivatedAdminFixture;
use Tests\Support\Fixture\AccountActivatedJamesFixture;
use Tests\Support\HttpClientRequestsTrait;

final class CreateNewAccountWebTest extends WebTestCase
{
    use DatabaseEntityManagerTrait;
    use HttpClientRequestsTrait;

    #[Override]
    protected function setUp(): void
    {
        self::loadHttpClient();
    }

    public function testAdminCreatesAccount(): void
    {
        self::loadFixtures([AccountActivatedAdminFixture::class]);
        self::sendAuthorizationRequest(email: 'admin@example.com', password: 'password4#account');
        self::sendPostRequest(url: '/api/v1/account', params: [
            'email' => 'created@example.com',
            'password' => 'password4#account',
            'locale' => LocaleCode::EnUs->toString(),
        ]);
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_CREATED);
        self::assertResponseSchema();
    }

    public function testAdminCreatesAccountQueuesDomainEvent(): void
    {
        self::loadFixtures([AccountActivatedAdminFixture::class]);

        self::sendAuthorizationRequest(email: 'admin@example.com', password: 'password4#account');
        self::sendPostRequest(url: '/api/v1/account', params: [
            'email' => 'created@example.com',
            'password' => 'password4#account',
            'locale' => LocaleCode::EnUs->toString(),
        ]);

        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_CREATED);
        self::assertQueuedMessageCount(
            count: 1,
            transport: 'domain_events',
            messageClass: AccountRegisteredEvent::class,
        );
    }

    public function testCreateAccountWithExistingEmailReturnsConflict(): void
    {
        self::loadFixtures([AccountActivatedAdminFixture::class]);
        self::sendAuthorizationRequest(email: 'admin@example.com', password: 'password4#account');
        self::sendPostRequest(url: '/api/v1/account', params: [
            'email' => 'admin@example.com',
            'password' => 'password4#account',
            'locale' => LocaleCode::EnUs->toString(),
        ]);
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_CONFLICT);
        self::assertErrorResponseSchema();
    }

    public function testCreateAccountReturnsForbiddenWithoutAdminRole(): void
    {
        self::loadFixtures([AccountActivatedJamesFixture::class]);
        self::sendAuthorizationRequest(email: 'james@example.com', password: 'password4#account');
        self::sendPostRequest(url: '/api/v1/account', params: [
            'email' => 'created@example.com',
            'password' => 'password4#account',
            'locale' => LocaleCode::EnUs->toString(),
        ]);
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_FORBIDDEN);
        self::assertErrorResponseSchema();
    }
}
