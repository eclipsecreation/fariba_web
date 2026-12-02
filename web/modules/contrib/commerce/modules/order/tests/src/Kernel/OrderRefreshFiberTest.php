<?php

namespace Drupal\Tests\commerce_order\Kernel;

use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_price\Price;

/**
 * Tests refreshing orders on load from concurrent fibers.
 *
 * BigPipe renders each placeholder in its own fiber, and on Drupal 11 entity
 * loads suspend the current fiber. The refresh-on-load save must not let
 * another fiber run while its transaction is open.
 *
 * @group commerce
 */
class OrderRefreshFiberTest extends OrderKernelTestBase {

  /**
   * Tests loading orders that need a refresh from concurrent fibers.
   */
  public function testConcurrentRefreshOnLoad() {
    $user = $this->createUser();
    $this->container->get('current_user')->setAccount($user);

    $order_ids = [];
    for ($i = 0; $i < 3; $i++) {
      $order_item = OrderItem::create([
        'type' => 'test',
        'quantity' => 1,
        'unit_price' => new Price('10.00', 'USD'),
      ]);
      $order_item->save();
      $order = Order::create([
        'type' => 'default',
        'state' => 'draft',
        'uid' => $user->id(),
        'store_id' => $this->store->id(),
        'order_items' => [$order_item],
      ]);
      $order->save();
      $order_ids[] = $order->id();
    }
    // Make all the orders need a refresh.
    $this->container->get('database')->update('commerce_order')
      ->fields(['changed' => strtotime('-1 day')])
      ->execute();

    $order_storage = $this->container->get('entity_type.manager')->getStorage('commerce_order');
    $order_storage->resetCache();
    $this->container->get('entity_type.manager')->getStorage('commerce_order_item')->resetCache();

    // Load the orders from several fibers, the way BigPipe placeholders
    // load the customer's carts, resuming them in turn until all are done.
    $fibers = [];
    for ($i = 0; $i < 3; $i++) {
      $fibers[$i] = new \Fiber(function () use ($order_storage, $order_ids, $i) {
        for ($j = 0; $j < $i; $j++) {
          \Fiber::suspend();
        }
        return $order_storage->loadMultiple($order_ids);
      });
      $fibers[$i]->start();
    }
    while ($fibers) {
      foreach ($fibers as $i => $fiber) {
        if ($fiber->isTerminated()) {
          $this->assertCount(3, $fiber->getReturn());
          unset($fibers[$i]);
        }
        else {
          $fiber->resume();
        }
      }
    }
    $this->assertFalse($this->container->get('database')->inTransaction());

    $order_storage->resetCache();
    foreach ($order_storage->loadMultiple($order_ids) as $order) {
      $this->assertGreaterThan(strtotime('-1 hour'), $order->getChangedTime());
    }
  }

}
