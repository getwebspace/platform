<?php declare(strict_types=1);

namespace tests\Domain\Service\Reference;

use App\Domain\Models\Reference;
use App\Domain\Service\Reference\Exception\MissingTitleValueException;
use App\Domain\Service\Reference\Exception\MissingTypeValueException;
use App\Domain\Service\Reference\Exception\ReferenceNotFoundException;
use App\Domain\Service\Reference\Exception\TitleAlreadyExistsException;
use App\Domain\Service\Reference\ReferenceService;
use tests\TestCase;

/**
 * @internal
 *
 * #[CoversNothing]
 */
class ReferenceServiceTest extends TestCase
{
    protected ReferenceService $service;

    public function setUp(): void
    {
        parent::setUp();

        $this->service = $this->getService(ReferenceService::class);
    }

    public function testCreateSuccess(): void
    {
        $data = [
            'type' => $this->getFaker()->randomElement(\App\Domain\Casts\Reference\Type::LIST),
            'title' => implode(' ', $this->getFaker()->words(3)),
            'value' => [
                'value-0' => $this->getFaker()->word,
                'value-1' => $this->getFaker()->word,
                'value-2' => $this->getFaker()->word,
            ],
            'order' => $this->getFaker()->randomDigit(),
            'status' => $this->getFaker()->boolean,
        ];

        $ref = $this->service->create($data);
        $this->assertInstanceOf(Reference::class, $ref);
        $this->assertEquals($data['type'], $ref->type);
        $this->assertEquals($data['title'], $ref->title);
        $this->assertEquals($data['value'], $ref->value);
        $this->assertEquals($data['order'], $ref->order);
        $this->assertEquals($data['status'], $ref->status);
    }

    public function testCreateWithMissingTypeValue(): void
    {
        $this->expectException(MissingTypeValueException::class);

        $this->service->create([
            'title' => implode(' ', $this->getFaker()->words(3)),
        ]);
    }

    public function testCreateWithMissingTitleValue(): void
    {
        $this->expectException(MissingTitleValueException::class);

        $this->service->create([
            'type' => $this->getFaker()->randomElement(\App\Domain\Casts\Reference\Type::LIST),
        ]);
    }

    public function testCreateWithTitleAlreadyExists(): void
    {
        $this->expectException(TitleAlreadyExistsException::class);

        $random = [
            'type' => $this->getFaker()->randomElement(\App\Domain\Casts\Reference\Type::LIST),
            'title' => implode(' ', $this->getFaker()->words(3)),
        ];

        $this->service->create($random);
        $this->service->create($random);
    }

    public function testReadSuccess(): void
    {
        $data = [
            'type' => $this->getFaker()->randomElement(\App\Domain\Casts\Reference\Type::LIST),
            'title' => implode(' ', $this->getFaker()->words(3)),
            'value' => [
                'value-0' => $this->getFaker()->word,
                'value-1' => $this->getFaker()->word,
                'value-2' => $this->getFaker()->word,
            ],
        ];

        $ref = $this->service->create($data);

        $ref = $this->service->read(['uuid' => $ref->uuid]);
        $this->assertInstanceOf(Reference::class, $ref);
        $this->assertEquals($data['type'], $ref->type);
        $this->assertEquals($data['title'], $ref->title);
        $this->assertEquals($data['value'], $ref->value);
    }

    public function testReadWithEntryNotFound(): void
    {
        $this->expectException(ReferenceNotFoundException::class);

        $this->service->read(['uuid' => $this->getFaker()->uuid]);
    }

    public function testUpdateSuccess(): void
    {
        $ref = $this->service->create([
            'type' => $this->getFaker()->randomElement(\App\Domain\Casts\Reference\Type::LIST),
            'title' => implode(' ', $this->getFaker()->words(3)),
            'value' => [
                'value-0' => $this->getFaker()->word,
                'value-1' => $this->getFaker()->word,
                'value-2' => $this->getFaker()->word,
            ],
            'order' => $this->getFaker()->randomDigit(),
            'status' => $this->getFaker()->boolean,
        ]);

        $data = [
            'type' => $this->getFaker()->randomElement(\App\Domain\Casts\Reference\Type::LIST),
            'title' => implode(' ', $this->getFaker()->words(3)),
            'value' => [
                'value-0' => $this->getFaker()->word,
                'value-1' => $this->getFaker()->word,
                'value-2' => $this->getFaker()->word,
            ],
            'order' => $this->getFaker()->randomDigit(),
            'status' => $this->getFaker()->boolean,
        ];

        $ref = $this->service->update($ref, $data);
        $this->assertEquals($data['type'], $ref->type);
        $this->assertEquals($data['title'], $ref->title);
        $this->assertEquals($data['value'], $ref->value);
        $this->assertEquals($data['order'], $ref->order);
        $this->assertEquals($data['status'], $ref->status);
    }

    public function testUpdateWithTaskNotFound(): void
    {
        $this->expectException(ReferenceNotFoundException::class);

        $this->service->update(null);
    }

    public function testDeleteSuccess(): void
    {
        $ref = $this->service->create([
            'type' => $this->getFaker()->randomElement(\App\Domain\Casts\Reference\Type::LIST),
            'title' => implode(' ', $this->getFaker()->words(3)),
        ]);

        $result = $this->service->delete($ref);

        $this->assertTrue($result);
    }

    public function testDeleteWithTaskNotFound(): void
    {
        $this->expectException(ReferenceNotFoundException::class);

        $this->service->delete(null);
    }

    public function testDeliveryHasADescriptionAndAKindFromTheList(): void
    {
        $delivery = $this->service->create([
            'type' => \App\Domain\Casts\Reference\Type::DELIVERY,
            'title' => 'Courier today',
            'kind' => \App\Domain\References\Delivery::KIND_COURIER,
            'description' => 'Within the city, 2 hours',
        ]);
        $this->assertSame('courier', $delivery->kind);
        $this->assertSame('Within the city, 2 hours', $delivery->description);

        // a kind the delivery does not know is not kept
        $this->assertSame('', $this->service->update($delivery, ['kind' => 'teleport'])->kind);
        $this->assertSame('Within the city, 2 hours', $delivery->description, 'an update without a description keeps it');

        // other references have no kinds
        $payment = $this->service->create(['type' => \App\Domain\Casts\Reference\Type::PAYMENT, 'title' => 'Card', 'kind' => 'courier', 'description' => 'Visa, Mastercard']);
        $this->assertSame('', $payment->kind);
        $this->assertSame('Visa, Mastercard', $payment->description);
    }

    public function testOrderStatusKnowsTheStagesOfTheFunnel(): void
    {
        foreach (['new', 'active', 'done', 'canceled'] as $kind) {
            $status = $this->service->create(['type' => \App\Domain\Casts\Reference\Type::ORDER_STATUS, 'title' => 'S ' . $kind, 'kind' => $kind]);
            $this->assertSame($kind, $status->kind);
        }
        $this->assertSame('', $this->service->update($status, ['kind' => 'unknown'])->kind);
        $this->assertSame('', $this->service->update($status, ['kind' => 'pickup'])->kind, 'a delivery kind is no kind of a status');
    }
}
