<?php

namespace Drupal\Tests\commerce_stripe\Unit;

use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItemInterface;
use Drupal\commerce_order\OrderTotalSummaryInterface;
use Drupal\commerce_price\MinorUnitsConverterInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_stripe\ExpressCheckoutHelper;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests ExpressCheckoutHelper::getOrderLineItems().
 */
#[CoversClass(ExpressCheckoutHelper::class)]
#[CoversMethod(ExpressCheckoutHelper::class, 'getOrderLineItems')]
#[Group('commerce_stripe')]
class ExpressCheckoutHelperTest extends UnitTestCase {

  /**
   * The minor units converter mock.
   *
   * @var \Drupal\commerce_price\MinorUnitsConverterInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  private MinorUnitsConverterInterface $minorUnitsConverter;

  /**
   * The order total summary mock.
   *
   * @var \Drupal\commerce_order\OrderTotalSummaryInterface|\PHPUnit\Framework\MockObject\MockObject
   */
  private OrderTotalSummaryInterface $orderTotalSummary;

  /**
   * The helper under test.
   */
  private ExpressCheckoutHelper $helper;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->minorUnitsConverter = $this->createMock(MinorUnitsConverterInterface::class);
    $this->orderTotalSummary = $this->createMock(OrderTotalSummaryInterface::class);
    $this->helper = new ExpressCheckoutHelper(
      $this->minorUnitsConverter,
      $this->orderTotalSummary,
    );
  }

  /**
   * Tests an order with items and no adjustments returns only item line items.
   */
  public function testOrderItemsOnlyNoAdjustments(): void {
    $item1 = $this->buildOrderItem('T-Shirt', new Price('25.00', 'USD'));
    $item2 = $this->buildOrderItem('Hat', new Price('15.00', 'USD'));

    $order = $this->buildOrder([$item1, $item2]);

    $this->minorUnitsConverter->method('toMinorUnits')
      ->willReturnCallback($this->buildPriceCallback([
        '25.00_USD' => 2500,
        '15.00_USD' => 1500,
      ]));

    $this->orderTotalSummary->method('buildTotals')
      ->willReturn(['adjustments' => []]);

    $result = $this->helper->getOrderLineItems($order);

    $this->assertCount(2, $result);
    $this->assertEquals(['name' => 'T-Shirt', 'amount' => 2500], $result[0]);
    $this->assertEquals(['name' => 'Hat', 'amount' => 1500], $result[1]);
  }

  /**
   * Tests that non-included adjustments are appended after order items.
   */
  public function testNonIncludedAdjustmentsAreAppended(): void {
    $item = $this->buildOrderItem('Book', new Price('20.00', 'USD'));
    $order = $this->buildOrder([$item]);

    $this->minorUnitsConverter->method('toMinorUnits')
      ->willReturnCallback($this->buildPriceCallback([
        '20.00_USD' => 2000,
        '5.00_USD' => 500,
        '3.00_USD' => 300,
      ]));

    $this->orderTotalSummary->method('buildTotals')
      ->willReturn([
        'adjustments' => [
          [
            'type' => 'shipping',
            'label' => 'Shipping',
            'amount' => new Price('5.00', 'USD'),
            'included' => FALSE,
          ],
          [
            'type' => 'promotion',
            'label' => 'Discount',
            'amount' => new Price('3.00', 'USD'),
            'included' => FALSE,
          ],
        ],
      ]);

    $result = $this->helper->getOrderLineItems($order);

    $this->assertCount(3, $result);
    $this->assertEquals(['name' => 'Book', 'amount' => 2000], $result[0]);
    $this->assertEquals(['name' => 'Shipping', 'amount' => 500], $result[1]);
    $this->assertEquals(['name' => 'Discount', 'amount' => 300], $result[2]);
  }

  /**
   * Tests that included tax adjustments are skipped.
   */
  public function testIncludedTaxAdjustmentsAreSkipped(): void {
    $item = $this->buildOrderItem('Widget', new Price('10.00', 'USD'));
    $order = $this->buildOrder([$item]);

    $this->minorUnitsConverter->method('toMinorUnits')
      ->with(new Price('10.00', 'USD'))
      ->willReturn(1000);

    $this->orderTotalSummary->method('buildTotals')
      ->willReturn([
        'adjustments' => [
          [
            'type' => 'tax',
            'label' => 'VAT',
            'amount' => new Price('2.00', 'USD'),
            'included' => TRUE,
          ],
        ],
      ]);

    $result = $this->helper->getOrderLineItems($order);

    // Only the order item; the included tax is skipped.
    $this->assertCount(1, $result);
    $this->assertEquals(['name' => 'Widget', 'amount' => 1000], $result[0]);
  }

  /**
   * Tests that non-included tax adjustments are NOT skipped.
   */
  public function testNonIncludedTaxAdjustmentsAreNotSkipped(): void {
    $item = $this->buildOrderItem('Widget', new Price('10.00', 'USD'));
    $order = $this->buildOrder([$item]);

    $this->minorUnitsConverter->method('toMinorUnits')
      ->willReturnCallback($this->buildPriceCallback([
        '10.00_USD' => 1000,
        '2.00_USD' => 200,
      ]));

    $this->orderTotalSummary->method('buildTotals')
      ->willReturn([
        'adjustments' => [
          [
            'type' => 'tax',
            'label' => 'Sales Tax',
            'amount' => new Price('2.00', 'USD'),
            'included' => FALSE,
          ],
        ],
      ]);

    $result = $this->helper->getOrderLineItems($order);

    $this->assertCount(2, $result);
    $this->assertEquals(['name' => 'Widget', 'amount' => 1000], $result[0]);
    $this->assertEquals(['name' => 'Sales Tax', 'amount' => 200], $result[1]);
  }

  /**
   * Tests mixed adjustments: included tax skipped, others included.
   */
  public function testMixedAdjustmentsSkipsOnlyIncludedTax(): void {
    $item = $this->buildOrderItem('Gadget', new Price('50.00', 'USD'));
    $order = $this->buildOrder([$item]);

    $this->minorUnitsConverter->method('toMinorUnits')
      ->willReturnCallback($this->buildPriceCallback([
        '50.00_USD' => 5000,
        '8.00_USD' => 800,
      ]));

    $this->orderTotalSummary->method('buildTotals')
      ->willReturn([
        'adjustments' => [
          [
            'type' => 'tax',
            'label' => 'VAT (included)',
            'amount' => new Price('10.00', 'USD'),
            'included' => TRUE,
          ],
          [
            'type' => 'shipping',
            'label' => 'Express Shipping',
            'amount' => new Price('8.00', 'USD'),
            'included' => FALSE,
          ],
        ],
      ]);

    $result = $this->helper->getOrderLineItems($order);

    $this->assertCount(2, $result);
    $this->assertEquals(['name' => 'Gadget', 'amount' => 5000], $result[0]);
    $this->assertEquals(['name' => 'Express Shipping', 'amount' => 800], $result[1]);
  }

  /**
   * Tests an order with no items and no adjustments returns an empty array.
   */
  public function testEmptyOrderReturnsEmptyArray(): void {
    $order = $this->buildOrder([]);

    $this->orderTotalSummary->method('buildTotals')
      ->willReturn(['adjustments' => []]);

    $result = $this->helper->getOrderLineItems($order);

    $this->assertSame([], $result);
  }

  /**
   * Missing adjustments key test.
   *
   * Tests that when buildTotals() returns no 'adjustments' key,
   * items are still returned.
   */
  public function testMissingAdjustmentsKeyReturnsOnlyItems(): void {
    $item = $this->buildOrderItem('Mug', new Price('12.00', 'USD'));
    $order = $this->buildOrder([$item]);

    $this->minorUnitsConverter->method('toMinorUnits')
      ->willReturn(1200);

    // Return totals with no 'adjustments' key at all.
    $this->orderTotalSummary->method('buildTotals')
      ->willReturn([]);

    $result = $this->helper->getOrderLineItems($order);

    $this->assertCount(1, $result);
    $this->assertEquals(['name' => 'Mug', 'amount' => 1200], $result[0]);
  }

  /**
   * Tests that all adjustments are included when none are included taxes.
   */
  public function testMultipleNonTaxAdjustments(): void {
    $item = $this->buildOrderItem('Shirt', new Price('30.00', 'USD'));
    $order = $this->buildOrder([$item]);

    $this->minorUnitsConverter->method('toMinorUnits')
      ->willReturnCallback($this->buildPriceCallback([
        '30.00_USD' => 3000,
        '-5.00_USD' => -500,
        '4.99_USD' => 499,
        '1.50_USD' => 150,
      ]));

    $this->orderTotalSummary->method('buildTotals')
      ->willReturn([
        'adjustments' => [
          [
            'type' => 'promotion',
            'label' => '10% Off',
            'amount' => new Price('-5.00', 'USD'),
            'included' => FALSE,
          ],
          [
            'type' => 'shipping',
            'label' => 'Standard Shipping',
            'amount' => new Price('4.99', 'USD'),
            'included' => FALSE,
          ],
          [
            'type' => 'fee',
            'label' => 'Handling Fee',
            'amount' => new Price('1.50', 'USD'),
            'included' => FALSE,
          ],
        ],
      ]);

    $result = $this->helper->getOrderLineItems($order);

    $this->assertCount(4, $result);
    $this->assertEquals('Shirt', $result[0]['name']);
    $this->assertEquals('10% Off', $result[1]['name']);
    $this->assertEquals(-500, $result[1]['amount']);
    $this->assertEquals('Standard Shipping', $result[2]['name']);
    $this->assertEquals('Handling Fee', $result[3]['name']);
  }

  /**
   * Builds a mock order item.
   *
   * @param string $title
   *   The item title.
   * @param \Drupal\commerce_price\Price $total_price
   *   The total price.
   *
   * @return \Drupal\commerce_order\Entity\OrderItemInterface|\PHPUnit\Framework\MockObject\MockObject
   *   The mock order item.
   */
  private function buildOrderItem(string $title, Price $total_price): OrderItemInterface {
    $item = $this->createMock(OrderItemInterface::class);
    $item->method('getTitle')->willReturn($title);
    $item->method('getTotalPrice')->willReturn($total_price);
    return $item;
  }

  /**
   * Builds a mock order with the given items.
   *
   * @param \Drupal\commerce_order\Entity\OrderItemInterface[] $items
   *   The order items.
   *
   * @return \Drupal\commerce_order\Entity\OrderInterface|\PHPUnit\Framework\MockObject\MockObject
   *   The mock order.
   */
  private function buildOrder(array $items): OrderInterface {
    $order = $this->createMock(OrderInterface::class);
    $order->method('getItems')->willReturn($items);
    return $order;
  }

  /**
   * Returns a callback for toMinorUnits() keyed by "{number}_{currency}".
   *
   * The assertion willReturnMap() uses object identity comparison
   * in PHPUnit 11, which fails for Price value objects.
   * A callback keyed on string values is reliable.
   *
   * @param array<string, int> $map
   *   Keys like '25.00_USD', values are the minor-unit integer.
   */
  private function buildPriceCallback(array $map): \Closure {
    return static function (Price $price) use ($map): int {
      return $map[$price->getNumber() . '_' . $price->getCurrencyCode()] ?? 0;
    };
  }

}
