<?php

namespace App\Tests\Controller;

use App\Tests\Support\AppWebTestCase;
use Symfony\Component\Filesystem\Filesystem;

class BankLogoControllerTest extends AppWebTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = static::getContainer()->getParameter('app.data_dir').'/bank-logos/test-bank-'.bin2hex(random_bytes(4)).'.png';
        (new Filesystem())->dumpFile($this->file, 'PNGDATA');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->file);
        parent::tearDown();
    }

    public function testServesALogoFromTheDataDirectory(): void
    {
        $this->client->request('GET', '/bank-logo/'.basename($this->file));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertSame('PNGDATA', file_get_contents($this->client->getResponse()->getFile()->getPathname()));
    }

    public function testAccountPagesShowTheLogoThroughTheRoute(): void
    {
        $account = $this->data->account()->setLogoPath(basename($this->file));
        $this->em->flush();

        $this->client->request('GET', '/settings/account/'.$account->getId().'/edit');

        self::assertSelectorExists('img[src="/bank-logo/'.basename($this->file).'"]');
    }

    public function testUnknownLogoIs404(): void
    {
        $this->client->request('GET', '/bank-logo/no-such-bank-00000000.png');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @dataProvider invalidNameProvider
     */
    public function testOnlyPlainLogoFileNamesAreRouted(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseStatusCodeSame(404);
    }

    public static function invalidNameProvider(): iterable
    {
        yield 'parent directory' => ['/bank-logo/..%2F..%2F.env'];
        yield 'encoded slash' => ['/bank-logo/sub%2Fbank.png'];
        yield 'other extension' => ['/bank-logo/bank.php'];
        yield 'database file' => ['/bank-logo/data_dev.db'];
        yield 'dot file' => ['/bank-logo/.htaccess'];
    }
}
