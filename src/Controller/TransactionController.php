<?php

namespace App\Controller;

use App\Entity\SplitTransaction;
use App\Entity\Transaction;
use App\Form\TransactionType;
use App\Lib\Manager\SettingsManager;
use App\Repository\CategoryRepository;
use App\Repository\SplitTransactionRepository;
use App\Repository\TransactionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\UX\Turbo\TurboBundle;

class TransactionController extends AbstractController
{
    #[Route('/transaction', name: 'app_transaction_index', methods: ['GET'])]
    public function index(
        TransactionRepository $repository,
        CategoryRepository $categoryRepository,
        SettingsManager $settingsManager,
        Request $request,
        #[MapQueryParameter] ?int $month = null,
        #[MapQueryParameter] ?int $year = null,
        #[MapQueryParameter] string $sort = 'valutaDate',
        #[MapQueryParameter] string $sortDirection = 'asc',
        #[MapQueryParameter] ?string $query = null,
    ): Response {
        if (null === $month) {
            $month = date('n');
        }

        if (null === $year) {
            $year = date('Y');
        }

        $validSorts = ['valutaDate', 'category'];
        $sort = in_array($sort, $validSorts) ? $sort : 'valutaDate';
        $sortDirection = 'desc' === strtolower($sortDirection) ? 'desc' : 'asc';

        $searchTotal = null;
        $mainAccount = $settingsManager->getMainAccount();
        if ($mainAccount) {
            $transactions = $repository->findBySearch($mainAccount, $month, $year, $sort, $sortDirection, $query);
            if (TransactionRepository::isSearch($query) && TransactionRepository::SEARCH_LIMIT === count($transactions)) {
                $searchTotal = $repository->countBySearch($mainAccount, $query);
            }
        } else {
            $transactions = [];
            $this->addFlash('error_static', 'Please set a main account in the settings.');
        }

        $templateParams = [
            'transactions' => $transactions,
            'month' => $month,
            'year' => $year,
            'sort' => $sort,
            'sortDirection' => $sortDirection,
            'categoryGroups' => $categoryRepository->getCategoriesForDropdown(),
            'query' => $query,
            'isSearch' => TransactionRepository::isSearch($query),
            'searchTotal' => $searchTotal,
        ];

        if (TurboBundle::STREAM_FORMAT === $request->getPreferredFormat()) {
            return $this->render('transaction/index.stream.html.twig', $templateParams);
        }

        return $this->render('transaction/index.html.twig', $templateParams);
    }



    #[Route('/transaction/set-category', name: 'app_transaction_set_category', methods: ['POST'])]
    public function editCategory(TransactionRepository $transactionRepository, SplitTransactionRepository $splitTransactionRepository, EntityManagerInterface $entityManager, CategoryRepository $categoryRepository, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('transaction-category', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        $transaction = $transactionRepository->find($request->request->getInt('transactionId'));
        $category = $categoryRepository->find($request->request->getInt('categoryId'));
        if (null === $transaction || null === $category) {
            throw $this->createNotFoundException('Transaction or category not found.');
        }
        $splitFirst = $request->request->getBoolean('splitFirst', false);

        $request->setRequestFormat(TurboBundle::STREAM_FORMAT);

        if ($request->request->has('splitTransactionId') && 0 !== $request->request->getInt('splitTransactionId')) {
            $splitTransaction = $splitTransactionRepository->find($request->request->getInt('splitTransactionId'));
            if (null === $splitTransaction || $splitTransaction->getTransaction() !== $transaction) {
                throw $this->createNotFoundException('Split part not found.');
            }

            $splitTransaction->setCategory($category);
            $entityManager->persist($transaction);
            $entityManager->flush();

            $this->addFlash('success', 'Transaction updated!');

            return $this->render('transaction/row.stream.html.twig', [
                'transaction' => $transaction,
                'splitTransaction' => $splitTransaction,
                'splitFirst' => $splitFirst,
            ]);
        } else {
            $transaction->setCategory($category);
            $entityManager->persist($transaction);
            $entityManager->flush();

            $this->addFlash('success', 'Transaction updated!');

            return $this->render('transaction/row.stream.html.twig', [
                'transaction' => $transaction,
            ]);
        }
    }

    #[Route('/transaction/{id}/update', name: 'app_transaction_update', methods: ['GET', 'POST'])]
    public function saveSplit(Transaction $transaction, Request $request, EntityManagerInterface $entityManager, CategoryRepository $categoryRepository): Response
    {
        if (!$transaction->hasSplitTransactions()) {
            // Start with one part that covers the whole amount, so the dialog opens ready to split
            $transaction->addSplitTransaction(
                (new SplitTransaction())
                    ->setAmount($transaction->getAmount())
                    ->setCategory($transaction->getCategory())
            );
        }

        $form = $this->createForm(TransactionType::class, $transaction, [
            'action' => $this->generateUrl('app_transaction_update', ['id' => $transaction->getId()]),
        ]);

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($transaction);
            $entityManager->flush();

            $this->addFlash('success', 'Successful updated!');

            return $this->redirectToRoute('app_transaction_index', [
                'year' => $transaction->getValutaDate()->format('Y'),
                'month' => $transaction->getValutaDate()->format('n'),
            ], Response::HTTP_SEE_OTHER);
        }

        return $this->render('transaction/splitTransaction.html.twig', [
            'transaction' => $transaction,
            'form' => $form,
        ]);
    }
}
