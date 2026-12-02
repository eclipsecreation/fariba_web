<?php

namespace Drupal\Tests\commerce_stripe\Kernel;

use Drupal\commerce_payment\Entity\Payment;
use Drupal\commerce_price\Price;
use Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement;
use Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Stripe\Event;
use Stripe\PaymentIntent;

/**
 * Tests StripePaymentElement::processWebHook().
 *
 * Most tests here construct Stripe event objects from fake data so that they
 * run without real API calls. Tests that exercise paths which call
 * PaymentMethod::retrieve() or Charge::retrieve() use real Stripe test data.
 */
#[Group('commerce_stripe')]
#[RunTestsInSeparateProcesses]
class StripePaymentElementWebhookTest extends StripePaymentElementIntegrationTestBase {

  /**
   * Tests that an unsupported event type returns NULL and is marked skipped.
   */
  public function testUnsupportedEventIsSkipped(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $webhook_event = Event::constructFrom([
      'id' => 'evt_test_unsupported',
      'object' => 'event',
      'type' => 'customer.created',
      'data' => ['object' => []],
      'livemode' => FALSE,
      'api_version' => '2019-12-03',
      'created' => time(),
    ]);

    $response = $plugin->processWebHook(NULL, $webhook_event);
    $this->assertNull($response);
  }

  /**
   * Tests payment_intent.succeeded transitions an authorization to completed.
   *
   * Uses a fake Stripe event constructed from local data — no real API calls.
   */
  public function testPaymentIntentSucceededCapturesAuthorization(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway, '30.00');
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_auth_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'authorization',
      'amount' => new Price('30.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    $webhook_event = $this->buildPaymentIntentEvent(
      Event::PAYMENT_INTENT_SUCCEEDED,
      $fake_intent_id,
      'succeeded',
      3000,
      3000,
    );

