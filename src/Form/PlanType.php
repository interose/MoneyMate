<?php

namespace App\Form;

use App\Lib\Depot\PlanningCalculator;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Range;

/**
 * Assumptions of the page "Goal & planning" (array of PlanManager::getAssumptions()).
 */
class PlanType extends AbstractType
{
    private const MAX_CENTS = 10000000;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $money = [
            'currency' => false,
            'divisor' => 100,
            'input' => 'integer',
            'required' => false,
            'html5' => true,
            'constraints' => [new Range(min: 0, max: self::MAX_CENTS, notInRangeMessage: 'Between 0 and 100.000 €.')],
        ];
        $year = (int) date('Y');

        $builder
            ->add('gap', MoneyType::class, ['label' => 'Monthly gap to cover (€)', 'attr' => ['step' => '0.01', 'min' => 0]] + $money)
            ->add('withdrawalRate', NumberType::class, [
                'label' => 'Withdrawal rate per year (%)',
                'input' => 'string',
                'scale' => 2,
                'html5' => true,
                'attr' => ['step' => '0.1', 'min' => 0.5, 'max' => 20],
                'constraints' => [new NotBlank(), new Range(min: 0.5, max: 20, notInRangeMessage: 'Between 0,5 and 20 %.')],
            ])
            ->add('savings', MoneyType::class, ['label' => 'Saving per month (€)', 'attr' => ['step' => '0.01', 'min' => 0]] + $money)
            ->add('targetYear', IntegerType::class, [
                'label' => 'Target year',
                'attr' => ['min' => $year + 1, 'max' => PlanningCalculator::END_YEAR],
                'constraints' => [new NotBlank(), new Range(min: $year + 1, max: PlanningCalculator::END_YEAR, notInRangeMessage: sprintf('Between %d and %d.', $year + 1, PlanningCalculator::END_YEAR))],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['attr' => ['novalidate' => true]]);
    }
}
