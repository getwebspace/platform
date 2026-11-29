<?php declare(strict_types=1);

namespace tests\Domain\Service\Catalog;

use App\Domain\Models\CatalogCategory;
use App\Domain\Service\Catalog\CategoryService;
use App\Domain\Service\Catalog\Exception\AddressAlreadyExistsException;
use App\Domain\Service\Catalog\Exception\CategoryNotFoundException;
use App\Domain\Service\Catalog\Exception\MissingTitleValueException;
use Illuminate\Support\Collection;
use tests\TestCase;

/**
 * @internal
 *
 * #[CoversNothing]
 */
class CategoryServiceTest extends TestCase
{
    protected CategoryService $service;

    public function setUp(): void
    {
        parent::setUp();

        $this->service = $this->getService(CategoryService::class);
    }

    public function testCreateSuccess(): void
    {
        $data = [
            'is_allow_nested' => $this->getFaker()->boolean,
            'is_hidden' => $this->getFaker()->boolean,
            'title' => implode(' ', $this->getFaker()->words(3)),
            'description' => $this->getFaker()->text(100),
            'address' => implode('-', $this->getFaker()->words(4)),
            'status' => $this->getFaker()->randomElement(\App\Domain\Casts\Catalog\Status::LIST),
            'pagination' => $this->getFaker()->numberBetween(10, 100),
            'order' => $this->getFaker()->numberBetween(1, 10),
            'sort' => [
                'by' => $this->getFaker()->randomElement(\App\Domain\References\Catalog::ORDER_BY),
                'direction' => $this->getFaker()->randomElement(\App\Domain\References\Catalog::ORDER_DIRECTION),
            ],
            'meta' => [
                'title' => implode(' ', $this->getFaker()->words(3)),
                'description' => $this->getFaker()->text,
                'keywords' => $this->getFaker()->words(5, true),
            ],
            'template' => [
                'category' => $this->getFaker()->word,
                'product' => $this->getFaker()->word,
            ],
            'external_id' => $this->getFaker()->word,
            'export' => $this->getFaker()->word,
            'system' => $this->getFaker()->word,
        ];

        $category = $this->service->create($data);
        $this->assertInstanceOf(CatalogCategory::class, $category);
        $this->assertEquals($data['is_allow_nested'], $category->is_allow_nested);
        $this->assertEquals($data['is_hidden'], $category->is_hidden);
        $this->assertEquals($data['title'], $category->title);
        $this->assertEquals($data['description'], $category->description);
        $this->assertEquals($data['address'], $category->address);
        $this->assertEquals($data['status'], $category->status);
        $this->assertEquals($data['pagination'], $category->pagination);
        $this->assertEquals($data['order'], $category->order);
        $this->assertEquals($data['sort'], $category->sort);
        $this->assertEquals($data['meta'], $category->meta);
        $this->assertEquals($data['template'], $category->template);
        $this->assertEquals($data['external_id'], $category->external_id);
        $this->assertEquals($data['export'], $category->export);
        $this->assertEquals($data['system'], $category->system);
    }

    public function testCreateWithMissingTitleValue(): void
    {
        $this->expectException(MissingTitleValueException::class);

        $this->service->create();
    }

    public function testCreateWithAddressExistent1(): void
    {
        $this->expectException(AddressAlreadyExistsException::class);

        $data = [
            'title' => implode(' ', $this->getFaker()->words(3)),
            'address' => implode('-', $this->getFaker()->words(4)),
        ];

        $this->service->create($data);
        $this->service->create($data);
    }

    public function testCreateWithAddressExistent2(): void
    {
        $this->expectException(AddressAlreadyExistsException::class);

        $data = [
            'parent' => $this->service->create(['title' => $this->getFaker()->word]),
            'title' => implode(' ', $this->getFaker()->words(3)),
            'address' => implode('-', $this->getFaker()->words(4)),
        ];

        CatalogCategory::create($data);

        $this->service->create($data);
    }

