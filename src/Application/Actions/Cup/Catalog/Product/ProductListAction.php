<?php declare(strict_types=1);

namespace App\Application\Actions\Cup\Catalog\Product;

use App\Application\Actions\Cup\Catalog\CatalogAction;
use App\Application\Actions\Cup\PaginatesLists;

class ProductListAction extends CatalogAction
{
    use PaginatesLists;

    protected function action(): \Slim\Psr7\Response
    {
        $category = null;

        if (!empty($this->args['category'])) {
            if (\Ramsey\Uuid\Uuid::isValid($this->resolveArg('category'))) {
                try {
                    /** @var \App\Domain\Models\CatalogCategory $category */
                    $category = $this->catalogCategoryService->read([
                        'uuid' => $this->resolveArg('category'),
                        'status' => \App\Domain\Casts\Catalog\Status::WORK,
                    ]);
                } catch (\App\Domain\Service\Catalog\Exception\CategoryNotFoundException $e) {
                    return $this->respondWithRedirect('/cup/catalog/product');
                }
            } else {
                return $this->respondWithRedirect('/cup/catalog/product');
            }
        }

        $categories = $this->catalogCategoryService->read([
            'status' => \App\Domain\Casts\Catalog\Status::WORK,
            'with' => [],
        ]);

        // the category of the path or of the filter; the stock and the price are filters of the list too
        $filterCategory = (string) $this->getParam('category', '');
        $stock = (string) $this->getParam('stock', '');
        $price = (string) $this->getParam('price', '');

        $window = $this->listWindow(
            ['title' => 'title', 'code' => 'vendorcode', 'price' => 'price'],
            [
                'category_uuid' => $category ? $category->uuid : ($filterCategory !== '' && \Ramsey\Uuid\Uuid::isValid($filterCategory) ? $filterCategory : null),
                'status' => \App\Domain\Casts\Catalog\Status::WORK,
                'in_stock' => in_array($stock, ['in', 'out'], true) ? $stock : null,
                'priced' => in_array($price, ['with', 'none'], true) ? $price : null,
                'order' => ['category_uuid' => 'ASC', 'order' => 'ASC', 'title' => 'ASC'],
            ]
        );
        $products = $this->catalogProductService->read($window['read']);

        return $this->respondWithTemplate('cup/catalog/product/index.twig', [
            'category' => $category,
            'categories' => $categories,
            'products' => $products,
            'pager' => $this->listPager($window['state'], $window['total']),
            'filter_category' => $filterCategory,
            'stock' => $stock,
            'price' => $price,
        ]);
    }
}
