<?php

namespace Drupal\Tests\commerce_stripe\Kernel;

use Drupal\commerce_stripe\Plugin\Commerce\PaymentGateway\StripePaymentElementInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Stripe\PaymentIntent;

/**
 * Tests StripePaymentElement configuration and getter methods.
 *
 * These tests do not require live Stripe API calls.
 */
#[Group('commerce_stripe')]
#[RunTestsInSeparateProcesses]
class StripePaymentElementConfigurationTest extends StripePaymentElementIntegrationTestBase {

  /**
   * Tests defaultConfiguration() returns expected keys and defaults.
   */
  public function testDefaultConfiguration(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $config = $plugin->getConfiguration();

    $this->assertArrayHasKey('api_version', $config);
    $this->assertArrayHasKey('authentication_method', $config);
    $this->assertArrayHasKey('publishable_key', $config);
    $this->assertArrayHasKey('secret_key', $config);
    $this->assertArrayHasKey('access_token', $config);
    $this->assertArrayHasKey('stripe_user_id', $config);
    $this->assertArrayHasKey('webhook_signing_secret', $config);
    $this->assertArrayHasKey('payment_method_usage', $config);
    $this->assertArrayHasKey('capture_method', $config);
    $this->assertArrayHasKey('style', $config);
    $this->assertArrayHasKey('checkout_form_display_label', $config);
    $this->assertArrayHasKey('express_checkout', $config);
  }