    public function testCreateWithParent(): void
    {
        $parent = $this->service->create([
            'title' => implode(' ', $this->getFaker()->words(3)),
            'address' => implode('-', $this->getFaker()->words(4)),
        ]);
        $catalogCategory = $this->service->create([
            'title' => implode(' ', $this->getFaker()->words(3)),
            'address' => implode('-', $this->getFaker()->words(4)),
            'parent_uuid' => $parent->uuid,
        ]);

        $this->assertInstanceOf(CatalogCategory::class, $catalogCategory);
        $this->assertEquals($catalogCategory->parent_uuid, $parent->uuid);
        $this->assertEquals($catalogCategory->parent->attributesToArray(), $parent->attributesToArray());
        $this->assertEquals($parent->nested(true)->count(), 2);
    }

    public function testReadSuccess1(): void
    {
        $data = [
            'title' => implode(' ', $this->getFaker()->words(3)),
            'address' => implode('-', $this->getFaker()->words(4)),
            'status' => $this->getFaker()->randomElement(\App\Domain\Casts\Catalog\Status::LIST),
        ];

        $this->service->create($data);

        $category = $this->service->read(['title' => $data['title']]);
        $this->assertInstanceOf(CatalogCategory::class, $category);
        $this->assertEquals($data['title'], $category->title);
    }

    public function testReadSuccess2(): void
    {
        $data = [
            'title' => implode(' ', $this->getFaker()->words(3)),
            'address' => implode('-', $this->getFaker()->words(4)),
            'status' => $this->getFaker()->randomElement(\App\Domain\Casts\Catalog\Status::LIST),
        ];

        $this->service->create($data);

        $category = $this->service->read(['status' => $data['status']]);
        $this->assertInstanceOf(Collection::class, $category);
    }

    public function testReadWithCategoryNotFound(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->service->read(['title' => $this->getFaker()->word]);
    }

    public function testUpdate(): void
    {
        $category = $this->service->create([
            'is_allow_nested' => $this->getFaker()->boolean,
            'is_hidden' => $this->getFaker()->boolean,
            'title' => implode(' ', $this->getFaker()->words(3)),
            'description' => $this->getFaker()->text(100),
            'address' => implode('-', $this->getFaker()->words(4)),
            'status' => $this->getFaker()->randomElement(\App\Domain\Casts\Catalog\Status::LIST),
            'pagination' => $this->getFaker()->numberBetween(10, 100),
            'order' => $this->getFaker()->numberBetween(1, 10),
            'sort' => [
                'by' => $this->getFaker()->randomElement(\App\Domain\References\Catalog::ORDER_BY),
                'direction' => $this->getFaker()->randomElement(\App\Domain\References\Catalog::ORDER_DIRECTION),
            ],
            'meta' => [
                'title' => implode(' ', $this->getFaker()->words(3)),
                'description' => $this->getFaker()->text,
                'keywords' => $this->getFaker()->words(5, true),
            ],
            'template' => [
                'category' => $this->getFaker()->word,
                'product' => $this->getFaker()->word,
            ],
            'external_id' => $this->getFaker()->word,
            'export' => $this->getFaker()->word,
            'system' => $this->getFaker()->word,
        ]);

        $data = [
            'is_allow_nested' => $this->getFaker()->boolean,
            'is_hidden' => $this->getFaker()->boolean,
            'title' => implode(' ', $this->getFaker()->words(3)),
            'description' => $this->getFaker()->text(100),
            'address' => implode('-', $this->getFaker()->words(4)),
            'status' => $this->getFaker()->randomElement(\App\Domain\Casts\Catalog\Status::LIST),
            'pagination' => $this->getFaker()->numberBetween(10, 100),
            'order' => $this->getFaker()->numberBetween(1, 10),
            'sort' => [
                'by' => $this->getFaker()->randomElement(\App\Domain\References\Catalog::ORDER_BY),
                'direction' => $this->getFaker()->randomElement(\App\Domain\References\Catalog::ORDER_DIRECTION),
            ],
            'meta' => [
                'title' => implode(' ', $this->getFaker()->words(3)),
                'description' => $this->getFaker()->text,
                'keywords' => $this->getFaker()->words(5, true),
            ],
            'template' => [
                'category' => $this->getFaker()->word,
                'product' => $this->getFaker()->word,
            ],
            'external_id' => $this->getFaker()->word,
            'export' => $this->getFaker()->word,
            'system' => $this->getFaker()->word,
        ];

        $category = $this->service->update($category, $data);
        $this->assertInstanceOf(CatalogCategory::class, $category);
        $this->assertEquals($data['is_allow_nested'], $category->is_allow_nested);
        $this->assertEquals($data['is_hidden'], $category->is_hidden);
        $this->assertEquals($data['title'], $category->title);
        $this->assertEquals($data['description'], $category->description);
        $this->assertEquals($data['address'], $category->address);
        $this->assertEquals($data['status'], $category->status);
        $this->assertEquals($data['pagination'], $category->pagination);
        $this->assertEquals($data['order'], $category->order);
        $this->assertEquals($data['sort'], $category->sort);
        $this->assertEquals($data['meta'], $category->meta);
        $this->assertEquals($data['template'], $category->template);
        $this->assertEquals($data['external_id'], $category->external_id);
        $this->assertEquals($data['export'], $category->export);
        $this->assertEquals($data['system'], $category->system);
    }

