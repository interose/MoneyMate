<?php

namespace App\Controller;

use App\Form\SettingsType;
use App\Lib\Manager\SettingsManager;
use App\Lib\Stock\ChampionUpdater;
use App\Repository\StockChampionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/settings')]
class SettingsController extends AbstractController
{
    #[Route('/', name: 'app_settings_global_index', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        SettingsManager $settingsManager,
        ChampionUpdater $championUpdater,
        StockChampionRepository $stockChampionRepository,
    ): Response {
        $settings = $settingsManager->all();
        $hasPassword = !empty($settings[SettingsManager::SETTING_STOCK_PUBLISHER_PW] ?? null);
        unset($settings[SettingsManager::SETTING_MAIN_ACCOUNT], $settings[SettingsManager::SETTING_STOCK_PUBLISHER_PW]);

        $form = $this->createForm(SettingsType::class, $settings);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $settingsManager->setMany($form->getData());
            $this->addFlash('success', 'Settings saved.');

            return $this->redirectToRoute('app_settings_global_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('settings/index.html.twig', [
            'form' => $form,
            'hasPassword' => $hasPassword,
            'mainAccount' => $settingsManager->get(SettingsManager::SETTING_MAIN_ACCOUNT),
            'lastImport' => $championUpdater->getLastUpdated(),
            'stockCount' => $stockChampionRepository->count([]),
            'symfonyVersion' => Kernel::VERSION,
        ]);
    }
}
