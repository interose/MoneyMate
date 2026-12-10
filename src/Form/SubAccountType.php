<?php

namespace App\Form;

use App\Config\SubAccountUsage;
use App\Entity\SubAccount;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * One account of a bank connection. IBAN and account number come from the bank and are not editable.
 */
class SubAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('description', TextType::class, [
                'label' => 'Name',
                'required' => false,
                'attr' => ['placeholder' => 'e.g. Girokonto'],
            ])
            ->add('usage', EnumType::class, [
                'label' => 'Used as',
                'class' => SubAccountUsage::class,
                'choice_label' => fn (SubAccountUsage $usage) => $usage->label(),
                'expanded' => true,
            ])
            ->add('clearingAccount', EntityType::class, [
                'label' => 'Clearing account',
                'class' => SubAccount::class,
                'required' => false,
                'placeholder' => 'All Girokonten',
                'query_builder' => fn (EntityRepository $repository) => $repository->createQueryBuilder('s')
                    ->join('s.account', 'a')
                    ->andWhere('s.usage = :checking')
                    ->andWhere('s.id != :self')
                    ->setParameter('checking', SubAccountUsage::CHECKING)
                    ->setParameter('self', $builder->getData()?->getId() ?? 0)
                    ->orderBy('a.name')
                    ->addOrderBy('s.description'),
                'choice_label' => fn (SubAccount $account) => $account->getAccount()->getName().' · '.($account->getDescription() ?: $account->getIban()),
            ])
            ->add('main', CheckboxType::class, [
                'label' => 'Main account',
                'mapped' => false,
                'required' => false,
                'data' => $options['is_main'],
            ])
            ->add('enabled', CheckboxType::class, [
                'label' => 'Enabled',
                'required' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SubAccount::class,
            'attr' => ['novalidate' => true],
            'is_main' => false,
        ]);
    }
}
