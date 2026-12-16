<?php

namespace App\Tests\Controller;

use App\Config\SubAccountUsage;
use App\Entity\Account;
use App\Entity\Setting;
use App\Entity\SubAccount;
use App\Lib\Manager\SettingsManager;
use App\Service\EncryptionService;
use App\Tests\Support\AppWebTestCase;

/**
 * Bank connections without any bank: only pages and actions that never talk FinTS.
 */
class AccountControllerTest extends AppWebTestCase
{
    public function testOverviewListsConnectionsAndAccounts(): void
    {
        $account = $this->data->account('Listing bank');
        $giro = $this->data->subAccount($account);
        $this->data->subAccount($account, 'DE57120300001052774148', SubAccountUsage::SAVINGS);
        $this->data->setMain($giro);

        $this->client->request('GET', '/settings/account/');

        self::assertSelectorTextContains('main', 'Listing bank');
        self::assertSelectorTextContains('main', 'DE12 1203 0000 1052 7741 30');
        self::assertSelectorTextContains('main', 'TAN · Test phone');
        self::assertSelectorTextContains('main', 'Main account');
        self::assertSelectorTextContains('main', 'Savings');
    }

    public function testSetMainOnlyForAnEnabledGirokontoAndMainStaysEnabled(): void
    {
        $account = $this->data->account();
        $giro = $this->data->subAccount($account);
        $savings = $this->data->subAccount($account, 'DE57120300001052774148', SubAccountUsage::SAVINGS);
        $this->data->setMain($giro);

        $this->client->request('POST', '/settings/subaccount/'.$savings->getId().'/main', ['_token' => $this->csrfToken('subaccount-'.$savings->getId())]);
        self::assertSame($giro->getId(), $this->mainAccountId());

        $this->client->request('POST', '/settings/subaccount/'.$giro->getId().'/toggle', ['_token' => $this->csrfToken('subaccount-'.$giro->getId())]);
        $giro = $this->reload($giro);
        self::assertTrue($giro->isEnabled());

        $this->client->request('POST', '/settings/subaccount/'.$savings->getId().'/toggle', ['_token' => $this->csrfToken('subaccount-'.$savings->getId())]);
        $savings = $this->reload($savings);
        self::assertFalse($savings->isEnabled());
    }

    public function testEditSubAccountInModal(): void
    {
        $account = $this->data->account();
        $giro = $this->data->subAccount($account);
        $other = $this->data->subAccount($account, 'DE88120300001063221007');
        $this->data->setMain($giro);

        $crawler = $this->client->request('GET', '/settings/subaccount/'.$other->getId().'/edit');
        $form = $crawler->selectButton('Save')->form(['sub_account[description]' => 'Joint account']);
        $form['sub_account[main]']->tick();
        $this->client->submit($form);

        self::assertResponseRedirects('/settings/account/');
        $other = $this->reload($other);
        self::assertSame('Joint account', $other->getDescription());
        self::assertSame($other->getId(), $this->mainAccountId());
    }

    public function testEditGeneralKeepsCredentialsAndLoginTabOnlyChangesFilledFields(): void
    {
        $account = $this->data->account('Old name');
        $crypto = static::getContainer()->get(EncryptionService::class);

        $crawler = $this->client->request('GET', '/settings/account/'.$account->getId().'/edit');
        $this->client->submit($crawler->selectButton('Save general')->form(['account_connection[name]' => 'New name']));
        self::assertResponseRedirects('/settings/account/'.$account->getId().'/edit?tab=general');

        $crawler = $this->client->request('GET', '/settings/account/'.$account->getId().'/edit?tab=credentials');
        $this->client->submit($crawler->selectButton('Save login')->form(['account_credentials[password]' => 'new-pin']));

        $saved = $this->em->find(Account::class, $account->getId());
        $saved = $this->reload($saved);
        self::assertSame('New name', $saved->getName());
        self::assertSame('tester', $saved->getUsername($crypto));
        self::assertSame('new-pin', $saved->getPassword($crypto));
    }

    public function testConnectionWithTransactionsCannotBeRemoved(): void
    {
        $account = $this->data->account('Busy bank');
        $this->data->transaction($this->data->subAccount($account), 'Shop', 100);
        $empty = $this->data->account('Empty bank');

        $this->client->request('POST', '/settings/account/'.$account->getId().'/delete', ['_token' => $this->csrfToken('account-delete-'.$account->getId())]);
        $this->client->followRedirect();
        self::assertFlash('still has imported transactions');

        $this->client->request('POST', '/settings/account/'.$empty->getId().'/delete', ['_token' => $this->csrfToken('account-delete-'.$empty->getId())]);
        self::assertResponseRedirects('/settings/account/');
        self::assertNull($this->em->getRepository(Account::class)->findOneBy(['name' => 'Empty bank']));
    }

