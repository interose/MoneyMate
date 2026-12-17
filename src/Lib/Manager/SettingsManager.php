<?php

namespace App\Lib\Manager;

use App\Entity\Setting;
use App\Entity\SubAccount;
use App\Repository\SettingRepository;
use App\Service\EncryptionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

class SettingsManager implements ResetInterface
{
    public const SETTING_MAIN_ACCOUNT = 'mainAccount';
    public const SETTING_STOCK_ACCOUNT_ENABLED = 'boerseAccountEnabled';
    public const SETTING_STOCK_PUBLISHER_USER = 'boersePublisherUser';
    public const SETTING_STOCK_PUBLISHER_PW = 'boersePublisherPw';
    public const SETTING_STOCK_DIVIDEND_URL = 'boerseDividendUrl';

    // Assumptions of "Goal & planning", see PlanManager (cents and percent as strings, '' = not set)
    public const SETTING_PLAN_GAP = 'planMonthlyGap';
    public const SETTING_PLAN_WITHDRAWAL_RATE = 'planWithdrawalRate';
    public const SETTING_PLAN_SAVINGS = 'planMonthlySavings';
    public const SETTING_PLAN_TARGET_YEAR = 'planTargetYear';

    public function __construct(
        private EntityManagerInterface $entityManager,
        private SettingRepository $repository,
        private EncryptionService $encryptionService,
        private array $globalSettings = [],
    ) {
    }

    /**
     * Settings are cached per request; long-running processes reset them between requests.
     */
    public function reset(): void
    {
        $this->globalSettings = [];
    }

    public function get(string $name, $default = null)
    {
        $this->loadSettings();

        $value = $this->globalSettings[$name] ?? null;

        return null === $value ? $default : $value;
    }

    /**
     * The Girokonto that feeds Transactions, Overview and Categories.
     */
    public function getMainAccount(): ?SubAccount
    {
        $main = $this->get(self::SETTING_MAIN_ACCOUNT);

        return $main instanceof SubAccount ? $main : null;
    }

    public function all(): array
    {
        $this->loadSettings();

        return $this->globalSettings;
    }

    /**
     * The Börsenverlag password is stored encrypted; this is the only way to read it.
     */
    public function getStockPublisherPassword(): ?string
    {
        $cipherText = $this->get(self::SETTING_STOCK_PUBLISHER_PW);

        return empty($cipherText) ? null : $this->encryptionService->decrypt($cipherText);
    }

    /**
     * Sets settings' values from associative name-value array.
     * An empty Börsenverlag password keeps the stored one.
     */
    public function setMany(array $settings): void
    {
        if (array_key_exists(self::SETTING_STOCK_PUBLISHER_PW, $settings)) {
            $password = (string) $settings[self::SETTING_STOCK_PUBLISHER_PW];

            if ('' === $password) {
                unset($settings[self::SETTING_STOCK_PUBLISHER_PW]);
            } else {
                $settings[self::SETTING_STOCK_PUBLISHER_PW] = $this->encryptionService->encrypt($password);
            }
        }

        foreach ($settings as $name => $value) {
            $this->setWithoutFlush($name, $value);
        }

        $this->flush(array_keys($settings));
    }

    public function remove(string $name): void
    {
        $this->loadSettings();
        unset($this->globalSettings[$name]);

        foreach ($this->repository->findBy(['name' => $name]) as $setting) {
            $this->entityManager->remove($setting);
        }
        $this->entityManager->flush();
    }

    private function setWithoutFlush(string $name, $value): void
    {
        $this->globalSettings[$name] = $value;
    }

    private function flush(array $names): void
    {
        $settings = $this->repository->findBy(['name' => $names]);

        foreach ($names as $name) {
            $value = $this->get($name, '');

            $setting = $this->findSettingByName($settings, $name);

            // if the setting does not exist in the DB, create it
            if (!$setting) {
                $setting = new Setting();
                $setting->setName($name);

                $this->entityManager->persist($setting);
            }

            switch ($name) {
                case self::SETTING_MAIN_ACCOUNT:
                    $value = (string) $value->getId();
                    break;

                case self::SETTING_STOCK_ACCOUNT_ENABLED:
                    $value = $value ? '1' : '0';
                    break;
            }

            $setting->setValue($value);
        }

        $this->entityManager->flush();
    }

    private function findSettingByName(array $haystack, string $needle): ?Setting
    {
        foreach ($haystack as $setting) {
            if ($setting->getName() === $needle) {
                return $setting;
            }
        }

        return null;
    }

    private function loadSettings(): void
    {
        if (0 === count($this->globalSettings)) {
            $this->globalSettings = $this->getSettingsFromRepository();
        }
    }

    private function getSettingsFromRepository(): array
    {
        $settings = [];

        foreach ($this->repository->findAll() as $setting) {
            $name = $setting->getName();

            switch ($name) {
                case self::SETTING_MAIN_ACCOUNT:
                    $value = $this->entityManager->getRepository(SubAccount::class)->findOneBy(['id' => $setting->getValue()]);
                    break;

                case self::SETTING_STOCK_ACCOUNT_ENABLED:
                    $value = '1' === $setting->getValue();
                    break;

                default:
                    $value = $setting->getValue();
            }

            $settings[$name] = $value;
        }

        return $settings;
    }
}
