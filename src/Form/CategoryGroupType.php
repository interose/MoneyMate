<?php

namespace App\Form;

use App\Entity\CategoryGroup;
use App\Lib\Manager\CategoryManager;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CategoryGroupType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var CategoryGroup|null $group */
        $group = $builder->getData();
        $palette = CategoryManager::PALETTE;
        // keep a colour from before the palette selectable
        if ($group?->getColor() && !in_array($group->getColor(), $palette, true)) {
            $palette[] = $group->getColor();
        }

        $builder
            ->add('name', TextType::class, [
                'label' => 'Group name',
                'empty_data' => '',
            ])
            ->add('color', ChoiceType::class, [
                'label' => 'Colour · 12-bit rainbow',
                'choices' => array_combine($palette, $palette),
                'expanded' => true,
            ])
            ->add('showOnOverview', CheckboxType::class, [
                'label' => 'Show on Overview',
                'required' => false,
            ])
            ->add('fixedCost', CheckboxType::class, [
                'label' => 'Count as fixed costs',
                'required' => false,
            ])
            ->add('budget', MoneyType::class, [
                'label' => 'Monthly budget',
                'currency' => false,
                'divisor' => 100,
                'scale' => 0,
                'required' => false,
                'html5' => false,
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CategoryGroup::class,
            'attr' => ['novalidate' => true],
        ]);
    }
}
