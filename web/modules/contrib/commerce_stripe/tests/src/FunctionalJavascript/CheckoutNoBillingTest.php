<?php

namespace Drupal\Tests\commerce_stripe\FunctionalJavascript;

use Drupal\commerce_payment\Entity\PaymentGateway;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Checkout without billing test.
 */
#[Group('commerce_stripe')]
#[Group('commerce_stripe_card_element')]
#[RunTestsInSeparateProcesses]
class CheckoutNoBillingTest extends CardElementTestBase {

  /**
   * Tests checkout without billing information.
   *
   * This uses a card which does not trigger SCA or 3DS authentication.
   *
   * @param bool $authenticated
   *   Whether the customer is authenticated.
   *
   * @throws \Behat\Mink\Exception\ElementNotFoundException
   * @throws \Behat\Mink\Exception\ResponseTextException
   * @throws \Drupal\Core\Entity\EntityMalformedException
   * @throws \Drupal\Core\Entity\EntityStorageException
   * @throws \WebDriver\Exception
   * @throws \Exception
   */
  #[DataProvider('dataProviderUserAuthenticated')]
  public function testNoBillingCheckout(bool $authenticated): void {
    $payment_gateway = PaymentGateway::load('stripe_testing');
    $configuration = $payment_gateway->getPlugin()->getConfiguration();
    $configuration['collect_billing_information'] = FALSE;
    $payment_gateway->getPlugin()->setConfiguration($configuration);
    $payment_gateway->save();

    if ($authenticated) {
      $customer = $this->createUser();
      $this->drupalLogin($customer);
    }
    $this->drupalGet($this->product->toUrl()->toString());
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

    $this->fillCreditCardData('4242424242424242');
    $this->submitForm([], 'Continue to review');

    $this->assertCardDetails();
    $this->submitForm([], 'Pay and complete purchase');

    $this->assertWaitForText('Your order number is 1.');
    $this->assertWaitForText('You can view your order on your account page when logged in.');
  }

}
