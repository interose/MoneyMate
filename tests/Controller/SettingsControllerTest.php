<?php

namespace App\Tests\Controller;

use App\Lib\Manager\SettingsManager;
use App\Tests\Support\AppWebTestCase;

class SettingsControllerTest extends AppWebTestCase
{
    public function testStockSettingsAreSavedAndThePasswordIsEncrypted(): void
    {
        $this->submitStockSettings('https://example.org/champions.csv', 'geheim');
        self::assertResponseRedirects('/settings/');

        $settings = $this->freshSettings();
        self::assertNotSame('geheim', $settings->get(SettingsManager::SETTING_STOCK_PUBLISHER_PW));
        self::assertSame('geheim', $settings->getStockPublisherPassword());

        // an empty password field keeps the stored one
        $this->submitStockSettings('https://example.org/champions.csv', '');
        self::assertSame('geheim', $this->freshSettings()->getStockPublisherPassword());
    }

    public function testCsvUrlIsRequiredWhileEnabled(): void
    {
        $this->submitStockSettings('', '');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'Needed for the import while Stock Champions is enabled.');
    }

    public function testBackupSectionAndExport(): void
    {
        $crawler = $this->client->request('GET', '/settings/');
        self::assertSelectorTextContains('main', 'Backup folder');
        self::assertSelectorTextContains('main', 'bin/moneymate-keychain show-key');

        $this->client->submit($crawler->selectButton('Export backup')->form());

        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertSame('attachment; filename=moneymate-'.date('Y-m-d').'.db', $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertStringStartsWith("SQLite format 3\0", $this->client->getInternalResponse()->getContent());
        $dir = static::getContainer()->get(\App\Lib\Backup\DatabaseBackup::class)->directory();
        self::assertSame([], glob($dir.'/.export-*'), 'the temporary copy is deleted after sending');
    }

    public function testExportNeedsTheCsrfToken(): void
    {
        $this->client->request('POST', '/settings/backup/export', ['_token' => 'wrong'], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(401); // access denied without a firewall login
    }

    private function submitStockSettings(string $url, string $password): void
    {
        $crawler = $this->client->request('GET', '/settings/');
        $form = $crawler->selectButton('Save')->form([
            'settings[boersePublisherUser]' => 'marcus',
            'settings[boersePublisherPw]' => $password,
            'settings[boerseDividendUrl]' => $url,
        ]);
        $form['settings[boerseAccountEnabled]']->tick();
        $this->client->submit($form);
    }

    private function freshSettings(): SettingsManager
    {
        $settings = static::getContainer()->get(SettingsManager::class);
        $settings->reset();

        return $settings;
    }
}
