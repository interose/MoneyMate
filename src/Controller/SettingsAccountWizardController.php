<?php

namespace App\Controller;

use App\Config\SubAccountUsage;
use App\Entity\Account;
use App\Form\AccountConnectionType;
use App\Form\AccountTanType;
use App\Lib\FinTs\FinTsOperation;
use App\Lib\FinTs\FinTsSymfonyAdapter;
use App\Lib\FinTs\TanRequiredException;
use App\Lib\Manager\AccountManager;
use App\Lib\Manager\SettingsManager;
use App\Lib\Manager\SubAccountManager;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Add bank connection: 1 connection + login, 2 TAN, 3 usage of the accounts.
 */
#[Route('/settings/account')]
class SettingsAccountWizardController extends AbstractController
{
    #[Route('/step1/{id}', name: 'app_settings_account_step1', defaults: ['id' => null], methods: ['GET', 'POST'])]
    public function step1(Request $request, AccountManager $accountManager, ?Account $account = null): Response
    {
        $isNew = null === $account;
        $account ??= new Account();
        $form = $this->createForm(AccountConnectionType::class, $account, ['credentials' => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $accountManager->create($account, $form->get('username')->getData(), $form->get('password')->getData());

            return $this->redirectToRoute('app_settings_account_step2', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('settings_account_wizard/step1.html.twig', [
            'form' => $form,
            'account' => $isNew ? null : $account,
        ]);
    }

    #[Route('/{id}/step2', name: 'app_settings_account_step2', methods: ['GET', 'POST'])]
    public function step2(Account $account, Request $request, FinTsSymfonyAdapter $finTsAdapter, AccountManager $accountManager): Response
    {
        $tanModes = [];
        $bankError = null;
        try {
            $tanModes = $finTsAdapter->getTanModes($account);
        } catch (\Throwable $e) {
            $bankError = $e->getMessage();
        }

        $form = $this->createForm(AccountTanType::class, null, ['tanModes' => $tanModes]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $accountManager->saveTan($account, (string) $form->get('tanMechanism')->getData(), (string) $form->get('tanMediaName')->getData());

            return $this->redirectToRoute('app_settings_account_step3', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        return $this->render('settings_account_wizard/step2.html.twig', [
            'form' => $form,
            'account' => $account,
            'bankError' => $bankError,
        ]);
    }

    #[Route('/{id}/step3', name: 'app_settings_account_step3', methods: ['GET', 'POST'])]
    public function step3(Account $account, Request $request, FinTsSymfonyAdapter $finTsAdapter, SubAccountManager $subAccountManager, SettingsManager $settingsManager): Response
    {
        if ($request->isMethod('POST')) {
            if ($this->isCsrfTokenValid('account-step3-'.$account->getId(), $request->request->getString('_token'))) {
                $subAccountManager->applyUsages($account, $request->request->all('usages'));
                $request->getSession()->remove($this->sessionKey($account));
                $message = sprintf('%s is set up.', $account->getName());
                if (null === $settingsManager->getMainAccount()) {
                    $message .= ' No main account yet: choose one with "Set as main".';
                }
                $this->addFlash('success', $message);

                return $this->redirectToRoute('app_settings_account_index', [], Response::HTTP_SEE_OTHER);
            }
        }

        try {
            $subAccounts = $this->loadSubAccounts($request, $account, $finTsAdapter, $subAccountManager);
        } catch (TanRequiredException $e) {
            return $this->render('settings_account_wizard/step3.html.twig', [
                'account' => $account,
                'challenge' => $e->getChallenge(),
            ]);
        } catch (\Throwable $e) {
            return $this->render('settings_account_wizard/step3.html.twig', [
                'account' => $account,
                'bankError' => $e->getMessage(),
            ]);
        }

        return $this->render('settings_account_wizard/step3.html.twig', [
            'account' => $account,
            'subAccounts' => $subAccounts,
            'usages' => SubAccountUsage::cases(),
            'mainId' => $this->findMainId($subAccounts, $subAccountManager),
        ]);
    }

    /**
     * TAN media of a TAN mode, as a list of names (account_tan_setup_controller.js).
     */
    #[Route('/{id}/fetch-tan-media', name: 'app_account_fetch_tanmedia', methods: ['GET'])]
    public function fetchTanMedia(Request $request, Account $account, FinTsSymfonyAdapter $finTsAdapter): JsonResponse
    {
        if (!$request->query->has('tan-mode')) {
            return new JsonResponse([], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $media = $finTsAdapter->getTanMedia($account, $request->query->getInt('tan-mode'));
        } catch (\Throwable $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_GATEWAY);
        }

        return new JsonResponse(array_values(array_map(fn ($medium) => $medium->getName(), $media)));
    }

    /**
     * The accounts the bank reports; kept in the session so a reload doesn't ask the bank again.
     *
     * @throws TanRequiredException
     */
    private function loadSubAccounts(Request $request, Account $account, FinTsSymfonyAdapter $finTsAdapter, SubAccountManager $subAccountManager): array
    {
        $session = $request->getSession();
        $key = $this->sessionKey($account);

        if (!$session->has($key)) {
            $sepaAccounts = $finTsAdapter->consumeResult($account, FinTsOperation::Subaccounts)
                ?? $finTsAdapter->getSubaccounts($account);
            $subAccounts = $subAccountManager->syncFromBank($account, $sepaAccounts);
            $session->set($key, array_map(fn ($sub) => $sub->getId(), $subAccounts));
        }

        $ids = $session->get($key);

        return $account->getSubAccounts()->filter(fn ($sub) => in_array($sub->getId(), $ids, true))->getValues();
    }

    private function findMainId(array $subAccounts, SubAccountManager $subAccountManager): ?int
    {
        foreach ($subAccounts as $subAccount) {
            if ($subAccountManager->isMain($subAccount)) {
                return $subAccount->getId();
            }
        }

        return null;
    }

    private function sessionKey(Account $account): string
    {
        return 'wizard_subaccounts_'.$account->getId();
    }
}