  /**
   * Tests getPublishableKey() returns configured value.
   */
  public function testGetPublishableKey(): void {
    $gateway = $this->generatePaymentElementGateway([
      'publishable_key' => static::TEST_PUBLISHABLE_KEY,
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertEquals(static::TEST_PUBLISHABLE_KEY, $plugin->getPublishableKey());
  }

  /**
   * Tests getSecretKey() returns configured value.
   */
  public function testGetSecretKey(): void {
    $gateway = $this->generatePaymentElementGateway([
      'secret_key' => static::TEST_SECRET_KEY,
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertEquals(static::TEST_SECRET_KEY, $plugin->getSecretKey());
  }

  /**
   * Tests getWebhookSigningSecret() returns empty string when not configured.
   */
  public function testGetWebhookSigningSecretDefaultsToEmptyString(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertSame('', $plugin->getWebhookSigningSecret());
  }

  /**
   * Tests getWebhookSigningSecret() returns configured value.
   */
  public function testGetWebhookSigningSecretReturnsConfiguredValue(): void {
    $gateway = $this->generatePaymentElementGateway([
      'webhook_signing_secret' => 'whsec_test_signing_secret',
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertEquals('whsec_test_signing_secret', $plugin->getWebhookSigningSecret());
  }

  /**
   * Tests getPaymentMethodUsage() returns configured value.
   */
  #[DataProvider('dataProviderPaymentMethodUsage')]
  public function testGetPaymentMethodUsage(string $usage): void {
    $gateway = $this->generatePaymentElementGateway([
      'payment_method_usage' => $usage,
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertEquals($usage, $plugin->getPaymentMethodUsage());
  }

  /**
   * Data provider for testGetPaymentMethodUsage().
   *
   * @return \Generator
   *   The test data.
   */
  public static function dataProviderPaymentMethodUsage(): \Generator {
    yield ['on_session'];
    yield ['off_session'];
    yield ['single_use'];
  }

  /**
   * Tests getCaptureMethod() returns configured value.
   */
  #[DataProvider('dataProviderCaptureMethod')]
  public function testGetCaptureMethod(string $capture_method): void {
    $gateway = $this->generatePaymentElementGateway([
      'capture_method' => $capture_method,
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertEquals($capture_method, $plugin->getCaptureMethod());
  }

  /**
   * Data provider for testGetCaptureMethod().
   *
   * @return \Generator
   *   The test data.
   */
  public static function dataProviderCaptureMethod(): \Generator {
    yield ['automatic'];
    yield ['automatic_async'];
    yield ['manual'];
  }

  /**
   * Tests getCaptureMethod() falls back to 'automatic' for empty config.
   */
  public function testGetCaptureMethodFallsBackToAutomatic(): void {
    $gateway = $this->generatePaymentElementGateway([
      'capture_method' => '',
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertEquals('automatic', $plugin->getCaptureMethod());
  }

  /**
   * Tests getApiVersion() returns the configured or default API version.
   */
  public function testGetApiVersionReturnsDefault(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertEquals('2019-12-03', $plugin->getApiVersion());
  }

  /**
   * Tests getApiVersion() returns a custom configured API version.
   */
  public function testGetApiVersionReturnsConfigured(): void {
    $gateway = $this->generatePaymentElementGateway([
      'api_version' => '2023-10-16',
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertEquals('2023-10-16', $plugin->getApiVersion());
  }

  /**
   * Tests getExpressCheckout() returns the express checkout configuration.
   */
  public function testGetExpressCheckout(): void {
    $express_checkout_config = [
      'enable_on_cart' => TRUE,
      'allowed_payment_method_types' => ['applePay', 'googlePay'],
      'collect_phone_number' => FALSE,
      'collect_billing_address' => TRUE,
    ];
    $gateway = $this->generatePaymentElementGateway([
      'express_checkout' => $express_checkout_config,
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $result = $plugin->getExpressCheckout();
    $this->assertTrue($result['enable_on_cart']);
    $this->assertEquals(['applePay', 'googlePay'], $result['allowed_payment_method_types']);
  }

  /**
   * Tests getCheckoutFormDisplayLabel() returns the configured label settings.
   */
  public function testGetCheckoutFormDisplayLabel(): void {
    $display_label_config = [
      'custom_label' => 'Pay by card',
      'show_payment_method_logos' => 'after',
      'include_logos' => ['visa', 'mastercard'],
    ];
    $gateway = $this->generatePaymentElementGateway([
      'checkout_form_display_label' => $display_label_config,
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $result = $plugin->getCheckoutFormDisplayLabel();
    $this->assertEquals('Pay by card', $result['custom_label']);
    $this->assertEquals('after', $result['show_payment_method_logos']);
  }

  /**
   * Tests createIntent() returns a PaymentIntent.
   */
  public function testCreateIntentReturnsPaymentIntent(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $intent = $plugin->createIntent($order);

    $this->assertInstanceOf(PaymentIntent::class, $intent);
    $this->assertNotEmpty($intent->id);
    $this->assertStringStartsWith('pi_', $intent->id);
  }

  /**
   * Tests getIntent() correctly retrieves a PaymentIntent by pi_ prefix.
   */
  public function testGetIntentReturnPaymentIntent(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $created_intent = $plugin->createIntent($order);

    $retrieved = $plugin->getIntent($created_intent->id);
    $this->assertInstanceOf(PaymentIntent::class, $retrieved);
    $this->assertEquals($created_intent->id, $retrieved->id);
  }

  /**
   * Tests getIntent() returns NULL for a NULL intent ID.
   */
  public function testGetIntentReturnsNullForNullId(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $this->assertNull($plugin->getIntent(NULL));
  }

  /**
   * Tests createPaymentIntent() sets order_id in metadata.
   */
  public function testCreatePaymentIntentSetsOrderIdInMetadata(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $intent = $plugin->createPaymentIntent($order);

    $this->assertEquals($order->id(), $intent->metadata['order_id']);
    $this->assertEquals($order->getStoreId(), $intent->metadata['store_id']);
  }

  /**
   * Tests createPaymentIntent() stores the intent ID on the order.
   */
  public function testCreatePaymentIntentStoresIntentIdOnOrder(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $intent = $plugin->createPaymentIntent($order);

    $order = $this->reloadEntity($order);
    $this->assertEquals($intent->id, $order->getData('stripe_intent'));
  }

  /**
   * Tests createPaymentIntent() uses the configured capture method.
   */
  public function testCreatePaymentIntentUsesConfiguredCaptureMethod(): void {
    $gateway = $this->generatePaymentElementGateway([
      'capture_method' => 'manual',
    ]);
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $order = $this->createTestOrder($gateway);
    $intent = $plugin->createPaymentIntent($order);

    $this->assertEquals('manual', $intent->capture_method);
  }

  /**
   * Tests getFormattedAddress() returns NULL for an empty profile.
   */
  public function testGetFormattedAddressNullForEmptyProfile(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $profile = $this->container->get('entity_type.manager')
      ->getStorage('profile')
      ->create([
        'type' => 'customer',
        'uid' => 0,
      ]);

    $this->assertNull($plugin->getFormattedAddress($profile));
  }

  /**
   * Tests getFormattedAddress() converts a profile address to Stripe format.
   */
  public function testGetFormattedAddressConvertsProfileToStripeFormat(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $profile = $this->container->get('entity_type.manager')
      ->getStorage('profile')
      ->create([
        'type' => 'customer',
        'uid' => 0,
        'address' => [
          'country_code' => 'US',
          'locality' => 'San Francisco',
          'administrative_area' => 'CA',
          'postal_code' => '94105',
          'address_line1' => '123 Main St',
          'given_name' => 'John',
          'family_name' => 'Doe',
        ],
      ]);

    $result = $plugin->getFormattedAddress($profile);

    $this->assertNotNull($result);
    $this->assertEquals('John Doe', $result['name']);
    $this->assertEquals('US', $result['address']['country']);
    $this->assertEquals('San Francisco', $result['address']['city']);
    $this->assertEquals('CA', $result['address']['state']);
    $this->assertEquals('94105', $result['address']['postal_code']);
    $this->assertEquals('123 Main St', $result['address']['line1']);
  }

  /**
   * Tests getFormattedAddress() adds empty name for shipping with no name.
   */
  public function testGetFormattedAddressShippingAddsEmptyNameWhenMissing(): void {
    $gateway = $this->generatePaymentElementGateway();
    $plugin = $gateway->getPlugin();
    assert($plugin instanceof StripePaymentElementInterface);

    $profile = $this->container->get('entity_type.manager')
      ->getStorage('profile')
      ->create([
        'type' => 'customer',
        'uid' => 0,
        'address' => [
          'country_code' => 'US',
          'locality' => 'Portland',
          'postal_code' => '97201',
          'address_line1' => '456 Oak Ave',
        ],
      ]);

    $result = $plugin->getFormattedAddress($profile, 'shipping');

    $this->assertNotNull($result);
    $this->assertArrayHasKey('name', $result);
    $this->assertSame('', $result['name']);
  }

}
