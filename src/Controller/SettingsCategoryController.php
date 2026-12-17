<?php

namespace App\Controller;

use App\Entity\Category;
use App\Entity\CategoryGroup;
use App\Form\CategoryGroupType;
use App\Form\CategoryType;
use App\Lib\Manager\CategoryManager;
use App\Repository\CategoryGroupRepository;
use App\Repository\CategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/settings/categories')]
class SettingsCategoryController extends AbstractController
{
    public const UNGROUPED = 'ungrouped';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly CategoryManager $categoryManager,
    ) {
    }

    #[Route('/', name: 'app_settings_category_index', methods: ['GET'])]
    public function index(Request $request, CategoryGroupRepository $groupRepository): Response
    {
        $selected = $request->query->get('group');
        $group = self::UNGROUPED === $selected ? null : $groupRepository->find((int) $selected);

        if (null === $group && self::UNGROUPED !== $selected) {
            $group = $groupRepository->findOneBy([], ['name' => 'ASC']);
        }

        return $this->renderPage($group, $group ? $this->createGroupForm($group) : null);
    }

    #[Route('/groups/new', name: 'app_settings_categorygroup_new', methods: ['POST'])]
    public function newGroup(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('category-group-new', $request->request->getString('_token'))) {
            return $this->redirectToRoute('app_settings_category_index', [], Response::HTTP_SEE_OTHER);
        }

        $group = (new CategoryGroup())->setName('New group')->setColor($this->categoryManager->nextColor());
        $this->entityManager->persist($group);
        $this->entityManager->flush();

        return $this->redirectToGroup($group);
    }

    #[Route('/groups/{id}', name: 'app_settings_categorygroup_update', methods: ['POST'])]
    public function updateGroup(Request $request, CategoryGroup $group): Response
    {
        $form = $this->createGroupForm($group);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', sprintf('%s saved.', $group->getName()));

            return $this->redirectToGroup($group);
        }

        return $this->renderPage($group, $form);
    }

    #[Route('/groups/{id}/delete', name: 'app_settings_categorygroup_delete', methods: ['POST'])]
    public function deleteGroup(Request $request, CategoryGroup $group): Response
    {
        if (!$this->isCsrfTokenValid('category-group-delete-'.$group->getId(), $request->request->getString('_token'))) {
            return $this->redirectToGroup($group);
        }

        if ($group->getCategories()->count() > 0) {
            $this->addFlash('error', 'Move or delete the categories of this group first.');

            return $this->redirectToGroup($group);
        }

        $this->entityManager->remove($group);
        $this->entityManager->flush();
        $this->addFlash('success', 'Group deleted.');

        return $this->redirectToRoute('app_settings_category_index', [], Response::HTTP_SEE_OTHER);
    }

    #[Route('/new', name: 'app_settings_category_new', methods: ['POST'])]
    public function newCategory(Request $request, CategoryGroupRepository $groupRepository): Response
    {
        $group = $groupRepository->find($request->request->getInt('group'));
        $name = trim($request->request->getString('name'));

        if ('' !== $name && $this->isCsrfTokenValid('category-new', $request->request->getString('_token'))) {
            $category = (new Category())->setName($name)->setCategoryGroup($group);
            $this->entityManager->persist($category);
            $this->entityManager->flush();
        }

        return $this->redirectToGroup($group);
    }

    #[Route('/{id}/edit', name: 'app_settings_category_edit', methods: ['GET', 'POST'])]
    public function editCategory(Request $request, Category $category, CategoryRepository $categoryRepository): Response
    {
        $previousGroup = $category->getCategoryGroup();
        $form = $this->createForm(CategoryType::class, $category, [
            'action' => $this->generateUrl('app_settings_category_edit', ['id' => $category->getId()]),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();
            $this->addFlash('success', sprintf('%s saved.', $category->getName()));

            return $this->redirectToGroup($previousGroup);
        }

        return $this->render('settings_category/edit.html.twig', [
            'category' => $category,
            'form' => $form,
            'usage' => $categoryRepository->getUsage()[$category->getId()] ?? ['transactions' => 0, 'rules' => 0],
        ]);
    }

    #[Route('/{id}/toggle/{flag}', name: 'app_settings_category_toggle', requirements: ['flag' => 'overview|tree|savings'], methods: ['POST'])]
    public function toggle(Request $request, Category $category, string $flag): Response
    {
        if ($this->isCsrfTokenValid('category-toggle-'.$category->getId(), $request->request->getString('_token'))) {
            match ($flag) {
                'overview' => $category->setDashboardIgnore(!$category->isDashboardIgnore()),
                'tree' => $category->setTreeIgnore(!$category->isTreeIgnore()),
                'savings' => $category->setSavings(!$category->isSavings()),
            };
            $this->entityManager->flush();
        }

        return $this->redirectToGroup($category->getCategoryGroup());
    }

    #[Route('/{id}/delete', name: 'app_settings_category_delete', methods: ['POST'])]
    public function deleteCategory(Request $request, Category $category, CategoryRepository $categoryRepository): Response
    {
        $group = $category->getCategoryGroup();

        if ($this->isCsrfTokenValid('category-delete-'.$category->getId(), $request->request->getString('_token'))) {
            $usage = $categoryRepository->getUsage()[$category->getId()] ?? ['transactions' => 0, 'rules' => 0];
            if ($usage['transactions'] > 0 || $usage['rules'] > 0) {
                $this->addFlash('error', sprintf('%s is still used by %d transactions and %d rules.', $category->getName(), $usage['transactions'], $usage['rules']));
            } else {
                $this->entityManager->remove($category);
                $this->entityManager->flush();
                $this->addFlash('success', 'Category deleted.');
            }
        }

        return $this->redirectToGroup($group);
    }

    private function createGroupForm(CategoryGroup $group): FormInterface
    {
        return $this->createForm(CategoryGroupType::class, $group, [
            'action' => $this->generateUrl('app_settings_categorygroup_update', ['id' => $group->getId()]),
        ]);
    }

    private function renderPage(?CategoryGroup $group, ?FormInterface $form): Response
    {
        $overview = $this->categoryManager->overview();
        $selected = null;
        foreach ($overview['groups'] as $row) {
            if ($row['group'] === $group) {
                $selected = $row;
            }
        }

        return $this->render('settings_category/index.html.twig', $overview + [
            'group' => $group,
            'selected' => $selected,
            'categories' => $group ? $group->getCategories() : $overview['ungrouped'],
            'form' => $form,
        ]);
    }

    private function redirectToGroup(?CategoryGroup $group): Response
    {
        return $this->redirectToRoute('app_settings_category_index', [
            'group' => $group?->getId() ?? self::UNGROUPED,
        ], Response::HTTP_SEE_OTHER);
    }
}
