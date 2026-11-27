<?php

namespace App\Form;

use App\Entity\Account;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Bic;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;
use Symfony\Component\Validator\Constraints\Url;

/**
 * Bank connection data. With "credentials" (wizard step 1) it also asks for
 * the online banking login; the values are not mapped and get encrypted by the AccountManager.
 */
class AccountConnectionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Connection name',
                'empty_data' => '',
                'attr' => ['placeholder' => 'e.g. DKB'],
                'constraints' => [new NotBlank()],
            ])
            ->add('url', UrlType::class, [
                'label' => 'HBCI / FinTS URL',
                'empty_data' => '',
                'default_protocol' => 'https',
                'attr' => ['placeholder' => 'https://fints.dkb.de/fints'],
                'constraints' => [new NotBlank(), new Url(requireTld: true)],
            ])
            ->add('bankCode', TextType::class, [
                'label' => 'Bank code (BLZ)',
                'empty_data' => '',
                'attr' => ['placeholder' => '12030000', 'inputmode' => 'numeric'],
                'constraints' => [new NotBlank(), new Regex(pattern: '/^\d{8}$/', message: 'A bank code has 8 digits.')],
            ])
            ->add('bic', TextType::class, [
                'label' => 'BIC',
                'empty_data' => '',
                'attr' => ['placeholder' => 'BYLADEM1001'],
                'constraints' => [new NotBlank(), new Bic()],
            ])
            ->add('website', TextType::class, [
                'label' => 'Bank website',
                'required' => false,
                'attr' => ['placeholder' => 'dkb.de'],
            ])
        ;

        if ($options['credentials']) {
            $builder
                ->add('username', TextType::class, [
                    'label' => 'Username',
                    'mapped' => false,
                    'attr' => ['autocomplete' => 'off', 'placeholder' => 'Online banking login'],
                    'constraints' => [new NotBlank()],
                ])
                ->add('password', PasswordType::class, [
                    'label' => 'Password / PIN',
                    'mapped' => false,
                    'attr' => ['autocomplete' => 'new-password'],
                    'constraints' => [new NotBlank()],
                ])
            ;
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Account::class,
            'attr' => ['novalidate' => true],
            'credentials' => false,
        ]);
        $resolver->setAllowedTypes('credentials', 'bool');
    }
}