    public function testWizardStep1ValidatesAndStoresCredentialsEncrypted(): void
    {
        $crawler = $this->client->request('GET', '/settings/account/step1');
        $form = $crawler->selectButton('Continue')->form([
            'account_connection[name]' => 'Wizard bank',
            'account_connection[url]' => 'https://fints.bank.test/fints',
            'account_connection[bankCode]' => '1234',
            'account_connection[bic]' => 'BYLADEM1001',
            'account_connection[username]' => 'me',
            'account_connection[password]' => 'pin',
        ]);
        $this->client->submit($form);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('form', 'A bank code has 8 digits.');

        $form['account_connection[bankCode]'] = '12030000';
        $form['account_connection[password]'] = 'pin';
        $this->client->submit($form);

        $account = $this->em->getRepository(Account::class)->findOneBy(['name' => 'Wizard bank']);
        self::assertResponseRedirects('/settings/account/'.$account->getId().'/step2');
        self::assertSame('pin', $account->getPassword(static::getContainer()->get(EncryptionService::class)));
        self::assertSame('bank.test', $account->getWebsite());
        self::assertNull($account->getLogoPath(), 'the mocked network finds no logo');
    }

    public function testWizardStep3AddsAllAccountsWithTheirUsage(): void
    {
        $account = $this->data->account('Step3 bank');
        $giro = $this->data->subAccount($account);
        $savings = $this->data->subAccount($account, 'DE57120300001052774148');
        $unused = $this->data->subAccount($account, 'DE88120300001063221007', SubAccountUsage::UNUSED);
        $unused->setEnabled(false);
        $this->em->flush();
        $main = $this->data->subAccount($this->data->account('Main bank'), 'DE02120300000000202051');
        $this->data->setMain($main);
        $this->bankReported($account, $giro, $savings, $unused);

        $crawler = $this->client->request('GET', '/settings/account/'.$account->getId().'/step3');
        self::assertSelectorTextContains('main', 'Accounts found at Step3 bank');
        self::assertSelectorNotExists('main input[type=checkbox]');
        self::assertSelectorNotExists('input[name=main]');

        $form = $crawler->selectButton('Finish')->form();
        $form['usages['.$savings->getId().']']->select('savings');
        // a main account sent by hand is ignored
        $this->client->request('POST', $form->getUri(), $form->getPhpValues() + ['main' => $giro->getId()]);

        self::assertResponseRedirects('/settings/account/');
        [$giro, $savings, $unused] = [$this->reload($giro), $this->reload($savings), $this->reload($unused)];
        self::assertSame(SubAccountUsage::CHECKING, $giro->getUsage());
        self::assertSame(SubAccountUsage::SAVINGS, $savings->getUsage());
        self::assertSame(SubAccountUsage::CHECKING, $unused->getUsage());
        self::assertTrue($unused->isEnabled());
        self::assertSame($main->getId(), $this->mainAccountId());
        $this->client->followRedirect();
        self::assertSelectorTextNotContains('body', 'No main account yet');
    }

    public function testWizardStep3LeavesTheMainAccountAlone(): void
    {
        $account = $this->data->account();
        $main = $this->data->subAccount($account);
        $other = $this->data->subAccount($account, 'DE57120300001052774148');
        $this->data->setMain($main);
        $this->bankReported($account, $main, $other);

        $crawler = $this->client->request('GET', '/settings/account/'.$account->getId().'/step3');
        self::assertSelectorNotExists('input[name="usages['.$main->getId().']"]');

        $form = $crawler->selectButton('Finish')->form();
        $values = $form->getPhpValues();
        $values['usages'][$main->getId()] = 'savings';
        $this->client->request('POST', $form->getUri(), $values);

        $main = $this->reload($main);
        self::assertSame(SubAccountUsage::CHECKING, $main->getUsage());
        self::assertSame($main->getId(), $this->mainAccountId());
    }

    public function testWizardStep3WithoutMainAccountOnlyPointsItOut(): void
    {
        $setting = $this->em->getRepository(Setting::class)->findOneBy(['name' => SettingsManager::SETTING_MAIN_ACCOUNT]);
        if ($setting) {
            $this->em->remove($setting);
            $this->em->flush();
        }
        self::assertNull($this->mainAccountId());
        $account = $this->data->account();
        $giro = $this->data->subAccount($account);
        $this->bankReported($account, $giro);

        $crawler = $this->client->request('GET', '/settings/account/'.$account->getId().'/step3');
        $this->client->submit($crawler->selectButton('Finish')->form());

        self::assertNull($this->mainAccountId());
        $this->client->followRedirect();
        self::assertFlash('No main account yet');
    }

    /** Puts the accounts into the session as the wizard does, so the bank is not asked. */
    private function bankReported(Account $account, SubAccount ...$subAccounts): void
    {
        $this->withSession(['wizard_subaccounts_'.$account->getId() => array_map(fn (SubAccount $sub) => $sub->getId(), $subAccounts)]);
    }

    private function mainAccountId(): ?int
    {
        $settings = static::getContainer()->get(SettingsManager::class);
        $settings->reset();
        $main = $settings->get(SettingsManager::SETTING_MAIN_ACCOUNT);

        return $main instanceof SubAccount ? $main->getId() : null;
    }
}