    $plugin->processWebHook(NULL, $webhook_event);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
    $this->assertEquals('30.00', $payment->getAmount()->getNumber());
  }

  /**
   * Tests payment_intent.succeeded completes a new/processing payment.
   *
   * When a payment exists in 'new' state (e.g. async processing), the
   * webhook transitions it using authorize_capture.
   */
  public function testPaymentIntentSucceededCompletesNewPayment(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway, '12.00');
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_new_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'new',
      'amount' => new Price('12.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    $webhook_event = $this->buildPaymentIntentEvent(
      Event::PAYMENT_INTENT_SUCCEEDED,
      $fake_intent_id,
      'succeeded',
      1200,
      1200,
    );

    $plugin->processWebHook(NULL, $webhook_event);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
    $this->assertEquals('12.00', $payment->getAmount()->getNumber());
  }

  /**
   * Tests payment_intent.canceled voids an authorization payment.
   */
  public function testPaymentIntentCanceledVoidsAuthorization(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_cancel_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'authorization',
      'amount' => new Price('10.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    $webhook_event = $this->buildPaymentIntentEvent(
      Event::PAYMENT_INTENT_CANCELED,
      $fake_intent_id,
      'canceled',
    );

    $plugin->processWebHook(NULL, $webhook_event);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization_voided', $payment->getState()->getId());
  }

  /**
   * Tests payment_intent.payment_failed voids an authorization payment.
   */
  public function testPaymentIntentPaymentFailedVoidsAuthorization(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_failed_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'authorization',
      'amount' => new Price('10.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    $webhook_event = $this->buildPaymentIntentEvent(
      Event::PAYMENT_INTENT_PAYMENT_FAILED,
      $fake_intent_id,
      'requires_payment_method',
    );

    $plugin->processWebHook(NULL, $webhook_event);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization_voided', $payment->getState()->getId());
  }

  /**
   * Tests payment_intent.canceled is skipped when void_source is Drupal.
   *
   * When Drupal itself cancels the intent (via voidPayment()), the
   * void_source metadata is set to 'Drupal' so the webhook does not
   * double-process the cancellation.
   */
  public function testPaymentIntentCanceledSkipsWhenSourceIsDrupal(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_drupal_void_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'authorization',
      'amount' => new Price('10.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    $webhook_event = $this->buildPaymentIntentEvent(
      Event::PAYMENT_INTENT_CANCELED,
      $fake_intent_id,
      'canceled',
      1000,
      0,
      ['void_source' => StripePaymentElement::PAYMENT_SOURCE],
    );

    $result = $plugin->processWebHook(NULL, $webhook_event);

    // NULL means skipped.
    $this->assertNull($result);

    // Payment state must be unchanged.
    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization', $payment->getState()->getId());
  }

  /**
   * Tests payment_intent.succeeded is skipped when no payment and order placed.
   *
   * If the order has already been placed by another process (e.g. onReturn()),
   * the webhook handler must not attempt to re-process it.
   */
  public function testPaymentIntentSucceededSkipsAlreadyPlacedOrder(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway);
    // Place the order so its state is no longer 'draft'.
    $order->getState()->applyTransitionById('place');
    $order->save();
    $this->assertEquals('completed', $order->getState()->getId());

    $fake_intent_id = 'pi_test_placed_' . $this->randomMachineName(8);

    $webhook_event = $this->buildPaymentIntentEvent(
      Event::PAYMENT_INTENT_SUCCEEDED,
      $fake_intent_id,
      'succeeded',
      1000,
      1000,
      ['order_id' => $order->id(), 'store_id' => $order->getStoreId()],
    );

    $result = $plugin->processWebHook(NULL, $webhook_event);

    $this->assertNull($result);
  }

  /**
   * Tests payment_intent.succeeded skips when order_id is missing in metadata.
   */
  public function testPaymentIntentSucceededSkipsWhenNoOrderIdInMetadata(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $fake_intent_id = 'pi_test_no_order_' . $this->randomMachineName(8);

    // No order_id in metadata.
    $webhook_event = $this->buildPaymentIntentEvent(
      Event::PAYMENT_INTENT_SUCCEEDED,
      $fake_intent_id,
      'succeeded',
      1000,
      1000,
      [],
    );

    $result = $plugin->processWebHook(NULL, $webhook_event);

    $this->assertNull($result);
  }

  /**
   * Tests charge.refunded is skipped when refund_source is Drupal.
   *
   * When Drupal issues the refund (via refundPayment()), the refund's
   * metadata will contain refund_source = 'Drupal', suppressing re-processing.
   */
  public function testChargeRefundedSkipsWhenSourceIsDrupal(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_refund_drupal_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'completed',
      'amount' => new Price('10.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    $webhook_event = $this->buildChargeRefundedEvent(
      $fake_intent_id,
      1000,
      200,
      1000,
      ['refund_source' => StripePaymentElement::PAYMENT_SOURCE],
    );

    $result = $plugin->processWebHook(NULL, $webhook_event);

    $this->assertNull($result);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
  }

  /**
   * Tests charge.refunded handles a partial external refund.
   *
   * When Stripe receives a refund from outside Drupal (e.g. Stripe dashboard),
   * the webhook must update the payment's refunded amount and state.
   */
  public function testChargeRefundedHandlesPartialExternalRefund(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway, '10.00');
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_partial_refund_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'completed',
      'amount' => new Price('10.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    // Partial refund: $3.00 of $10.00. amount_captured = 1000.
    $webhook_event = $this->buildChargeRefundedEvent(
      $fake_intent_id,
      1000,
      300,
      1000,
      [],
    );

    $plugin->processWebHook(NULL, $webhook_event);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('partially_refunded', $payment->getState()->getId());
    $this->assertEquals('3.00', $payment->getRefundedAmount()->getNumber());
  }

  /**
   * Tests charge.refunded handles a full external refund.
   */
  public function testChargeRefundedHandlesFullExternalRefund(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway, '10.00');
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_full_refund_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'completed',
      'amount' => new Price('10.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    // Full refund: $10.00. amount_captured = 1000.
    $webhook_event = $this->buildChargeRefundedEvent(
      $fake_intent_id,
      1000,
      1000,
      1000,
      [],
    );

    $plugin->processWebHook(NULL, $webhook_event);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('refunded', $payment->getState()->getId());
    $this->assertEquals('10.00', $payment->getRefundedAmount()->getNumber());
  }

  /**
   * Tests charge.refunded is skipped when amount_captured is 0.
   *
   * A zero-captured charge means the authorization was never actually captured
   * and there is nothing to refund from Drupal's perspective.
   */
  public function testChargeRefundedSkipsWhenAmountCapturedIsZero(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElement $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElement);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $fake_intent_id = 'pi_test_zero_captured_' . $this->randomMachineName(8);

    $payment = Payment::create([
      'state' => 'authorization',
      'amount' => new Price('10.00', 'USD'),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
      'remote_id' => $fake_intent_id,
    ]);
    $payment->save();

    $webhook_event = $this->buildChargeRefundedEvent(
      $fake_intent_id,
      0,
      0,
      1000,
      [],
    );

    $result = $plugin->processWebHook(NULL, $webhook_event);
    $this->assertNull($result);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization', $payment->getState()->getId());
  }

  /**
   * Tests payment_intent.succeeded.
   *
   * Via real Stripe API — new payment via webhook.
   *
   * This test creates a real PaymentIntent, confirms it, then simulates the
   * webhook arriving for an order that has not yet had a payment created
   * (i.e. the onReturn() callback raced the webhook and the webhook won).
   */
  public function testPaymentIntentSucceededCreatesPaymentForDraftOrder(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway, '10.00');
    $payment_method_entity = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method_entity);
    $order->save();

    // Create a real PaymentIntent with order_id in metadata.
    $intent = $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA, 'automatic');
    $this->assertEquals(PaymentIntent::STATUS_SUCCEEDED, $intent->status);

    // The payment_method and stripe_intent remain on the order — exactly as
    // they would be when the webhook races onReturn() in a real checkout.
    $webhook_event = $this->buildPaymentIntentEvent(
      Event::PAYMENT_INTENT_SUCCEEDED,
      $intent->id,
      'succeeded',
      $intent->amount,
      $intent->amount_received,
      ['order_id' => $order->id(), 'store_id' => $order->getStoreId()],
      $intent->payment_method,
    );

    $plugin->processWebHook(NULL, $webhook_event);

    // The order should have been placed.
    /** @var \Drupal\commerce_order\Entity\OrderInterface $order */
    $order = $this->reloadEntity($order);
    $this->assertNotEquals('draft', $order->getState()->getId());

    // A payment entity should have been created.
    /** @var \Drupal\commerce_payment\PaymentStorageInterface $payment_storage */
    $payment_storage = $this->container->get('entity_type.manager')->getStorage('commerce_payment');
    $payments = $payment_storage->loadMultipleByOrder($order);
    $this->assertNotEmpty($payments);
    $payment = reset($payments);
    $this->assertEquals('completed', $payment->getState()->getId());
  }

  /**
   * Builds a fake payment_intent Stripe event for testing.
   *
   * @param string $event_type
   *   The Stripe event type (e.g. Event::PAYMENT_INTENT_SUCCEEDED).
   * @param string $intent_id
   *   The payment intent ID.
   * @param string $status
   *   The payment intent status.
   * @param int $amount
   *   The intent amount in minor units.
   * @param int $amount_received
   *   The amount received in minor units.
   * @param array $metadata
   *   Additional metadata to include.
   * @param string|null $payment_method_id
   *   Optional payment method ID.
   *
   * @return \Stripe\Event
   *   The constructed Stripe event.
   */
  protected function buildPaymentIntentEvent(
    string $event_type,
    string $intent_id,
    string $status,
    int $amount = 1000,
    int $amount_received = 1000,
    array $metadata = [],
    ?string $payment_method_id = NULL,
  ): Event {
    return Event::constructFrom([
      'id' => 'evt_test_' . $this->randomMachineName(8),
      'object' => 'event',
      'type' => $event_type,
      'livemode' => FALSE,
      'api_version' => '2019-12-03',
      'created' => time(),
      'data' => [
        'object' => [
          'id' => $intent_id,
          'object' => 'payment_intent',
          'status' => $status,
          'amount' => $amount,
          'amount_received' => $amount_received,
          'currency' => 'usd',
          'capture_method' => 'automatic',
          'payment_method' => $payment_method_id,
          'metadata' => $metadata,
          'last_payment_error' => NULL,
          'latest_charge' => 'ch_fake',
          'charges' => [
            'object' => 'list',
            'data' => [
              [
                'id' => 'ch_fake',
                'object' => 'charge',
                'amount' => $amount,
              ],
            ],
            'has_more' => FALSE,
            'url' => '/v1/charges',
          ],
        ],
      ],
    ]);
  }

  /**
   * Builds a fake charge.refunded Stripe event for testing.
   *
   * @param string $payment_intent_id
   *   The payment intent ID.
   * @param int $amount_captured
   *   The amount captured in minor units.
   * @param int $amount_refunded
   *   The total amount refunded in minor units.
   * @param int $charge_amount
   *   The original charge amount in minor units.
   * @param array $refund_metadata
   *   Metadata on the refund (e.g. ['refund_source' => 'Drupal']).
   *
   * @return \Stripe\Event
   *   The constructed Stripe event.
   */
  protected function buildChargeRefundedEvent(
    string $payment_intent_id,
    int $amount_captured,
    int $amount_refunded,
    int $charge_amount,
    array $refund_metadata,
  ): Event {
    return Event::constructFrom([
      'id' => 'evt_test_' . $this->randomMachineName(8),
      'object' => 'event',
      'type' => Event::CHARGE_REFUNDED,
      'livemode' => FALSE,
      'api_version' => '2019-12-03',
      'created' => time(),
      'data' => [
        'object' => [
          'id' => 'ch_test_' . $this->randomMachineName(8),
          'object' => 'charge',
          'amount' => $charge_amount,
          'amount_captured' => $amount_captured,
          'amount_refunded' => $amount_refunded,
          'currency' => 'usd',
          'payment_intent' => $payment_intent_id,
          'refunds' => [
            'object' => 'list',
            'data' => [
              [
                'id' => 're_test_' . $this->randomMachineName(8),
                'object' => 'refund',
                'amount' => $amount_refunded,
                'currency' => 'usd',
                'payment_intent' => $payment_intent_id,
                'status' => 'succeeded',
                'metadata' => $refund_metadata,
              ],
            ],
            'has_more' => FALSE,
            'url' => '/v1/charges/ch_test/refunds',
          ],
        ],
      ],
    ]);
  }

}
