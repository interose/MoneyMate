<?php

namespace App\Form;

use App\Entity\Category;
use App\Entity\CategoryGroup;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class CategoryType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => 'Name',
                'empty_data' => '',
            ])
            ->add('categoryGroup', EntityType::class, [
                'label' => 'Group',
                'class' => CategoryGroup::class,
                'choice_label' => 'name',
                'placeholder' => 'Ungrouped',
                'required' => false,
            ])
            // Stored as "ignore" flags, shown as "show" switches
            ->add('dashboardIgnore', CheckboxType::class, [
                'label' => 'Show on Overview',
                'required' => false,
            ])
            ->add('treeIgnore', CheckboxType::class, [
                'label' => 'Show in tree',
                'required' => false,
            ])
            ->add('savings', CheckboxType::class, [
                'label' => 'Counts as saving',
                'required' => false,
            ])
        ;

        $invert = new CallbackTransformer(fn (?bool $ignore): bool => !$ignore, fn (?bool $show): bool => !$show);
        $builder->get('dashboardIgnore')->addModelTransformer($invert);
        $builder->get('treeIgnore')->addModelTransformer($invert);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Category::class,
            'attr' => ['novalidate' => true],
        ]);
    }
}
