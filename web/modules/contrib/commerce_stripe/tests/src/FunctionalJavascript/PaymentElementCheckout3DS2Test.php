<?php

namespace Drupal\Tests\commerce_stripe\FunctionalJavascript;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Tests Payment Element checkout with a card that requires 3DS2 on-session.
 *
 * Stripe test card 4000 0025 0000 3155 requires 3DS2 authentication for all
 * on-session payments. If the customer approves, the order completes. If the
 * customer fails, an error message is shown.
 */
#[Group('commerce_stripe')]
#[Group('commerce_stripe_payment_element')]
#[Group('threeDS')]
#[RunTestsInSeparateProcesses]
class PaymentElementCheckout3DS2Test extends PaymentElementTestBase {

  /**
   * Tests checkout with a card requiring 3DS2 authentication.
   *
   * The auth/guest dimension is validated by PaymentElementCheckoutTest;
   * here we only vary whether the 3DS challenge is passed or failed.
   *
   * @param bool $pass
   *   Whether to pass (TRUE) or fail (FALSE) the 3DS challenge.
   *
   * @throws \Exception
   */
  #[DataProvider('dataProviderCardAuthentication')]
  public function testCheckoutAndPayWith3ds2(bool $pass): void {
    $customer = $this->createUser();
    $this->drupalLogin($customer);
    $this->assertWaitForPageLoad();
    $this->drupalGet($this->product->toUrl()->toString());
    $this->assertWaitForPageLoad();
    $this->submitForm([], 'Add to cart');
    $this->assertWaitForText($this->product->getTitle() . ' added to your cart.');
    $this->drupalGet('checkout/1');
    $this->assertWaitForPageLoad();
    $this->submitForm([], 'Continue to review');
    $this->assertWaitForPageLoad();

    // Card 4000 0025 0000 3155 requires 3DS2 authentication on-session.
    $this->fillPaymentElementForm('4000002500003155');
    $this->getSession()->getPage()->pressButton('Pay and complete purchase');

    // Stripe shows the 3DS2 challenge modal before redirecting.
    $this->complete3ds($pass);

    if ($pass) {
      // onReturn() processes the payment after 3DS approval.
      $this->assertWaitForPageLoad();
      $this->assertWaitForText('Your order number is 1.');
      $this->assertWaitForText('You can view your order on your account page when logged in.');
    }
    else {
      $this->assertWaitForText('We are unable to authenticate your payment method. Please choose a different payment method and try again.');
    }
  }

}
