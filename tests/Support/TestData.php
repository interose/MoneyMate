<?php

namespace App\Tests\Support;

use App\Config\SubAccountUsage;
use App\Entity\Account;
use App\Entity\Category;
use App\Entity\CategoryAssignmentRule;
use App\Entity\CategoryGroup;
use App\Entity\SubAccount;
use App\Entity\Transaction;
use App\Lib\Manager\SettingsManager;
use App\Service\EncryptionService;
use Doctrine\ORM\EntityManagerInterface;
use Fhp\Model\StatementOfHoldings\Holding;
use Psr\Container\ContainerInterface;

/**
 * Small factories for functional tests. Everything is flushed inside the test's transaction.
 */
final class TestData
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ContainerInterface $container,
    ) {
    }

    public function group(string $name = 'Test group', ?int $budget = null, bool $fixedCost = false): CategoryGroup
    {
        $group = (new CategoryGroup())->setName($name)->setColor('#817')->setBudget($budget)->setFixedCost($fixedCost);

        return $this->save($group);
    }

    public function category(string $name = 'Test category', ?CategoryGroup $group = null): Category
    {
        $category = (new Category())->setName($name);
        // both sides, so a group already in the identity map knows its new category
        $group ? $group->addCategory($category) : $category->setCategoryGroup(null);

        return $this->save($category);
    }

    /**
     * A bank connection that never reaches a bank (tests don't call FinTS; HttpClient is mocked).
     */
    public function account(string $name = 'Test bank'): Account
    {
        $crypto = $this->container->get(EncryptionService::class);
        $account = (new Account())
            ->setName($name)
            ->setBic('BYLADEM1001')
            ->setBankCode('12030000')
            ->setUrl('https://fints.bank.test/fints')
            ->setUsername('tester', $crypto)
            ->setPassword('secret', $crypto)
            ->setTanMechanism('921', $crypto)
            ->setTanMediaName('Test phone', $crypto);

        return $this->save($account);
    }

    public function subAccount(Account $account, string $iban = 'DE12120300001052774130', SubAccountUsage $usage = SubAccountUsage::CHECKING): SubAccount
    {
        $subAccount = (new SubAccount())
            ->setAccount($account)
            ->setIban($iban)
            ->setAccountNumber(substr($iban, -10))
            ->setEnabled(true)
            ->setUsage($usage);
        $account->addSubAccount($subAccount);

        return $this->save($subAccount);
    }

    public function transaction(SubAccount $subAccount, string $name, int $amount, ?Category $category = null, ?\DateTimeInterface $date = null, string $creditDebit = 'debit', string $description = ''): Transaction
    {
        $date ??= new \DateTime();
        $transaction = (new Transaction())
            ->setSubAccount($subAccount)
            ->setName($name)
            ->setAmount($amount)
            ->setCreditDebit($creditDebit)
            ->setBookingDate($date)
            ->setValutaDate($date)
            ->setDescription($description)
            ->setDescriptionRaw($description)
            ->setCategory($category)
            ->setChecksum(md5(uniqid($name, true)));

        return $this->save($transaction);
    }

    public function rule(string $name, string $pattern, Category $category, int $type = CategoryAssignmentRule::TYPE_SIMPLE): CategoryAssignmentRule
    {
        $rule = (new CategoryAssignmentRule())
            ->setName($name)
            ->setRule($pattern)
            ->setType($type)
            ->setTransactionField(CategoryAssignmentRule::TRANSACTION_FIELD_NAME)
            ->setCategory($category);

        return $this->save($rule);
    }

    /**
     * A position of a depot listing as the FinTS library delivers it.
     */
    public static function holding(?string $isin, ?string $wkn, string $name, float $amount, float $price, ?float $acquisitionPrice, ?float $value = null, string $currency = 'EUR'): Holding
    {
        return (new Holding())
            ->setISIN($isin)
            ->setWKN($wkn)
            ->setName($name)
            ->setAmount($amount)
            ->setPrice($price)
            ->setAcquisitionPrice($acquisitionPrice)
            ->setValue($value)
            ->setCurrency($currency);
    }

    public function setMain(SubAccount $subAccount): void
    {
        $this->container->get(SettingsManager::class)->setMany([SettingsManager::SETTING_MAIN_ACCOUNT => $subAccount]);
    }

    /**
     * @template T of object
     *
     * @param T $entity
     *
     * @return T
     */
    private function save(object $entity): object
    {
        $this->em->persist($entity);
        $this->em->flush();

        return $entity;
    }
}
