<?php

namespace Drupal\Tests\commerce_stripe\Kernel;

use Drupal\commerce_payment\Entity\Payment;
use Drupal\commerce_payment\Exception\PaymentGatewayException;
use Drupal\commerce_price\Price;
use Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Stripe\PaymentIntent;

/**
 * Tests StripePaymentElement::capturePayment() and voidPayment().
 */
#[Group('commerce_stripe')]
#[RunTestsInSeparateProcesses]
class StripePaymentElementCaptureVoidTest extends StripePaymentElementIntegrationTestBase {

  /**
   * Tests a full capture of an authorization.
   */
  public function testCaptureFullAmount(): void {
    $gateway = $this->generatePaymentElementGateway([
      'capture_method' => 'manual',
    ]);
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway, '15.00');
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    $intent = $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA, 'manual');
    $this->assertEquals(PaymentIntent::STATUS_REQUIRES_CAPTURE, $intent->status);

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment, FALSE);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization', $payment->getState()->getId());
    $remote_id = $payment->getRemoteId();

    // Now capture the full amount.
    $plugin->capturePayment($payment);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
    $this->assertEquals('15.00', $payment->getAmount()->getNumber());
    $this->assertEquals($remote_id, $payment->getRemoteId());
  }

  /**
   * Tests a partial capture of an authorization.
   */
  public function testCapturePartialAmount(): void {
    $gateway = $this->generatePaymentElementGateway([
      'capture_method' => 'manual',
    ]);
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway, '20.00');
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    $intent = $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA, 'manual');
    $this->assertEquals(PaymentIntent::STATUS_REQUIRES_CAPTURE, $intent->status);

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment, FALSE);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization', $payment->getState()->getId());

    // Capture only $10.00 of the $20.00 authorization.
    $partial_amount = new Price('10.00', 'USD');
    $plugin->capturePayment($payment, $partial_amount);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
    $this->assertEquals('10.00', $payment->getAmount()->getNumber());
  }

  /**
   * Tests capturePayment() handles an already-succeeded intent gracefully.
   *
   * If the intent was already captured (e.g. by a webhook) but the Drupal
   * payment entity still shows 'authorization', capturePayment() should
   * transition it to 'completed' without throwing — this is the correct
   * idempotent behavior for an admin retrying a capture.
   */
  public function testCaptureAlreadySucceededIntentCompletesGracefully(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    // Automatic capture — intent succeeds immediately.
    $intent = $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA, 'automatic');
    $this->assertEquals(PaymentIntent::STATUS_SUCCEEDED, $intent->status);

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());

    // Simulate the Drupal state falling out of sync: payment entity says
    // 'authorization' but the Stripe intent is already succeeded (e.g. a
    // webhook captured it before the admin acted).
    $payment->setState('authorization');
    $payment->save();

    // capturePayment() should detect the intent is already succeeded and
    // gracefully transition the payment to completed rather than throwing.
    $plugin->capturePayment($payment);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
  }

  /**
   * Tests voidPayment() cancels the requires_capture intent.
   */
  public function testVoidPaymentCancelsRequiresCaptureIntent(): void {
    $gateway = $this->generatePaymentElementGateway([
      'capture_method' => 'manual',
    ]);
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    $intent = $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA, 'manual');
    $this->assertEquals(PaymentIntent::STATUS_REQUIRES_CAPTURE, $intent->status);

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment, FALSE);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization', $payment->getState()->getId());

    $plugin->voidPayment($payment);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization_voided', $payment->getState()->getId());

    // Verify the PaymentIntent is canceled on Stripe.
    $remote_intent = PaymentIntent::retrieve($payment->getRemoteId());
    $this->assertEquals(PaymentIntent::STATUS_CANCELED, $remote_intent->status);
  }

  /**
   * Tests voidPayment() sets void_source metadata on the intent.
   *
   * This metadata is used by the webhook handler to suppress the
   * corresponding PAYMENT_INTENT_CANCELED webhook event.
   */
  public function testVoidPaymentSetsVoidSourceMetadata(): void {
    $gateway = $this->generatePaymentElementGateway([
      'capture_method' => 'manual',
    ]);
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA, 'manual');

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment, FALSE);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->reloadEntity($payment);

    $plugin->voidPayment($payment);

    $remote_intent = PaymentIntent::retrieve($payment->getRemoteId());
    $this->assertEquals('Drupal', $remote_intent->metadata['void_source']);
    $this->assertNotNull($remote_intent->metadata['void_uid']);
  }

  /**
   * Tests voidPayment() throws if the intent is not voidable.
   *
   * A succeeded intent cannot be voided.
   */
  public function testVoidPaymentThrowsForNonVoidableIntent(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    // Automatic capture — the intent will be succeeded, not requires_capture.
    $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA, 'automatic');

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment);
    /** @var \Drupal\commerce_payment\Entity\PaymentInterface $payment */
    $payment = $this->reloadEntity($payment);

    // Force to 'authorization' state even though the intent is succeeded.
    $payment->setState('authorization');
    $payment->save();

    $this->expectException(PaymentGatewayException::class);
    $this->expectExceptionMessage('The PaymentIntent cannot be voided.');
    $plugin->voidPayment($payment);
  }

}
