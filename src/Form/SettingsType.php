<?php

namespace App\Form;

use App\Lib\Manager\SettingsManager;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Stock Champions settings. The main account is chosen in Accounts.
 */
class SettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add(SettingsManager::SETTING_STOCK_ACCOUNT_ENABLED, CheckboxType::class, [
                'required' => false,
            ])
            ->add(SettingsManager::SETTING_STOCK_PUBLISHER_USER, TextType::class, [
                'label' => 'Username',
                'required' => false,
                'empty_data' => '',
            ])
            ->add(SettingsManager::SETTING_STOCK_PUBLISHER_PW, PasswordType::class, [
                'label' => 'Password',
                'required' => false,
                'empty_data' => '',
            ])
            ->add(SettingsManager::SETTING_STOCK_DIVIDEND_URL, UrlType::class, [
                'label' => 'Champion CSV URL',
                'required' => false,
                'empty_data' => '',
                'default_protocol' => 'https',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'attr' => ['novalidate' => true],
            'constraints' => [new Callback([$this, 'validateFields'])],
        ]);
    }

    public function validateFields(array $data, ExecutionContextInterface $context): void
    {
        if (true === ($data[SettingsManager::SETTING_STOCK_ACCOUNT_ENABLED] ?? false)
            && empty($data[SettingsManager::SETTING_STOCK_DIVIDEND_URL])) {
            $context->buildViolation('Needed for the import while Stock Champions is enabled.')
                ->atPath(sprintf('[%s]', SettingsManager::SETTING_STOCK_DIVIDEND_URL))
                ->addViolation();
        }
    }
}
