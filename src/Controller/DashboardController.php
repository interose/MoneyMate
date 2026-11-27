<?php

namespace App\Controller;

use App\Lib\Manager\OverviewManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard', methods: ['GET'])]
    public function index(OverviewManager $overviewManager, #[MapQueryParameter] string $month = ''): Response
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m', $month) ?: new \DateTimeImmutable('first day of this month');

        return $this->render('dashboard/index.html.twig', $overviewManager->build($date));
    }
}
