<?php

namespace App\Form;

use Fhp\Model\TanMode;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * TAN mode and medium of a bank connection. The modes come from the bank; the
 * media of the chosen mode are loaded by account_tan_setup_controller.js.
 * Without modes (bank not reachable) both are plain text fields.
 */
class AccountTanType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var TanMode[] $tanModes */
        $tanModes = $options['tanModes'];

        if ([] === $tanModes) {
            $builder
                ->add('tanMechanism', TextType::class, [
                    'label' => 'TAN mode (number)',
                    'constraints' => [new NotBlank()],
                ])
                ->add('tanMediaName', TextType::class, [
                    'label' => 'TAN medium',
                    'required' => false,
                    'empty_data' => '',
                ]);

            return;
        }

        $choices = [];
        $choiceAttr = [];
        foreach ($tanModes as $tanMode) {
            $label = $tanMode->getName().($tanMode->isDecoupled() ? ' (app confirmation)' : '');
            $choices[$label] = (string) $tanMode->getId();
            $choiceAttr[$label] = ['data-needs-tan-medium' => $tanMode->needsTanMedium() ? 'true' : 'false'];
        }

        $builder
            ->add('tanMechanism', ChoiceType::class, [
                'label' => 'TAN mode',
                'choices' => $choices,
                'choice_attr' => $choiceAttr,
                'placeholder' => 'Please select',
                'constraints' => [new NotBlank()],
            ])
            // Options are filled in by JavaScript, so any submitted value is accepted
            ->add('tanMediaName', TextType::class, [
                'label' => 'TAN medium',
                'required' => false,
                'empty_data' => '',
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => null,
            'attr' => ['novalidate' => true],
            'tanModes' => [],
        ]);
    }
}
