<?php

namespace App\Controller;

use App\Entity\CategoryTask;
use App\Form\CategoryTaskType;
use App\Repository\CategoryTaskRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @Route("/category/task")
 */
class CategoryTaskController extends AbstractController
{
    /**
     * @Route("/", name="app_category_task_index", methods={"GET"})
     */
    public function index(CategoryTaskRepository $categoryTaskRepository): Response
    {
        return $this->render('category_task/index.html.twig', [
            'category_tasks' => $categoryTaskRepository->findAll(),
        ]);
    }

    /**
     * @Route("/new", name="app_category_task_new", methods={"GET", "POST"})
     */
    public function new(Request $request, CategoryTaskRepository $categoryTaskRepository): Response
    {
        $categoryTask = new CategoryTask();
        $form = $this->createForm(CategoryTaskType::class, $categoryTask);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $categoryTaskRepository->add($categoryTask, true);

            return $this->redirectToRoute('app_category_task_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->renderForm('category_task/new.html.twig', [
            'category_task' => $categoryTask,
            'form' => $form,
        ]);
    }

    /**
     * @Route("/{id}", name="app_category_task_show", methods={"GET"})
     */
    public function show(CategoryTask $categoryTask): Response
    {
        return $this->render('category_task/show.html.twig', [
            'category_task' => $categoryTask,
        ]);
    }

    /**
     * @Route("/{id}/edit", name="app_category_task_edit", methods={"GET", "POST"})
     */
    public function edit(Request $request, CategoryTask $categoryTask, CategoryTaskRepository $categoryTaskRepository): Response
    {
        $form = $this->createForm(CategoryTaskType::class, $categoryTask);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $categoryTaskRepository->add($categoryTask, true);

            return $this->redirectToRoute('app_category_task_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->renderForm('category_task/edit.html.twig', [
            'category_task' => $categoryTask,
            'form' => $form,
        ]);
    }

    /**
     * @Route("/{id}", name="app_category_task_delete", methods={"POST"})
     */
    public function delete(Request $request, CategoryTask $categoryTask, CategoryTaskRepository $categoryTaskRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$categoryTask->getId(), $request->request->get('_token'))) {
            $categoryTaskRepository->remove($categoryTask, true);
        }

        return $this->redirectToRoute('app_category_task_index', [], Response::HTTP_SEE_OTHER);
    }
}
