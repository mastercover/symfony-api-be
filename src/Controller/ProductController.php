<?php

namespace App\Controller;

use App\Entity\Product;
use App\Form\ProductType;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\JsonResponse;

class ProductController extends AbstractController
{
    /**
     * @Route("/product/", name="app_product_index", methods={"GET"})
     */
    public function index(ProductRepository $productRepository): Response
    {
        return $this->render('product/index.html.twig', [
            'products' => $productRepository->findAll(),
        ]);
    }

    /**
     * @Route("/api/products", name="api_product_index", methods={"GET"})
     */
    public function showAllApi(ProductRepository $productRepository): JsonResponse
    {
        $products = $productRepository->findAll();

        // Cách A: map an toàn (không lộ field nhạy cảm)
        $data = array_map(function (\App\Entity\Product $p) {
            return [
                'id'    => $p->getId(),
                'name'  => $p->getName(),
                'price' => $p->getPrice(),
                // thêm field nào bạn muốn expose
            ];
        }, $products);

        return $this->json($data, 200);
    }

    /**
     * @Route("/product/new", name="app_product_new", methods={"GET", "POST"})
     */
    public function new(Request $request, ProductRepository $productRepository): Response
    {
        $product = new Product();
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $productRepository->add($product, true);

            return $this->redirectToRoute('app_product_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->renderForm('product/new.html.twig', [
            'product' => $product,
            'form' => $form,
        ]);
    }

    /**
 * @Route("/api/products", name="api_product_create", methods={"POST"})
 */
public function create(Request $request, ProductRepository $productRepository): JsonResponse
{
    $payload = json_decode($request->getContent(), true);

    if (!is_array($payload)) {
        return $this->json(['error' => 'Invalid JSON'], 400);
    }

    // Tùy field của entity Product — ví dụ name, price
    $product = new Product();
    $product->setName($payload['name'] ?? '');
    $product->setPrice((float)($payload['price'] ?? 0));

    // TODO: nếu có quan hệ, set thêm (vd. creatorId) từ id gửi lên
    // if (!empty($payload['creatorId'])) { ... }

    // (Khuyên) tự validate nếu entity có Assert\*:
    // $errors = $validator->validate($product);
    // if (count($errors) > 0) { return $this->json($errors, 422); }

    $productRepository->add($product, true);

    // Trả về JSON + 201 + Location
    return $this->json(
        [
            'id'    => $product->getId(),
            'name'  => $product->getName(),
            'price' => $product->getPrice(),
        ],
        Response::HTTP_CREATED,
        [
            'Location' => $this->generateUrl(
                'api_product_show', // nếu có route show
                ['id' => $product->getId()],
                \Symfony\Component\Routing\Generator\UrlGeneratorInterface::ABSOLUTE_URL
            ),
        ]
    );
}

    /**
     * @Route("/product/{id}", name="app_product_show", methods={"GET"})
     */
    public function show(Product $product): Response
    {
        return $this->render('product/show.html.twig', [
            'product' => $product,
        ]);
    }

    /**
     * @Route("/product/{id}/edit", name="app_product_edit", methods={"GET", "POST"})
     */
    public function edit(Request $request, Product $product, ProductRepository $productRepository): Response
    {
        $form = $this->createForm(ProductType::class, $product);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $productRepository->add($product, true);

            return $this->redirectToRoute('app_product_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->renderForm('product/edit.html.twig', [
            'product' => $product,
            'form' => $form,
        ]);
    }

    /**
     * @Route("/product/{id}", name="app_product_delete", methods={"POST"})
     */
    public function delete(Request $request, Product $product, ProductRepository $productRepository): Response
    {
        if ($this->isCsrfTokenValid('delete'.$product->getId(), $request->request->get('_token'))) {
            $productRepository->remove($product, true);
        }

        return $this->redirectToRoute('app_product_index', [], Response::HTTP_SEE_OTHER);
    }
}
