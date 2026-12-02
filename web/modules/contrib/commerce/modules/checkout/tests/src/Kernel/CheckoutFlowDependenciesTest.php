<?php

namespace Drupal\Tests\commerce_checkout\Kernel;

use Drupal\commerce_checkout\Entity\CheckoutFlow;
use Drupal\Tests\commerce_order\Kernel\OrderKernelTestBase;

/**
 * Tests the dependencies calculated for checkout flows.
 *
 * @group commerce
 */
class CheckoutFlowDependenciesTest extends OrderKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_checkout',
    'commerce_checkout_test',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig('commerce_checkout');
  }

  /**
   * Tests that disabled panes do not add dependencies to the checkout flow.
   */
  public function testDisabledPaneDependencies() {
    $checkout_flow = CheckoutFlow::create([
      'id' => 'test_checkout_flow',
      'label' => 'Test checkout flow',
      'plugin' => 'multistep_default',
      'configuration' => [
        'panes' => [
          'test_dependency_removal' => [
            'step' => 'review',
            'weight' => 1,
          ],
        ],
      ],
    ]);
    $checkout_flow->save();
    $this->assertContains('commerce_checkout_test', $checkout_flow->getDependencies()['module'] ?? []);

    // Disabling the pane means the flow no longer needs its provider.
    $configuration = $checkout_flow->get('configuration');
    $configuration['panes']['test_dependency_removal']['step'] = '_disabled';
    $checkout_flow->set('configuration', $configuration);
    $checkout_flow->save();
    $this->assertNotContains('commerce_checkout_test', $checkout_flow->getDependencies()['module'] ?? []);
  }

}
