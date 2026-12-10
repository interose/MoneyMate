<?php

namespace App\Controller;

use App\Config\SubAccountUsage;
use App\Entity\Account;
use App\Entity\SubAccount;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Depot\HoldingImporter;
use App\Lib\FinTs\FinTsOperation;
use App\Lib\FinTs\FinTsSymfonyAdapter;
use App\Lib\FinTs\TanRequiredException;
use App\Lib\Manager\DepotManager;
use App\Lib\Manager\SettingsManager;
use App\Lib\Transaction\ImportHandler;
use App\Repository\SecurityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/depot')]
class DepotController extends AbstractController
{
    /** Days of clearing-account statements fetched with the depot (same window as Transactions) */
    private const CLEARING_DAYS = 90;

    #[Route('/', name: 'app_depot_index', methods: ['GET'])]
    public function index(DepotManager $depotManager, #[MapQueryParameter] ?int $account = null): Response
    {
        $depots = $depotManager->getDepots();
        $selected = array_filter($depots, static fn (SubAccount $d): bool => $d->getId() === $account);
        $depot = reset($selected) ?: ($depots[0] ?? null);

        return $this->render('depot/index.html.twig', [
            'depots' => $depots,
            'depot' => $depot,
            'data' => $depot ? $depotManager->build($depot) : null,
        ]);
    }

    #[Route('/{id}/position/{isin}', name: 'app_depot_position', methods: ['GET'], requirements: ['isin' => '[A-Z]{2}[A-Z0-9]{9}[0-9]'])]
    public function position(SubAccount $subAccount, string $isin, DepotManager $depotManager, SecurityRepository $securityRepository): Response
    {
        $this->assertDepot($subAccount);
        $security = $securityRepository->findOneBy(['isin' => $isin]);
        if (null === $security || !in_array($security, $securityRepository->findHeldIn($subAccount), true)) {
            throw $this->createNotFoundException('This security was never in the depot.');
        }

        return $this->render('depot/position.html.twig', [
            'depot' => $subAccount,
            'p' => $depotManager->buildPosition($subAccount, $security),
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
