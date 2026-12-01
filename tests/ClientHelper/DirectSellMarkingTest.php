<?php

declare(strict_types=1);

namespace ProdumanApi\Tests\ClientHelper;

use PHPUnit\Framework\TestCase;
use ProdumanApi\ClientHelper\Cashboxes;
use ProdumanApi\ClientHelper\Operations;
use ProdumanApi\ClientHelper\Orders;
use ProdumanApi\Request\Operations\CreateSell;
use ProdumanApi\Request\Operations\Model\DetailsSellModel;
use ProdumanApi\Request\Operations\Model\SellPositionModel;
use ProdumanApi\Request\Orders\CreateRequest;
use ProdumanApi\Request\Orders\Model\AgentSchemeModel;
use ProdumanApi\Request\Orders\Model\PositionModel;
use ProdumanApi\Request\Orders\Model\SupplierModel;
use ProdumanApi\Response\Operations\OperationDto;
use ProdumanApi\Tests\Mock\MockApiHttpClient;

final class DirectSellMarkingTest extends TestCase
{
    public function testDirectSellSendsWholeMarkAndPartialWithOriginalScan(): void
    {
        $whole = new SellPositionModel();
        $whole->quantity = 1;
        $whole->markingGroup = 27;
        $whole->marks = [['code' => "011234567890123121WATER\x1D93TEST", 'partial' => null]];

        $partial = new SellPositionModel();
        $partial->quantity = 1.5;
        $partial->markingGroup = 1;
        $partial->marks = [[
            'code' => "011234567890123121PART\x1D93TEST",
            'partial' => ['quantity' => '1.500', 'packageQuantity' => '10.000'],
        ]];
        $partial->agentScheme = new AgentSchemeModel();
        $partial->agentScheme->agentSign = 'ANOTHER_AGENT';
        $partial->agentScheme->supplier = new SupplierModel();
        $partial->agentScheme->supplier->inn = '7700000009';

        $request = new CreateSell();
        $request->details = new DetailsSellModel();
        $request->details->actionType = 'PREPARE';
        $request->details->positions = [$whole, $partial];
        $transport = new MockApiHttpClient('{}');
        (new Operations($transport))->create($request);

        $this->assertSame('POST', $transport->getRequestMethod());
        $this->assertSame('operations', $transport->getRequestAction());
        $body = json_decode($transport->getRequestBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('SELL', $body['operationType']);
        $this->assertSame('PREPARE', $body['details']['actionType']);
        [$wholePosition, $partialPosition] = $body['details']['positions'];
        $this->assertSame(27, $wholePosition['markingGroup']);
        $this->assertSame($whole->marks, $wholePosition['marks']);
        $this->assertSame(1, $partialPosition['markingGroup']);
        $this->assertSame(1.5, $partialPosition['quantity']);
        $this->assertSame($partial->marks, $partialPosition['marks']);
        $this->assertSame('ANOTHER_AGENT', $partialPosition['agentScheme']['agentSign']);
        $this->assertSame('7700000009', $partialPosition['agentScheme']['supplier']['inn']);
    }

    public function testOrderStillSendsMarksAsStrings(): void
    {
        $position = new PositionModel();
        $position->marks = ['010641944077751221TEST'];
        $request = new CreateRequest();
        $request->positions = [$position];
        $transport = new MockApiHttpClient('{}');
        (new Orders($transport))->create($request);

        $body = json_decode($transport->getRequestBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($position->marks, $body['positions'][0]['marks']);
        $this->assertArrayNotHasKey('markingGroup', $body['positions'][0]);
    }

    public function testCashboxCapabilitiesPreserveGroupListAndExplicitNull(): void
    {
        $cashboxes = new Cashboxes(new MockApiHttpClient(
            '{"supportsMarking":true,"markingGroupRequired":true,"availableMarkingGroups":[1,20,27]}'
        ));
        $cashbox = $cashboxes->get('cashbox-id');
        $this->assertTrue($cashbox->supportsMarking);
        $this->assertTrue($cashbox->markingGroupRequired);
        $this->assertSame([1, 20, 27], $cashbox->availableMarkingGroups);

        $cashboxes = new Cashboxes(new MockApiHttpClient(
            '{"items":[{"supportsMarking":true,"availableMarkingGroups":null},{"id":"legacy"}]}'
        ));
        [$anyGroup, $legacy] = $cashboxes->list()->items;
        $this->assertTrue($anyGroup->supportsMarking);
        $this->assertFalse($anyGroup->markingGroupRequired);
        $this->assertNull($anyGroup->availableMarkingGroups);
        $this->assertFalse($legacy->supportsMarking);
        $this->assertFalse($legacy->markingGroupRequired);
        $this->assertSame([], $legacy->availableMarkingGroups);
    }

    public function testFailedOperationReturnsErrorDetailsWithCommandIndexes(): void
    {
        $errorDetails = [
            'source' => 'evotor',
            'code' => null,
            'text' => null,
            'positions' => [
                ['positionIndex' => 0, 'code' => '22', 'text' => 'Касса не поддерживает ставку', 'identificationCode' => null],
                ['positionIndex' => 2, 'code' => null, 'text' => 'Доля не представима', 'identificationCode' => '011234567890123121PART'],
                ['positionIndex' => 2, 'code' => '1', 'text' => 'Товар не поддерживается', 'identificationCode' => '011234567890123121PART'],
            ],
        ];
        $response = ['status' => 'FAIL', 'message' => 'Не удалось открыть чек', 'errorDetails' => $errorDetails];
        $operations = new Operations(new MockApiHttpClient(json_encode($response, JSON_THROW_ON_ERROR)));
        $operation = $operations->get('operation-id');
        $this->assertInstanceOf(OperationDto::class, $operation);
        $this->assertSame('FAIL', $operation->status);
        $this->assertSame('Не удалось открыть чек', $operation->message);
        $this->assertSame($errorDetails, $operation->errorDetails);

        $previous = new Operations(new MockApiHttpClient('{"status":"FAIL","message":"Прежний отказ"}'));
        $this->assertNull($previous->get('legacy-operation')->errorDetails);
    }
}
