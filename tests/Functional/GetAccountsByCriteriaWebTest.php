<?php

declare(strict_types=1);

namespace Tests\Functional;

use App\Domain\Account\AccountStatus;
use Override;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\DatabaseEntityManagerTrait;
use Tests\Support\Fixture\AccountActivatedAdminFixture;
use Tests\Support\Fixture\AccountActivatedJamesFixture;
use Tests\Support\HttpClientRequestsTrait;

final class GetAccountsByCriteriaWebTest extends WebTestCase
{
    use DatabaseEntityManagerTrait;
    use HttpClientRequestsTrait;

    #[Override]
    protected function setUp(): void
    {
        self::loadHttpClient();
    }

    public function testAdminGetsAccountsByCriteria(): void
    {
        self::loadFixtures([AccountActivatedAdminFixture::class]);
        self::authorizeAccountByEmail(email: 'admin@example.com');
        self::sendGetRequest(url: '/api/v1/account', params: [
            'email' => 'admin@example.com',
            'status' => AccountStatus::Activated->toString(),
        ]);
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_OK);
        self::assertResponseSchema();
    }

    public function testStatelessLoginPersistsAcrossRequestsWithoutAuthorizationHeader(): void
    {
        self::loadFixtures([AccountActivatedAdminFixture::class]);
        self::authorizeAccountByEmail(email: 'admin@example.com');
        self::sendGetRequest(url: '/api/v1/account');
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_OK);
        self::assertFalse(self::getClient()->getRequest()->headers->has(key: 'Authorization'));

        self::sendGetRequest(url: '/api/v1/auth/me');
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_OK);
        self::assertFalse(self::getClient()->getRequest()->headers->has(key: 'Authorization'));
        $response = json_decode(self::getClient()->getResponse()->getContent(), associative: true);
        self::assertSame(expected: 'admin@example.com', actual: $response['email']);
    }

    public function testGetAccountsByCriteriaReturnsForbiddenWithoutAdminRole(): void
    {
        self::loadFixtures([AccountActivatedJamesFixture::class]);
        self::authorizeAccountByEmail(email: 'james@example.com');
        self::sendGetRequest(url: '/api/v1/account', params: [
            'email' => 'admin@example.com',
            'status' => AccountStatus::Activated->toString(),
        ]);
        self::assertResponseStatusCodeSame(expectedCode: Response::HTTP_FORBIDDEN);
        self::assertErrorResponseSchema();
    }
}
