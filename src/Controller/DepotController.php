<?php

namespace App\Controller;

use App\Config\SubAccountUsage;
use App\Entity\Account;
use App\Entity\SubAccount;
use App\Form\AssetType;
use App\Form\PlanType;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Depot\HoldingImporter;
use App\Lib\FinTs\FinTsOperation;
use App\Lib\FinTs\FinTsSymfonyAdapter;
use App\Lib\FinTs\TanRequiredException;
use App\Lib\Manager\DepotManager;
use App\Lib\Manager\PlanManager;
use App\Lib\Manager\SettingsManager;
use App\Lib\Market\PriceUpdater;
use App\Lib\Transaction\ImportHandler;
use App\Repository\AssetPriceRepository;
use App\Repository\AssetRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/depot')]
class DepotController extends AbstractController
{
    /** Days of clearing-account statements fetched with the depot (same window as Transactions) */
    private const CLEARING_DAYS = 90;

    #[Route('/', name: 'app_depot_index', methods: ['GET'])]
    public function index(
        DepotManager $depotManager,
        PlanManager $planManager,
        #[MapQueryParameter] ?int $account = null,
        #[MapQueryParameter] string $sort = 'value',
        #[MapQueryParameter] string $dir = 'desc',
    ): Response {
        if (!array_key_exists($sort, DepotManager::POSITION_SORTS)) {
            $sort = 'value';
            $dir = 'desc';
        }
        $dir = 'asc' === $dir ? 'asc' : 'desc';
        $depots = $depotManager->getDepots();
        $depot = $this->select($depots, $account);
        $data = $depot ? $depotManager->build($depot, $sort, $dir) : null;

        return $this->render('depot/index.html.twig', [
            'depots' => $depots,
            'depot' => $depot,
            'data' => $data,
            'plan' => $data && $data['date'] ? $planManager->build($data) : null,
            'sort' => ['key' => $sort, 'dir' => $dir],
        ]);
    }

    /**
     * "Goal & planning": the assumptions are settings, everything else is calculated from them.
     */
    #[Route('/plan', name: 'app_depot_plan', methods: ['GET', 'POST'])]
    public function plan(Request $request, DepotManager $depotManager, PlanManager $planManager, #[MapQueryParameter] ?int $account = null): Response
    {
        $depot = $this->select($depotManager->getDepots(), $account);
        $data = $depot ? $depotManager->build($depot) : null;
        if (!$data || !$data['date']) {
            return $this->redirectToRoute('app_depot_index', $depot ? ['account' => $depot->getId()] : []);
        }

        $form = $this->createForm(PlanType::class, $planManager->getAssumptions());
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $planManager->saveAssumptions($form->getData());

            return $this->redirectToRoute('app_depot_plan', ['account' => $depot->getId()], Response::HTTP_SEE_OTHER);
        }
        $plan = $planManager->build($data);

        return $this->render('depot/plan.html.twig', [
            'depot' => $depot,
            'data' => $data,
            'form' => $form,
            'plan' => $plan,
            'standing' => $planManager->standing($data, $plan['savings']),
        ]);
    }

