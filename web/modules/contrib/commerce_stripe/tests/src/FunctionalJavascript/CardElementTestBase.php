<?php

namespace Drupal\Tests\commerce_stripe\FunctionalJavascript;

use Drupal\commerce_payment\Entity\PaymentGateway;
use Drupal\commerce_payment\Entity\PaymentMethod;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Tests\commerce_stripe\Kernel\StripeIntegrationTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Base class for Stripe Card Element checkout tests.
 */
#[Group('commerce_stripe')]
abstract class CardElementTestBase extends StripeWebDriverTestBase {

  /**
   * The product.
   *
   * @var \Drupal\commerce_product\Entity\ProductInterface
   */
  protected ProductInterface $product;

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'commerce_number_pattern',
    'commerce_product',
    'commerce_cart',
    'commerce_checkout',
    'commerce_stripe',
  ];

  /**
   * {@inheritdoc}
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  protected function setUp(): void {
    parent::setUp();

    $variation = $this->createEntity('commerce_product_variation', [
      'type' => 'default',
      'sku' => strtolower($this->randomMachineName()),
      'price' => [
        'number' => '9.99',
        'currency_code' => 'USD',
      ],
    ]);

    /** @var \Drupal\commerce_product\Entity\ProductInterface $product */
    $product = $this->createEntity('commerce_product', [
      'type' => 'default',
      'title' => 'My product',
      'variations' => [$variation],
      'stores' => [$this->store->id()],
    ]);
    $this->product = $product;

    $gateway = PaymentGateway::create([
      'id' => 'stripe_testing',
      'label' => 'Stripe',
      'plugin' => 'stripe',
      'configuration' => [
        'payment_method_types' => ['credit_card'],
        'publishable_key' => StripeIntegrationTestBase::TEST_PUBLISHABLE_KEY,
        'secret_key' => StripeIntegrationTestBase::TEST_SECRET_KEY,
      ],
    ]);
    $gateway->save();

    // Cheat so we don't need JS to interact w/ Address field widget.
    /** @var \Drupal\Core\Entity\Display\EntityFormDisplayInterface $customer_form_display */
    $customer_form_display = EntityFormDisplay::load('profile.customer.default');
    $address_component = $customer_form_display->getComponent('address');
    $address_component['settings']['default_country'] = 'US';
    $customer_form_display->setComponent('address', $address_component);
    $customer_form_display->save();
    try {
      $this->drupalLogout();
    }
    catch (\Throwable) {
      // A race condition can occur where the form submission has occurred,
      // but the login page has not completed loading.
      $this->assertWaitForText('Log in');
      $this->drupalResetSession();
    }
  }

  /**
   * Data provider for card numbers when testing existing payment methods.
   */
  public static function dataProviderExistingPaymentMethodCardNumber(): \Generator {
    // These can be added, but must go through one authentication approval via
    // an on-session payment intent.
    yield ['4000002500003155'];
    yield ['4000002760003184'];
    // This card requires authentication for one-time and other on-session
    // payments. However, all off-session payments will succeed as if the card
    // has been previously set up.
    yield ['4000003800000446'];
  }

  /**
   * Fills the credit card form inputs.
   *
   * @throws \Behat\Mink\Exception\ResponseTextException
   * @throws \Exception
   */
  protected function fillCreditCardData(string $card_number, ?string $card_exp = NULL, string $card_cvv = '123'): void {
    // StripeElement--empty is added by Stripe's parent-frame JS only after
    // each card iframe has loaded, initialized its JS, and sent a ready
    // postMessage back to the controller. Waiting here — before any
    // switchToIFrame call — ensures Stripe's event listeners are attached
    // inside each iframe before we try to type into them. Without this wait,
    // the iframe DOM element exists (and is named) before its src has loaded,
    // so we can enter the frame and dispatch events that Stripe never sees.
    $result = $this->getSession()->wait(self::DEFAULT_WAIT_TIMEOUT, <<<'JS'
    document.querySelector('#card-number-element.StripeElement--empty') !== null &&
    document.querySelector('#expiration-element.StripeElement--empty') !== null &&
    document.querySelector('#security-code-element.StripeElement--empty') !== null
    JS);
    if (!$result) {
      throw new \RuntimeException('Stripe card elements did not mount within timeout.');
    }

    $this->switchToElementFrame('card-number-element');
    $this->fieldTypeInput('[name="cardnumber"]', $card_number);
    $this->getSession()->switchToIFrame();
    $this->assertSession()->pageTextNotContains('Your card number is invalid.');
    $this->assertSession()->pageTextNotContains('Your card number is incomplete.');

    // StripeElement--complete is set by Stripe's parent-frame JS only after
    // it has fully processed the card number (brand detected, validation done)
    // and the iframe's event listeners are idle. Without this wait, switching
    // into the expiration iframe can race against Stripe's card-number
    // processing, causing the expiry keystrokes to be silently dropped.
    $result = $this->getSession()->wait(self::DEFAULT_WAIT_TIMEOUT, <<<'JS'
    document.querySelector('#card-number-element.StripeElement--complete') !== null
    JS);
    if (!$result) {
      throw new \RuntimeException('Card number element did not reach StripeElement--complete state.');
    }

    if (!$card_exp) {
      $card_exp = '03' . (((int) date('y')) + 1);
    }
    $this->switchToElementFrame('expiration-element');
    $this->fieldTypeInput('[name="exp-date"]', $card_exp);
    $this->getSession()->switchToIFrame();

    $result = $this->getSession()->wait(self::DEFAULT_WAIT_TIMEOUT, <<<'JS'
    document.querySelector('#expiration-element.StripeElement--complete') !== null
    JS);
    if (!$result) {
      throw new \RuntimeException('Expiration element did not reach StripeElement--complete state.');
    }

    $this->switchToElementFrame('security-code-element');
    $this->fieldTypeInput('[name="cvc"]', $card_cvv);
    $this->getSession()->switchToIFrame();
  }

  /**
   * Asserts that the card details are shown in the pane summary.
   *
   * @throws \Exception
   */
  protected function assertCardDetails(): void {
    $this->assertWaitForText('Visa ending');
    $payment_method = PaymentMethod::load(1);
    $this->assertWaitForText('Visa ending in ' . $payment_method->get('card_number')->value);
    $this->assertWaitForText('Expires ' . $payment_method->get('card_exp_month')->value . '/' . $payment_method->get('card_exp_year')->value);
  }

}
