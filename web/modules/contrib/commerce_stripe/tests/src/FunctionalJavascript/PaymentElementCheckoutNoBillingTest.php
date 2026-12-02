<?php

namespace Drupal\Tests\commerce_stripe\FunctionalJavascript;

use Drupal\commerce_payment\Entity\PaymentGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Payment Element checkout when billing information collection is off.
 *
 * When collect_billing_information is FALSE, the payment information step has
 * no address form, so the review step is reached with fewer form interactions.
 * The Payment Element itself still collects billing details client-side via
 * Stripe's built-in billing address fields if configured to do so.
 */
#[Group('commerce_stripe')]
#[Group('commerce_stripe_payment_element')]
#[RunTestsInSeparateProcesses]
class PaymentElementCheckoutNoBillingTest extends PaymentElementTestBase {

  /**
   * Tests checkout without billing information collection.
   *
   * @param bool $authenticated
   *   Whether the customer is authenticated.
   *
   * @throws \Exception
   */
  #[DataProvider('dataProviderUserAuthenticated')]
  public function testNoBillingCheckout(bool $authenticated): void {
    // Disable billing information collection on the gateway.
    $payment_gateway = PaymentGateway::load('stripe_payment_element_testing');
    $configuration = $payment_gateway->getPlugin()->getConfiguration();
    $configuration['collect_billing_information'] = FALSE;
    $payment_gateway->getPlugin()->setConfiguration($configuration);
    $payment_gateway->save();

    if ($authenticated) {
      $customer = $this->createUser();
      $this->drupalLogin($customer);
      $this->assertWaitForPageLoad();
    }

    $this->drupalGet($this->product->toUrl()->toString());
    $this->assertWaitForPageLoad();
    $this->submitForm([], 'Add to cart');
    $this->assertWaitForText($this->product->getTitle() . ' added to your cart.');
    $this->drupalGet('checkout/1');
    $this->assertWaitForPageLoad();

    if (!$authenticated) {
      $this->submitForm([], 'Continue as Guest');
      $this->assertWaitForText('Order information');
      $this->getSession()->getPage()->fillField('contact_information[email]', 'guest@example.com');
      $this->getSession()->getPage()->fillField('contact_information[email_confirm]', 'guest@example.com');
    }

    // No billing form on this step since collect_billing_information = FALSE.
    $this->submitForm([], 'Continue to review');
    $this->assertWaitForPageLoad();

    $this->fillPaymentElementForm('4242424242424242');
    $this->getSession()->getPage()->pressButton('Pay and complete purchase');
    $this->assertWaitForPageLoad();

    $this->assertWaitForText('Your order number is 1.');
    $this->assertWaitForText('You can view your order on your account page when logged in.');
  }

}
