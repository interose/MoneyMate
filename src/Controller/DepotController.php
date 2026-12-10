<?php

namespace App\Controller;

use App\Config\SubAccountUsage;
use App\Entity\SubAccount;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Depot\HoldingImporter;
use App\Lib\FinTs\FinTsOperation;
use App\Lib\FinTs\FinTsSymfonyAdapter;
use App\Lib\FinTs\TanRequiredException;
use App\Lib\Manager\DepotManager;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/depot')]
class DepotController extends AbstractController
{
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

    /**
     * Rendered into the depot frame: the TAN box or an error. A successful fetch
     * redirects to the depot page (a full visit, see TurboFrameRedirectSubscriber).
     */
    #[Route('/{id}/fetch', name: 'app_depot_fetch', methods: ['GET', 'POST'])]
    public function fetch(
        SubAccount $subAccount,
        FinTsSymfonyAdapter $finTsAdapter,
        HoldingImporter $importer,
        BookingMatcher $bookingMatcher,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
    ): Response {
        if (SubAccountUsage::DEPOT !== $subAccount->getUsage()) {
            throw $this->createNotFoundException('Not a depot.');
        }
        $account = $subAccount->getAccount();
        $view = ['subAccount' => $subAccount];

        try {
            $holdings = $finTsAdapter->consumeResult($account, FinTsOperation::StatementsOfHolding)
                ?? $finTsAdapter->getStatementsOfHolding($subAccount);
        } catch (TanRequiredException $e) {
            return $this->render('depot/fetch.html.twig', $view + ['state' => 'tan', 'challenge' => $e->getChallenge()]);
        } catch (\Throwable $e) {
            $logger->error('Fetching holdings failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return $this->render('depot/fetch.html.twig', $view + ['state' => 'error', 'message' => $e->getMessage()]);
        }

        $stats = $importer->import($holdings, $subAccount);
        $account->setLastFetchedAt(new \DateTimeImmutable());
        $entityManager->flush();
        $bookings = $bookingMatcher->match($subAccount);

        $this->addFlash('success', sprintf(
            '%d %s fetched%s.',
            $stats->positions,
            1 === $stats->positions ? 'position' : 'positions',
            $bookings ? sprintf(' · %d new %s recognized', $bookings, 1 === $bookings ? 'booking' : 'bookings') : '',
        ));

        return $this->redirectToRoute('app_depot_index', ['account' => $subAccount->getId()]);
    }
}
