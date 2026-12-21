<?php

namespace App\Controller;

use App\Entity\Account;
use App\Entity\SubAccount;
use App\Lib\Depot\BookingMatcher;
use App\Lib\FinTs\FinTsOperation;
use App\Lib\FinTs\FinTsSymfonyAdapter;
use App\Lib\FinTs\TanRequiredException;
use App\Lib\Transaction\ImportHandler;
use App\Lib\Transaction\StatementPeriod;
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
        StatementPeriod $statementPeriod,
        LoggerInterface $logger,
        EntityManagerInterface $entityManager,
    ): Response {
        $account = $subAccount->getAccount();
        $from = $statementPeriod->getStart($subAccount);
        $view = ['subAccount' => $subAccount, 'from' => $from];

        try {
            $transactions = $finTsAdapter->consumeResult($account, FinTsOperation::StatementsOfAccount)
                ?? $finTsAdapter->getStatementsOfAccount(
                    $subAccount,
                    \DateTime::createFromImmutable($from),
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
    public function tanPoll(Account $account, FinTsSymfonyAdapter $finTsAdapter, LoggerInterface $logger): Response
    {
        try {
            $resolved = $finTsAdapter->checkPending($account);
        } catch (\LogicException) {
            // Nothing pending (any more): let the caller continue.
            return new Response(status: Response::HTTP_OK);
        } catch (ServerException $e) {
            // Only the bank's codes and texts: the request segments stay out of the log.
            $logger->error('TAN poll: bank answered with an error. {errors}', [
                'errors' => implode(' | ', array_map('strval', array_merge($e->getErrors(), $e->getWarnings()))),
                'account' => $account->getId(),
            ]);

            return new Response(status: Response::HTTP_BAD_GATEWAY);
        } catch (CurlException $e) {
            $logger->error('TAN poll: bank not reachable. {message}', ['message' => $e->getMessage(), 'account' => $account->getId()]);

            return new Response(status: Response::HTTP_BAD_GATEWAY);
        }

        return new Response(status: $resolved ? Response::HTTP_OK : Response::HTTP_ACCEPTED);
    }
}
