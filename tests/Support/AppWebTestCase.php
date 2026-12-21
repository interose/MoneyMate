<?php

namespace App\Tests\Support;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Functional test base: one client per test whose kernel is not rebooted between
 * requests, and a database transaction that is rolled back after the test, so
 * every test sees the fixtures of the test database unchanged.
 *
 * Never call code that talks to a bank (FinTS) from a test; FinTS state is
 * prepared in the session instead (see withSession()).
 */
abstract class AppWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected TestData $data;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
        $this->data = new TestData($this->em, static::getContainer());
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
        parent::tearDown();

        // PHPUnit keeps every test object until the run ends: without this, each one
        // holds its client, kernel and container, about 1.3 MB per test.
        unset($this->client, $this->em, $this->data);
    }

    /**
     * Stores values in the client's session, e.g. a FinTS result that would otherwise come from the bank.
     */
    protected function withSession(array $values): void
    {
        $session = static::getContainer()->get('session.factory')->createSession();
        foreach ($values as $key => $value) {
            $session->set($key, $value);
        }
        $session->save();
        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    /**
     * CSRF token as the app would render it into a form.
     */
    protected function csrfToken(string $id): string
    {
        $this->client->request('GET', '/settings/');
        $request = $this->client->getRequest();
        $stack = static::getContainer()->get('request_stack');

        $stack->push($request);
        try {
            $token = static::getContainer()->get('security.csrf.token_manager')->getToken($id)->getValue();
            $session = $request->getSession();
            $session->save();
            $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
        } finally {
            $stack->pop();
        }

        return $token;
    }

    /**
     * Flash messages travel in a turbo-stream template of the page.
     */
    protected function assertFlash(string $text): void
    {
        self::assertStringContainsString($text, $this->client->getResponse()->getContent());
    }

    /**
     * Fresh copy from the database. The entity manager is reset after every request,
     * so entities created before a request are detached afterwards.
     *
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    protected function reload(object $entity): object
    {
        $this->em->clear();

        return $this->em->find($entity::class, $entity->getId());
    }
}
