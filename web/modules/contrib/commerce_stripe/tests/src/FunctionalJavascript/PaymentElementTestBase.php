<?php

namespace Drupal\Tests\commerce_stripe\FunctionalJavascript;

use Drupal\commerce_payment\Entity\PaymentGateway;
use Drupal\commerce_payment\Entity\PaymentMethod;
use Drupal\commerce_payment\Entity\PaymentMethodInterface;
use Drupal\commerce_product\Entity\ProductInterface;
use Drupal\Core\Entity\Entity\EntityFormDisplay;
use Drupal\Tests\commerce_stripe\Kernel\StripeIntegrationTestBase;
use PHPUnit\Framework\Attributes\Group;
use Stripe\PaymentMethod as StripePaymentMethod;
use Stripe\Stripe as StripeLibrary;

/**
 * Base class for Stripe Payment Element checkout tests.
 *
 * The Stripe Payment Element is an offsite gateway that renders its full
 * payment form (card number, expiry, CVC) inside a single Stripe iframe on
 * the checkout review step, via the stripe_review pane. On submission, Stripe
 * JS calls stripe.confirmPayment({ redirect: 'always' }), which redirects the
 * browser to the return URL where onReturn() processes the payment.
 */
#[Group('commerce_stripe')]
#[Group('commerce_stripe_payment_element')]
abstract class PaymentElementTestBase extends StripeWebDriverTestBase {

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
    'entity',
  ];

  /**
   * {@inheritdoc}
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  protected function setUp(): void {
    parent::setUp();

    StripeLibrary::setApiKey(StripeIntegrationTestBase::TEST_SECRET_KEY);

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

    PaymentGateway::create([
      'id' => 'stripe_payment_element_testing',
      'label' => 'Stripe Payment Element',
      'plugin' => 'stripe_payment_element',
      'configuration' => [
        'payment_method_types' => ['stripe_card'],
        'publishable_key' => StripeIntegrationTestBase::TEST_PUBLISHABLE_KEY,
        'secret_key' => StripeIntegrationTestBase::TEST_SECRET_KEY,
        'payment_method_usage' => 'on_session',
        'capture_method' => 'automatic',
        // Billing is collected client-side by Stripe's Payment Element.
        // Disabling server-side collection removes the billing step so tests
        // can reach the review pane (where the iframe is rendered) without
        // having to fill a Commerce billing address form.
        'collect_billing_information' => FALSE,
      ],
    ])->save();

    // Default the address widget country to avoid a JS-heavy country selector.
    /** @var \Drupal\Core\Entity\Display\EntityFormDisplayInterface $customer_form_display */
    $customer_form_display = EntityFormDisplay::load('profile.customer.default');
    $address_component = $customer_form_display->getComponent('address');
    $address_component['settings']['default_country'] = 'US';
    $customer_form_display->setComponent('address', $address_component);
    $customer_form_display->save();

    // The Payment Element renders inside the stripe_review checkout pane on the
    // review step. Without it, the Stripe iframe is never mounted.
    $config = \Drupal::configFactory()
      ->getEditable('commerce_checkout.commerce_checkout_flow.default');
    $config->set('configuration.panes.stripe_review', [
      'step' => 'review',
      'weight' => 2,
    ]);
    $config->save();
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
   * Data provider for 3DS pass/fail only.
   *
   * The auth/guest dimension is covered by dataProviderUserAuthenticated in the
   * basic checkout tests. 3DS-specific tests only vary pass vs. fail to avoid
   * doubling the number of expensive full-install test invocations.
   */
  public static function dataProviderCardAuthentication(): \Generator {
    yield [TRUE];
    yield [FALSE];
  }

  /**
   * Fills the Stripe Payment Element iframe with card details.
   *
   * The Payment Element mounts a single Stripe iframe containing the full
   * card form. This method switches into that iframe, fills the fields, and
   * switches back to the main frame.
   *
   * @throws \Behat\Mink\Exception\DriverException
   * @throws \Behat\Mink\Exception\ElementNotFoundException
   * @throws \WebDriver\Exception
   */
  protected function fillPaymentElementForm(string $card_number, ?string $card_exp = NULL, string $card_cvv = '123', string $post_code = '90210'): void {
    if (!$card_exp) {
      $card_exp = '03' . (((int) date('y')) + 1);
    }

    // Wait for the Payment Element iframe to load within its container div.
    // The element ID is generated as
    // Html::getUniqueId('stripe-payment-element')
    // which will be 'stripe-payment-element' on the first call per page.
    $this->assertSession()->waitForElement(
      'xpath',
      '//div[starts-with(@id,"stripe-payment-element")]//iframe'
    );

    $iframe = $this->getSession()->getPage()
      ->find('xpath', '//div[starts-with(@id,"stripe-payment-element")]//iframe')
      ->getAttribute('name');

    $this->switchToFrame($iframe);

    $this->fieldTypeInput('input[placeholder="1234 1234 1234 1234"]', $card_number);
    $this->fieldTypeInput('input[placeholder="MM / YY"]', $card_exp);
    $this->fieldTypeInput('input[placeholder="CVC"]', $card_cvv);
    $this->fieldTypeInput('input[placeholder="12345"]', $post_code);

    $this->getSession()->switchToIFrame();
    $this->getSession()->switchToWindow();
  }

  /**
   * Creates a saved stripe_card payment method via the Stripe API.
   *
   * Useful for testing checkout with an existing payment method (where the
   * Payment Element renders in confirm-only mode, not collection mode).
   *
   * @throws \Drupal\Core\Entity\EntityStorageException
   * @throws \Stripe\Exception\ApiErrorException
   */
  protected function createSavedStripeCardPaymentMethod(string $stripe_pm_token = 'pm_card_visa'): PaymentMethodInterface {
    $gateway = PaymentGateway::load('stripe_payment_element_testing');
    $stripe_pm = StripePaymentMethod::retrieve($stripe_pm_token);

    $payment_method = PaymentMethod::create([
      'type' => 'stripe_card',
      'payment_gateway' => $gateway->id(),
      'payment_gateway_mode' => 'test',
      'remote_id' => $stripe_pm_token,
    ]);
    $payment_method->set('stripe_card_type', 'visa');
    $payment_method->set('stripe_card_number', $stripe_pm->card->last4 ?? '4242');
    $payment_method->set('stripe_card_exp_month', $stripe_pm->card->exp_month ?? 12);
    $payment_method->set('stripe_card_exp_year', $stripe_pm->card->exp_year ?? 2030);
    $payment_method->save();
    return $payment_method;
  }

  /**
   * Asserts that the card summary is shown on the review pane.
   *
   * @throws \Exception
   */
  protected function assertCardSummary(PaymentMethodInterface $payment_method): void {
    $last4 = $payment_method->get('stripe_card_number')->value;
    $this->assertWaitForText('Visa ending in ' . $last4);
  }

}