    #[Route('/prices', name: 'app_depot_prices', methods: ['POST'])]
    public function updatePrices(Request $request, PriceUpdater $updater): Response
    {
        if (!$this->isCsrfTokenValid('depot-prices', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $stats = $updater->updateAll();

        if ($stats['assets'] > 0) {
            $this->addFlash('success', sprintf('Prices updated for %d assets (%d new closes).', $stats['assets'], $stats['prices']));
        }
        if ($stats['rateLimited']) {
            $this->addFlash('error', sprintf('Yahoo Finance refuses requests at the moment, %d assets are still missing. Try again later – prices already stored are kept.', count($stats['failed'])));
        } elseif ($stats['failed']) {
            $this->addFlash('error', sprintf('No prices for %s – the price service did not answer.', implode(', ', array_slice($stats['failed'], 0, 5)).(count($stats['failed']) > 5 ? ' …' : '')));
        }
        if ($stats['unknown']) {
            $this->addFlash('warning', sprintf('No price symbol found for %s – you can enter one on the position page (Edit).', implode(', ', array_slice($stats['unknown'], 0, 5)).(count($stats['unknown']) > 5 ? ' …' : '')));
        }
        $back = $request->request->getString('account');

        return $this->redirectToRoute('app_depot_index', $back ? ['account' => $back] : [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Name, class, price symbol, country and sector of an asset (modal on the position page). A new symbol drops the
     * prices of the old one; the next price update loads the history again.
     */
    #[Route('/{id}/position/{isin}/edit', name: 'app_depot_asset_edit', methods: ['GET', 'POST'], requirements: ['isin' => '[A-Z]{2}[A-Z0-9]{9}[0-9]'])]
    public function editAsset(Request $request, SubAccount $subAccount, string $isin, AssetRepository $assetRepository, AssetPriceRepository $priceRepository, EntityManagerInterface $entityManager): Response
    {
        $this->assertDepot($subAccount);
        $asset = $assetRepository->findOneBy(['isin' => $isin]) ?? throw $this->createNotFoundException();
        $oldTicker = $asset->getTicker();
        $form = $this->createForm(AssetType::class, $asset, [
            'action' => $this->generateUrl('app_depot_asset_edit', ['id' => $subAccount->getId(), 'isin' => $isin]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $ticker = $asset->getTicker() ? strtoupper(trim($asset->getTicker())) : null;
            $asset->setTicker($ticker);
            if ($ticker !== $oldTicker) {
                $priceRepository->removeFor($asset);
                $asset->setPriceCurrency(null)->setTickerCheckedAt($ticker ? new \DateTimeImmutable() : null)->setProfileCheckedAt(null);
            }
            $entityManager->flush();
            $this->addFlash('success', $ticker !== $oldTicker && $ticker ? 'Saved. “Update prices” loads the prices for '.$ticker.'.' : 'Saved.');

            return $this->redirectToRoute('app_depot_position', ['id' => $subAccount->getId(), 'isin' => $isin], Response::HTTP_SEE_OTHER);
        }

        return $this->render('depot/asset_modal.html.twig', ['form' => $form, 'asset' => $asset, 'depot' => $subAccount]);
    }

    #[Route('/{id}/position/{isin}', name: 'app_depot_position', methods: ['GET'], requirements: ['isin' => '[A-Z]{2}[A-Z0-9]{9}[0-9]'])]
    public function position(SubAccount $subAccount, string $isin, DepotManager $depotManager, AssetRepository $assetRepository): Response
    {
        $this->assertDepot($subAccount);
        $asset = $assetRepository->findOneBy(['isin' => $isin]);
        if (null === $asset || !in_array($asset, $assetRepository->findHeldIn($subAccount), true)) {
            throw $this->createNotFoundException('This asset was never in the depot.');
        }

        return $this->render('depot/position.html.twig', [
            'depot' => $subAccount,
            'p' => $depotManager->buildPosition($subAccount, $asset),
        ]);
    }

    /**
     * Step 1 of a depot fetch, rendered into the depot frame: the holdings. When the depot has
     * its own clearing account (not the main account, which Transactions fetches), step 2
     * fetches that account's statements so its buys, sells and dividends can be recognized.
     * Either step can stop for a TAN; a finished fetch redirects to the depot page
     * (a full visit, see TurboFrameRedirectSubscriber).
     */
    #[Route('/{id}/fetch', name: 'app_depot_fetch', methods: ['GET', 'POST'])]
    public function fetch(
        SubAccount $subAccount,
        FinTsSymfonyAdapter $finTsAdapter,
        HoldingImporter $importer,
        ImportHandler $importHandler,
        BookingMatcher $bookingMatcher,
        SettingsManager $settingsManager,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
    ): Response {
        $this->assertDepot($subAccount);
        $account = $subAccount->getAccount();

        try {
            $holdings = $finTsAdapter->consumeResult($account, FinTsOperation::StatementsOfHolding)
                ?? $finTsAdapter->getStatementsOfHolding($subAccount);
        } catch (TanRequiredException $e) {
            return $this->renderTan($subAccount, $account, $e, $this->generateUrl('app_depot_fetch', ['id' => $subAccount->getId()]));
        } catch (\Throwable $e) {
            return $this->renderError($subAccount, 'Fetching holdings failed', $e, $logger, $this->generateUrl('app_depot_fetch', ['id' => $subAccount->getId()]));
        }

        $stats = $importer->import($holdings, $subAccount);
        $account->setLastFetchedAt(new \DateTimeImmutable());
        $entityManager->flush();
        $this->addFlash('success', sprintf('%d %s fetched.', $stats->positions, 1 === $stats->positions ? 'position' : 'positions'));

        return $this->fetchBookings($subAccount, $finTsAdapter, $importHandler, $bookingMatcher, $settingsManager, $entityManager, $logger);
    }

    /**
     * Step 2 (also the resume URL after a TAN for it): statements of the clearing account, then
     * the booking recognition.
     */
    #[Route('/{id}/fetch-bookings', name: 'app_depot_fetch_bookings', methods: ['GET', 'POST'])]
    public function fetchBookings(
        SubAccount $subAccount,
        FinTsSymfonyAdapter $finTsAdapter,
        ImportHandler $importHandler,
        BookingMatcher $bookingMatcher,
        SettingsManager $settingsManager,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
    ): Response {
        $this->assertDepot($subAccount);
        $clearing = $subAccount->getClearingAccount();

        if ($clearing && $clearing->isEnabled() && $clearing->getId() !== $settingsManager->getMainAccount()?->getId()) {
            $bank = $clearing->getAccount();
            try {
                $transactions = $finTsAdapter->consumeResult($bank, FinTsOperation::StatementsOfAccount)
                    ?? $finTsAdapter->getStatementsOfAccount($clearing, new \DateTime(sprintf('-%d days', self::CLEARING_DAYS)), new \DateTime());
            } catch (TanRequiredException $e) {
                return $this->renderTan($subAccount, $bank, $e, $this->generateUrl('app_depot_fetch_bookings', ['id' => $subAccount->getId()]));
            } catch (\Throwable $e) {
                return $this->renderError($subAccount, 'Fetching the clearing account failed', $e, $logger, $this->generateUrl('app_depot_fetch_bookings', ['id' => $subAccount->getId()]));
            }

            $importHandler->import($transactions, $clearing);
            $bank->setLastFetchedAt(new \DateTimeImmutable());
            $entityManager->flush();
        }

        $bookings = $bookingMatcher->match($subAccount);
        if ($bookings > 0) {
            $this->addFlash('success', sprintf('%d new %s recognized.', $bookings, 1 === $bookings ? 'booking' : 'bookings'));
        }

        return $this->redirectToRoute('app_depot_index', ['account' => $subAccount->getId()]);
    }

    /**
     * The depot asked for, otherwise the first one.
     *
     * @param SubAccount[] $depots
     */
    private function select(array $depots, ?int $id): ?SubAccount
    {
        foreach ($depots as $depot) {
            if ($depot->getId() === $id) {
                return $depot;
            }
        }

        return $depots[0] ?? null;
    }

    private function assertDepot(SubAccount $subAccount): void
    {
        if (SubAccountUsage::DEPOT !== $subAccount->getUsage()) {
            throw $this->createNotFoundException('Not a depot.');
        }
    }

    private function renderTan(SubAccount $depot, Account $bank, TanRequiredException $e, string $resumeUrl): Response
    {
        return $this->render('depot/fetch.html.twig', [
            'subAccount' => $depot,
            'bank' => $bank,
            'state' => 'tan',
            'challenge' => $e->getChallenge(),
            'resumeUrl' => $resumeUrl,
        ]);
    }

    private function renderError(SubAccount $depot, string $title, \Throwable $e, LoggerInterface $logger, string $retryUrl): Response
    {
        $logger->error($title.': {message}', ['message' => $e->getMessage(), 'exception' => $e]);

        return $this->render('depot/fetch.html.twig', [
            'subAccount' => $depot,
            'bank' => $depot->getAccount(),
            'state' => 'error',
            'title' => $title,
            'message' => $e->getMessage(),
            'resumeUrl' => $retryUrl,
        ]);
    }
}
