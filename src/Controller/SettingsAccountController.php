<?php

namespace App\Controller;

use App\Entity\Account;
use App\Form\AccountConnectionType;
use App\Form\AccountCredentialsType;
use App\Form\AccountTanType;
use App\Lib\FinTs\FinTsSymfonyAdapter;
use App\Lib\Manager\AccountManager;
use App\Lib\Manager\SettingsManager;
use App\Repository\AccountRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/settings/account')]
class SettingsAccountController extends AbstractController
{
    private const TABS = ['general', 'credentials', 'tan'];

    #[Route('/', name: 'app_settings_account_index', methods: ['GET'])]
    public function index(AccountRepository $repository, SettingsManager $settingsManager, AccountManager $accountManager): Response
    {
        $accounts = $repository->findBy([], ['name' => 'ASC']);

        return $this->render('settings_account/index.html.twig', [
            'accounts' => $accounts,
            'mainAccount' => $settingsManager->get(SettingsManager::SETTING_MAIN_ACCOUNT),
            'tanMedia' => array_combine(
                array_map(fn (Account $a) => $a->getId(), $accounts),
                array_map(fn (Account $a) => $accountManager->getTanMediaName($a), $accounts),
            ),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_settings_account_edit', methods: ['GET', 'POST'])]
    public function edit(
        Account $account,
        Request $request,
        AccountManager $accountManager,
        FinTsSymfonyAdapter $finTsAdapter,
        SettingsManager $settingsManager,
        #[MapQueryParameter] string $tab = 'general',
    ): Response {
        $tab = in_array($tab, self::TABS, true) ? $tab : 'general';
        $bankError = null;

        if ('general' === $tab) {
            $form = $this->createForm(AccountConnectionType::class, $account);
        } elseif ('credentials' === $tab) {
            $form = $this->createForm(AccountCredentialsType::class);
        } else {
            $tanModes = [];
            try {
                $tanModes = $finTsAdapter->getTanModes($account);
            } catch (\Throwable $e) {
                $bankError = $e->getMessage();
            }
            $form = $this->createForm(AccountTanType::class, null, ['tanModes' => $tanModes]);
        }

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            match ($tab) {
                'general' => $accountManager->save($account),
                'credentials' => $accountManager->updateCredentials($account, (string) $form->get('username')->getData(), (string) $form->get('password')->getData()),
                'tan' => $accountManager->saveTan($account, (string) $form->get('tanMechanism')->getData(), (string) $form->get('tanMediaName')->getData()),
            };
            $this->addFlash('success', sprintf('%s saved.', $account->getName()));

            return $this->redirectToRoute('app_settings_account_edit', ['id' => $account->getId(), 'tab' => $tab], Response::HTTP_SEE_OTHER);
        }

        return $this->render('settings_account/edit.html.twig', [
            'account' => $account,
            'form' => $form,
            'tab' => $tab,
            'bankError' => $bankError,
            'tanMedium' => $accountManager->getTanMediaName($account),
            'transactionCount' => $accountManager->countTransactions($account),
            'mainAccount' => $settingsManager->get(SettingsManager::SETTING_MAIN_ACCOUNT),
        ]);
    }

    #[Route('/{id}/logo', name: 'app_settings_account_logo', methods: ['POST'])]
    public function refreshLogo(Account $account, Request $request, AccountManager $accountManager): Response
    {
        if ($this->isCsrfTokenValid('account-logo-'.$account->getId(), $request->request->getString('_token'))) {
            $accountManager->refreshLogo($account)
                ? $this->addFlash('success', 'Logo updated.')
                : $this->addFlash('error', sprintf('No logo found on %s.', $account->getWebsite() ?: 'the bank website'));
        }

        return $this->redirectToRoute('app_settings_account_edit', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/delete', name: 'app_settings_account_delete', methods: ['POST'])]
    public function delete(Account $account, Request $request, AccountManager $accountManager): Response
    {
        if (!$this->isCsrfTokenValid('account-delete-'.$account->getId(), $request->request->getString('_token'))) {
            return $this->redirectToRoute('app_settings_account_edit', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        $name = $account->getName();
        if (!$accountManager->remove($account)) {
            $this->addFlash('error', sprintf('%s still has imported transactions and stays.', $name));

            return $this->redirectToRoute('app_settings_account_edit', ['id' => $account->getId()], Response::HTTP_SEE_OTHER);
        }

        $this->addFlash('success', sprintf('%s removed.', $name));

        return $this->redirectToRoute('app_settings_account_index', [], Response::HTTP_SEE_OTHER);
    }
}
