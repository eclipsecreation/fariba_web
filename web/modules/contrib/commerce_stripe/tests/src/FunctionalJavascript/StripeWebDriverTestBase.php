<?php

namespace Drupal\Tests\commerce_stripe\FunctionalJavascript;

use Behat\Mink\Exception\ElementNotFoundException;
use Drupal\Tests\commerce\FunctionalJavascript\CommerceWebDriverTestBase;

/**
 * Shared base for Stripe browser-based checkout tests.
 */
abstract class StripeWebDriverTestBase extends CommerceWebDriverTestBase {

  protected const DEFAULT_WAIT_TIMEOUT = 10000;

  /**
   * Data provider for user authentication state.
   */
  public static function dataProviderUserAuthenticated(): \Generator {
    yield [TRUE];
    yield [FALSE];
  }

  /**
   * Data provider for user authentication and card authentication state.
   */
  public static function dataProviderUserAuthenticatedAndCardAuthentication(): \Generator {
    yield [TRUE, TRUE];
    yield [FALSE, TRUE];
    yield [TRUE, FALSE];
    yield [FALSE, FALSE];
  }

  /**
   * Fills a Stripe iframe input by dispatching keyboard events via JavaScript.
   *
   * Stripe's hosted card fields ignore programmatic value assignment and
   * require real keyboard events. A single executeScript call runs the entire
   * typing loop in the browser — no per-character WebDriver round-trips, no
   * network-timing races between characters.
   *
   * @param string $selector
   *   CSS selector for the target input, evaluated inside the currently active
   *   frame (e.g. '[name="cardnumber"]').
   * @param string $value
   *   The value to type into the field.
   */
  protected function fieldTypeInput(string $selector, string $value): void {
    $selector_json = json_encode($selector);

    // Wait until the element is rendered and interactive. Stripe's hosted
    // fields render their <input> into the DOM before their JS finishes
    // attaching event listeners; checking offsetWidth/offsetHeight ensures
    // the element has gone through layout and is truly ready for input.
    $ready = $this->getSession()->wait(10000, <<<JS
    (function(selector) {
      const el = document.querySelector(selector);
      if (!el || el.disabled) return false;
      const rect = el.getBoundingClientRect();
      return rect.width > 0 && rect.height > 0;
    })($selector_json)
    JS);
    if (!$ready) {
      throw new \RuntimeException("Element $selector did not become ready.");
    }

    $element = $this->getSession()->getPage()->find('css', $selector);
    if ($element === NULL) {
      throw new \RuntimeException("Element $selector not found after readiness check.");
    }

    // Click to give the Stripe iframe input true browser focus, then type via
    // the W3C Actions API keyboard source, which dispatches native key events
    // (isTrusted: true) to whatever element has browser focus. This bypasses
    // element-ID-targeted dispatch (postValue), which ChromeDriver silently
    // drops for cross-origin iframe elements. Pause actions between keystrokes
    // give Stripe's async postMessage pipeline time to process each character.
    // In non-W3C (Selenium 2 wire protocol) mode we fall back to element-
    // targeted postValue, which works in older ChromeDriver versions.
    $element->click();
    $driver = $this->getSession()->getDriver();
    $wd_session = $driver->getWebDriverSession();
    if ($driver->isW3C()) {
      $keyActions = [];
      foreach (str_split($value) as $char) {
        $keyActions[] = ['type' => 'keyDown', 'value' => $char];
        $keyActions[] = ['type' => 'pause', 'duration' => 60];
        $keyActions[] = ['type' => 'keyUp', 'value' => $char];
        $keyActions[] = ['type' => 'pause', 'duration' => 60];
      }
      $wd_session->postActions([
        'actions' => [
          [
            'type' => 'key',
            'id' => 'keyboard',
            'actions' => $keyActions,
          ],
        ],
      ]);
      $wd_session->deleteActions();
    }
    else {
      $wd_element = $wd_session->element('css selector', $selector);
      foreach (str_split($value) as $char) {
        $wd_element->postValue(['value' => [$char]]);
        usleep(60000);
      }
    }
    $element->blur();
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if ($this->getSession()->isStarted() && !$this->status()->isSuccess()) {
      try {
        $dir = \Drupal::root() . '/sites/default/files/simpletest';
        if (!is_dir($dir)) {
          mkdir($dir, 0777, TRUE);
        }
        $name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $this->nameWithDataSet());
        $short_name = (new \ReflectionClass($this))->getShortName();
        $base = $dir . '/' . gmdate('Y-m-d-H-i-s') . '_' . $short_name . '_' . $name;
        $this->createScreenshot($base . '.png');
        // Capture main frame, then walk each named Stripe iframe and append
        // its source as a comment block. The main frame HTML does not include
        // iframe contents (they are cross-origin), but WebDriver bypasses
        // same-origin policy, so getContent() works inside each frame.
        $html = $this->getSession()->getPage()->getContent();
        $frames = $this->getSession()->getPage()
          ->findAll('xpath', "//iframe[@name]");
        foreach ($frames as $frame) {
          $frame_name = $frame->getAttribute('name');
          try {
            $this->getSession()->switchToIFrame($frame_name);
            $frame_html = $this->getSession()->getPage()->getContent();
            $html .= "\n\n<!-- IFRAME[$frame_name] -->\n" . $frame_html . "\n<!-- /IFRAME[$frame_name] -->";
            $this->getSession()->switchToIFrame();
          }
          catch (\Throwable) {
            $this->getSession()->switchToIFrame();
          }
        }
        file_put_contents($base . '.html', $html);
      }
      catch (\Throwable) {
        // Ignore — session may be in an unrecoverable state.
      }
    }
    // Reset Selenium to the top-level frame before the session is stopped.
    // Without this, a 3DS challenge flow (which navigates into nested iframes)
    // can leave Selenium inside a frame that no longer exists, causing
    // drupalLogout() in the next test method's setUp() to operate in the wrong
    // frame context and fail on the fieldExists('name') assertion.
    if ($this->getSession()->isStarted()) {
      try {
        $this->getSession()->switchToIFrame();
      }
      catch (\Exception) {
        // Ignore — session may already be in an unrecoverable state.
      }
    }
    parent::tearDown();
  }

  /**
   * Completes 3DS2 authentication via Stripe's challenge modal.
   *
   * @param bool $pass
   *   Whether to pass (TRUE) or fail (FALSE) the challenge.
   *
   * @throws \RuntimeException
   * @throws \Behat\Mink\Exception\ElementNotFoundException
   */
  protected function complete3ds(bool $pass): void {
    $this->waitForFrame('__privateStripeFrame');
    try {
      $this->switchToFrame('__privateStripeFrame');
      $this->waitForChallengeFrame();
    }
    catch (\RuntimeException $e) {
      $this->getSession()->switchToIFrame();
      $this->getSession()->switchToWindow();
      $this->switchToFrame('__privateStripeFrame');
      $this->waitForChallengeFrame();
    }
    $this->switchToChallengeFrame();

    // Stripe test pages use specific IDs for pass/fail buttons. Wait up to
    // 15 seconds for the button to become visible and enabled — Stripe's own
    // guidance notes that test challenge frames can load slowly. Then click
    // via JavaScript rather than WebDriver's native dispatch: in headless
    // Chrome, native clicks inside cross-origin iframes can be silently
    // dropped even when the element is found and no exception is thrown.
    $button_id = $pass ? 'test-source-authorize-3ds' : 'test-source-fail-3ds';
    $ready = $this->getSession()->wait(15000, <<<JS
    (function() {
      const btn = document.getElementById('$button_id');
      if (!btn || btn.disabled) return false;
      const rect = btn.getBoundingClientRect();
      const style = window.getComputedStyle(btn);
      return rect.width > 0 && rect.height > 0
        && style.display !== 'none'
        && style.visibility !== 'hidden';
    })()
    JS);
    if ($ready) {
      $this->getSession()->executeScript("document.getElementById('$button_id').click()");
    }
    else {
      // Fallback: button not found by ID; try by visible text.
      $this->getSession()->getPage()->pressButton($pass ? 'Complete' : 'Fail');
    }

    // On fast CI environments the challenge frame starts closing immediately
    // after the button fires, so switchToIFrame() can arrive while the frame
    // is mid-transition and silently do nothing, leaving WebDriver parked
    // inside stripe-challenge-frame. Every subsequent assertion would then
    // run against the wrong document. After switching back, we verify we
    // actually reached the main Drupal page (which always defines
    // drupalSettings) and recover if we did not.
    $this->getSession()->switchToIFrame();
    $this->getSession()->switchToWindow();
    if (!$this->getSession()->wait(3000, "typeof drupalSettings !== 'undefined'")) {
      $this->getSession()->switchToWindow($this->getSession()->getWindowName());
      $this->getSession()->switchToIFrame();
    }
  }

  /**
   * Waits for the 3DS challenge iframe to appear inside the current frame.
   *
   * Accepts both Stripe's current name prefix (stripe-challenge-frame) and
   * the legacy id (challengeFrame) so this works across Stripe.js versions.
   *
   * @throws \RuntimeException
   */
  protected function waitForChallengeFrame(int $timeout = self::DEFAULT_WAIT_TIMEOUT): void {
    $result = $this->getSession()->wait($timeout, <<<'JS'
    (function() {
      const iframe = document.querySelector(
        'iframe[name^="stripe-challenge-frame"], iframe[id="challengeFrame"]'
      );
      return !!(iframe && iframe.offsetHeight > 0 && iframe.contentWindow);
    })();
    JS);

    if (!$result) {
      throw new \RuntimeException("Stripe 3DS challenge frame did not appear.");
    }
  }

  /**
   * Switches into the 3DS challenge iframe.
   *
   * Tries switching by frame name first (modern Stripe.js), then falls back
   * to the legacy challengeFrame id used by older versions.
   *
   * @throws \RuntimeException
   * @throws \Behat\Mink\Exception\ElementNotFoundException
   */
  protected function switchToChallengeFrame(): void {
    // Try the modern name-prefixed frame first.
    $element = $this->getSession()->getPage()
      ->find('xpath', "//iframe[starts-with(@name, 'stripe-challenge-frame')]");

    if ($element === NULL) {
      // Fall back to the legacy id used by older Stripe.js versions.
      $element = $this->getSession()->getPage()
        ->find('xpath', "//iframe[@id='challengeFrame']");
    }

    if ($element === NULL) {
      throw new \RuntimeException("Could not find 3DS challenge iframe.");
    }

    // Prefer name attribute for switchToIFrame; fall back to id.
    $handle = $element->getAttribute('name') ?: $element->getAttribute('id');
    $this->getSession()->switchToIFrame($handle);
  }

  /**
   * Waits for an iframe with the given name to exist and be visible.
   *
   * @throws \RuntimeException
   */
  protected function waitForFrame(string $frameName, int $timeout = self::DEFAULT_WAIT_TIMEOUT): void {
    $result = $this->getSession()->wait($timeout, <<<JS
    (function() {
      const iframe = document.querySelector('iframe[name^="$frameName"]');
      return !!(iframe && iframe.offsetHeight > 0 && iframe.contentWindow);
    })();
    JS);

    if (!$result) {
      throw new \RuntimeException("Stripe frame '$frameName' did not load.");
    }
  }

  /**
   * Waits for a frame to become available and then switches to it.
   *
   * @throws \RuntimeException
   * @throws \Behat\Mink\Exception\ElementNotFoundException
   */
  public function switchToFrame(string $name, int $wait = 20): bool {
    $last_exception = NULL;
    $stopTime = time() + $wait;
    while (time() < $stopTime) {
      try {
        $element = $this->assertSession()
          ->elementExists('xpath', "//iframe[@id='$name' or @name='$name' or starts-with(@name, '$name')]");
        $this->getSession()->switchToIFrame($element->getAttribute('name'));
        return TRUE;
      }
      catch (ElementNotFoundException $e) {
        $last_exception = $e;
      }
      usleep(250000);
    }
    throw $last_exception;
  }

  /**
   * Switches to the first iframe inside the given div element ID.
   *
   * @throws \Exception
   */
  protected function switchToElementFrame(string $element_id): void {
    $stopTime = time() + 20;
    $iframe = NULL;
    while (time() < $stopTime) {
      $iframe = $this->getSession()->getPage()
        ->find('xpath', '//div[@id="' . $element_id . '"]//iframe[@name]');
      if ($iframe !== NULL) {
        break;
      }
      usleep(250000);
    }
    if ($iframe === NULL) {
      throw new \RuntimeException("iframe inside #$element_id did not appear within 20 seconds.");
    }
    $this->switchToFrame($iframe->getAttribute('name'));
  }

  /**
   * Asserts that text becomes visible within a timeout.
   *
   * @throws \Exception
   */
  public function assertWaitForText(string $text, int $wait = self::DEFAULT_WAIT_TIMEOUT): void {
    $escapedText = addslashes($text);
    $result = $this->getSession()->wait($wait, <<<JS
    document.body.textContent.includes('$escapedText')
    JS);

    if (!$result) {
      throw new \RuntimeException(sprintf('The text "%s" was not found anywhere in the text of the current page.', $text));
    }
  }

  /**
   * Waits for page load to complete.
   *
   * @throws \RuntimeException
   */
  protected function assertWaitForPageLoad(int $timeout = self::DEFAULT_WAIT_TIMEOUT): void {
    $result = $this->getSession()->wait($timeout, <<<'JS'
    document.readyState === 'complete' &&
    (typeof jQuery === 'undefined' || jQuery.active === 0) &&
    (typeof drupalSettings === 'undefined' || typeof Drupal !== 'undefined')
    JS);

    if (!$result) {
      throw new \RuntimeException('Page did not load.');
    }
  }

}
