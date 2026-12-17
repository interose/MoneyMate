<?php

namespace App\Form;

use App\Config\AssetType as AssetClass;
use App\Entity\Asset;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Constraints\Regex;

/**
 * Name, asset class, price symbol, country, sector and TER of an asset, for when the bank's name is cryptic (the
 * class is guessed from it) or the price service finds no symbol by ISIN.
 */
class AssetType extends AbstractType
{
    /** As Yahoo Finance names them */
    private const SECTORS = [
        'Basic Materials', 'Communication Services', 'Consumer Cyclical', 'Consumer Defensive', 'Energy', 'Financial Services',
        'Healthcare', 'Industrials', 'Real Estate', 'Technology', 'Utilities',
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $sectors = array_unique([...self::SECTORS, ...array_filter([$builder->getData()?->getSector()])]);

        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'empty_data' => '',
                'constraints' => [new NotBlank(), new Length(max: 255)],
            ])
            ->add('type', EnumType::class, [
                'label' => 'Asset class',
                'class' => AssetClass::class,
                'choice_label' => static fn (AssetClass $type): string => $type->label(),
            ])
            ->add('ticker', TextType::class, [
                'label' => 'Price symbol (Yahoo Finance)',
                'required' => false,
                'constraints' => [new Regex('/^[A-Za-z0-9.\-^=]{1,24}$/', 'Only the symbol, e.g. ABEA.DE')],
            ])
            ->add('country', CountryType::class, [
                'label' => 'Country',
                'required' => false,
                'placeholder' => 'Unknown',
                'choice_translation_locale' => 'en',
            ])
            ->add('sector', ChoiceType::class, [
                'label' => 'Sector',
                'required' => false,
                'placeholder' => 'Unknown',
                'choices' => array_combine($sectors, $sectors),
            ])
            ->add('ter', NumberType::class, [
                'label' => 'TER (% per year)',
                'required' => false,
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['step' => '0.01', 'min' => 0, 'max' => 20],
                'constraints' => [new Range(min: 0, max: 20)],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Asset::class,
            'attr' => ['novalidate' => true],
        ]);
    }
}
