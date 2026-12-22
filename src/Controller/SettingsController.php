<?php

namespace App\Controller;

use App\Form\SettingsType;
use App\Lib\Backup\DatabaseBackup;
use App\Lib\Manager\SettingsManager;
use App\Lib\Stock\ChampionUpdater;
use App\Repository\StockChampionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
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
        DatabaseBackup $backup,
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
            'backup' => $backup->dailyStatus() + ['directory' => $backup->directory(), 'keep' => DatabaseBackup::KEEP_DAILY],
        ]);
    }

    #[Route('/backup/export', name: 'app_settings_backup_export', methods: ['POST'])]
    public function exportBackup(Request $request, DatabaseBackup $backup): BinaryFileResponse
    {
        if (!$this->isCsrfTokenValid('backup-export', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $response = new BinaryFileResponse($backup->export(), 200, ['Cache-Control' => 'no-store'], false);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, 'moneymate-'.date('Y-m-d').'.db');
        $response->headers->set('Content-Type', 'application/vnd.sqlite3');

        return $response->deleteFileAfterSend();
    }
}
