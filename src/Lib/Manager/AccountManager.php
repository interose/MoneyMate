<?php

namespace App\Lib\Manager;

use App\Entity\Account;
use App\Entity\SubAccount;
use App\Lib\Bank\BankLogoFetcher;
use App\Service\EncryptionService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Bank connections: credentials (always encrypted), TAN settings, logo and removal.
 */
final class AccountManager
{
    public function __construct(
        private readonly EncryptionService $encryptionService,
        private readonly EntityManagerInterface $entityManager,
        private readonly BankLogoFetcher $logoFetcher,
        private readonly SettingsManager $settingsManager,
    ) {
    }

    public function create(Account $account, string $username, string $password): void
    {
        $account->setUsername($username, $this->encryptionService);
        $account->setPassword($password, $this->encryptionService);
        $this->save($account);
    }

    /**
     * Stores connection data; guesses the website and fetches the logo when they are missing.
     */
    public function save(Account $account): void
    {
        if (empty($account->getWebsite())) {
            $account->setWebsite(BankLogoFetcher::guessWebsite($account->getUrl()));
        }
        if (null === $account->getLogoPath() && $account->getWebsite()) {
            $account->setLogoPath($this->logoFetcher->fetch($account->getWebsite(), (string) $account->getName()));
        }

        $this->entityManager->persist($account);
        $this->entityManager->flush();
    }

    public function refreshLogo(Account $account): bool
    {
        $website = $account->getWebsite() ?: BankLogoFetcher::guessWebsite($account->getUrl());
        $logo = $website ? $this->logoFetcher->fetch($website, (string) $account->getName()) : null;

        $account->setLogoPath($logo);
        $this->entityManager->flush();

        return null !== $logo;
    }

    /**
     * Empty values keep the stored ones.
     */
    public function updateCredentials(Account $account, string $username, string $password): bool
    {
        if ('' !== $username) {
            $account->setUsername($username, $this->encryptionService);
        }
        if ('' !== $password) {
            $account->setPassword($password, $this->encryptionService);
        }
        $this->entityManager->flush();

        return '' !== $username || '' !== $password;
    }

    public function saveTan(Account $account, string $tanMechanism, string $tanMediaName): void
    {
        $account->setTanMechanism($tanMechanism, $this->encryptionService);
        $account->setTanMediaName(trim($tanMediaName), $this->encryptionService);
        $this->entityManager->flush();
    }

    public function getTanMediaName(Account $account): ?string
    {
        return $account->getTanMediaName($this->encryptionService);
    }

    public function countTransactions(Account $account): int
    {
        return array_sum($account->getSubAccounts()->map(fn (SubAccount $sub) => $sub->getTransactions()->count())->toArray());
    }

    /**
     * Removes the connection with its credentials and accounts. Only possible
     * while no transactions were imported, so no history gets lost.
     */
    public function remove(Account $account): bool
    {
        if ($this->countTransactions($account) > 0) {
            return false;
        }

        $main = $this->settingsManager->get(SettingsManager::SETTING_MAIN_ACCOUNT);
        if ($main instanceof SubAccount && $main->getAccount() === $account) {
            $this->settingsManager->remove(SettingsManager::SETTING_MAIN_ACCOUNT);
        }

        $this->entityManager->remove($account);
        $this->entityManager->flush();

        return true;
    }
}
