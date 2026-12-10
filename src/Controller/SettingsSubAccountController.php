<?php

namespace App\Controller;

use App\Config\SubAccountUsage;
use App\Entity\SubAccount;
use App\Form\SubAccountType;
use App\Lib\Depot\BookingMatcher;
use App\Lib\Manager\SubAccountManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/settings/subaccount')]
class SettingsSubAccountController extends AbstractController
{
    #[Route('/{id}/edit', name: 'app_settings_subaccount_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SubAccount $subAccount, EntityManagerInterface $entityManager, SubAccountManager $subAccountManager, BookingMatcher $bookingMatcher): Response
    {
        $form = $this->createForm(SubAccountType::class, $subAccount, [
            'action' => $this->generateUrl('app_settings_subaccount_edit', ['id' => $subAccount->getId()]),
            'is_main' => $subAccountManager->isMain($subAccount),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            if (SubAccountUsage::DEPOT !== $subAccount->getUsage()) {
                $subAccount->setClearingAccount(null);
            }
            $entityManager->flush();
            if (SubAccountUsage::DEPOT === $subAccount->getUsage()) {
                $bookingMatcher->match($subAccount);
            }
            if ($form->get('main')->getData()) {
                $subAccountManager->setMain($subAccount);
            }
            if ($subAccountManager->isMain($subAccount) && !$subAccount->canBeMain()) {
                $this->addFlash('error', 'This is still the main account. Mark another Girokonto as main.');
            } else {
                $this->addFlash('success', 'Account saved.');
            }

            return $this->redirectToRoute('app_settings_account_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('settings_subaccount/edit.html.twig', [
            'subAccount' => $subAccount,
            'form' => $form,
            'isMain' => $subAccountManager->isMain($subAccount),
        ]);
    }

    #[Route('/{id}/main', name: 'app_settings_subaccount_main', methods: ['POST'])]
    public function setMain(Request $request, SubAccount $subAccount, SubAccountManager $subAccountManager): Response
    {
        if ($this->isCsrfTokenValid('subaccount-'.$subAccount->getId(), $request->request->getString('_token'))) {
            $subAccountManager->setMain($subAccount);
        }

        return $this->redirectToRoute('app_settings_account_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/{id}/toggle', name: 'app_settings_subaccount_toggle', methods: ['POST'])]
    public function toggle(Request $request, SubAccount $subAccount, EntityManagerInterface $entityManager, SubAccountManager $subAccountManager): Response
    {
        if ($this->isCsrfTokenValid('subaccount-'.$subAccount->getId(), $request->request->getString('_token'))
            && !($subAccount->isEnabled() && $subAccountManager->isMain($subAccount))) {
            $subAccount->setEnabled(!$subAccount->isEnabled());
            $entityManager->flush();
        }

        return $this->redirectToRoute('app_settings_account_index', [], Response::HTTP_SEE_OTHER);
    }
}
