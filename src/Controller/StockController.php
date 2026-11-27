<?php

namespace App\Controller;

use App\Config\StockComment;
use App\Config\StockTrend;
use App\Lib\Manager\SettingsManager;
use App\Lib\Stock\ChampionUpdater;
use App\Repository\StockChampionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/stock')]
class StockController extends AbstractController
{
    /** Recommendation filters offered on the page (the other values are not interesting). */
    private const COMMENT_FILTERS = [StockComment::BUY, StockComment::REBUY];

    #[Route('/', name: 'app_stock_index', methods: ['GET'])]
    public function index(
        StockChampionRepository $repository,
        ChampionUpdater $updater,
        SettingsManager $settingsManager,
        #[MapQueryParameter] string $sort = 'name',
        #[MapQueryParameter] string $dir = 'asc',
        #[MapQueryParameter] string $query = '',
        #[MapQueryParameter] string $comment = '',
        #[MapQueryParameter] string $trend = '',
        #[MapQueryParameter] string $industry = '',
    ): Response {
        $sort = array_key_exists($sort, StockChampionRepository::SORTS) ? $sort : 'name';
        $dir = 'desc' === $dir ? 'desc' : 'asc';
        $comment = StockComment::tryFrom($comment);
        $comment = in_array($comment, self::COMMENT_FILTERS, true) ? $comment : null;
        $trend = StockTrend::tryFrom($trend);
        $industries = $repository->findIndustries();
        $industry = in_array($industry, $industries, true) ? $industry : null;

        return $this->render('stock/index.html.twig', [
            'champions' => $repository->findBySearchAndFilter($sort, $dir, trim($query), $comment?->value, $trend?->value, $industry),
            'total' => $repository->count([]),
            'commentCounts' => $repository->countBy('comment'),
            'trendCounts' => $repository->countBy('trend'),
            'commentFilters' => self::COMMENT_FILTERS,
            'trends' => StockTrend::cases(),
            'industries' => $industries,
            'filter' => [
                'sort' => $sort,
                'dir' => $dir,
                'query' => trim($query),
                'comment' => $comment?->value,
                'trend' => $trend?->value,
                'industry' => $industry,
            ],
            'lastUpdate' => $updater->getLastUpdated(),
            'canUpdate' => !empty($settingsManager->get(SettingsManager::SETTING_STOCK_DIVIDEND_URL)),
        ]);
    }

    #[Route('/update', name: 'app_stock_update', methods: ['GET'])]
    public function update(ChampionUpdater $updater, Request $request): Response
    {
        $returnRoute = 'settings' === $request->query->get('from') ? 'app_settings_global_index' : 'app_stock_index';

        try {
            if ($updater->getUpdate()) {
                $this->addFlash('success', 'Champions updated.');
            } else {
                $this->addFlash('notice', 'Nothing to do.');
            }
        } catch (\Exception $e) {
            $this->addFlash('error_static', $e->getMessage());
        }

        return $this->redirectToRoute($returnRoute, [], Response::HTTP_SEE_OTHER);
    }
}
