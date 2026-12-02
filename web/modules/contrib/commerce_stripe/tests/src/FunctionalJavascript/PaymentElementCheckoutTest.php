<?php

namespace Drupal\Tests\commerce_stripe\FunctionalJavascript;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests standard checkout with the Stripe Payment Element (no 3DS).
 *
 * Uses Stripe test card 4242424242424242 which succeeds without any 3DS
 * challenge. The Payment Element form is rendered on the review step; on
 * submission Stripe JS redirects to the return URL and onReturn() processes
 * the payment server-side.
 */
#[Group('commerce_stripe')]
#[Group('commerce_stripe_payment_element')]
#[RunTestsInSeparateProcesses]
class PaymentElementCheckoutTest extends PaymentElementTestBase {

  /**
   * Tests that a customer can check out with a basic Visa card.
   *
   * Covers both authenticated and guest user paths.
   *
   * @param bool $authenticated
   *   Whether the customer is authenticated.
   *
   * @throws \Exception
   */
  #[DataProvider('dataProviderUserAuthenticated')]
  public function testCheckoutAndPayment(bool $authenticated): void {
    if ($authenticated) {
      $customer = $this->createUser();
      $this->drupalLogin($customer);
      $this->assertWaitForPageLoad();
    }

    $this->drupalGet($this->product->toUrl()->toString());
    $this->assertWaitForPageLoad();
    $this->assertWaitForText($this->product->getTitle());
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

    // Advance through the order information step. The Payment Element gateway
    // is an offsite gateway, so there is no card form here — just gateway
    // selection. With a single gateway it is auto-selected.
    $this->submitForm([], 'Continue to review');
    $this->assertWaitForPageLoad();

    // On the review step, the stripe_review pane renders the Payment Element.
    $this->fillPaymentElementForm('4242424242424242');

    // Press (not submitForm) so
    // Stripe JS can intercept and call confirmPayment.
    $this->getSession()->getPage()->pressButton('Pay and complete purchase');
    $this->assertWaitForPageLoad();

    // Stripe redirects to the return URL; onReturn() processes the payment
    // and redirects to the complete step.
    $this->assertWaitForText('Your order number is 1.');
    $this->assertWaitForText('You can view your order on your account page when logged in.');
  }

}
