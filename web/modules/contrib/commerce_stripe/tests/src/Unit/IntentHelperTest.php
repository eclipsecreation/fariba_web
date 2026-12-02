<?php

namespace Drupal\Tests\commerce_stripe\Unit;

use Drupal\commerce_stripe\IntentHelper;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\Group;
use Stripe\PaymentIntent;

/**
 * Tests IntentHelper static utility methods.
 */
#[CoversClass(IntentHelper::class)]
#[CoversMethod(IntentHelper::class, 'getCapture')]
#[Group('commerce_stripe')]
class IntentHelperTest extends UnitTestCase {

  /**
   * Tests getCapture() returns TRUE for 'automatic' capture method.
   */
  public function testGetCaptureReturnsTrueForAutomatic(): void {
    $intent = $this->buildPaymentIntent('automatic');
    $this->assertTrue(IntentHelper::getCapture($intent));
  }

  /**
   * Tests getCapture() returns TRUE for 'automatic_async' capture method.
   */
  public function testGetCaptureReturnsTrueForAutomaticAsync(): void {
    $intent = $this->buildPaymentIntent('automatic_async');
    $this->assertTrue(IntentHelper::getCapture($intent));
  }

  /**
   * Tests getCapture() returns FALSE for 'manual' capture method.
   */
  public function testGetCaptureReturnsFalseForManual(): void {
    $intent = $this->buildPaymentIntent('manual');
    $this->assertFalse(IntentHelper::getCapture($intent));
  }

  /**
   * Tests getCapture() returns FALSE for an unrecognized capture method.
   */
  public function testGetCaptureReturnsFalseForUnknownMethod(): void {
    $intent = $this->buildPaymentIntent('unknown_method');
    $this->assertFalse(IntentHelper::getCapture($intent));
  }

  /**
   * Tests getCapture() returns FALSE for an empty capture method.
   */
  public function testGetCaptureReturnsFalseForEmptyCaptureMethod(): void {
    $intent = $this->buildPaymentIntent('');
    $this->assertFalse(IntentHelper::getCapture($intent));
  }

  /**
   * Builds a minimal PaymentIntent object with the given capture method.
   *
   * @param string $capture_method
   *   The capture method value.
   *
   * @return \Stripe\PaymentIntent
   *   The PaymentIntent object.
   */
  private function buildPaymentIntent(string $capture_method): PaymentIntent {
    return PaymentIntent::constructFrom([
      'id' => 'pi_test',
      'object' => 'payment_intent',
      'capture_method' => $capture_method,
      'amount' => 1000,
      'currency' => 'usd',
      'status' => PaymentIntent::STATUS_REQUIRES_CONFIRMATION,
      'metadata' => [],
    ]);
  }

}
