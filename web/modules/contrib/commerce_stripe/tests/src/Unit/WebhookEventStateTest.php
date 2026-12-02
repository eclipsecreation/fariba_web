<?php

namespace Drupal\Tests\commerce_stripe\Unit;

use Drupal\commerce_stripe\WebhookEventState;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the WebhookEventState enum.
 */
#[CoversClass(WebhookEventState::class)]
#[CoversMethod(WebhookEventState::class, 'cases')]
#[CoversMethod(WebhookEventState::class, 'from')]
#[CoversMethod(WebhookEventState::class, 'label')]
#[CoversMethod(WebhookEventState::class, 'tryFrom')]
#[Group('commerce_stripe')]
class WebhookEventStateTest extends UnitTestCase {

  /**
   * Tests that all enum cases have the expected integer backing values.
   */
  public function testEnumBackingValues(): void {
    $this->assertSame(0, WebhookEventState::Unprocessed->value);
    $this->assertSame(1, WebhookEventState::Succeeded->value);
    $this->assertSame(2, WebhookEventState::Failed->value);
    $this->assertSame(3, WebhookEventState::Skipped->value);
  }

  /**
   * Tests that enum cases can be resolved from their integer values.
   */
  #[DataProvider('dataProviderEnumFromValue')]
  public function testEnumFromValue(int $value, WebhookEventState $expected): void {
    $this->assertSame($expected, WebhookEventState::from($value));
  }

  /**
   * Data provider for testEnumFromValue.
   *
   * @return \Generator
   *   The test data.
   */
  public static function dataProviderEnumFromValue(): \Generator {
    yield 'unprocessed' => [0, WebhookEventState::Unprocessed];
    yield 'succeeded' => [1, WebhookEventState::Succeeded];
    yield 'failed' => [2, WebhookEventState::Failed];
    yield 'skipped' => [3, WebhookEventState::Skipped];
  }

  /**
   * Tests that each case returns a non-empty label string.
   */
  #[DataProvider('dataProviderEnumLabel')]
  public function testEnumLabel(WebhookEventState $state, string $expected_label): void {
    $this->assertSame($expected_label, $state->label());
  }

  /**
   * Data provider for testEnumLabel.
   *
   * @return \Generator
   *   The test data.
   */
  public static function dataProviderEnumLabel(): \Generator {
    yield 'unprocessed label' => [WebhookEventState::Unprocessed, 'Unprocessed'];
    yield 'succeeded label' => [WebhookEventState::Succeeded, 'Succeeded'];
    // Note: the Failed case currently has the label 'Suspended'. This test
    // documents the existing behavior. See code review finding #18.
    yield 'failed label' => [WebhookEventState::Failed, 'Suspended'];
    yield 'skipped label' => [WebhookEventState::Skipped, 'Skipped'];
  }

  /**
   * Tests that trying to get an invalid enum value returns NULL via tryFrom().
   */
  public function testTryFromReturnsNullForInvalidValue(): void {
    $this->assertNull(WebhookEventState::tryFrom(99));
    $this->assertNull(WebhookEventState::tryFrom(-1));
  }

  /**
   * Tests that the enum has exactly four cases.
   *
   * Ensures no case is accidentally added or removed without a test update.
   */
  public function testEnumHasExactlyFourCases(): void {
    $this->assertCount(4, WebhookEventState::cases());
  }

}
