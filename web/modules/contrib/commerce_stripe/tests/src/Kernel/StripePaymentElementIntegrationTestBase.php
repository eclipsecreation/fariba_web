<?php

namespace Drupal\Tests\commerce_stripe\Kernel;

use Drupal\commerce_order\Entity\Order;
use Drupal\commerce_order\Entity\OrderInterface;
use Drupal\commerce_order\Entity\OrderItem;
use Drupal\commerce_payment\Entity\PaymentGateway;
use Drupal\commerce_payment\Entity\PaymentGatewayInterface;
use Drupal\commerce_payment\Entity\PaymentMethod;
use Drupal\commerce_payment\Entity\PaymentMethodInterface;
use Drupal\commerce_price\Price;
use Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface;
use Drupal\Tests\commerce_order\Kernel\OrderKernelTestBase;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Stripe\PaymentIntent;
use Stripe\PaymentMethod as StripePaymentMethod;

/**
 * Base class for StripePaymentElement kernel integration tests.
 */
#[RunTestsInSeparateProcesses]
abstract class StripePaymentElementIntegrationTestBase extends OrderKernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_payment',
    'commerce_checkout',
    'commerce_stripe',
    'commerce_stripe_test',
    'entity',
  ];

  /**
   * The development publishable key.
   */
  public const TEST_PUBLISHABLE_KEY = 'pk_test_EnquIXQLnqkP0knhcyRczqe600Iq21pkdd';

  /**
   * The development secret key.
   */
  public const TEST_SECRET_KEY = 'sk_test_4g69Cl9vOTJxe7bUmy5TRgWE00ytQmCnep';

  /**
   * A test Visa card payment method token that succeeds without 3DS.
   */
  public const PM_VISA = 'pm_card_visa';

  /**
   * A test card that requires 3DS2 authentication.
   */
  public const PM_3DS2_REQUIRED = 'pm_card_threeDSecure2Required';

  /**
   * A test card where 3DS is optional.
   */
  public const PM_3DS_OPTIONAL = 'pm_card_threeDSecureOptional';

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('commerce_payment_method');
    $this->installEntitySchema('commerce_payment');
    $this->installConfig(['commerce_checkout']);
  }

  /**
   * Creates and returns a stripe_payment_element gateway for testing.
   *
   * @param array $configuration
   *   Additional configuration to merge.
   *
   * @return \Drupal\commerce_payment\Entity\PaymentGatewayInterface
   *   The payment gateway.
   */
  protected function generatePaymentElementGateway(array $configuration = []): PaymentGatewayInterface {
    $gateway = PaymentGateway::create([
      'id' => $this->randomMachineName(),
      'label' => $this->randomString(),
      'plugin' => 'stripe_payment_element',
      'configuration' => $configuration + [
        'payment_method_types' => ['stripe_card'],
        'publishable_key' => static::TEST_PUBLISHABLE_KEY,
        'secret_key' => static::TEST_SECRET_KEY,
        'payment_method_usage' => 'on_session',
        'capture_method' => 'automatic',
      ],
    ]);
    $gateway->save();
    return $this->reloadEntity($gateway);
  }

  /**
   * Creates a test order with an order item.
   *
   * @param \Drupal\commerce_payment\Entity\PaymentGatewayInterface|null $gateway
   *   The payment gateway to assign.
   * @param string $amount
   *   The order item unit price amount.
   * @param string $currency
   *   The currency code.
   *
   * @return \Drupal\commerce_order\Entity\OrderInterface
   *   The saved order.
   */
  protected function createTestOrder(?PaymentGatewayInterface $gateway = NULL, string $amount = '10.00', string $currency = 'USD'): OrderInterface {
    $order = Order::create([
      'type' => 'default',
      'store_id' => $this->store->id(),
      'uid' => 0,
      'state' => 'draft',
    ]);
    $order_item = OrderItem::create([
      'type' => 'test',
      'quantity' => 1,
      'unit_price' => new Price($amount, $currency),
    ]);
    $order_item->save();
    $order->addItem($order_item);
    if ($gateway) {
      $order->set('payment_gateway', $gateway);
    }
    $order->save();
    return $this->reloadEntity($order);
  }

  /**
   * Creates a stripe_card payment method entity with a real Stripe remote ID.
   *
   * @param \Drupal\commerce_payment\Entity\PaymentGatewayInterface $gateway
   *   The payment gateway.
   * @param string $stripe_pm_token
   *   The Stripe payment method token (e.g. 'pm_card_visa').
   *
   * @return \Drupal\commerce_payment\Entity\PaymentMethodInterface
   *   The saved payment method entity.
   */
  protected function createStripeCardPaymentMethod(?PaymentGatewayInterface $gateway, string $stripe_pm_token = self::PM_VISA): PaymentMethodInterface {
    $stripe_pm = StripePaymentMethod::retrieve($stripe_pm_token);
    $payment_method = PaymentMethod::create([
      'type' => 'stripe_card',
      'payment_gateway' => $gateway->id(),
      'payment_gateway_mode' => 'test',
      'remote_id' => $stripe_pm_token,
    ]);
    // Populate card fields so the entity is valid.
    $payment_method->set('stripe_card_type', 'visa');
    $payment_method->set('stripe_card_number', $stripe_pm->card->last4 ?? '4242');
    $payment_method->set('stripe_card_exp_month', $stripe_pm->card->exp_month ?? 12);
    $payment_method->set('stripe_card_exp_year', $stripe_pm->card->exp_year ?? 2030);
    $payment_method->save();
    return $payment_method;
  }

  /**
   * Creates and confirms a PaymentIntent via the Stripe API.
   *
   * Suitable for cards that do not require 3DS.
   *
   * @param \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin
   *   The gateway plugin (already initialized with API key).
   * @param \Drupal\commerce_order\Entity\OrderInterface $order
   *   The order.
   * @param string $stripe_pm_token
   *   The Stripe payment method token.
   * @param string $capture_method
   *   The capture method ('automatic' or 'manual').
   *
   * @return \Stripe\PaymentIntent
   *   The confirmed PaymentIntent.
   */
  protected function createAndConfirmPaymentIntent(StripePaymentElementInterface $plugin, OrderInterface $order, string $stripe_pm_token = self::PM_VISA, string $capture_method = 'automatic'): PaymentIntent {
    $intent = $plugin->createPaymentIntent($order, [
      'capture_method' => $capture_method,
      'payment_method' => $stripe_pm_token,
    ]);
    return $intent->confirm([
      'return_url' => 'https://example.com/return',
    ]);
  }

}
