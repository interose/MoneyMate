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
