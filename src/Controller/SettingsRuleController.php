<?php

namespace App\Controller;

use App\Entity\CategoryAssignmentRule;
use App\Form\CategoryAssignmentRuleType;
use App\Lib\Manager\RuleManager;
use App\Repository\CategoryAssignmentRuleRepository;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/settings/rules')]
class SettingsRuleController extends AbstractController
{
    #[Route('/', name: 'app_settings_rule_index', methods: ['GET'])]
    public function index(
        CategoryAssignmentRuleRepository $repository,
        RuleManager $ruleManager,
        #[MapQueryParameter] string $query = '',
        #[MapQueryParameter] string $filter = '',
    ): Response {
        $filter = in_array($filter, CategoryAssignmentRuleRepository::FILTERS, true) ? $filter : null;
        $rules = $repository->findBySearch(trim($query), $filter);

        return $this->render('settings_rule/index.html.twig', [
            'rules' => $rules,
            'matches' => $ruleManager->countMatches($rules),
            'total' => $repository->count([]),
            'filter' => ['query' => trim($query), 'filter' => $filter],
        ]);
    }

    #[Route('/new', name: 'app_settings_rule_new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, RuleManager $ruleManager, CategoryRepository $categoryRepository): Response
    {
        $rule = new CategoryAssignmentRule();
        $form = $this->createForm(CategoryAssignmentRuleType::class, $rule, [
            'action' => $this->generateUrl('app_settings_rule_new'),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($rule);
            $entityManager->flush();

            return $this->saved($form, $rule, $ruleManager, 'Rule created.');
        }

        return $this->renderModal($form, $rule, $ruleManager, $categoryRepository);
    }

    #[Route('/{id}/edit', name: 'app_settings_rule_edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, CategoryAssignmentRule $rule, EntityManagerInterface $entityManager, RuleManager $ruleManager, CategoryRepository $categoryRepository): Response
    {
        $form = $this->createForm(CategoryAssignmentRuleType::class, $rule, [
            'action' => $this->generateUrl('app_settings_rule_edit', ['id' => $rule->getId()]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->saved($form, $rule, $ruleManager, 'Rule updated.');
        }

        return $this->renderModal($form, $rule, $ruleManager, $categoryRepository);
    }

    /**
     * Live preview of the rule modal: the form as currently filled in, never saved.
     */
    #[Route('/preview', name: 'app_settings_rule_preview', methods: ['POST'])]
    public function preview(Request $request, RuleManager $ruleManager): Response
    {
        $rule = new CategoryAssignmentRule();
        $form = $this->createForm(CategoryAssignmentRuleType::class, $rule, ['csrf_protection' => false]);
        $form->submit($request->request->all($form->getName()), false);

        return $this->render('settings_rule/_preview.html.twig', [
            'rule' => $rule,
            'preview' => $ruleManager->preview($rule),
            'invalid' => !$form->get('rule')->isValid(),
        ]);
    }

    #[Route('/{id}/delete', name: 'app_settings_rule_delete', methods: ['POST'])]
    public function delete(Request $request, CategoryAssignmentRule $rule, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete-rule-'.$rule->getId(), $request->request->getString('_token'))) {
            $entityManager->remove($rule);
            $entityManager->flush();
            $this->addFlash('success', 'Rule deleted.');
        }

        return $this->redirectToRoute('app_settings_rule_index', [], Response::HTTP_SEE_OTHER);
    }

    private function saved(FormInterface $form, CategoryAssignmentRule $rule, RuleManager $ruleManager, string $message): Response
    {
        if ($rule->isActive() && $form->get('applyToUncategorized')->getData()) {
            $applied = $ruleManager->applyToUncategorized($rule);
            if ($applied > 0) {
                $message .= sprintf(' %d %s now in %s.', $applied, 1 === $applied ? 'transaction is' : 'transactions are', $rule->getCategory()->getName());
            }
        }
        $this->addFlash('success', $message);

        return $this->redirectToRoute('app_settings_rule_index', [], Response::HTTP_SEE_OTHER);
    }

    private function renderModal(FormInterface $form, CategoryAssignmentRule $rule, RuleManager $ruleManager, CategoryRepository $categoryRepository): Response
    {
        return $this->render('settings_rule/modal.html.twig', [
            'form' => $form,
            'rule' => $rule,
            'preview' => $ruleManager->preview($rule),
            'categoryGroups' => $categoryRepository->getCategoriesForDropdown(),
        ]);
    }
}
