<?php

namespace Drupal\Tests\commerce_stripe\Kernel;

use Drupal\commerce_payment\Entity\Payment;
use Drupal\commerce_payment\Exception\HardDeclineException;
use Drupal\commerce_payment\Exception\SoftDeclineException;
use Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Stripe\PaymentIntent;

/**
 * Tests StripePaymentElement::createPayment().
 */
#[Group('commerce_stripe')]
#[RunTestsInSeparateProcesses]
class StripePaymentElementCreatePaymentTest extends StripePaymentElementIntegrationTestBase {

  /**
   * Tests createPayment() succeeds with automatic capture when intent exists.
   *
   * Simulates the standard checkout flow where the customer authenticates
   * client-side via the Stripe review pane, then the server creates the
   * Drupal payment entity.
   */
  public function testCreatePaymentWithExistingIntentAutomaticCapture(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    $intent = $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA, 'automatic');
    $this->assertEquals(PaymentIntent::STATUS_SUCCEEDED, $intent->status);

    // Reload to re-sync $order with the entity static cache. createPayment()
    // calls $payment->getOrder() which loads from that cache; unsetData() on
    // the cached entity is visible through $order only when both point to the
    // same object. (doPostSave() evicts the entity after each save, so without
    // this reload the test variable would be a stale object.)
    $order = $this->reloadEntity($order);
    $this->assertNotNull($order->getData('stripe_intent'));

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);

    $plugin->createPayment($payment);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
    $this->assertNotEmpty($payment->getRemoteId());
    $this->assertStringStartsWith('pi_', $payment->getRemoteId());

    // createPayment() clears stripe_intent from the cached order object.
    // The caller (placeOrder) persists this by saving the order.
    $this->assertNull($order->getData('stripe_intent'), 'stripe_intent is unset after createPayment');
  }

  /**
   * Tests createPayment() results in authorization state with manual capture.
   */
  public function testCreatePaymentWithExistingIntentManualCapture(): void {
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

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('authorization', $payment->getState()->getId());
    $this->assertStringStartsWith('pi_', $payment->getRemoteId());
  }

  /**
   * Tests createPayment() off-session succeeds for a simple card.
   *
   * When no stripe_intent exists on the order, createPayment() creates an
   * immediate off-session payment intent.
   */
  public function testCreatePaymentOffSessionSuccess(): void {
    $gateway = $this->generatePaymentElementGateway([
      'payment_method_usage' => 'off_session',
    ]);
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway, 'pm_card_authenticationRequiredSetupForOffSession');
    $order->set('payment_method', $payment_method);
    $order->save();

    // No stripe_intent on the order — triggers the off_session path.
    $this->assertNull($order->getData('stripe_intent'));

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);

    $plugin->createPayment($payment);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
  }

  /**
   * Tests createPayment() throws SoftDeclineException when 3DS is required.
   *
   * When the payment intent enters requires_action status, the customer must
   * complete authentication — a SoftDeclineException is raised.
   */
  public function testCreatePaymentThrowsSoftDeclineWhenActionRequired(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway, self::PM_3DS2_REQUIRED);
    $order->set('payment_method', $payment_method);
    $order->save();

    // Create and confirm —
    // pm_card_threeDSecure2Required enters requires_action.
    $intent = $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_3DS2_REQUIRED);
    $this->assertEquals(PaymentIntent::STATUS_REQUIRES_ACTION, $intent->status);

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);

    $this->expectException(SoftDeclineException::class);
    $this->expectExceptionMessage('The payment intent requires action by the customer for authentication');
    $plugin->createPayment($payment);
  }

  /**
   * Tests createPayment() throws HardDeclineException on a canceled intent.
   *
   * A canceled payment intent cannot be used to complete a payment.
   */
  public function testCreatePaymentThrowsHardDeclineForCanceledIntent(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    // Create an intent and immediately cancel it.
    $intent = $plugin->createPaymentIntent($order, [
      'payment_method' => self::PM_VISA,
    ]);
    $intent->cancel();

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);

    $this->expectException(HardDeclineException::class);
    $plugin->createPayment($payment);
  }

  /**
   * Tests createPayment() clears the stripe_intent after completion.
   */
  public function testCreatePaymentClearsStripeIntentOnOrder(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA);
    $order = $this->reloadEntity($order);
    $this->assertNotNull($order->getData('stripe_intent'));

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment);

    // stripe_intent is cleared in memory by createPayment(); the caller
    // (placeOrder) persists it. Check in-memory state.
    $this->assertNull($order->getData('stripe_intent'));
  }

  /**
   * Tests createPayment() sets correct amount from the payment intent.
   */
  public function testCreatePaymentSetsAmountFromIntent(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway, '25.50');
    $payment_method = $this->createStripeCardPaymentMethod($gateway);
    $order->set('payment_method', $payment_method);
    $order->save();

    $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_VISA);

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('25.50', $payment->getAmount()->getNumber());
    $this->assertEquals('USD', $payment->getAmount()->getCurrencyCode());
  }

  /**
   * Tests createPayment() using a 3DS-optional card (auto-succeeds).
   */
  public function testCreatePaymentWith3dsOptionalCard(): void {
    $gateway = $this->generatePaymentElementGateway();
    /** @var \Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface $plugin */
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $payment_method = $this->createStripeCardPaymentMethod($gateway, self::PM_3DS_OPTIONAL);
    $order->set('payment_method', $payment_method);
    $order->save();

    $intent = $this->createAndConfirmPaymentIntent($plugin, $order, self::PM_3DS_OPTIONAL);
    $this->assertEquals(PaymentIntent::STATUS_SUCCEEDED, $intent->status);

    $payment = Payment::create([
      'state' => 'new',
      'amount' => $order->getBalance(),
      'payment_gateway' => $gateway->id(),
      'payment_method' => $payment_method->id(),
      'order_id' => $order->id(),
    ]);
    $plugin->createPayment($payment);

    $payment = $this->reloadEntity($payment);
    $this->assertEquals('completed', $payment->getState()->getId());
  }

}
