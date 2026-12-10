<?php

namespace App\Form;

use App\Config\SecurityTransactionType as BookingType;
use App\Entity\SecurityTransaction;
use App\Lib\Depot\SecurityResolver;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * A buy, sell or dividend of a depot, entered or corrected by hand. The security is chosen by
 * ISIN (created if unknown); its name can be fixed here too. Option "isin" prefills a new one.
 */
class SecurityTransactionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $security = $builder->getData()?->getSecurity();

        $builder
            ->add('isin', TextType::class, [
                'label' => 'ISIN',
                'mapped' => false,
                'data' => $security?->getIsin() ?? $options['isin'],
                'empty_data' => '',
                'constraints' => [
                    new NotBlank(),
                    new Callback(function (?string $isin, ExecutionContextInterface $context): void {
                        if ($isin && !SecurityResolver::isValidIsin($isin)) {
                            $context->addViolation('This is not a valid ISIN.');
                        }
                    }),
                ],
            ])
            ->add('securityName', TextType::class, [
                'label' => 'Name',
                'mapped' => false,
                'required' => false,
                'data' => $security && $security->getName() !== $security->getIsin() ? $security->getName() : null,
            ])
            ->add('type', EnumType::class, [
                'label' => 'Type',
                'class' => BookingType::class,
                'choice_label' => fn (BookingType $type) => $type->label(),
                'expanded' => true,
            ])
            ->add('date', DateType::class, [
                'label' => 'Date',
                'widget' => 'single_text',
                'input' => 'datetime_immutable',
                'constraints' => [new NotBlank()],
            ])
            ->add('quantity', NumberType::class, [
                'label' => 'Pieces',
                'required' => false,
                'input' => 'string',
                'scale' => 6,
                'html5' => true,
                'attr' => ['step' => 'any', 'min' => 0],
            ])
            ->add('amount', MoneyType::class, [
                'label' => 'Amount (€)',
                'currency' => false,
                'divisor' => 100,
                'input' => 'integer',
                'html5' => true,
                'attr' => ['step' => '0.01', 'min' => 0],
                'constraints' => [new NotBlank(), new Positive()],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SecurityTransaction::class,
            'attr' => ['novalidate' => true],
            'isin' => null,
        ]);
        $resolver->setAllowedTypes('isin', ['null', 'string']);
    }
}
