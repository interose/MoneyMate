<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Living reference of the Graphite design tokens and the Ui:* base components. Only available in dev.
 */
final class StyleguideController extends AbstractController
{
    #[Route('/styleguide', name: 'app_styleguide', env: 'dev')]
    public function index(): Response
    {
        return $this->render('styleguide/index.html.twig', [
            'rules' => [
                ['name' => 'Streaming', 'priority' => 1, 'regex' => true, 'pattern' => '/(spotify|netflix|disney)/i', 'field' => 'Payee', 'category' => 'Subscriptions', 'group' => 'Leisure', 'color' => '#0099cc', 'matches' => 24, 'active' => true],
                ['name' => 'Salary', 'priority' => 1, 'regex' => false, 'pattern' => 'Gehalt', 'field' => 'Purpose', 'category' => 'Salary', 'group' => 'Income', 'color' => '#44dd88', 'matches' => 12, 'active' => true],
                ['name' => 'Fuel stations', 'priority' => 2, 'regex' => true, 'pattern' => '/^(aral|shell|esso|jet)/i', 'field' => 'Payee', 'category' => 'Fuel', 'group' => 'Mobility', 'color' => '#ee9944', 'matches' => 11, 'active' => true],
                ['name' => 'Online shops', 'priority' => 4, 'regex' => true, 'pattern' => '/(zalando|amazon|ebay)/i', 'field' => 'Payee + purpose', 'category' => 'Online shopping', 'group' => 'Shopping', 'color' => '#cc6666', 'matches' => 31, 'active' => false],
            ],
            'transactions' => [
                ['date' => '02.11.', 'payee' => 'REWE Markt', 'purpose' => 'Kartenzahlung Marktoberdorf', 'category' => 'Groceries', 'group' => 'Household', 'color' => '#22ccbb', 'amount' => -8437],
                ['date' => '03.11.', 'payee' => 'Stadtwerke', 'purpose' => 'Abschlag Strom 11/2026', 'category' => 'Electricity', 'group' => 'Housing', 'color' => '#881177', 'amount' => -9600],
                ['date' => '04.11.', 'payee' => 'Aral Station', 'purpose' => 'Kartenzahlung', 'category' => 'Fuel', 'group' => 'Mobility', 'color' => '#ee9944', 'amount' => -7218, 'selected' => true],
                ['date' => '07.11.', 'payee' => 'Spotify AB', 'purpose' => 'Premium Family', 'category' => 'Subscriptions', 'group' => 'Leisure', 'color' => '#0099cc', 'amount' => -1799],
                ['date' => '12.11.', 'payee' => 'PayPal Europe', 'purpose' => 'Zahlung an Händler 1043…', 'category' => null, 'group' => null, 'color' => null, 'amount' => -4500],
                ['date' => '20.11.', 'payee' => 'Employer GmbH', 'purpose' => 'Gehalt 11/2026', 'category' => 'Salary', 'group' => 'Income', 'color' => '#44dd88', 'amount' => 365323],
            ],
        ]);
    }
}
