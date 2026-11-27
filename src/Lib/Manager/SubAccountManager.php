<?php

namespace App\Lib\Manager;

use App\Config\SubAccountUsage;
use App\Entity\Account;
use App\Entity\SubAccount;
use Doctrine\ORM\EntityManagerInterface;
use Fhp\Model\SEPAAccount;

/**
 * The accounts of a bank connection: syncing them with the bank, their usage and the main account.
 */
final class SubAccountManager
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly SettingsManager $settingsManager,
    ) {
    }

    /**
     * Creates accounts the bank reports that are not stored yet (matched by IBAN).
     *
     * @param SEPAAccount[] $sepaAccounts
     *
     * @return SubAccount[] the stored accounts in the order the bank reported them
     */
    public function syncFromBank(Account $account, array $sepaAccounts): array
    {
        $byIban = [];
        foreach ($account->getSubAccounts() as $subAccount) {
            $byIban[$this->normalizeIban($subAccount->getIban())] = $subAccount;
        }

        $result = [];
        foreach ($sepaAccounts as $sepaAccount) {
            $iban = $this->normalizeIban($sepaAccount->getIban());
            if (!isset($byIban[$iban])) {
                $subAccount = (new SubAccount())
                    ->setAccount($account)
                    ->setIban((string) $sepaAccount->getIban())
                    ->setAccountNumber((string) $sepaAccount->getAccountNumber())
                    ->setEnabled(true);
                $account->addSubAccount($subAccount);
                $this->em->persist($subAccount);
                $byIban[$iban] = $subAccount;
            }
            $result[] = $byIban[$iban];
        }
        $this->em->flush();

        return $result;
    }

    /**
     * Applies the choices of wizard step 3.
     *
     * @param array<int, array{import?: string, usage?: string}> $choices per sub-account id
     */
    public function applySelection(Account $account, array $choices, ?int $mainId): void
    {
        foreach ($account->getSubAccounts() as $subAccount) {
            $choice = $choices[$subAccount->getId()] ?? [];
            $import = isset($choice['import']);
            $usage = SubAccountUsage::tryFrom($choice['usage'] ?? '') ?? SubAccountUsage::CHECKING;

            $subAccount->setUsage($import ? $usage : SubAccountUsage::UNUSED)->setEnabled($import);

            if ($import && $subAccount->getId() === $mainId && $subAccount->canBeMain()) {
                $this->setMain($subAccount);
            }
        }
        $this->em->flush();
    }

    public function setMain(SubAccount $subAccount): void
    {
        if ($subAccount->canBeMain()) {
            $this->settingsManager->setMany([SettingsManager::SETTING_MAIN_ACCOUNT => $subAccount]);
        }
    }

    public function isMain(SubAccount $subAccount): bool
    {
        $main = $this->settingsManager->get(SettingsManager::SETTING_MAIN_ACCOUNT);

        return $main instanceof SubAccount && $main->getId() === $subAccount->getId();
    }

    private function normalizeIban(?string $iban): string
    {
        return strtoupper(str_replace(' ', '', (string) $iban));
    }
}
