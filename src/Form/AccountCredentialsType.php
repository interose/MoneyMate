<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * New online banking login. Empty fields keep the stored (encrypted) values,
 * which are never shown again.
 */
class AccountCredentialsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('username', TextType::class, [
                'label' => 'Username',
                'required' => false,
                'empty_data' => '',
                'attr' => ['autocomplete' => 'off', 'placeholder' => 'Unchanged'],
            ])
            ->add('password', PasswordType::class, [
                'label' => 'Password / PIN',
                'required' => false,
                'empty_data' => '',
                'attr' => ['autocomplete' => 'new-password', 'placeholder' => 'Unchanged'],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'attr' => ['novalidate' => true],
        ]);
    }
}
