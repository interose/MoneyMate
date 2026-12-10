<?php

namespace App\Controller;

use App\Entity\Account;
use App\Entity\SubAccount;
use App\Lib\Depot\BookingMatcher;
use App\Lib\FinTs\FinTsOperation;
use App\Lib\FinTs\FinTsSymfonyAdapter;
use App\Lib\FinTs\TanRequiredException;
use App\Lib\Transaction\ImportHandler;
use Fhp\CurlException;
use Fhp\Protocol\ServerException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/account')]
class AccountController extends AbstractController
{
    private const STATEMENT_DAYS = 90;

    /**
     * Rendered into the transaction-list frame: either the TAN box, the import
     * result or an error. After a resolved TAN the poll controller loads this
     * route again, which then picks up the stored result.
     */
    #[Route('/{id}/update-statements', name: 'app_account_update_statements', methods: ['GET', 'POST'])]
    public function updateAccountStatements(
        SubAccount $subAccount,
        FinTsSymfonyAdapter $finTsAdapter,
        ImportHandler $importHandler,
        BookingMatcher $bookingMatcher,
        LoggerInterface $logger,
        EntityManagerInterface $entityManager,
    ): Response {
        $account = $subAccount->getAccount();
        $view = ['subAccount' => $subAccount, 'days' => self::STATEMENT_DAYS];

        try {
            $transactions = $finTsAdapter->consumeResult($account, FinTsOperation::StatementsOfAccount)
                ?? $finTsAdapter->getStatementsOfAccount(
                    $subAccount,
                    new \DateTime(sprintf('-%d days', self::STATEMENT_DAYS)),
                    new \DateTime(),
                );
        } catch (TanRequiredException $e) {
            return $this->render('account/fetchStatements.html.twig', $view + [
                'state' => 'tan',
                'challenge' => $e->getChallenge(),
            ]);
        } catch (\Throwable $e) {
            $logger->error('Fetching statements failed: {message}', ['message' => $e->getMessage(), 'exception' => $e]);

            return $this->render('account/fetchStatements.html.twig', $view + [
                'state' => 'error',
                'message' => $e->getMessage(),
            ]);
        }

        $stats = $importHandler->import($transactions, $subAccount);
        $account->setLastFetchedAt(new \DateTimeImmutable());
        $entityManager->flush();
        $bookingMatcher->matchAll();

        return $this->render('account/fetchStatements.html.twig', $view + [
            'state' => 'done',
            'stats' => $stats,
        ]);
    }

    #[Route('/tan-poll/{id}', name: 'app_account_tan_poll', methods: ['POST', 'GET'])]
    public function tanPoll(Account $account, FinTsSymfonyAdapter $finTsAdapter): Response
    {
        try {
            $resolved = $finTsAdapter->checkPending($account);
        } catch (\LogicException) {
            // Nothing pending (any more): let the caller continue.
            return new Response(status: Response::HTTP_OK);
        } catch (CurlException|ServerException) {
            return new Response(status: Response::HTTP_BAD_GATEWAY);
        }

        return new Response(status: $resolved ? Response::HTTP_OK : Response::HTTP_ACCEPTED);
    }
}
