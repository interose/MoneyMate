<?php

namespace App\Form;

use App\Entity\Category;
use App\Entity\CategoryAssignmentRule;
use App\Lib\Transaction\RuleMatcher;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class CategoryAssignmentRuleType extends AbstractType
{
    public function __construct(private readonly RuleMatcher $matcher)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Rule name',
                'empty_data' => '',
            ])
            ->add('type', ChoiceType::class, [
                'label' => 'Match type',
                'choices' => [
                    'Simple contains' => CategoryAssignmentRule::TYPE_SIMPLE,
                    'Regular expression' => CategoryAssignmentRule::TYPE_REGEX,
                ],
                'expanded' => true,
            ])
            ->add('rule', TextType::class, [
                'label' => 'Pattern',
                'empty_data' => '',
            ])
            ->add('flags', ChoiceType::class, [
                'label' => 'Flags',
                'choices' => ['case-insensitive' => 'i', 'multiline' => 'm', 'whole field' => 'w'],
                'expanded' => true,
                'multiple' => true,
                'required' => false,
            ])
            ->add('transactionField', ChoiceType::class, [
                'label' => 'Apply to field',
                'choices' => array_flip(CategoryAssignmentRule::AVAILABLE_TRANSACTION_FIELDS),
            ])
            ->add('category', EntityType::class, [
                'label' => 'Assign category',
                'class' => Category::class,
                'choice_label' => 'name',
                'placeholder' => 'Choose category…',
            ])
            ->add('priority', ChoiceType::class, [
                'label' => 'Priority',
                'choices' => array_flip(CategoryAssignmentRule::PRIORITIES),
            ])
            ->add('active', ChoiceType::class, [
                'label' => 'Status',
                'choices' => ['Active' => true, 'Inactive' => false],
            ])
            ->add('applyToUncategorized', CheckboxType::class, [
                'mapped' => false,
                'required' => false,
                'data' => true,
            ])
        ;

        $builder->get('flags')->addModelTransformer(new CallbackTransformer(
            fn (?string $flags): array => str_split((string) $flags),
            fn (?array $flags): string => implode('', $flags ?? []),
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CategoryAssignmentRule::class,
            'attr' => ['novalidate' => true],
            'constraints' => [new Callback([$this, 'validateRegex'])],
        ]);
    }

    public function validateRegex(CategoryAssignmentRule $rule, ExecutionContextInterface $context): void
    {
        if ($rule->isRegex() && '' !== (string) $rule->getRule() && null === $this->matcher->compile($rule)) {
            $context->buildViolation('This is not a valid regular expression.')
                ->atPath('rule')
                ->addViolation();
        }
    }
}