    public function testUpdateWithCategoryNotFound(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->service->update(null);
    }

    public function testDeleteSuccess(): void
    {
        $category = $this->service->create([
            'title' => implode(' ', $this->getFaker()->words(3)),
            'address' => implode('-', $this->getFaker()->words(4)),
            'status' => $this->getFaker()->randomElement(\App\Domain\Casts\Catalog\Status::LIST),
        ]);

        $result = $this->service->delete($category);

        $this->assertTrue($result);
    }

    public function testDeleteWithCategoryNotFound(): void
    {
        $this->expectException(CategoryNotFoundException::class);

        $this->service->delete(null);
    }

    public function testTreeGivesTheFirstImageOfACategory(): void
    {
        $service = $this->getService(CategoryService::class);
        $category = $service->create(['title' => 'With picture', 'address' => 'with-picture']);

        foreach ([['doc', 'application/pdf; charset=binary'], ['pic', 'image/png; charset=binary']] as $order => [$name, $type]) {
            $file = new \App\Domain\Models\File();
            $file->fill(['name' => $name, 'ext' => $name === 'pic' ? 'png' : 'pdf', 'type' => $type, 'size' => 1, 'salt' => 'salt', 'hash' => $name]);
            $file->save();
            $category->files()->attach($file->uuid, ['comment' => '', 'order' => $order]);
        }

        $tree = $service->tree();

        $this->assertCount(1, $tree);
        $this->assertSame('pic', $tree[0]['image']->name, 'a document is not a picture');
        $this->assertSame('/uploads/salt/pic.png', $tree[0]['image']->public_path());
    }

    public function testTreeGivesAPhotoOfProductsToACategoryWithoutOne(): void
    {
        $service = $this->getService(CategoryService::class);
        $products = $this->getService(\App\Domain\Service\Catalog\ProductService::class);
        $parent = $service->create(['title' => 'Parent', 'address' => 'parent', 'order' => 1]);
        $child = $service->create(['title' => 'Child', 'address' => 'child', 'parent_uuid' => $parent->uuid, 'order' => 1]);
        $own = $service->create(['title' => 'Own', 'address' => 'own', 'order' => 2]);
        $empty = $service->create(['title' => 'Empty', 'address' => 'empty', 'order' => 3]);

        $picture = function (string $name, $owner) {
            $file = new \App\Domain\Models\File();
            $file->fill(['name' => $name, 'ext' => 'png', 'type' => 'image/png; charset=binary', 'size' => 1, 'salt' => 'salt', 'hash' => $name]);
            $file->save();
            $owner->files()->attach($file->uuid, ['comment' => '', 'order' => 0]);
        };

        $picture('mine', $own);
        $picture('own-product', $products->create(['title' => 'P1', 'category_uuid' => $own->uuid]));
        $picture('child-product', $products->create(['title' => 'P2', 'category_uuid' => $child->uuid]));

        $tree = $service->tree();
        $nodes = array_column($tree, null, 'address');

        $this->assertSame('mine', $nodes['own']['image']->name, 'a picture of its own wins over a photo of a product');
        $this->assertSame('child-product', $nodes['parent']['children'][0]['image']->name, 'the photo of a product');
        $this->assertSame('child-product', $nodes['parent']['image']->name, 'a category without products takes the picture of its subcategory');
        $this->assertNull($nodes['empty']['image']);
    }
}
