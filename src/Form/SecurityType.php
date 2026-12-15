<?php

namespace App\Form;

use App\Entity\Security;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Name and price symbol of a security, for when the bank's name is cryptic or the price
 * service finds no symbol by ISIN.
 */
class SecurityType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'empty_data' => '',
                'constraints' => [new NotBlank(), new Length(max: 255)],
            ])
            ->add('ticker', TextType::class, [
                'label' => 'Price symbol (Yahoo Finance)',
                'required' => false,
                'constraints' => [new Regex('/^[A-Za-z0-9.\-^=]{1,24}$/', 'Only the symbol, e.g. ABEA.DE')],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Security::class,
            'attr' => ['novalidate' => true],
        ]);
    }
}
